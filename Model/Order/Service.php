<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Order;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\Order as MagentoOrder;
use Magento\Sales\Api\Data\CreditmemoInterfaceFactory;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\InvoiceFactory;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\Service\CreditmemoService;
use Magento\Sales\Model\Service\InvoiceService;
use Sapient\Worldpay\Model\Order as WorldpayOrder;
use Sapient\Worldpay\Model\ResourceModel\Multishipping\Order\Collection as MultishippingOrderCollection;
use Sapient\Worldpay\Model\WorldpaymentFactory;

class Service
{

    /**
     * @var CheckoutSession
     */
    protected $checkoutsession;
    /**
     * @var OrderSender
     */
    protected $emailsender;
    /**
     * @var InvoiceService
     */
    protected $_invoiceService;
    /**
     * @var CreditmemoFactory
     */
    protected $creditmemoFactory;
    /**
     * @var CreditmemoService
     */
    protected $CreditmemoService;
    /**
     * Creates a fresh credit memo for every order wrapper, so a credit memo loaded for one order
     * (and the order it caches) can't be reused for the next one
     *
     * @var CreditmemoInterfaceFactory
     */
    protected $creditmemoInterfaceFactory;
    /**
     * @var CreditmemoRepositoryInterface
     */
    protected $creditmemoRepository;
    /**
     * @var MultishippingOrderCollection
     */
    protected $multishippingOrderCollection;
    /**
     * @var OrderManagementInterface
     */
    protected $orderManagement;
    /**
     * @var OrderFactory
     */
    protected $orderFactory;
    /**
     * @var WorldpaymentFactory
     */
    protected $worldpaymentFactory;
    /**
     * @var TransactionFactory
     */
    protected $transactionFactory;
    /**
     * @var InvoiceFactory
     */
    protected $invoiceFactory;

    /**
     * Constructor
     *
     * Stateful models (order, Worldpay payment, transaction, invoice, credit memo) are injected as
     * factories and created per order. Sharing one instance across orders leaks data between them
     * and makes Magento throw "Set order for existing transactions not allowed".
     *
     * @param CheckoutSession $checkoutsession
     * @param OrderSender $emailsender
     * @param InvoiceService $invoiceService
     * @param CreditmemoFactory $creditmemoFactory
     * @param CreditmemoService $CreditmemoService
     * @param CreditmemoInterfaceFactory $creditmemoInterfaceFactory
     * @param CreditmemoRepositoryInterface $creditmemoRepository
     * @param MultishippingOrderCollection $multishippingOrderCollection
     * @param OrderManagementInterface $orderManagement
     * @param OrderFactory $orderFactory
     * @param WorldpaymentFactory $worldpaymentFactory
     * @param TransactionFactory $transactionFactory
     * @param InvoiceFactory $invoiceFactory
     */
    public function __construct(
        CheckoutSession $checkoutsession,
        OrderSender $emailsender,
        InvoiceService $invoiceService,
        CreditmemoFactory $creditmemoFactory,
        CreditmemoService $CreditmemoService,
        CreditmemoInterfaceFactory $creditmemoInterfaceFactory,
        CreditmemoRepositoryInterface $creditmemoRepository,
        MultishippingOrderCollection $multishippingOrderCollection,
        OrderManagementInterface $orderManagement,
        OrderFactory $orderFactory,
        WorldpaymentFactory $worldpaymentFactory,
        TransactionFactory $transactionFactory,
        InvoiceFactory $invoiceFactory
    ) {
        $this->checkoutsession = $checkoutsession;
        $this->emailsender = $emailsender;
        $this->_invoiceService = $invoiceService;
        $this->creditmemoFactory = $creditmemoFactory;
        $this->CreditmemoService = $CreditmemoService;
        $this->creditmemoInterfaceFactory = $creditmemoInterfaceFactory;
        $this->creditmemoRepository = $creditmemoRepository;
        $this->multishippingOrderCollection = $multishippingOrderCollection;
        $this->orderManagement = $orderManagement;
        $this->orderFactory = $orderFactory;
        $this->worldpaymentFactory = $worldpaymentFactory;
        $this->transactionFactory = $transactionFactory;
        $this->invoiceFactory = $invoiceFactory;
    }

    /**
     * Get Order By Id
     *
     * @param int $orderId
     * @return WorldpayOrder
     */
    public function getById($orderId)
    {
        $order = $this->orderFactory->create()->load($orderId);
        return $this->buildOrder($order);
    }

    /**
     * Build Worldpay order wrapper with fresh dependencies
     *
     * @param MagentoOrder $order
     * @return WorldpayOrder
     */
    private function buildOrder($order)
    {
        return new WorldpayOrder(
            ['order' => $order],
            $this->_invoiceService,
            $this->transactionFactory->create(),
            $this->worldpaymentFactory->create(),
            $this->creditmemoFactory,
            $this->invoiceFactory->create(),
            $this->CreditmemoService,
            $this->creditmemoInterfaceFactory->create(),
            $this->creditmemoRepository,
            $this->orderManagement
        );
    }

    /**
     * Get Order By incremented Id
     *
     * @param string $incrementId
     * @return WorldpayOrder
     */
    public function getByIncrementId($incrementId)
    {
        $order = $this->orderFactory->create()->loadByIncrementId($incrementId);
        return $this->buildOrder($order);
    }

    /**
     * If order is success send email and mark order as processing
     */
    public function redirectOrderSuccess()
    {
        $order = $this->getAuthorisedOrder();
        if (!$order || !$order->getOrder()) {
            return;
        }
        $magentoorder = $order->getOrder();
        $this->emailsender->authorisedEmailSend($magentoorder, true);
        // Start multishipping code
        $worldpaypayment = $order->getWorldPayPayment();
        if ($worldpaypayment->getIsMultishippingOrder()) {
            $in_id = $order->getIncrementId();
            $qte_id = $order->getQuoteId();
            $multishippingOrders = $this->multishippingOrderCollection->getCollectionByOrderAndQuoteId($in_id, $qte_id);
            if (!empty($multishippingOrders)) {
                foreach ($multishippingOrders as $multishippingOrder) {
                    $order_id = $multishippingOrder->getOrderId();
                    $order = $this->getByIncrementId($order_id);
                    $magentoorder = $order->getOrder();
                    $this->emailsender->authorisedEmailSend($magentoorder, true);
                }
            }
        }
        // End multishipping code
    }

    /**
     * Get Authorised Order
     *
     * @return WorldpayOrder|false
     */
    public function getAuthorisedOrder()
    {
        if ($this->checkoutsession->getauthenticatedOrderId()) {
            return $this->getByIncrementId($this->checkoutsession->getauthenticatedOrderId());
        }
        return false;
    }

    /**
     * Delete currently authorised order from session
     */
    public function removeAuthorisedOrder()
    {
        $this->checkoutsession->unsauthenticatedOrderId();
    }
}
