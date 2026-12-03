<?php
namespace Sapient\Worldpay\Controller\Redirectresult;

use Exception;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Sapient\Worldpay\Helper\Multishipping;
use Sapient\Worldpay\Logger\WorldpayLogger;
use Sapient\Worldpay\Model\Order\Service as OrderService;

/**
 * Cancels the order bound to the shopper's own checkout session when a store-originated
 * caller (e.g. PayPal onCancel) abandons payment. Requires a POST with a valid form key;
 * authorisation is the session binding, not a gateway order key.
 */
class StoreCancel extends Action implements HttpPostActionInterface
{
    /**
     * @var OrderService
     */
    private $orderservice;

    /**
     * @var WorldpayLogger
     */
    private $wplogger;

    /**
     * @var Multishipping
     */
    private $multishippingHelper;

    /**
     * @var FormKeyValidator
     */
    private $formKeyValidator;

    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @param Context $context
     * @param OrderService $orderservice
     * @param WorldpayLogger $wplogger
     * @param Multishipping $multishippingHelper
     * @param FormKeyValidator $formKeyValidator
     * @param JsonFactory $resultJsonFactory
     */
    public function __construct(
        Context $context,
        OrderService $orderservice,
        WorldpayLogger $wplogger,
        Multishipping $multishippingHelper,
        FormKeyValidator $formKeyValidator,
        JsonFactory $resultJsonFactory
    ) {
        $this->orderservice = $orderservice;
        $this->wplogger = $wplogger;
        $this->multishippingHelper = $multishippingHelper;
        $this->formKeyValidator = $formKeyValidator;
        $this->resultJsonFactory = $resultJsonFactory;
        parent::__construct($context);
    }

    /**
     * Execute
     *
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        if (!$this->formKeyValidator->validate($this->getRequest())) {
            $this->wplogger->error('Worldpay store cancel: invalid form key.');
            return $result->setHttpResponseCode(403)->setData(['success' => false]);
        }
        try {
            $order = $this->orderservice->getAuthorisedOrder();
            if (!$order) {
                return $result->setData(['success' => false]);
            }
            $order->cancel();
            $notice = $order->getOrder()->getIncrementId() === null
                ? __('Order Cancelled')
                : __('Order #%1 Cancelled', $order->getOrder()->getIncrementId());
            $this->messageManager->addNotice($notice);
            $this->multishippingHelper->performMultishippingMessage($order, 'cancel');
            return $result->setData(['success' => true]);
        } catch (Exception $e) {
            $this->wplogger->error('Worldpay store cancel failed: ' . $e->getMessage());
            return $result->setData(['success' => false]);
        }
    }
}

