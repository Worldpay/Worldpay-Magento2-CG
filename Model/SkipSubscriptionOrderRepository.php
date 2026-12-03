<?php
/**
 * @copyright 2023 Sapient
 */
namespace Sapient\Worldpay\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Sapient\Worldpay\Api\Data\SkipSubscriptionOrderInterface;
use Sapient\Worldpay\Api\SkipSubscriptionOrderRepositoryInterface;
use Sapient\Worldpay\Model\ResourceModel\SkipSubscriptionOrder;
use Sapient\Worldpay\Model\ResourceModel\SkipSubscriptionOrder\CollectionFactory;
use Sapient\Worldpay\Model\Recurring\SubscriptionFactory;

/**
 * Class EditSubscriptionHistoryRepository
 *
 */
class SkipSubscriptionOrderRepository implements SkipSubscriptionOrderRepositoryInterface
{
    /**
     * @var  SkipSubscriptionOrderFactory
     */
    private $skipOrderFactory;

    /**
     * @var SkipSubscriptionOrder
     */
    private $skipSubscriptionOrder;

    /**
     * @var SkipSubscriptionOrderResource
     */
    private $skipOrderResource;

    /**
     * @var \Sapient\Worldpay\Model\ResourceModel\SkipSubscriptionOrder\CollectionFactory
     */
    private $skipOrderCollectionFactory;

    /**
     * @var \Magento\Customer\Model\Session
     */
    protected $customerSession;

    /**
     * @var \Sapient\Worldpay\Model\ResourceModel\SubscriptionOrder\CollectionFactory
     */
    protected $subscriptionCollectionFactory;

    /**
     * @var \Sapient\Worldpay\Model\ResourceModel\SubscriptionOrder
     */
    private $subscriptionOrderCollection;

    /**
     * @var \Sapient\Worldpay\Model\Recurring\Subscription\TransactionsFactory
     */
    protected $transactionFactory;

    /**
     * @var \Sapient\Worldpay\Model\Recurring\PlanFactory
     */
    protected $planFactory;

    /**
     * @var \Sapient\Worldpay\Helper\SkipOrderEmail
     */
    protected $skipOrderEmail;

    /**
     * @var \Sapient\Worldpay\Logger\WorldpayLogger
     */
    protected $wplogger;

    /**
     * @var \Sapient\Worldpay\Helper\Recurring
     */
    protected $recurringhelper;

    /**
     * Constructor
     *
     * @param SkipSubscriptionOrderFactory $skipOrderFactory
     * @param SkipSubscriptionOrder $skipOrderResource
     * @param CollectionFactory $skipOrderCollectionFactory
     * @param \Sapient\Worldpay\Model\ResourceModel\SubscriptionOrder\CollectionFactory $subscriptionCollectionFactory
     * @param \Magento\Customer\Model\Address\Config $addressConfig
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Sapient\Worldpay\Model\Recurring\Subscription\TransactionsFactory $transactionsFactory
     * @param \Sapient\Worldpay\Model\Recurring\PlanFactory $planFactory
     * @param \Sapient\Worldpay\Helper\SkipOrderEmail $skipOrderEmail
     * @param \Sapient\Worldpay\Logger\WorldpayLogger $wplogger
     * @param \Sapient\Worldpay\Helper\Recurring $recurringhelper
     */
    public function __construct(
        SkipSubscriptionOrderFactory $skipOrderFactory,
        SkipSubscriptionOrder $skipOrderResource,
        CollectionFactory $skipOrderCollectionFactory,
        \Sapient\Worldpay\Model\ResourceModel\SubscriptionOrder\CollectionFactory $subscriptionCollectionFactory,
        \Magento\Customer\Model\Address\Config $addressConfig,
        \Magento\Customer\Model\Session $customerSession,
        \Sapient\Worldpay\Model\Recurring\Subscription\TransactionsFactory $transactionsFactory,
        \Sapient\Worldpay\Model\Recurring\PlanFactory $planFactory,
        \Sapient\Worldpay\Helper\SkipOrderEmail $skipOrderEmail,
        \Sapient\Worldpay\Logger\WorldpayLogger $wplogger,
        \Sapient\Worldpay\Helper\Recurring $recurringhelper
    ) {
        $this->skipOrderFactory = $skipOrderFactory;
        $this->skipOrderResource = $skipOrderResource;
        $this->skipOrderCollectionFactory = $skipOrderCollectionFactory;
        $this->subscriptionCollectionFactory = $subscriptionCollectionFactory;
        $this->customerSession = $customerSession;
        $this->transactionFactory = $transactionsFactory;
        $this->planFactory = $planFactory;
        $this->skipOrderEmail = $skipOrderEmail;
        $this->wplogger = $wplogger;
        $this->recurringhelper = $recurringhelper;
    }

    /**
     * Get Skipked subscription Order By Id
     *
     * @param int $id
     * @return \Sapient\Worldpay\Api\Data\StudentInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function getById($id)
    {
        $skipOrderHistory = $this->skipOrderFactory->create();
        $this->skipOrderResource->load($skipOrderHistory, $id);
        if (!$skipOrderHistory->getId()) {
            throw new NoSuchEntityException(__('Unable to find History with ID "%1"', $id));
        }
        return $skipOrderHistory;
    }

    /**
     * Save Skipked subscription Order
     *
     * @param SkipSubscriptionOrderInterface $skipSubscriptionOrder
     * @return mixed
     */
    public function save(SkipSubscriptionOrderInterface $skipSubscriptionOrder): mixed
    {
        $this->skipOrderResource->save($skipSubscriptionOrder);
        return $skipSubscriptionOrder;
    }

    /**
     * Update Skipked subscription Order
     *
     * @param mixed $params
     * @return mixed
     */
    public function updateSkipHistory($params)
    {
        $subscriptionId = isset($params['subscriptionId']) ? (int)$params['subscriptionId'] : 0;
        $nextOrderTimestamp = isset($params['nextOrder']) && is_string($params['nextOrder'])
            ? strtotime($params['nextOrder']) : false;
        if (!$subscriptionId || !$nextOrderTimestamp) {
            return false;
        }
        $recurringDate  = date('Y-m-d', $nextOrderTimestamp);
        $customer = $this->customerSession->getCustomer();
        $customerId = $customer->getId();
        $customerName = $customer->getName();
        if (!$customerId) {
            return false;
        }
        $subscriptionOrderData = $this->getsubscriptionOrderCollection(
            $subscriptionId,
            $customerId,
            $recurringDate
        );
        $recurringId = $subscriptionOrderData->getId();
        if (!$recurringId) {
            return false;
        }
        $connection = $this->transactionFactory->create()->getResource()->getConnection();
        $connection->beginTransaction();
        try {
            $newrecucceringDate = $this->updateSkipOrderDate($recurringId, $recurringDate);
            if (empty($newrecucceringDate)) {
                $connection->rollBack();
                $this->wplogger->error('Skip order failed: recurring date was not updated.');
                return false;
            }
            $skipOrderHistory = $this->skipOrderFactory->create();
            $skipOrderHistory->setSubscriptionId($subscriptionId);
            $skipOrderHistory->setCustomerId($customerId);
            $skipOrderHistory->setNewRecurringDate($newrecucceringDate);
            $skipOrderHistory->setOldRecurringDate($recurringDate);
            $skipOrderHistory->save();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->wplogger->error('Skip order failed: ' . $e->getMessage());
            return false;
        }

        // Schedule and history are committed; an email failure must not report the skip as failed.
        try {
            $orderId = $subscriptionOrderData->getOriginalOrderId();
            $skipOrderParams['orderId'] = $subscriptionOrderData->getOriginalOrderIncrementId();
            $skipOrderParams['customerName'] = $customerName;
            $skipOrderParams['recurring_date'] = $recurringDate;
            $skipOrderParams['order_data']   = $this->recurringhelper->getOrderDetails($orderId);
            $this->skipOrderEmail->sendSkipOrderEmail($skipOrderParams);
        } catch (\Exception $e) {
            $this->wplogger->error('Skip order confirmation email failed: ' . $e->getMessage());
        }
        $this->wplogger->info(__('Skipped and next order date is: '). $newrecucceringDate);
        return true;
    }

    /**
     * Load Subscription order collection
     *
     * @param string $subscriptionId
     * @param string $customerId
     * @param string $recurringDate
     *
     * @return \Sapient\Worldpay\Model\subscriptionOrde
     */
    public function getsubscriptionOrderCollection($subscriptionId, $customerId, $recurringDate)
    {
        $collection = $this->subscriptionCollectionFactory->create();
        $collection
            ->addFieldToFilter("subscription_id", ['eq' => $subscriptionId])
            ->addFieldToFilter("customer_id", ['eq' => $customerId])
            ->addFieldToFilter('status', ['eq' => 'active'])
            ->addFieldToFilter('recurring_date', ['eq' => $recurringDate]);
        return $collection->getFirstItem();
    }

    /**
     * Update Subscription order date in database
     *
     * @param int $id
     * @param string $oldRecurringDate
     * @return string
     */
    public function updateSkipOrderDate($id, $oldRecurringDate)
    {
        $transactionDetails = $this->transactionFactory->create()->loadById($id);

        if ($transactionDetails) {
            $date = $transactionDetails->getRecurringDate();
            $recurringEndDate = $transactionDetails->getRecurringEndDate();
            $week = strtotime(date("Y-m-d", strtotime($date)) . " +1 week");
            $monthdate = strtotime(date("Y-m-d", strtotime($date)) . " +1 month");
            $tmonthsdate = strtotime(date("Y-m-d", strtotime($date)) . " +3 month");
            $sixmonthsdate = strtotime(date("Y-m-d", strtotime($date)) . " +6 month");
            $yeardate = strtotime(date("Y-m-d", strtotime($date)) . " +12 month");

            $plan = $this->planFactory->create()->loadById($transactionDetails->getPlanId());
            $planInterval = $plan->getInterval();

            if ($planInterval == 'WEEKLY') {
                $recurringDate = date('Y-m-d', $week);
            } elseif ($planInterval == 'MONTHLY') {
                $recurringDate = date('Y-m-d', $monthdate);
            } elseif ($planInterval == 'QUARTERLY') {
                $recurringDate = date('Y-m-d', $tmonthsdate);
            } elseif ($planInterval == 'SEMIANNUAL') {
                $recurringDate = date('Y-m-d', $sixmonthsdate);
            } elseif ($planInterval == 'ANNUAL') {
                $recurringDate = date('Y-m-d', $yeardate);
            } else {
                $this->wplogger->error('Skip order failed: unknown plan interval: ' . (string)$planInterval);
                return null;
            }
            try {
                $resource = $transactionDetails->getResource();
                $connection = $resource->getConnection();
                $where = [
                    'entity_id = ?' => $id,
                    'status = ?' => 'active',
                    'recurring_date = ?' => $oldRecurringDate
                ];
                if (strtotime($recurringDate) > strtotime($recurringEndDate)) {
                    $this->wplogger->info(__('Next order date is greater then End date: '). $recurringDate);
                    $updated = $connection->update(
                        $resource->getMainTable(),
                        ['recurring_date' => $recurringEndDate, 'status' => 'completed'],
                        $where
                    );
                    return $updated ? $oldRecurringDate : null;
                }
                $updated = $connection->update(
                    $resource->getMainTable(),
                    ['recurring_date' => $recurringDate],
                    $where
                );
                if (!$updated) {
                    $this->wplogger->info('Skip order rejected: occurrence already changed.');
                    return null;
                }
                return $recurringDate;

            } catch (\Throwable $e) {
                $this->wplogger
                    ->info(__('Skipped order date not updated: '). $e->getMessage());
                throw $e;
            }
        }
    }
}
