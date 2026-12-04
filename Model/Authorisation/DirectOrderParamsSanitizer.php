<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Model\Authorisation;

/**
 * Removes raw card data (PCI DSS 3.3) from direct order parameters before they are
 * persisted to the PHP session for the duration of a 3DS/3DS2 challenge.
 *
 * Card number, CVC and encrypted data are not needed to continue the 3DS flow: the
 * continuation requests only read orderCode, merchantCode, threeDSecureConfig,
 * tokenRequestConfig, paymentType, isMultishippingOrder and, from paymentDetails,
 * sessionId, dfReferenceId, brand and paymentType. All of those are preserved.
 */
class DirectOrderParamsSanitizer
{
    private const SENSITIVE_PAYMENT_KEYS = ['cardNumber', 'cvc', 'encryptedData'];

    /**
     * Strip PAN/CVC/encrypted data from the direct order params
     *
     * @param array $directOrderParams
     * @return array
     */
    public function sanitize($directOrderParams)
    {
        if (isset($directOrderParams['paymentDetails']) && is_array($directOrderParams['paymentDetails'])) {
            foreach (self::SENSITIVE_PAYMENT_KEYS as $key) {
                unset($directOrderParams['paymentDetails'][$key]);
            }
        }
        return $directOrderParams;
    }
}

