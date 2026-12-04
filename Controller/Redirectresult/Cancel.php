<?php
/**
 * @copyright 2017 Sapient
 */
 namespace Sapient\Worldpay\Controller\Redirectresult;

 use Magento\Framework\View\Result\PageFactory;
 use Magento\Framework\App\Action\Context;
 use Sapient\Worldpay\Model\Payment\StateResponse;

/**
 * if got notification to get cancel order from worldpay then redirect to  cart page and display the notice
 */

class Cancel extends \Magento\Framework\App\Action\Action
{
    /**
     * @var \Magento\Framework\View\Result\PageFactory
     */
    protected $pageFactory;

    /**
     * @var \Sapient\Worldpay\Model\Order\Service
     */
    protected $orderservice;

    /**
     * @var \Sapient\Worldpay\Logger\WorldpayLogger
     */
    protected $wplogger;

    /**
     * @var \Sapient\Worldpay\Model\Checkout\Service
     */
    protected $checkoutservice;

    /**
     * @var \Sapient\Worldpay\Model\Payment\Service
     */
    protected $paymentservice;

    /**
     * @var \Sapient\Worldpay\Model\Request\AuthenticationService
     */
    protected $authenticatinservice;

    /**
     * @var \Sapient\Worldpay\Model\Payment\StateResponse
     */
    protected $paymentStateResponse;

    /**
     * @var \Sapient\Worldpay\Model\Payment\WpResponse
     */
    protected $wpresponse;

    /**
     * @var \Sapient\Worldpay\Helper\Multishipping
     */
    protected $multishippingHelper;

    /**
     * Constructor
     *
     * @param Context $context
     * @param PageFactory $pageFactory
     * @param \Sapient\Worldpay\Model\Order\Service $orderservice
     * @param \Sapient\Worldpay\Model\Checkout\Service $checkoutservice
     * @param \Sapient\Worldpay\Model\Payment\Service $paymentservice
     * @param \Sapient\Worldpay\Model\Request\AuthenticationService $authenticatinservice
     * @param \Sapient\Worldpay\Model\Payment\StateResponse $paymentStateResponse
     * @param \Sapient\Worldpay\Logger\WorldpayLogger $wplogger
     * @param \Sapient\Worldpay\Model\Payment\WpResponse $wpresponse
     * @param \Sapient\Worldpay\Helper\Multishipping $multishippingHelper
     */
    public function __construct(
        Context $context,
        PageFactory $pageFactory,
        \Sapient\Worldpay\Model\Order\Service $orderservice,
        \Sapient\Worldpay\Model\Checkout\Service $checkoutservice,
        \Sapient\Worldpay\Model\Payment\Service $paymentservice,
        \Sapient\Worldpay\Model\Request\AuthenticationService $authenticatinservice,
        \Sapient\Worldpay\Model\Payment\StateResponseFactory $paymentStateResponse,
        \Sapient\Worldpay\Logger\WorldpayLogger $wplogger,
        \Sapient\Worldpay\Model\Payment\WpResponse $wpresponse,
        \Sapient\Worldpay\Helper\Multishipping $multishippingHelper
    ) {
        $this->pageFactory = $pageFactory;
        $this->orderservice = $orderservice;
        $this->wplogger = $wplogger;
        $this->checkoutservice = $checkoutservice;
        $this->paymentservice = $paymentservice;
        $this->authenticatinservice = $authenticatinservice;
        $this->paymentStateResponse = $paymentStateResponse;
        $this->wpresponse = $wpresponse;
        $this->multishippingHelper = $multishippingHelper;
        return parent::__construct($context);
    }
    /**
     * Execute
     *
     * @return string
     */
    public function execute()
    {

        $this->wplogger->info('worldpay returned cancel url');
        if (!$this->orderservice->getAuthorisedOrder()) {
             return $this->resultRedirectFactory->create()->setPath('checkout/cart', ['_current' => true]);
        }
        $order = $this->orderservice->getAuthorisedOrder();
        $params = $this->getRequest()->getParams();
        if (!$this->isValidRedirectOrderKey($order, $params)) {
            $this->wplogger->error('Worldpay redirect cancel: orderKey mismatch for session order.');
            return $this->resultRedirectFactory->create()->setPath('checkout/cart', ['_current' => true]);
        }
        $order->cancel();
        $magentoorder = $order->getOrder();
        $notice = $this->_getCancellationNoticeForOrder($magentoorder);
        $this->messageManager->addNotice($notice);
        if ($this->authenticatinservice->requestAuthenticated($params)) {
            if (isset($params['orderKey'])) {
                $this->_applyPaymentUpdate($this->wpresponse->createFromCancelledResponse($params), $order);
            }
        }
        $this->multishippingHelper->performMultishippingMessage($order, 'cancel');
        return $this->resultRedirectFactory->create()->setPath('checkout/cart', ['_current' => true]);
    }

    /**
     * Verify that the orderKey supplied on the redirect matches the Worldpay order id
     * stored against the order currently bound to the session, before allowing a cancel.
     * This prevents a cancel being driven purely by a stale/forged session binding.
     *
     * @param \Sapient\Worldpay\Model\Order $order
     * @param array $params
     * @return bool
     */
    private function isValidRedirectOrderKey($order, $params)
    {
        if (empty($params['orderKey'])) {
            return false;
        }
        try {
            $worldPayPayment = $order->getWorldPayPayment();
            $storedOrderCode = (string)$worldPayPayment->getWorldpayOrderId();
            if ($storedOrderCode === '') {
                return false;
            }
            $keyParts = explode('^', (string)$params['orderKey']);
            $candidateOrderCode = (string)end($keyParts);
            return hash_equals($storedOrderCode, $candidateOrderCode);
        } catch (\Exception $e) {
            $this->wplogger->error('Worldpay redirect cancel orderKey validation failed: ' . $e->getMessage());
            return false;
        }
    }
    /**
     * Get Cancellation NoticeFor Order
     *
     * @param array $order
     * @return string
     */
    private function _getCancellationNoticeForOrder($order)
    {

        $incrementId = $order->getIncrementId();
        $message = $incrementId === null
           ? __('Order Cancelled')
           : __('Order #'. $incrementId.' Cancelled');

        return $message;
    }
    /**
     * Apply Payment Update
     *
     * @param string $paymentState
     * @param array $order
     * @return string
     */
    private function _applyPaymentUpdate($paymentState, $order)
    {
        try {
            $this->_paymentUpdate = $this->paymentservice
                       ->createPaymentUpdateFromWorldPayResponse($paymentState);
            $this->_paymentUpdate->apply($order->getPayment(), $order);
        } catch (\Exception $e) {
            $this->wplogger->error($e->getMessage());
        }
    }
}
