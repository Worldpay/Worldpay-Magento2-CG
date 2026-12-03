<?php
/**
 * Regression tests for token ownership in recurring token updates.
 */
namespace Sapient\Worldpay\Test\Unit\Model\Recurring\Order;

use Magento\Customer\Model\Customer;
use Magento\Customer\Model\Session;
use PHPUnit\Framework\TestCase;
use Sapient\Worldpay\Model\Recurring\Order\UpdateRecurringToken;
use Sapient\Worldpay\Model\SavedToken;

class UpdateRecurringTokenTest extends TestCase
{
    /**
     * @param int|null $sessionCustomerId
     * @param int|null $tokenId
     * @param int|null $tokenCustomerId
     * @return UpdateRecurringToken
     */
    private function buildSut($sessionCustomerId, $tokenId, $tokenCustomerId)
    {
        $customer = $this->getMockBuilder(Customer::class)->disableOriginalConstructor()->getMock();
        $customer->method('getId')->willReturn($sessionCustomerId);
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()->getMock();
        $session->method('getCustomer')->willReturn($customer);

        $token = $this->getMockBuilder(SavedToken::class)->disableOriginalConstructor()->getMock();
        $token->method('getId')->willReturn($tokenId);
        $token->method('getCustomerId')->willReturn($tokenCustomerId);
        $token->method('load')->willReturnSelf();

        $ref = new \ReflectionClass(UpdateRecurringToken::class);
        $sut = $ref->newInstanceWithoutConstructor();
        foreach (['customerSession' => $session, 'savedToken' => $token] as $name => $value) {
            $p = $ref->getProperty($name);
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
            'guest'               => [null, 3, 5, 'Log in required'],
            'token of another'    => [5, 3, 9, 'Invalid token'],
            'token not found'     => [5, null, 5, 'Invalid token'],
        ];
    }

    /**
     * @dataProvider rejectedCases
     */
    public function testRejectsUnownedToken($sessionId, $tokenId, $tokenCustomer, $expectedMsg)
    {
        $result = json_decode($this->buildSut($sessionId, $tokenId, $tokenCustomer)
            ->updateRecurringPaymentToken(3, 1), true);
        $this->assertFalse($result['success']);
        $this->assertSame($expectedMsg, $result['msg']);
    }
}

