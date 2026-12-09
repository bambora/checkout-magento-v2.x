<?php
namespace Bambora\Online\Helper;

use Bambora\Online\Helper\BamboraConstants;

class Data extends \Magento\Framework\App\Helper\AbstractHelper
{
    /**
     * @var \Bambora\Online\Logger\BamboraLogger
     */
    protected $_bamboraLogger;

    /**
     * @var \Magento\Framework\Encryption\Encryptor
     */
    protected $_encryptor;

    /**
     * @var \Magento\Framework\Module\ModuleListInterface
     */
    protected $_moduleList;

    /**
     * @var \Magento\Framework\ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var \Magento\Framework\Locale\ResolverInterface
     */
    private $localeResolver;

    /**
     * @var \Magento\Framework\Pricing\Helper\Data
     */
    private $priceHelper;

    /**
     * @var \Magento\Framework\App\ProductMetadataInterface
     */
    private $productMetadata;

    /**
     * @var \Magento\Sales\Model\Order\ItemFactory
     */
    private $orderItemFactory;

    /**
     * @var \Magento\Framework\App\CacheInterface
     */
    private $cache;

    /**
     * Bambora Helper
     *
     * @param \Magento\Framework\App\Helper\Context $context
     * @param \Bambora\Online\Logger\BamboraLogger $bamboraLogger
     * @param \Magento\Framework\Encryption\EncryptorInterface $encryptor
     * @param \Magento\Framework\Module\ModuleListInterface $moduleList
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param \Magento\Framework\Locale\ResolverInterface $localeResolver
     * @param \Magento\Framework\Pricing\Helper\Data $priceHelper
     * @param \Magento\Framework\App\ProductMetadataInterface $productMetadata
     * @param \Magento\Sales\Model\Order\ItemFactory $orderItemFactory
     * @param \Magento\Framework\App\CacheInterface $cache
     */
    public function __construct(
        \Magento\Framework\App\Helper\Context $context,
        \Bambora\Online\Logger\BamboraLogger $bamboraLogger,
        \Magento\Framework\Encryption\EncryptorInterface $encryptor,
        \Magento\Framework\Module\ModuleListInterface $moduleList,
        \Magento\Framework\ObjectManagerInterface $objectManager,
        \Magento\Framework\Locale\ResolverInterface $localeResolver,
        \Magento\Framework\Pricing\Helper\Data $priceHelper,
        \Magento\Framework\App\ProductMetadataInterface $productMetadata,
        \Magento\Sales\Model\Order\ItemFactory $orderItemFactory,
        \Magento\Framework\App\CacheInterface $cache
    ) {
        parent::__construct($context);
        $this->_bamboraLogger = $bamboraLogger;
        $this->_encryptor = $encryptor;
        $this->_moduleList = $moduleList;
        $this->objectManager = $objectManager;
        $this->localeResolver = $localeResolver;
        $this->priceHelper = $priceHelper;
        $this->productMetadata = $productMetadata;
        $this->orderItemFactory = $orderItemFactory;
        $this->cache = $cache;
    }

    /**
     * Gives back bambora_checkout configuration values
     *
     * @param string $field
     * @param null|int $storeId
     * @return mixed
     */
    public function getBamboraCheckoutConfigData($field, $storeId = null)
    {
        return $this->getConfigData($field, 'bambora_checkout', $storeId);
    }

    /**
     * Gives back bambora_checkout configuration values
     *
     * @param string $field
     * @param null|int $storeId
     * @return mixed
     */
    public function getBamboraAdvancedConfigData($field, $storeId = null)
    {
        return $this->getConfigData($field, 'bambora_advanced', $storeId);
    }

    /**
     * Retrieve information from payment configuration
     *
     * @param string $field
     * @param string $paymentMethodCode
     * @param int|null $storeId
     * @param bool|false $flag
     * @return bool|mixed
     */
    public function getConfigData(
        $field,
        $paymentMethodCode,
        $storeId,
        $flag = false
    ) {
        $path = 'payment/' . $paymentMethodCode . '/' . $field;

        if (!$flag) {
            return $this->scopeConfig->getValue(
                $path,
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
                $storeId
            );
        } else {
            return $this->scopeConfig->isSetFlag(
                $path,
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
                $storeId
            );
        }
    }

    /**
     * Retrieve a Checkout Model class
     *
     * @param string $modelName
     * @return mixed
     */
    public function getCheckoutModel($modelName)
    {
        return $this->objectManager->create($modelName);
    }

    /**
     * Decrypt data
     *
     * @param mixed $data
     * @return string
     */
    public function decryptData($data)
    {
        return $this->_encryptor->decrypt(trim((string)$data));
    }

    /**
     * Retrieve the shops local code
     *
     * @return string
     */
    public function getShopLocalCode()
    {
        return $this->localeResolver->getLocale();
    }

    /**
     * Convert an amount to minorunits
     *
     * The amount is rounded to 6 decimals before it is rounded up or down, since a float can not hold
     * every price exactly. Ex. 1.10 * 100 = 110.00000000000001, which must be 110 and not 111.
     *
     * @param float|int|string|null $amount
     * @param int $minorunits
     * @param string $roundingMode
     * @return int
     */
    public function convertPriceToMinorunits($amount, $minorunits, $roundingMode)
    {
        if (empty($amount)) {
            return 0;
        }

        $amount = round((float)$amount * pow(10, (int)$minorunits), 6);
        switch ($roundingMode) {
            case BamboraConstants::ROUND_UP:
                $amount = ceil($amount);
                break;
            case BamboraConstants::ROUND_DOWN:
                $amount = floor($amount);
                break;
            default:
                $amount = round($amount);
                break;
        }
        return (int)$amount;
    }

    /**
     * Convert an amount from minorunits
     *
     * @param int $amount
     * @param string $minorunits
     * @return float
     */
    public function convertPriceFromMinorunits($amount, $minorunits)
    {
        if ($amount == "" || $amount == null) {
            return 0;
        }

        return ($amount / pow(10, $minorunits));
    }

    /**
     * Return minorunits based on Currency Code
     *
     * @param string $currencyCode
     * @return int
     */
    public function getCurrencyMinorunits($currencyCode)
    {
        $currencyArray = [
        'TTD' => 0,
        'KMF' => 0,
        'ADP' => 0,
        'TPE' => 0,
        'BIF' => 0,
        'DJF' => 0,
        'MGF' => 0,
        'XPF' => 0,
        'GNF' => 0,
        'BYR' => 0,
        'PYG' => 0,
        'JPY' => 0,
        'CLP' => 0,
        'XAF' => 0,
        'TRL' => 0,
        'VUV' => 0,
        'CLF' => 0,
        'KRW' => 0,
        'XOF' => 0,
        'RWF' => 0,
        'IQD' => 3,
        'TND' => 3,
        'BHD' => 3,
        'JOD' => 3,
        'OMR' => 3,
        'KWD' => 3,
        'LYD' => 3
        ];

        return array_key_exists(
            $currencyCode,
            $currencyArray
        ) ? $currencyArray[$currencyCode] : 2;
    }

    /**
     * Format currency
     *
     * @param float $amount
     * @return string
     */
    public function formatCurrency($amount)
    {
        return $this->priceHelper->currency($amount, true, false);
    }

    /**
     * Generate Checkout Api key
     *
     * @param int $storeId
     * @return string
     */
    public function generateCheckoutApiKey($storeId)
    {
        $accesstoken = $this->getBamboraCheckoutConfigData(
            BamboraConstants::ACCESS_TOKEN,
            $storeId
        );
        $merchantNumber = $this->getBamboraCheckoutConfigData(
            BamboraConstants::MERCHANT_NUMBER,
            $storeId
        );
        $secrettoken = $this->getSecretToken($storeId);

        $combined = "{$accesstoken}@{$merchantNumber}:{$secrettoken}";
        $encodedKey = base64_encode($combined);
        return "Basic {$encodedKey}";
    }

    /**
     * Returns the version of the module
     *
     * @return string
     */
    public function getModuleVersion()
    {
        return $this->_moduleList->getOne("Bambora_Online")['setup_version'];
    }

    /**
     * Returns the module name and version
     *
     * @return string
     */
    public function getModuleHeaderInfo()
    {
        $bamboraVersion = $this->getModuleVersion();
        $magentoVersion = $this->productMetadata->getVersion();
        $phpVersion = phpversion();
        return "Magento/{$magentoVersion} Module/{$bamboraVersion} PHP/{$phpVersion}";
    }

    /**
     * Generate the Hash string for callback
     *
     * @param string $rawString
     * @return string
     */
    public function getHashFromString($rawString)
    {
        $md5stamp = hash('md5', $rawString);
        return $md5stamp;
    }

    /**
     * Get the MD5 key for the store
     *
     * The module settings save the MD5 key encrypted. bin/magento config:set saves it in plain text,
     * since the field is in a nested group, and a value in app/etc/env.php is also in plain text.
     * So the value is only decrypted when it is encrypted.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getMd5Key($storeId = null)
    {
        $value = trim((string)$this->getBamboraCheckoutConfigData(
            BamboraConstants::MD5_KEY,
            $storeId
        ));
        if ($this->isEncryptedValue($value)) {
            return trim((string)$this->_encryptor->decrypt($value));
        }
        return $value;
    }

    /**
     * Get the secret token of the API user for the store
     *
     * The module settings save the secret token encrypted. bin/magento config:set saves it in plain text,
     * since the field is in a nested group, and a value in app/etc/env.php is also in plain text.
     * So the value is only decrypted when it is encrypted.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSecretToken($storeId = null)
    {
        $value = trim((string)$this->getBamboraCheckoutConfigData(
            BamboraConstants::SECRET_TOKEN,
            $storeId
        ));
        if ($this->isEncryptedValue($value)) {
            return trim((string)$this->_encryptor->decrypt($value));
        }
        return $value;
    }

    /**
     * Check if a configuration value is encrypted with the Magento encryptor
     *
     * Encrypted values have the format <key version>:<cipher version>:<data>.
     *
     * @param string $value
     * @return bool
     */
    public function isEncryptedValue($value)
    {
        return (bool)preg_match('/^\d+:\d+:\S+$/', (string)$value);
    }

    /**
     * Get the signed callback parameters
     *
     * Worldline always adds the hash last, so the parameters after the hash are not part of the hash.
     * They are added by someone else (ex. a rewrite rule, a CDN or a redirect at the hosting) and could
     * be added by anyone, so they are removed and never used.
     *
     * @param mixed $params - GET parameters
     * @param array $unsignedKeys - Output: the keys of the removed parameters
     * @return mixed
     */
    public function getSignedCallbackParams($params, &$unsignedKeys = [])
    {
        $unsignedKeys = [];
        if (!is_array($params) || !array_key_exists('hash', $params)) {
            return $params;
        }

        $signedParams = [];
        $afterHash = false;
        foreach ($params as $key => $value) {
            if ($afterHash) {
                $unsignedKeys[] = (string)$key;
                continue;
            }
            $signedParams[$key] = $value;
            $afterHash = $key === 'hash';
        }

        return $signedParams;
    }

    /**
     * Validate the MD5 hash Worldline adds to the accept and callback URLs
     *
     * The hash is the MD5 of all parameter values before the hash, in the order they are sent, followed by the MD5 key.
     *
     * @param array $params
     * @param string $md5Key
     * @return bool
     */
    public function isValidMd5Hash($params, $md5Key)
    {
        if (!is_array($params)
            || !isset($params['hash'])
            || !is_string($params['hash'])
            || trim((string)$md5Key) === ''
        ) {
            return false;
        }
        $var = "";
        foreach ($params as $key => $value) {
            if ($key === "hash") {
                break;
            }
            if (!is_string($value)) {
                return false;
            }
            $var .= $value;
        }
        $genstamp = $this->getHashFromString($var . $md5Key);
        return hash_equals($genstamp, strtolower($params['hash']));
    }

    /**
     * Load a JSON value from the Magento cache
     *
     * @param string $key
     * @return mixed|null
     */
    public function loadFromCache($key)
    {
        $data = $this->cache->load($key);
        if (!is_string($data) || $data === '') {
            return null;
        }
        return json_decode($data, true);
    }

    /**
     * Save a value as JSON in the Magento cache
     *
     * @param string $key
     * @param mixed $value
     * @param int $lifetime
     * @return void
     */
    public function saveInCache($key, $value, $lifetime)
    {
        $this->cache->save(json_encode($value), $key, [], $lifetime);
    }

    /**
     * Check if the MD5 key is configured for the store
     *
     * The MD5 key is required, since callbacks can not be validated without it.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function hasMd5Key($storeId = null)
    {
        return trim($this->getMd5Key($storeId)) !== '';
    }

    /**
     * Return if Checkout Api Result is valid
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Base $response
     * @param mixed $id
     * @param bool $isBackoffice
     * @param string $message
     * @return bool
     */
    public function validateCheckoutApiResult(
        $response,
        $id,
        $isBackoffice,
        &$message
    ) {
        if (!isset($response) || $response === false || !isset($response->meta)) {
            //Error without description
            $message = "No answer from Bambora";
            $this->_bamboraLogger->addCheckoutError($id, $message);
            return false;
        } elseif (!$response->meta->result) {
            // Error with description
            $message = $isBackoffice ? $response->meta->message->merchant : $response->meta->message->enduser;
            $this->_bamboraLogger->addCheckoutError(
                $id,
                $response->meta->message->merchant
            );
            return false;
        }
        return true;
    }

    /**
     * Format the shop local code by replacing '_' with '-'
     *
     * @param mixed $lan
     * @return string
     */
    public function getFormattedShopLocalCode($lan = null)
    {
        if (!isset($lan)) {
            $lan = $this->getShopLocalCode();
        }
        $formattedLocalCode = str_replace('_', '-', $lan);
        return $formattedLocalCode;
    }

    /**
     * Create an Surcharge fee item
     *
     * @param mixed $baseFeeAmount
     * @param mixed $feeAmount
     * @param mixed $storeId
     * @param mixed $orderId
     * @param mixed $text
     * @return \Magento\Sales\Model\Order\Item
     */
    public function createSurchargeItem(
        $baseFeeAmount,
        $feeAmount,
        $storeId,
        $orderId,
        $text
    ) {
        $feeItem = $this->orderItemFactory->create();
        $feeItem->setSku(BamboraConstants::BAMBORA_SURCHARGE);
        $feeItem->setName($text);
        $feeItem->setBaseCost($baseFeeAmount);
        $feeItem->setBasePrice($baseFeeAmount);
        $feeItem->setBasePriceInclTax($baseFeeAmount);
        $feeItem->setBaseOriginalPrice($baseFeeAmount);
        $feeItem->setBaseRowTotal($baseFeeAmount);
        $feeItem->setBaseRowTotalInclTax($baseFeeAmount);
        $feeItem->setCost($feeAmount);
        $feeItem->setPrice($feeAmount);
        $feeItem->setPriceInclTax($feeAmount);
        $feeItem->setOriginalPrice($feeAmount);
        $feeItem->setRowTotal($feeAmount);
        $feeItem->setRowTotalInclTax($feeAmount);
        $feeItem->setProductType(\Magento\Catalog\Model\Product\Type::TYPE_VIRTUAL);
        $feeItem->setIsVirtual(1);
        $feeItem->setQtyOrdered(1);
        $feeItem->setStoreId($storeId);
        $feeItem->setOrderId($orderId);

        return $feeItem;
    }
}
