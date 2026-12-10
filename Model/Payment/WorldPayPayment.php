<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Payment;

use Magento\Payment\Model\InfoInterface;

/**
 * Updating Risk gardian
 */
class WorldPayPayment
{

    /**
     * @var \Sapient\Worldpay\Model\WorldpaymentFactory
     */
    protected $worldpaypayment;

     /**
      * @var \Magento\Sales\Model\Order
      */
    protected $order;

    /**
     * @var \Sapient\Worldpay\Helper\Data
     */
    protected $worldpayHelper;

    /**
     * @var array
     */

    public $apmMethods = ['ACH_DIRECT_DEBIT-SSL','SEPA_DIRECT_DEBIT-SSL'];
    /**
     * Constructor
     *
     * @param \Sapient\Worldpay\Model\WorldpaymentFactory $worldpaypayment
     * @param \Magento\Sales\Model\Order $order
     * @param \Sapient\Worldpay\Helper\Data $worldpayHelper
     */
    public function __construct(
        \Sapient\Worldpay\Model\WorldpaymentFactory $worldpaypayment,
        \Magento\Sales\Model\Order $order,
        \Sapient\Worldpay\Helper\Data $worldpayHelper
    ) {
        $this->worldpaypayment = $worldpaypayment;
        $this->order = $order;
        $this->worldpayHelper = $worldpayHelper;
    }

    /**
     * Resolve the Magento order to work on
     *
     * Use the order passed by the caller. The injected $this->order is a shared instance that only held
     * the right order because Order\Service used to load every order into it; it is kept only as a
     * fallback for callers that don't pass an order yet.
     *
     * @param \Sapient\Worldpay\Model\Order|\Magento\Sales\Model\Order|null $order
     * @return \Magento\Sales\Model\Order
     */
    private function resolveOrder($order)
    {
        if ($order instanceof \Sapient\Worldpay\Model\Order) {
            return $order->getOrder();
        }
        if ($order instanceof \Magento\Sales\Model\Order) {
            return $order;
        }
        return $this->order;
    }

    /**
     * Updating Risk gardian
     *
     * @param \Sapient\Worldpay\Model\Payment\StateInterface $paymentState
     * @param \Sapient\Worldpay\Model\Order|\Magento\Sales\Model\Order|null $order Order being updated
     */
    public function updateWorldpayPayment(
        \Sapient\Worldpay\Model\Payment\StateInterface $paymentState,
        $order = null
    ) {
        $mageOrder = $this->resolveOrder($order);
        $isMultishipping = $this->worldpayHelper->isMultishippingOrder($mageOrder->getQuoteId());
        $wpp = $this->worldpaypayment->create();
        if ($isMultishipping) {
            $wpp = $wpp->loadByPaymentId($mageOrder->getIncrementId());
        } else {
            $wpp = $wpp->loadByWorldpayOrderId($paymentState->getOrderCode());
        }

        $tlid = $paymentState->getTlid();
        if (!empty($tlid)) {
            $wpp->setData('tlid', $tlid);
        }

        $wpp->setData('payment_status', $paymentState->getPaymentStatus());
        if (strpos($paymentState->getPaymentMethod(), "KLARNA") !== false) {
            $wpp->setData('payment_type', $paymentState->getPaymentMethod());
        }
        if (!empty($wpp->getData('payment_type')) && !empty($paymentState->getPaymentMethod())) {
            if (strtolower($wpp->getData('payment_type')) == "all" ||
                $wpp->getData('payment_type') == 'ONLINE') {
                if (!in_array(
                    strtoupper($paymentState->getPaymentMethod()),
                    $this->apmMethods
                )) {
                    $wpp->setData('payment_type', str_replace(
                        ["_CREDIT","_DEBIT","_ELECTRON"],
                        "",
                        $paymentState->getPaymentMethod()
                    ));
                } else {
                    $wpp->setData('payment_type', str_replace("_CREDIT", "", $paymentState->getPaymentMethod()));
                }
            }
        }
        $wpp->setData('merchant_id', $paymentState->getMerchantCode());
        $wpp->setData('card_number', $paymentState->getCardNumber());
        $wpp->setData('avs_result', $paymentState->getAvsResultCode());
        $wpp->setData('cvc_result', $paymentState->getCvcResultCode());
        $wpp->setData('risk_score', $paymentState->getRiskScore());
        $wpp->setData('risk_provider', $paymentState->getAdvancedRiskProvider());
        $wpp->setData('risk_provider_score', $paymentState->getAdvancedRiskProviderScore());
        $wpp->setData('risk_provider_id', $paymentState->getAdvancedRiskProviderId());
        $wpp->setData('risk_provider_threshold', $paymentState->getAdvancedRiskProviderThreshold());
        $wpp->setData('risk_provider_final', $paymentState->getAdvancedRiskProviderFinalScore());
        $wpp->setData('refusal_code', $paymentState->getPaymentRefusalCode());
        $wpp->setData('refusal_description', $paymentState->getPaymentRefusalDescription());
        $wpp->setData('aav_address_result_code', $paymentState->getAAVAddressResultCode());
        $wpp->setData('avv_postcode_result_code', $paymentState->getAAVPostcodeResultCode());
        $wpp->setData('aav_cardholder_name_result_code', $paymentState->getAAVCardholderNameResultCode());
        $wpp->setData('aav_telephone_result_code', $paymentState->getAAVTelephoneResultCode());
        $wpp->setData('aav_email_result_code', $paymentState->getAAVEmailResultCode());
        $wpp->setData('primerouting_networkused', $paymentState->getNetworkUsed());
        $wpp->setData('source_type', $paymentState->getSourceType());
        $wpp->setData('available_balance', $paymentState->getAvailableBalance());
        $wpp->setData('prepaid_card_type', $paymentState->getPrepaidCardType());
        $wpp->setData('reloadable', $paymentState->getReloadable());
        $wpp->setData('card_product_type', $paymentState->getCardProductType());
        $wpp->setData('affluence', $paymentState->getAffluence());
        $wpp->setData('account_range_id', $paymentState->getAccountRangeId());
        $wpp->setData('issuer_country', $paymentState->getIssuerCountry());
        $wpp->setData('virtual_account_number', $paymentState->getVirtualAccountNumber());
        $wpp->setData('fraudsight_message', $paymentState->getFraudsightMessage());
        $wpp->setData('fraudsight_score', $paymentState->getFraudsightScore());
        $wpp->setData('fraudsight_reasoncode', $paymentState->getFraudsightReasonCode());
        $wpp->save();
    }

    /**
     * Updating prime routing date
     *
     * @param InfoInterface $payment
     * @param \Sapient\Worldpay\Model\Payment\StateInterface $paymentState
     */
    public function updatePrimeroutingData(
        InfoInterface $payment,
        \Sapient\Worldpay\Model\Payment\StateInterface $paymentState
    ) {
        $wpp = $this->worldpaypayment->create();
        $wpp = $wpp->loadByWorldpayOrderId($paymentState->getOrderCode());
        $isPrimeRoutingRequest = $this->getPrimeRoutingEnabled($payment);
        $wpp->setData('is_primerouting_enabled', $isPrimeRoutingRequest);
        $wpp->save();
    }

    public function updateOrderOnDemandData(
        InfoInterface $payment,
        \Sapient\Worldpay\Model\Payment\StateInterface $paymentState
    ) {
        $wpp = $this->worldpaypayment->create();
        $wpp = $wpp->loadByWorldpayOrderId($paymentState->getOrderCode());
        $isOrderOnDemand = $this->getIsOrderOnDemand($payment);
        $wpp->setData('is_order_on_demand_enabled', $isOrderOnDemand);
        $wpp->save();
    }

    private function getPrimeRoutingEnabled(InfoInterface $paymentObject): bool
    {
        $paymentAdditionalInformation = $paymentObject->getAdditionalInformation();
        if (
            !empty($paymentAdditionalInformation)
            && array_key_exists('worldpay_primerouting_enabled', $paymentAdditionalInformation)
        ) {
            return $paymentAdditionalInformation['worldpay_primerouting_enabled'];
        }

        return false;
    }

    public function getIsOrderOnDemand(InfoInterface $paymentObject): bool
    {
        $paymentAdditionalInformation = $paymentObject->getAdditionalInformation();
        if (
            !empty($paymentAdditionalInformation)
            && array_key_exists('zero_auth_order', $paymentAdditionalInformation)
        ) {
            return $paymentAdditionalInformation['zero_auth_order'];
        }

        return false;
    }
}
