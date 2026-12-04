<?php
/**
 * @copyright 2017 Sapient
 */
namespace Sapient\Worldpay\Controller\Notification;

use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Exception;
use Sapient\Worldpay\Logger\WorldpayLogger;
use Sapient\Worldpay\Model\HistoryNotificationFactory;
use Sapient\Worldpay\Model\Order\Service as OrderService;
use Sapient\Worldpay\Model\Payment\Service as PaymentService;
use Sapient\Worldpay\Model\PaymentMethods\PaymentOperations;
use Sapient\Worldpay\Model\Token\StateXml;
use Sapient\Worldpay\Model\Token\WorldpayToken;

class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public const RESPONSE_OK = '[OK]';
    public const RESPONSE_FAILED = '[FAILED]';

    /**
     * Default Worldpay notification source IPs / CIDR ranges. Merged with the
     * additional IPs configured in the admin. Verify against Worldpay's current list.
     */
    private const DEFAULT_ALLOWED_IPS = [
        '195.35.90.0/24',
        '195.35.91.0/24',
    ];

    private const XML_PATH_IP_CHECK = 'worldpay/general_config/enable_notification_ip_check';
    private const XML_PATH_ALLOWED_IPS = 'worldpay/general_config/notification_allowed_ips';

    protected PageFactory $pageFactory;
    protected string|bool|null $_rawBody = null;
    protected HistoryNotificationFactory $historyNotification;
    protected PaymentOperations $abstractMethod;
    protected File $fileDriver;
    protected WorldpayLogger $wplogger;
    protected PaymentService $paymentservice;
    protected OrderService $orderservice;
    protected JsonFactory $resultJsonFactory;
    protected WorldpayToken $worldpaytoken;
    protected mixed $_paymentUpdate;
    protected mixed $_order;
    protected Context $context;
    protected RequestInterface $request;
    protected ScopeConfigInterface $scopeConfig;

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        WorldpayLogger $wplogger,
        PaymentService $paymentservice,
        WorldpayToken $worldpaytoken,
        OrderService $orderservice,
        PaymentOperations $abstractMethod,
        HistoryNotificationFactory $historyNotification,
        File $fileDriver,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->context = $context;
        $this->request = $context->getRequest();
        $this->wplogger = $wplogger;
        $this->paymentservice = $paymentservice;
        $this->orderservice = $orderservice;
        $this->resultJsonFactory = $resultJsonFactory;
        $this->historyNotification = $historyNotification;
        $this->worldpaytoken = $worldpaytoken;
        $this->abstractMethod = $abstractMethod;
        $this->fileDriver = $fileDriver;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * This endpoint is called server-to-server by Worldpay's payment notification
     * service, which cannot supply a Magento form_key. CSRF validation is explicitly
     * skipped for this action only; source authenticity is instead enforced in
     * execute() via isSourceAllowed().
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

    public function execute(): Json
    {
        $this->wplogger->info('notification index url hit');
        if (!$this->isSourceAllowed()) {
            $this->wplogger->error(
                'Notification rejected: source IP not allowed (' . $this->request->getServer('REMOTE_ADDR') . ')'
            );
            $resultJson = $this->resultJsonFactory->create();
            $resultJson->setHttpResponseCode(403);
            $resultJson->setData(self::RESPONSE_FAILED);
            return $resultJson;
        }
        try {
            $xmlRequest = simplexml_load_string($this->_getRawBody(), 'SimpleXMLElement', LIBXML_NONET);

            if ($xmlRequest instanceof \SimpleXMLElement) {
                $this->updateNotification($xmlRequest);
                $this->_createPaymentUpdate($xmlRequest);
                $this->_loadOrder();
                $this->_tryToApplyPaymentUpdate();
                $this->_updateOrderStatus();
                $this->_applyTokenUpdate($xmlRequest);
                return $this->_returnOk();
            } else {
                $this->wplogger->error('Not a valid xml');
                return $this->_returnFailure();
            }
        } catch (Exception $e) {
            $this->wplogger->error($e->getMessage());
            if ($e->getMessage() == 'invalid state transition' || $e->getMessage() == 'same state'
                    || $e->getMessage() == 'Notification received for Partial Capture') {
                return $this->_returnOk();
            } else {
                return $this->_returnFailure();
            }
        }
    }

    public function _getRawBody(): string
    {
        if (null === $this->_rawBody) {
            $body = $this->request->getContent();
            if (strlen(trim($body)) > 0) {
                $this->_rawBody = $body;
            } else {
                $this->_rawBody = false;
            }
        }
        return $this->_rawBody;
    }

    private function _createPaymentUpdate(\SimpleXMLElement $xmlRequest): void
    {
        $this->wplogger->info('########## Received notification ##########');
        $this->wplogger->info('Notification body length: ' . strlen($this->_getRawBody()));
        try {
            $this->paymentservice->getPaymentUpdateXmlForNotification($this->_getRawBody());
        } catch (Exception $e) {
            $this->wplogger->error($e->getMessage());
            throw new LocalizedException(
                __($e->getMessage())
            );
        }
        $this->_paymentUpdate = $this->paymentservice
            ->createPaymentUpdateFromWorldPayXml($xmlRequest);

        $this->_logNotification();
    }

    private function _logNotification(): void
    {
        $this->wplogger->info('########## Payment update of type: ' .
                get_class($this->_paymentUpdate). ' created ##########');
    }

    private function _loadOrder(): void
    {
        $orderCode = $this->_paymentUpdate->getTargetOrderCode();
        $orderIncrementId = current(explode('-', $orderCode));

        $this->_order = $this->orderservice->getByIncrementId($orderIncrementId);
    }

    private function _tryToApplyPaymentUpdate(): void
    {
        try {
            $this->_paymentUpdate->apply($this->_order->getPayment(), $this->_order);
        } catch (Exception $e) {
            $this->wplogger->error($e->getMessage());
            throw new LocalizedException(
                __($e->getMessage())
            );
        }
    }

    private function _applyTokenUpdate(\SimpleXMLElement $xmlRequest): void
    {
        $tokenService = $this->worldpaytoken;
        $tokenService->updateOrInsertToken(
            new StateXml($xmlRequest),
            $this->_order->getPayment(),
            $this->_order->getOrder()->getCustomerId()
        );
    }

    public function _returnOk(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $resultJson->setHttpResponseCode(200);
        $resultJson->setData(self::RESPONSE_OK);
        return $resultJson;
    }

    public function _returnFailure(): Json
    {
        $resultJson = $this->resultJsonFactory->create();
        $resultJson->setHttpResponseCode(500);
        $resultJson->setData(self::RESPONSE_FAILED);
        return $resultJson;
    }

    private function updateNotification(\SimpleXMLElement $xml): void
    {
        $statusNode = $xml->notify->orderStatusEvent;
        $orderCode = "";
        $paymentStatus = "";
        $reference = "";
        if (isset($statusNode['orderCode'])) {
            $parts = explode("-", (string)$statusNode['orderCode']);
            $orderCode = $parts[0];
        }
        if (isset($statusNode->payment->lastEvent)) {
            $paymentStatus = $statusNode->payment->lastEvent;
        }
        if (isset($statusNode->payment->reference)) {
            $reference = $statusNode->payment->reference;
        }
        $hn = $this->historyNotification->create();
        $hn->setData('status', $paymentStatus);
        $hn->setData('order_id', trim($orderCode));
        $hn->setData('reference', trim($reference));
        $hn->save();
    }

    private function _updateOrderStatus(): void
    {
        $this->abstractMethod->updateOrderStatusForVoidSale($this->_order);
        $this->abstractMethod->updateOrderStatusForCancelOrder($this->_order);
    }

    /**
     * Verify the notification source IP against the default + configured allowlist.
     * Only runs when enabled in admin. Uses REMOTE_ADDR directly (never forwarded
     * headers such as X-Forwarded-For), so the IP cannot be spoofed by the caller.
     * Behind a proxy/load balancer, configure the web server to set REMOTE_ADDR
     * to the real client IP (e.g. nginx realip module with trusted proxies).
     */
    private function isSourceAllowed(): bool
    {
        if (!$this->scopeConfig->isSetFlag(self::XML_PATH_IP_CHECK, ScopeInterface::SCOPE_STORE)) {
            return true;
        }

        $clientIp = (string)$this->request->getServer('REMOTE_ADDR');
        if ($clientIp === '' || !filter_var($clientIp, FILTER_VALIDATE_IP)) {
            return false;
        }

        $configured = (string)$this->scopeConfig->getValue(self::XML_PATH_ALLOWED_IPS, ScopeInterface::SCOPE_STORE);
        $extra = preg_split('/[\s,;]+/', $configured, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $allowed = array_unique(array_merge(self::DEFAULT_ALLOWED_IPS, array_map('trim', $extra)));

        foreach ($allowed as $entry) {
            if (strpos($entry, '/') !== false) {
                if ($this->ipInCidrRange($clientIp, $entry)) {
                    return true;
                }
            } elseif (@inet_pton($entry) !== false && @inet_pton($entry) === @inet_pton($clientIp)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $ip
     * @param string $cidr
     * @return bool
     */
    private function ipInCidrRange(string $ip, string $cidr): bool
    {
        [$subnet, $maskLength] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($subnet === null || $maskLength === null || !ctype_digit($maskLength)) {
            return false;
        }

        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);
        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $maskLength = (int)$maskLength;
        if ($maskLength > strlen($ipBinary) * 8) {
            return false;
        }
        $bytes = intdiv($maskLength, 8);
        $remainderBits = $maskLength % 8;

        if ($bytes > 0 && substr($ipBinary, 0, $bytes) !== substr($subnetBinary, 0, $bytes)) {
            return false;
        }

        if ($remainderBits > 0) {
            $mask = chr((0xFF << (8 - $remainderBits)) & 0xFF);
            $ipByte = substr($ipBinary, $bytes, 1);
            $subnetByte = substr($subnetBinary, $bytes, 1);
            if (($ipByte & $mask) !== ($subnetByte & $mask)) {
                return false;
            }
        }

        return true;
    }
}
