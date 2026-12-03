<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Controller;

use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;

/**
 * Trait to be used by controllers that are genuine external callbacks
 * (Worldpay/3DS ACS/PayPal/wallet provider server-to-server or browser
 * redirect POSTs) where a Magento form_key cannot be supplied by the caller.
 *
 * Use this ONLY on actions invoked by an external party redirecting /
 * POSTing back to the store (e.g. 3DS challenge responses, payment
 * notifications, wallet callbacks). Do NOT use this on actions triggered
 * by the shopper's own browser via a store-rendered form/link (e.g. delete
 * saved card, cancel subscription) - those must keep standard CSRF
 * validation (HttpPostActionInterface + form_key).
 */
trait WorldpayCsrfExemptTrait
{
    /**
     * Explicitly skip CSRF validation for this action, since the request
     * originates from an external party that cannot supply a form_key.
     *
     * @param RequestInterface $request
     * @return InvalidRequestException|null
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @param RequestInterface $request
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}

