<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Notification;

use Sapient\Worldpay\Api\HistoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;

class History implements HistoryInterface
{
    /**
     * @var \Sapient\Worldpay\Model\HistoryNotification
     */
    protected $historyNotification;

    /**
     * @var OrderRepositoryInterface
     */
    protected $orderRepository;

    /**
     * @var \Magento\Checkout\Model\Session
     */
    protected $checkoutSession;

    /**
     * @var \Magento\Customer\Model\Session
     */
    protected $customerSession;

    /**
     * @var SearchCriteriaBuilder
     */
    protected $searchCriteriaBuilder;

    /**
     * Constructor
     *
     * @param \Sapient\Worldpay\Model\HistoryNotification $historyNotification
     * @param OrderRepositoryInterface $orderRepository
     * @param \Magento\Checkout\Model\Session $checkoutSession
     * @param \Magento\Customer\Model\Session $customerSession
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     */
    public function __construct(
        \Sapient\Worldpay\Model\HistoryNotification $historyNotification,
        OrderRepositoryInterface $orderRepository,
        \Magento\Checkout\Model\Session $checkoutSession,
        \Magento\Customer\Model\Session $customerSession,
        SearchCriteriaBuilder $searchCriteriaBuilder
    ) {
        $this->historyNotification = $historyNotification;
        $this->orderRepository = $orderRepository;
        $this->checkoutSession = $checkoutSession;
        $this->customerSession = $customerSession;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
    }
    /**
     * Returns Order Notification
     *
     * @api
     * @param Integer $order
     * @return json $result
     */
    public function getHistory($order)
    {
        if (!isset($order) || trim((string)$order) === '') {
            return 'Order Id is null';
        }

        $incrementId = trim((string)$order);
        $salesOrder = $this->getOrderByIncrementId($incrementId);

        if (!$salesOrder || !$this->isOwnedOrder($salesOrder)) {
            throw new LocalizedException(__('Invalid order'));
        }

        $result = $this->historyNotification->getCollection()
                ->addFieldToFilter('order_id', ['eq' => $salesOrder->getIncrementId()])->getData();

        return $result;
    }

    /**
     * Resolve a sales order from its increment ID (the identifier stored in history rows).
     *
     * @param string $incrementId
     * @return \Magento\Sales\Api\Data\OrderInterface|null
     */
    private function getOrderByIncrementId($incrementId)
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('increment_id', $incrementId)
            ->setPageSize(1)
            ->create();
        $orders = $this->orderRepository->getList($searchCriteria)->getItems();

        return $orders ? reset($orders) : null;
    }

    /**
     * Checks whether the given order belongs to the current customer
     * or is the most recent order placed in the current checkout session.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @return bool
     */
    private function isOwnedOrder($order)
    {

        $isSessionOrder = (int)$this->checkoutSession->getLastOrderId() === (int)$order->getEntityId();
        $customerId = (int)$this->customerSession->getCustomerId();
        $isOwnOrder = $customerId && (int)$order->getCustomerId() === $customerId;

        return $isSessionOrder || $isOwnOrder;
    }
}
