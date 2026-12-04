<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Paypal;

use Magento\Sales\Api\OrderRepositoryInterface;
use Sapient\Worldpay\Api\PaypalInterface;
use Sapient\Worldpay\Model\PaymentMethods\PaymentOperations;

class Paypal implements PaypalInterface
{
    protected $orderRepository;
    protected $paymentOperations;
    protected $checkoutSession;
    protected $customerSession;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        PaymentOperations $paymentOperation,
        \Magento\Checkout\Model\Session $checkoutSession,
        \Magento\Customer\Model\Session $customerSession
    ) {
        $this->orderRepository = $orderRepository;
        $this->paymentOperations = $paymentOperation;
        $this->checkoutSession = $checkoutSession;
        $this->customerSession = $customerSession;
    }


    /**
     * Retrieves the PayPal Id for an order.
     *
     * @return string The PayPal order ID.
     */
    public function getPaypalOrderId(int $orderId): string
    {
        $order = $this->getOwnedOrder($orderId);
        $payment = $order->getPayment();
        $paypalOrderId = $payment->getAdditionalInformation('paypal_order_id');

        return $paypalOrderId;
    }

    /**
     * Cancel order by order ID.
     *
     * @return string
     */
    public function approveOrder(int $orderId)
    {
        try {
            $order = $this->getOwnedOrder($orderId);
            $this->paymentOperations->approveOrder($order);
            return json_encode([
                'success' => true,
                'message' => 'Payment approved successfully',
            ]);
        } catch (\Exception $exception) {
            return json_encode([
                'success' => false,
                'message' => 'Unable to approve payment',
            ]);
        }
    }

    /**
     * Load an order only if it belongs to the caller: the order placed through PayPal checkout
     * in this session (dedicated key written only at placement), or the customer's own order.
     *
     * @param int $orderId
     * @return \Magento\Sales\Api\Data\OrderInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function getOwnedOrder(int $orderId)
    {
        $order = $this->orderRepository->get($orderId);
        $placedIncrementId = (string)$this->checkoutSession->getWorldpayPaypalIncrementId();
        $isSessionOrder = $placedIncrementId !== '' && $placedIncrementId === (string)$order->getIncrementId();
        $customerId = (int)$this->customerSession->getCustomerId();
        $isOwnOrder = $customerId && (int)$order->getCustomerId() === $customerId;
        if (!$isSessionOrder && !$isOwnOrder) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Invalid order'));
        }
        return $order;
    }
}
