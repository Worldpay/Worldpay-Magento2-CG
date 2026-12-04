<?php
/**
 * Regression tests for input validation and ownership in skip-order updates.
 */
namespace Sapient\Worldpay\Test\Unit\Model;

use Magento\Customer\Model\Customer;
use Magento\Customer\Model\Session;
use PHPUnit\Framework\TestCase;
use Sapient\Worldpay\Model\SkipSubscriptionOrderRepository;

class SkipSubscriptionOrderRepositoryTest extends TestCase
{
    /**
     * @param int|null $customerId
     * @return SkipSubscriptionOrderRepository
     */
    private function buildSut($customerId)
    {
        $customer = $this->getMockBuilder(Customer::class)->disableOriginalConstructor()->getMock();
        $customer->method('getId')->willReturn($customerId);
        $customer->method('getName')->willReturn('Test');

        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()->getMock();
        $session->method('getCustomer')->willReturn($customer);

        $ref = new \ReflectionClass(SkipSubscriptionOrderRepository::class);
        $sut = $ref->newInstanceWithoutConstructor();
        $prop = $ref->getProperty('customerSession');
        $prop->setAccessible(true);
        $prop->setValue($sut, $session);
        return $sut;
    }

    /**
     * @return array
     */
    public function invalidParams()
    {
        return [
            'empty'              => [[]],
            'missing date'       => [['subscriptionId' => 1]],
            'missing id'         => [['nextOrder' => '2030-01-01']],
            'array date'         => [['subscriptionId' => 1, 'nextOrder' => ['x']]],
            'unparsable date'    => [['subscriptionId' => 1, 'nextOrder' => 'not a date']],
            'non numeric id'     => [['subscriptionId' => 'abc', 'nextOrder' => '2030-01-01']],
        ];
    }

    /**
     * @dataProvider invalidParams
     */
    public function testRejectsInvalidParams(array $params)
    {
        $this->assertFalse($this->buildSut(5)->updateSkipHistory($params));
    }

    public function testRejectsGuest()
    {
        $this->assertFalse(
            $this->buildSut(null)->updateSkipHistory(['subscriptionId' => 1, 'nextOrder' => '2030-01-01'])
        );
    }
}

