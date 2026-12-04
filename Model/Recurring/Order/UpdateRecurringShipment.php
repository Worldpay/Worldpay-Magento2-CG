<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Recurring\Order;

use Sapient\Worldpay\Api\UpdateRecurringShipmentInterface;

use Magento\Quote\Model\Quote\Address\RateRequestFactory;
use Magento\Quote\Model\Quote\Address\RateCollectorInterfaceFactory;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Sapient\Worldpay\Model\Recurring\SubscriptionFactory;

class UpdateRecurringShipment implements UpdateRecurringShipmentInterface
{
    /**
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @var \Magento\Sales\Model\OrderFactory $orderFactory
     */
    protected $orderFactory;

    /**
     * @var RateRequestFactory $rateRequestFactory
     */
    protected $rateRequestFactory;

    /**
     * @var RateCollectorInterfaceFactory $rateCollector
     */
    protected $rateCollector;

    /**
     * @var StoreManagerInterface $storeManager
     */
    protected $storeManager;

    /**
     * @var AddressRepositoryInterface $addressRepository
     */
    protected $addressRepository;

    /**
     * @var CartRepositoryInterface $cartRepository
     */
    protected $cartRepository;

    /**
     * @var SubscriptionFactory $subscriptionFactory
     */
    protected $subscriptionFactory;

    /**
     * @var RegionCollectionFactory $regionCollectionFactory
     */
    protected $regionCollectionFactory;

    /**
     * @var EditSubscriptionHistoryRepository $editSubscriptionRepository
     */
    protected $editSubscriptionRepository;

    /**
     * @var \Sapient\Worldpay\Model\Recurring\Subscription\Transactions
     */
    protected $transactionCollectionFactory;

    /**
     * @var UserContextInterface
     */
    protected $userContext;

    /**
     * Recurring UpdateRecurringShipment constructor
     *
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Sales\Model\OrderFactory $orderFactory
     * @param RateRequestFactory $rateRequestFactory
     * @param RateCollectorInterfaceFactory $rateCollector
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param AddressRepositoryInterface $addressRepository
     * @param \Magento\Quote\Api\CartRepositoryInterface $cartRepository
     * @param RegionCollectionFactory $regionCollectionFactory
     * @param SubscriptionFactory $subscriptionFactory
     * @param EditSubscriptionHistoryRepository $editSubscriptionRepository
     */

    public function __construct(
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \Magento\Sales\Model\OrderFactory $orderFactory,
        RateRequestFactory $rateRequestFactory,
        RateCollectorInterfaceFactory $rateCollector,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        AddressRepositoryInterface $addressRepository,
        \Magento\Quote\Api\CartRepositoryInterface $cartRepository,
        RegionCollectionFactory $regionCollectionFactory,
        SubscriptionFactory $subscriptionFactory,
        \Sapient\Worldpay\Model\EditSubscriptionHistoryRepository $editSubscriptionRepository,
        UserContextInterface $userContext,
        \Sapient\Worldpay\Model\Recurring\Subscription\Transactions $recurringTransactions
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->orderFactory = $orderFactory;
        $this->rateRequestFactory = $rateRequestFactory;
        $this->rateCollector = $rateCollector;
        $this->storeManager = $storeManager;
        $this->addressRepository = $addressRepository;
        $this->cartRepository = $cartRepository;
        $this->regionCollectionFactory = $regionCollectionFactory;
        $this->subscriptionFactory = $subscriptionFactory;
        $this->editSubscriptionRepository = $editSubscriptionRepository;
        $this->userContext = $userContext;
        $this->transactionCollectionFactory = $recurringTransactions;
    }

    /**
     * Retrieve Original Order data
     *
     * @param int $orderIncrementId
     * @return mixed
     */
    public function getOriginalOrder($orderIncrementId)
    {
        $order = $this->orderFactory->create()->loadByIncrementId($orderIncrementId);
        return $order;
    }

    /**
     * Retrieve Address data
     *
     * @param int $addressId
     *
     * @return \Magento\Customer\Api\Data\AddressInterface
     */
    public function getAddressData($addressId)
    {
        try {
            $addressData = $this->addressRepository->getById($addressId);
        } catch (\Exception $e) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Address not found'));
        }
        return $addressData;
    }

    /**
     * Retrieve text of street lines, concatenated using LF symbol
     *
     * @param string $streetData
     * @return string
     */
    public function getStreetFull($streetData)
    {
        $street = $streetData;
        return is_array($street) ? implode("\n", $street) : ($street ?? '');
    }

    /**
     * Update Shipment Data
     *
     * @param int $subscriptionId
     * @return mixed
     */
    public function getSubscription($subscriptionId)
    {
        return $this->subscriptionFactory
            ->create()
            ->load($subscriptionId);
    }

    /**
     * Update Shipment Data
     *
     * @param mixed $shipmentData
     * @return string
     */

    public function updateRecurringShipment($shipmentData) : string
    {
        $shipmentUpdateMsg = [
            'success'=> false,
            'msg'=> ''
        ];
        try {
            if (!empty($shipmentData)) {
                $customerId = $this->userContext->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
                    ? (int)$this->userContext->getUserId()
                    : 0;
                $orderIncrementId = $shipmentData['orderIncrementId'];
                $addressId = $shipmentData['addressId'];
                $shipmentMethodData = $shipmentData['shipping_method'];
                $subscriptionId = $shipmentData['subscription_id'];
                $ownedSubscriptions = $customerId ? $this->transactionCollectionFactory->getCollection()
                    ->addFieldToFilter('customer_id', ['eq' => $customerId])
                    ->addFieldToFilter('subscription_id', ['eq' => $subscriptionId])
                    ->getSize() : 0;
                if (!$ownedSubscriptions) {
                    return json_encode(['success' => false, 'msg' => 'Invalid request']);
                }
                $currentSubscription = $this->getSubscription($subscriptionId);

                $addressData = $this->getAddressData($addressId);
                if ((int)$addressData->getCustomerId() !== $customerId) {
                    return json_encode(['success' => false, 'msg' => 'Invalid request']);
                }

                $order = $this->getOriginalOrder($orderIncrementId);
                if (!$order->getId()
                    || (int)$order->getCustomerId() !== $customerId
                    || (string)$order->getIncrementId() !== (string)$currentSubscription->getOriginalOrderIncrementId()
                ) {
                    return json_encode(['success' => false, 'msg' => 'Invalid request']);
                }

                // Never trust the client-supplied shipping price. Recompute the rate
                // server-side for the destination address and only accept the method
                // if it is actually returned (with its own price) by the rate collector.
                $verifiedShipmentMethodData = $this->getVerifiedShippingRate(
                    $order,
                    $addressData,
                    $shipmentMethodData
                );
                if ($verifiedShipmentMethodData === null) {
                    return json_encode(['success' => false, 'msg' => 'Invalid shipping method']);
                }

                $subscriptionOldInfo = $this->editSubscriptionRepository->getSubscriptionData($subscriptionId);
                $shippingOldAddress = $subscriptionOldInfo->getShippingAddress();
                $transactionData = $this->getTransactionData($currentSubscription);
                $paymentMethod = $transactionData->getMethod();

                $this->updateAddress($currentSubscription, $addressData);
                $this->updateShipmentAmount($currentSubscription, $verifiedShipmentMethodData);
                $this->editSubscriptionRepository
                    ->updateEditHistory(
                        $subscriptionOldInfo,
                        $shippingOldAddress,
                        $paymentMethod
                    );
                $shipmentUpdateMsg = [
                    'success'=> true,
                    'msg'=> 'Shipping data updated'
                ];
            }
        } catch (\Exception $e) {
            $shipmentUpdateMsg = [
                'success'=> false,
                'msg'=> 'Unable to update shipping data'
            ];
        }
        return json_encode($shipmentUpdateMsg);
    }

    /**
     * Recompute the shipping rate server-side for the given order/destination address,
     * and verify that the client-supplied carrier/method actually exists in the
     * authoritative rate collector result. The returned price/title data always comes
     * from the server-side rate result, never from the client request, preventing an
     * attacker from supplying an arbitrary (e.g. zero) shipping price.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Magento\Customer\Api\Data\AddressInterface $addressData
     * @param array $shipmentMethodData
     * @return array|null
     */
    private function getVerifiedShippingRate($order, $addressData, $shipmentMethodData)
    {
        if (empty($shipmentMethodData['carrier']) || empty($shipmentMethodData['method'])) {
            return null;
        }

        $storeId = $order->getStoreId();
        $quote = $this->cartRepository->get($order->getQuoteId());

        /** @var \Magento\Quote\Model\Quote\Address\RateRequest $request */
        $request = $this->rateRequestFactory->create();
        $request->setAllItems($quote->getAllItems());
        $request->setDestCountryId($addressData->getCountryId());
        $request->setDestRegionId($addressData->getRegionId());
        if ($addressData->getRegionId()) {
            $request->setDestRegionCode($addressData->getRegionId());
        }
        $request->setDestStreet($this->getStreetFull($addressData->getStreet()));
        $request->setDestCity($addressData->getCity());
        $request->setDestPostcode($addressData->getPostcode());
        $baseSubtotal = $order->getBaseSubtotal();
        $request->setPackageValue($baseSubtotal);
        $baseSubtotalWithDiscount = $baseSubtotal + $order->getBaseDiscountAmount();
        $request->setPackageValueWithDiscount($baseSubtotalWithDiscount);
        $request->setPackageWeight($order->getWeight());
        $request->setPackageQty($order->getTotalQtyOrdered());
        $request->setPackagePhysicalValue($baseSubtotal);
        $request->setStoreId($storeId);
        $request->setWebsiteId($this->storeManager->getWebsite()->getId());
        $request->setBaseCurrency($order->getBaseCurrencyCode());
        $request->setPackageCurrency($order->getBaseCurrencyCode());
        $request->setBaseSubtotalInclTax($order->getBaseSubtotalInclTax());
        $request->setBaseSubtotalWithDiscountInclTax(
            $order->getBaseSubtotalWithDiscount() + $order->getBaseTaxAmount()
        );

        $result = $this->rateCollector->create()->collectRates($request)->getResult();
        if (!$result) {
            return null;
        }

        foreach ($result->getAllRates() as $shippingRate) {
            if ((string)$shippingRate->getData('carrier') === (string)$shipmentMethodData['carrier']
                && (string)$shippingRate->getData('method') === (string)$shipmentMethodData['method']
            ) {
                return [
                    'carrier' => $shippingRate->getData('carrier'),
                    'carrier_title' => $shippingRate->getData('carrier_title'),
                    'method' => $shippingRate->getData('method'),
                    'method_title' => $shippingRate->getData('method_title'),
                    'price' => $shippingRate->getData('price'),
                    'cost' => $shippingRate->getData('cost'),
                ];
            }
        }

        return null;
    }

    /**
     * Update Address
     *
     * @param object $subscriptionObj
     * @param mixed $addressData
     *
     * @return mixed
     */
    public function updateAddress($subscriptionObj, $addressData)
    {
        $subscription = $subscriptionObj->getShippingAddress();
        try {

            if ($addressData->getFirstname() != $subscription->getFirstname() ||
                $addressData->getLastname() != $subscription->getLastname()
            ) {
                $subscription->setFirstname($addressData->getFirstname());
                $subscription->setLastname($addressData->getLastname());
                $subscriptionObj->setBillingName($addressData->getFirstname() . ' ' . $addressData->getLastname());
            }

            if ($addressData->getStreet() != $subscription->getStreet()) {
                $subscription->setStreet($addressData->getStreet());
            }

            if ($addressData->getCity() != $subscription->getCity()) {
                $subscription->setCity($addressData->getCity());
            }

            /* 'region_id' may not be set for some countries */
            $regionId = $addressData->getRegionId();
            if (!empty($regionId) && $regionId != $subscription->getRegionId()) {
                $region = $this->regionCollectionFactory
                    ->create()
                    ->getItemById((int) $regionId);

                $subscription->setRegionId($region->getRegionId());
                $subscription->setRegion($region->getName());
            } else {
                $subscription->setRegionId($regionId);
                $subscription->setRegion('');
            }

            if ($addressData->getPostcode() != $subscription->getPostcode()) {
                $subscription->setPostcode($addressData->getPostcode());
            }

            if ($addressData->getCountryId() != $subscription->getCountryId()) {
                $subscription->setCountryId($addressData->getCountryId());
            }

            if ($subscriptionObj->getShippingAddress()->hasDataChanges()) {
                $subscriptionObj->setHasDataChanges(true);
            }
            if ($subscriptionObj->hasDataChanges()) {
                $subscriptionObj->save();
            }
        } catch (\Exception $e) {
            throw new \Magento\Framework\Exception\LocalizedException(__('Unable to update address'));
        }
    }

    /**
     * Transaction Data
     *
     * @param Subscription $subscriptionOrder
     *
     * @return mixed
     */
    public function getTransactionData(\Sapient\Worldpay\Model\Recurring\Subscription $subscriptionOrder)
    {
        return $subscriptionOrder->getTransactionData();
    }
    /**
     * Update Shipping amount
     *
     * @param object $subscriptionObj
     * @param object $shipmentMethodData
     */
    public function updateShipmentAmount($subscriptionObj, $shipmentMethodData)
    {
        $shipmentPrice = $shipmentMethodData['price'];
        $shippingMethod = $shipmentMethodData['carrier'].'_'.$shipmentMethodData['method'];
        $shippingMethodTitle = $shipmentMethodData['carrier_title'].'-'.$shipmentMethodData['method_title'];
        $subscriptionObj->setData('shipping_method', $shippingMethod);
        $subscriptionObj->setData('shipping_description', $shippingMethodTitle);
        $subscriptionObj->setData('shipping_amount', $shipmentPrice);
        $subscriptionObj->save();
    }
}
