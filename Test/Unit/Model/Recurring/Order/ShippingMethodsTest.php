<?php
/**
 * Regression tests for ownership checks in recurring shipping method estimation.
 */
namespace Sapient\Worldpay\Test\Unit\Model\Recurring\Order;

use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Sapient\Worldpay\Model\Recurring\Order\ShippingMethods;

class ShippingMethodsTest extends TestCase
{
    /**
     * Build the SUT without its constructor and inject only what the guard needs.
     *
     * @param int|null $sessionCustomerId
     * @param int|null $orderId
     * @param int $orderCustomerId
     * @param int|null $addressCustomerId null means the address cannot be loaded
     * @return ShippingMethods
     */
    private function buildSut($sessionCustomerId, $orderId, $orderCustomerId, $addressCustomerId)
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->addMethods(['getCustomerId'])
            ->getMock();
        $session->method('getCustomerId')->willReturn($sessionCustomerId);

        $order = $this->getMockBuilder(Order::class)->disableOriginalConstructor()->getMock();
        $order->method('getId')->willReturn($orderId);
        $order->method('getCustomerId')->willReturn($orderCustomerId);

        $orderFactory = $this->getMockBuilder('Magento\Sales\Model\OrderFactory')
            ->disableOriginalConstructor()
            ->addMethods(['create'])
            ->getMock();
        $orderWithLoader = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->getMock();
        $orderWithLoader->method('loadByIncrementId')->willReturn($order);
        $orderFactory->method('create')->willReturn($orderWithLoader);

        $repo = $this->getMockBuilder(\Magento\Customer\Api\AddressRepositoryInterface::class)
            ->getMockForAbstractClass();
        if ($addressCustomerId === null) {
            $repo->method('getById')->willThrowException(new \Exception('missing'));
        } else {
            $address = $this->getMockBuilder(AddressInterface::class)->getMockForAbstractClass();
            $address->method('getCustomerId')->willReturn($addressCustomerId);
            $repo->method('getById')->willReturn($address);
        }

        $logger = $this->getMockBuilder(\Sapient\Worldpay\Logger\WorldpayLogger::class)
            ->disableOriginalConstructor()
            ->getMock();

        $ref = new \ReflectionClass(ShippingMethods::class);
        $sut = $ref->newInstanceWithoutConstructor();
        foreach (['customerSession' => $session, 'orderFactory' => $orderFactory,
                  'addressRepository' => $repo, 'wplogger' => $logger] as $prop => $value) {
            $p = $ref->getProperty($prop);
            $p->setAccessible(true);
            $p->setValue($sut, $value);
        }
        return $sut;
    }

    /**
     * @return array
     */
    public function rejectedCases()
    {
        return [
            'guest caller'          => [null, 10, 5, 5],
            'order of another user' => [5, 10, 7, 5],
            'order not found'       => [5, null, 5, 5],
            'address of another'    => [5, 10, 5, 9],
            'address not found'     => [5, 10, 5, null],
        ];
    }

    /**
     * @dataProvider rejectedCases
     */
    public function testRejectsUnownedOrMissingResources($sessionId, $orderId, $orderCustomer, $addressCustomer)
    {
        $sut = $this->buildSut($sessionId, $orderId, $orderCustomer, $addressCustomer);
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Invalid request');
        $sut->getShippingMethod('000000001', 1);
    }
}

