<?php
namespace Bambora\Online\Model\Method\Checkout;

use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Model\Api\CheckoutApi;
use Bambora\Online\Model\Api\CheckoutApiModels;

class Payment extends \Bambora\Online\Model\Method\AbstractPayment implements
    \Bambora\Online\Model\Method\PaymentInterface
{
    public const METHOD_CODE = 'bambora_checkout';
    public const METHOD_REFERENCE = 'bamboraCheckoutReference';
    public const PAYMENT_CARD_IDS_CACHE_PREFIX = 'bambora_checkout_paymentcardids_';
    public const PAYMENT_CARD_IDS_CACHE_LIFETIME = 900;

    /**
     * Response code details per source and action code, so they are only fetched once per request
     *
     * @var array
     */
    private $responseCodeDetails = [];

    /**
     * @var string
     */
    protected $_code = self::METHOD_CODE;

    /**
     * @var \Bambora\Online\Block\Info\View
     */
    protected $_infoBlockType = \Bambora\Online\Block\Info\View::class;

    /**
     * @var bool
     */
    protected $_isGateway = true;
    
    /**
     * @var bool
     */
    protected $_canCapture = true;
    
    /**
     * @var bool
     */
    protected $_canCapturePartial = true;
    /**
     * @var bool
     */
    protected $_canRefund = true;
    
    /**
     * @var bool
     */
    protected $_canRefundInvoicePartial = true;
    
    /**
     * @var bool
     */
    protected $_canVoid = true;
    
    /**
     * @var bool
     */
    protected $_canDelete = true;

    /**
     * @var string
     */
    protected $_apiKey;

    /**
     * Retrieve an api key for the Bambora Api
     *
     * @param mixed $storeId
     * @return string
     */
    public function getApiKey($storeId)
    {
        if (!$storeId) {
            $storeId = $this->getStoreManager()->getStore()->getId();
        }
        return $this->_bamboraHelper->generateCheckoutApiKey($storeId);
    }

    /**
     * Check if the payment method is available
     *
     * The payment method is not offered without an MD5 key, since the payments could not be validated
     * and the customer would get an error at the last step of the checkout.
     *
     * @param \Magento\Quote\Api\Data\CartInterface|null $quote
     * @return bool
     */
    public function isAvailable(?\Magento\Quote\Api\Data\CartInterface $quote = null)
    {
        $storeId = $quote ? $quote->getStoreId() : null;
        if (!$this->_bamboraHelper->hasMd5Key($storeId)) {
            return false;
        }
        return parent::isAvailable($quote);
    }

    /**
     * The payment action
     *
     * Magento only calls initialize() when the method has a payment action. The payment is authorized in the
     * payment window, and the callback completes the order, so the action can not be changed in the configuration.
     *
     * @return string
     */
    public function getConfigPaymentAction()
    {
        return self::ACTION_AUTHORIZE;
    }

    /**
     * @inheritDoc
     */
    public function isInitializeNeeded()
    {
        return true;
    }

    /**
     * Place the order as pending payment, until the callback confirms the payment
     *
     * Magento's cron (sales_clean_orders) cancels orders with the status pending_payment after the
     * Pending Payment Order Lifetime, so abandoned payments do not keep the stock reserved.
     *
     * @param string $paymentAction
     * @param \Magento\Framework\DataObject $stateObject
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        $stateObject->setData('state', \Magento\Sales\Model\Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('status', \Magento\Sales\Model\Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('is_notified', false);
        return $this;
    }

    /**
     * Retrieve allowed PaymentCardIds
     *
     * The ids are cached per API user, currency and amount, so the Merchant API is not called
     * every time the checkout is loaded.
     *
     * @param string $currency
     * @param int $amount
     * @return array
     */
    public function getPaymentCardIds($currency = null, $amount = null)
    {
        if ($currency === null) {
            $currency = $this->getQuote()->getBaseCurrencyCode();
        }

        // Without a cart there is no currency, so there are no payment types to show.
        if ((string)$currency === '') {
            return [];
        }

        if ($amount === null) {
            $amount = $this->getQuote()->getBaseGrandTotal();
        }

        $storeId = $this->getQuote()->getStoreId();
        $cacheKey = self::PAYMENT_CARD_IDS_CACHE_PREFIX . hash(
            'sha256',
            implode('|', [$this->getApiKey($storeId), (string)$currency, (string)$amount])
        );
        $cached = $this->_bamboraHelper->loadFromCache($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $paymentCardIds = $this->fetchPaymentCardIds($currency, $amount);
        if (!empty($paymentCardIds)) {
            $this->_bamboraHelper->saveInCache($cacheKey, $paymentCardIds, self::PAYMENT_CARD_IDS_CACHE_LIFETIME);
        }
        return $paymentCardIds;
    }

    /**
     * Retrieve allowed PaymentCardIds from the Merchant API
     *
     * @param string $currency
     * @param int $amount
     * @return array
     */
    protected function fetchPaymentCardIds($currency = null, $amount = null)
    {
        if ($currency === null) {
            $currency = $this->getQuote()->getBaseCurrencyCode();
        }

        if ($amount === null) {
            $amount = $this->getQuote()->getBaseGrandTotal();
        }

        $minorUnits = $this->_bamboraHelper->getCurrencyMinorunits($currency);
        $storeId = $this->getQuote()->getStoreId();
        $roundingMode = $this->getConfigData(
            BamboraConstants::ROUNDING_MODE,
            $storeId
        );
        $amountMinorunits = $this->_bamboraHelper->convertPriceToMinorunits(
            $amount,
            $minorUnits,
            $roundingMode
        );
        $merchantApi = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApi::API_MERCHANT
        );
        $paymentTypeResponse = $merchantApi->getPaymentTypes(
            $currency,
            $amountMinorunits,
            $this->getApiKey($storeId)
        );

        $message = "";
        $paymentCardIdsArray = [];
        if ($this->_bamboraHelper->validateCheckoutApiResult(
            $paymentTypeResponse,
            $this->getQuote()->getId(),
            false,
            $message
        )) {
            foreach ($paymentTypeResponse->paymentCollections as $payment) {
                foreach ($payment->paymentGroups as $group) {
                    $paymentCardIdsArray[] = $group->id;
                }
            }
        }
        return $paymentCardIdsArray;
    }

    /**
     * Get Bambora Checkout payment window
     *
     * @param \Magento\Sales\Model\Order $order
     * @return \Bambora\Online\Model\Api\Checkout\Response\Checkout | null
     */
    public function getPaymentWindow($order)
    {
        if (!isset($order)) {
            return null;
        }
        $storeId = $order->getStoreId();
        if (!$this->_bamboraHelper->hasMd5Key($storeId)) {
            $this->_messageManager->addErrorMessage(
                __('The payment window could not be retrieved') . ': ' .
                __('The MD5 key is missing. Please configure it in the module settings.')
            );
            return null;
        }
        $paymentRequest = $this->createPaymentRequest($order);
        $checkoutProvider = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApi::API_CHECKOUT
        );
        $checkoutResponse = $checkoutProvider->setCheckout(
            $paymentRequest,
            $this->getApiKey($storeId)
        );

        $message = "";
        if (!$this->_bamboraHelper->validateCheckoutApiResult(
            $checkoutResponse,
            $order->getIncrementId(),
            false,
            $message
        )) {
            $this->_messageManager->addErrorMessage(
                __('The payment window could not be retrieved') . ": {$message}"
            );
            $this->_messageManager->addErrorMessage(
                __('Worldline Online Checkout error') . ': ' . $message
            );
            $checkoutResponse = null;
        }

        return $checkoutResponse;
    }

    /**
     * Create the Bambora Checkout Request object
     *
     * @param \Magento\Sales\Model\Order $order
     * @return \Bambora\Online\Model\Api\Checkout\Request\Checkout
     */
    public function createPaymentRequest($order)
    {
        $storeId = $order->getStoreId();
        $minorUnits = $this->_bamboraHelper->getCurrencyMinorUnits(
            $order->getBaseCurrencyCode()
        );
        $roundingMode = $this->getConfigData(
            BamboraConstants::ROUNDING_MODE,
            $storeId
        );
        $totalAmountMinorUnits = $this->_bamboraHelper->convertPriceToMinorunits(
            $order->getBaseTotalDue(),
            $minorUnits,
            $roundingMode
        );
        $checkoutRequest = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_CHECKOUT
        );
        $checkoutRequest->instantcaptureamount = $this->_bamboraHelper->getBamboraCheckoutConfigData(
            BamboraConstants::INSTANT_CAPTURE,
            $storeId
        ) == 0 ? 0 : $totalAmountMinorUnits;
        $checkoutRequest->language = $this->_bamboraHelper->getFormattedShopLocalCode(
        );
        $checkoutRequest->paymentwindowid = $this->getConfigData(
            BamboraConstants::PAYMENT_WINDOW_ID,
            $storeId
        );
        $bamboraOrder = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_MODEL_ORDER
        );
        $bamboraOrder->currency = $order->getBaseCurrencyCode();
        $bamboraOrder->ordernumber = $order->getIncrementId();
        $bamboraOrder->total = $totalAmountMinorUnits;
        $bamboraOrder->vatamount = $this->_bamboraHelper->convertPriceToMinorunits(
            $order->getBaseTaxAmount(),
            $minorUnits,
            $roundingMode
        );
        $bamboraUrl = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_MODEL_URL
        );
        $bamboraUrl->accept = $this->_urlBuilder->getUrl(
            'bambora/checkout/accept',
            ['_secure' => $this->_request->isSecure()]
        );
        $bamboraUrl->decline = $this->_urlBuilder->getUrl(
            'bambora/checkout/cancel',
            ['_secure' => $this->_request->isSecure()]
        );
        $bamboraCallback = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_MODEL_CALLBACK
        );
        $bamboraCallback->url = $this->_urlBuilder->getUrl(
            'bambora/checkout/callback',
            ['_secure' => $this->_request->isSecure()]
        );
        $bamboraUrl->callbacks = [];
        $bamboraUrl->callbacks[] = $bamboraCallback;
        $bamboraUrl->immediateredirecttoaccept = $this->_bamboraHelper->getBamboraCheckoutConfigData(
            BamboraConstants::IMMEDIATEREDI_REDIRECT_TO_ACCEPT,
            $storeId
        );
        $checkoutRequest->url = $bamboraUrl;

        $billingAddress = $order->getBillingAddress();
        if ($billingAddress) {
            $bamboraCustomer = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::REQUEST_MODEL_CUSTOMER
            );
            $bamboraCustomer->phonenumber = $billingAddress->getTelephone();
            $bamboraCustomer->phonenumbercountrycode = $billingAddress->getCountryId(
            );
            if ($billingAddress->getEmail()) {
                $bamboraCustomer->email = $billingAddress->getEmail();
            } else {
                $bamboraCustomer->email = $order->getCustomerEmail();
            }
            $checkoutRequest->customer = $bamboraCustomer;

            $bamboraBillingAddress = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::REQUEST_MODEL_ADDRESS
            );
            $bamboraBillingAddress->att = "";
            $bamboraBillingAddress->city = $billingAddress->getCity();
            $bamboraBillingAddress->country = $billingAddress->getCountryId();
            $bamboraBillingAddress->firstname = $billingAddress->getFirstname();
            $bamboraBillingAddress->lastname = $billingAddress->getLastname();
            $bamboraBillingAddress->street = $billingAddress->getStreet()[0];
            $bamboraBillingAddress->zip = $billingAddress->getPostcode();

            $bamboraOrder->billingaddress = $bamboraBillingAddress;
        }

        $shippingAddress = $order->getShippingAddress();
        if (!$shippingAddress) {
            $shippingAddress = $billingAddress;
        }

        if ($shippingAddress) {
            $bamboraShippingAddress = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::REQUEST_MODEL_ADDRESS
            );
            $bamboraShippingAddress->att = "";
            $bamboraShippingAddress->city = $shippingAddress->getCity();
            $bamboraShippingAddress->country = $shippingAddress->getCountryId();
            $bamboraShippingAddress->firstname = $shippingAddress->getFirstname();
            $bamboraShippingAddress->lastname = $shippingAddress->getLastname();
            $bamboraShippingAddress->street = $shippingAddress->getStreet()[0];
            $bamboraShippingAddress->zip = $shippingAddress->getPostcode();

            $bamboraOrder->shippingaddress = $bamboraShippingAddress;
        }

        $bamboraOrderLines = [];

        $items = $order->getAllVisibleItems();
        $lineNumber = 1;
        foreach ($items as $item) {
            $itemName = $item->getName();
            $itemDescription = $item->getDescription();
            $bamboraOrderLines[] = $this->createInvoiceLine(
                empty($itemName) ? $itemDescription : $itemName,
                $item->getSku(),
                $lineNumber,
                floatval($item->getQtyOrdered()),
                empty($itemDescription) ? $itemName : $itemDescription,
                $item->getBaseRowTotal(),
                $item->getBaseTaxAmount(),
                $order->getBaseCurrencyCode(),
                $roundingMode,
                $item->getTaxPercent(),
                $item->getBaseDiscountAmount()
            );

            $lineNumber++;
        }

        //Add shipping line
        $baseShippingAmount = $order->getBaseShippingAmount();
        if ($baseShippingAmount > 0) {
            $shippingDescription = $order->getShippingDescription();
            $shipmentOrderLine = $this->createInvoiceLine(
                $shippingDescription,
                __('Shipping'),
                $lineNumber,
                1,
                $shippingDescription,
                $baseShippingAmount,
                $order->getBaseShippingTaxAmount(),
                $order->getBaseCurrencyCode(),
                $roundingMode
            );

            $bamboraOrderLines[] = $shipmentOrderLine;
            $lineNumber++;
        }

        // Fix for bug in Magento 2 shipment discount calculation
        $baseShipmentDiscountAmount = $order->getBaseShippingDiscountAmount();
        if ($baseShipmentDiscountAmount > 0) {
            $shippingDiscountText = __('Shipping discount');
            $shipmentDiscountOrderLine = $this->createInvoiceLine(
                $shippingDiscountText,
                'shipping_discount',
                $lineNumber,
                1,
                $shippingDiscountText,
                $baseShipmentDiscountAmount * -1,
                0,
                $order->getBaseCurrencyCode(),
                $roundingMode
            );
            $bamboraOrderLines[] = $shipmentDiscountOrderLine;
        }

        $roundingOrderline = $this->createBamboraOrderlinesRoundingFee(
            $bamboraOrder->total,
            $bamboraOrderLines,
            $lineNumber
        );
        if ($roundingOrderline) {
            $bamboraOrderLines[] = $roundingOrderline;
        }
        $bamboraOrder->lines = $bamboraOrderLines;
        $checkoutRequest->order = $bamboraOrder;

        if ($this->_bamboraHelper->getBamboraCheckoutConfigData(
            BamboraConstants::ALLOW_LOW_VALUE_EXEMPTION,
            $storeId
        )) {
            if ($checkoutRequest->order->total < $this->_bamboraHelper->convertPriceToMinorunits(
                $this->_bamboraHelper->getBamboraCheckoutConfigData(
                    BamboraConstants::LIMIT_LOW_VALUE_EXEMPTION,
                    $storeId
                ),
                $minorUnits,
                $roundingMode
            )) {
                $checkoutRequest->securityexemption = "lowvaluepayment";
                $checkoutRequest->securitylevel = "none";
            }
        }

        return $checkoutRequest;
    }

    /**
     * Create Bambora Orderline Rounding Fee item
     *
     * The amounts are compared as integers in minorunits, since floats are rarely exactly equal.
     *
     * @param int $orderTotal
     * @param array $bamboraOrderLines
     * @param int $lineNumber
     *
     * @return \Bambora\Online\Model\Api\Checkout\Request\Models\Line | null
     */
    public function createBamboraOrderlinesRoundingFee(
        $orderTotal,
        $bamboraOrderLines,
        $lineNumber
    ) {
        $orderTotal = (int)$orderTotal;
        $bamboraTotal = 0;
        foreach ($bamboraOrderLines as $orderLine) {
            $bamboraTotal += (int)round($orderLine->quantity * $orderLine->unitpriceinclvat);
        }
        if ($orderTotal === $bamboraTotal) {
            return null;
        }
        $roundingOrderLine = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_MODEL_LINE
        );
        $roundingOrderLine->id = __('adjustment');
        $roundingOrderLine->totalprice = $orderTotal - $bamboraTotal;
        $roundingOrderLine->totalpriceinclvat = $orderTotal - $bamboraTotal;
        $roundingOrderLine->totalpricevatamount = 0;
        $roundingOrderLine->text = __('Rounding adjustment');
        $roundingOrderLine->unitprice = $orderTotal - $bamboraTotal;
        $roundingOrderLine->unitpriceinclvat = $orderTotal - $bamboraTotal;
        $roundingOrderLine->unitpricevatamount = 0;
        $roundingOrderLine->quantity = 1;
        $roundingOrderLine->description = __('Rounding adjustment');
        $roundingOrderLine->linenumber = $lineNumber++;
        $roundingOrderLine->unit = __('pcs.');
        $roundingOrderLine->vat = 0.0;

        return $roundingOrderLine;
    }

    /**
     * Create Invoice Line
     *
     * @param mixed $description
     * @param mixed $id
     * @param mixed $lineNumber
     * @param mixed $quantity
     * @param mixed $text
     * @param mixed $totalPrice
     * @param mixed $totalPriceVatAmount
     * @param mixed $currencyCode
     * @param string $roundingMode
     * @param mixed $taxPercent
     * @param mixed $discountAmount
     * @return \Bambora\Online\Model\Api\Checkout\Request\Models\Line
     */
    public function createInvoiceLine(
        $description,
        $id,
        $lineNumber,
        $quantity,
        $text,
        $totalPrice,
        $totalPriceVatAmount,
        $currencyCode,
        $roundingMode,
        $taxPercent = null,
        $discountAmount = 0
    ) {
        $minorunits = $this->_bamboraHelper->getCurrencyMinorunits($currencyCode);
        // A line with quantity 0 would divide by zero, so the unit prices are the line prices.
        $divisor = (float)$quantity > 0 ? (float)$quantity : 1;
        $line = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApiModels::REQUEST_MODEL_LINE
        );
        $line->description = isset($description) ? $description : $text;
        $line->id = $id;
        $line->linenumber = $lineNumber;
        $line->quantity = $quantity;
        $line->text = $text;
        $line->totalprice = $this->_bamboraHelper->convertPriceToMinorunits(
            ($totalPrice - $discountAmount),
            $minorunits,
            $roundingMode
        );
        $line->totalpriceinclvat = $this->_bamboraHelper->convertPriceToMinorunits(
            (($totalPrice + $totalPriceVatAmount) - $discountAmount),
            $minorunits,
            $roundingMode
        );
        $line->totalpricevatamount = $this->_bamboraHelper->convertPriceToMinorunits(
            $totalPriceVatAmount,
            $minorunits,
            $roundingMode
        );
        $line->unitprice = $this->_bamboraHelper->convertPriceToMinorunits(
            ($totalPrice - $discountAmount) / $divisor,
            $minorunits,
            $roundingMode
        );
        $line->unitpriceinclvat = $this->_bamboraHelper->convertPriceToMinorunits(
            (($totalPrice + $totalPriceVatAmount) - $discountAmount) / $divisor,
            $minorunits,
            $roundingMode
        );
        $line->unitpricevatamount = $this->_bamboraHelper->convertPriceToMinorunits(
            $totalPriceVatAmount / $divisor,
            $minorunits,
            $roundingMode
        );
        $line->unit = __('pcs.');
        if (!isset($taxPercent)) {
            $vat = $totalPriceVatAmount > 0 && $totalPrice > 0 ? floatval(
                $totalPriceVatAmount / $totalPrice * 100
            ) : 0;
            $line->vat = $vat;
        } else {
            $line->vat = floatval($taxPercent);
        }

        return $line;
    }

    /**
     * Capture payment
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @param float $amount
     * @return $this
     * @throws \Exception
     */
    public function capture(\Magento\Payment\Model\InfoInterface $payment, $amount)
    {
        $order = $payment->getOrder();
        $storeId = $order->getStoreId();
        try {
            $transactionId = $payment->getAdditionalInformation(
                $this::METHOD_REFERENCE
            );

            $isInstantCapure = $payment->getAdditionalInformation(
                BamboraConstants::INSTANT_CAPTURE
            );

            if ($isInstantCapure === true) {
                $payment->setTransactionId(
                    $transactionId . '-' . BamboraConstants::INSTANT_CAPTURE
                )
                ->setIsTransactionClosed(true)
                ->setParentTransactionId($transactionId);
                return $this;
            }

            if (!$this->canOnlineAction($payment)) {
                throw new \Magento\Framework\Exception\LocalizedException(__(
                    'The capture action could not, be processed online. 
                    Please enable remote payment processing from the module configuration'
                ));
            }

            $currency = $order->getBaseCurrencyCode();
            $minorunits = $this->_bamboraHelper->getCurrencyMinorunits($currency);
            $roundingMode = $this->getConfigData(
                BamboraConstants::ROUNDING_MODE,
                $storeId
            );
            $captureRequest = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::REQUEST_CAPTURE
            );
            $captureRequest->amount = $this->_bamboraHelper->convertPriceToMinorunits(
                $amount,
                $minorunits,
                $roundingMode
            );
            $captureRequest->currency = $currency;
            $captureRequest->invoicelines = $this->getCaptureInvoiceLines($order);
            $transactionProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_TRANSACTION
            );
            $captureResponse = $transactionProvider->capture(
                $transactionId,
                $captureRequest,
                $this->getApiKey($storeId)
            );
            $message = "";
            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $captureResponse,
                $transactionId,
                true,
                $message
            )) {
                throw new \Magento\Framework\Exception\LocalizedException(
                    __('The capture action failed. - %1', $message)
                );
            }
            $transactinOperationId = "";
            foreach ($captureResponse->transactionOperations as $transactionoperation) {
                $transactinOperationId = $transactionoperation->id;
            }

            $payment->setTransactionId(
                "{$transactinOperationId}-capture"
            )
                ->setIsTransactionClosed(true)
                ->setParentTransactionId($transactionId);

            return $this;
        } catch (\Exception $ex) {
            $errorMessage = "({$order->getIncrementId()}) " . $ex->getMessage();
            $this->_messageManager->addErrorMessage($errorMessage);
            throw $ex;
        }
    }

    /**
     * Refund payment
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @param float $amount
     * @return $this
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function refund(\Magento\Payment\Model\InfoInterface $payment, $amount)
    {
        $order = $payment->getOrder();
        $id = $order->getIncrementId();
        $storeId = $order->getStoreId();
        try {
            if (!$this->canOnlineAction($payment)) {
                throw new \Magento\Framework\Exception\LocalizedException(__(
                    'The refund action could not, be processed online. 
                    Please enable remote payment processing from the module configuration'
                ));
            }
            $transactionId = $payment->getAdditionalInformation(
                $this::METHOD_REFERENCE
            );
            $currency = $order->getBaseCurrencyCode();
            $minorunits = $this->_bamboraHelper->getCurrencyMinorunits($currency);
            $roundingMode = $this->getConfigData(
                BamboraConstants::ROUNDING_MODE,
                $storeId
            );
            $creditRequest = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::REQUEST_CREDIT
            );
            $creditRequest->amount = $this->_bamboraHelper->convertPriceToMinorunits(
                $amount,
                $minorunits,
                $roundingMode
            );
            $creditRequest->currency = $currency;
            $creditRequest->invoicelines = $this->getRefundInvoiceLines(
                $payment,
                $order
            );

            $transactionProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_TRANSACTION
            );
            $creditResponse = $transactionProvider->credit(
                $transactionId,
                $creditRequest,
                $this->getApiKey($storeId)
            );
            $message = "";
            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $creditResponse,
                $transactionId,
                true,
                $message
            )) {
                throw new \Magento\Framework\Exception\LocalizedException(
                    __('The refund action failed. - %1', $message)
                );
            }
            $transactionoperationId = "";
            foreach ($creditResponse->transactionOperations as $transactionoperation) {
                $transactionoperationId = $transactionoperation->id;
            }
            $payment->setTransactionId(
                "{$transactionoperationId}-refund"
            )
                ->setIsTransactionClosed(true)
                ->setParentTransactionId($transactionId);

            return $this;
        } catch (\Exception $ex) {
            $errorMessage = "({$id}) " . $ex->getMessage();
            $this->_messageManager->addErrorMessage($errorMessage);
            throw $ex;
        }
    }

    /**
     * Cancel payment
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @return $this
     */
    public function cancel(\Magento\Payment\Model\InfoInterface $payment)
    {
        try {
            $this->void($payment);
            $this->_messageManager->addSuccessMessage(
                __("The payment have been voided") . ' (' . $payment->getOrder(
                )->getIncrementId() . ')'
            );
        } catch (\Exception $ex) {
            $this->_messageManager->addErrorMessage($ex->getMessage());
        }

        return $this;
    }

    /**
     * Void payment
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @return $this
     * @throws \Exception
     */
    public function void(\Magento\Payment\Model\InfoInterface $payment)
    {
        $order = $payment->getOrder();
        $storeId = $order->getStoreId();
        try {
            if (!$this->canOnlineAction($payment)) {
                throw new \Magento\Framework\Exception\LocalizedException(__(
                    'The void action could not, be processed online. 
                    Please enable remote payment processing from the module configuration'
                ));
            }

            $transactionId = $payment->getAdditionalInformation(
                $this::METHOD_REFERENCE
            );
            $transactionProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_TRANSACTION
            );
            $deleteResponse = $transactionProvider->delete(
                $transactionId,
                $this->getApiKey($storeId)
            );
            $message = "";
            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $deleteResponse,
                $transactionId,
                true,
                $message
            )) {
                throw new \Magento\Framework\Exception\LocalizedException(
                    __("The void action failed. - %1", $message)
                );
            }
            $transactionoperationId = "";
            foreach ($deleteResponse->transactionOperations as $transactionoperation) {
                $transactionoperationId = $transactionoperation->id;
            }
            $payment->setTransactionId(
                "{$transactionoperationId}-void"
            )
                ->setIsTransactionClosed(true)
                ->setParentTransactionId($transactionId);

            $this->cancelSurchargeFeeItem($payment);

            return $this;
        } catch (\Exception $ex) {
            $errorMessage = "(OrderId: {$order->getIncrementId()}) " . $ex->getMessage(
            );
            $this->_messageManager->addErrorMessage($errorMessage);
            throw $ex;
        }
    }

    /**
     * Get Bambora Checkout Transaction
     *
     * @param mixed $transactionId
     * @param string $storeId
     * @param string $message
     * @return \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction | null
     */
    public function getTransaction($transactionId, $storeId, &$message)
    {
        try {
            if (!$this->getConfigData(BamboraConstants::REMOTE_INTERFACE, $storeId)) {
                return null;
            }
            $merchantProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_MERCHANT
            );
            $transactionResponse = $merchantProvider->getTransaction(
                $transactionId,
                $this->getApiKey($storeId)
            );

            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $transactionResponse,
                $transactionId,
                true,
                $message
            )) {
                return null;
            }

            return $transactionResponse->transaction;
        } catch (\Exception $ex) {
            $errorMessage = "(TransactionId: {$transactionId}) " . $ex->getMessage();
            $this->_messageManager->addErrorMessage($errorMessage);
            return null;
        }
    }

    /**
     * Get Bambora Checkout Transaction
     *
     * @param mixed $transactionId
     * @param string $storeId
     * @param string $message
     * @return \Bambora\Online\Model\Api\Checkout\Response\Models\TransactionOperation[]
     */
    public function getTransactionOperations($transactionId, $storeId, &$message)
    {
        try {
            if (!$this->getConfigData(BamboraConstants::REMOTE_INTERFACE, $storeId)) {
                return [];
            }
            $merchantProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_MERCHANT
            );

            $listTransactionOperationsResponse = $merchantProvider->getTransactionOperations(
                $transactionId,
                $this->getApiKey($storeId)
            );

            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $listTransactionOperationsResponse,
                $transactionId,
                true,
                $message
            )) {
                return [];
            }
            $transactionOperations = $listTransactionOperationsResponse->transactionOperations;
        } catch (\Exception $ex) {
            $errorMessage = "(TransactionId: {$transactionId}) " . $ex->getMessage();
            $this->_messageManager->addErrorMessage($errorMessage);
            return [];
        }
        return $transactionOperations;
    }

    /**
     * Get Bambora Checkout Transaction
     *
     * @param string $source
     * @param string $actioncode
     * @param string $storeId
     * @param string $message
     * @return \Bambora\Online\Model\Api\Checkout\Response\Models\ResponseCode | null
     */
    public function getResponseCodeDetails($source, $actioncode, $storeId, &$message)
    {
        $cacheKey = "{$storeId}|{$source}|{$actioncode}";
        if (array_key_exists($cacheKey, $this->responseCodeDetails)) {
            return $this->responseCodeDetails[$cacheKey];
        }
        $this->responseCodeDetails[$cacheKey] = $this->fetchResponseCodeDetails(
            $source,
            $actioncode,
            $storeId,
            $message
        );
        return $this->responseCodeDetails[$cacheKey];
    }

    /**
     * Get the response code details from the Data API
     *
     * @param string $source
     * @param string $actioncode
     * @param string $storeId
     * @param string $message
     * @return \Bambora\Online\Model\Api\Checkout\Response\Models\ResponseCode | null
     */
    protected function fetchResponseCodeDetails($source, $actioncode, $storeId, &$message)
    {
        try {
            if (!$this->getConfigData(BamboraConstants::REMOTE_INTERFACE, $storeId)) {
                return null;
            }
            $dataProvider = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApi::API_DATA
            );

            $responseCodeDetails = $dataProvider->getResponseCodeDetails(
                $source,
                $actioncode,
                $this->getApiKey($storeId)
            );

            if (!$this->_bamboraHelper->validateCheckoutApiResult(
                $responseCodeDetails,
                $source,
                true,
                $message
            )) {
                return null;
            }
        } catch (\Exception $ex) {
            $errorMessage = "(Source: {$source} Actioncode: {$actioncode}  ) " . $ex->getMessage(
            );
            $this->_messageManager->addErrorMessage($errorMessage);
            return null;
        }
        return $responseCodeDetails;
    }

    /**
     * Get Captured Invoice Lines
     *
     * @param \Magento\Sales\Model\Order $order
     * @return \Bambora\Online\Model\Api\Checkout\Request\Models\Line[]
     */
    protected function getCaptureInvoiceLines($order)
    {
        $invoiceCollection = $order->getInvoiceCollection();
        $invoice = $invoiceCollection->getLastItem();
        $allItems = $invoice->getAllItems();
        $visibleItems = $this->filterVisibleItemsOnly($allItems);
        $roundingMode = $this->getConfigData(
            BamboraConstants::ROUNDING_MODE,
            $order->getStoreId()
        );
        $lines = [];
        $feeItem = null;
        $lineNumber = 1;
        foreach ($visibleItems as $item) {
            //Add fee item
            if ($item->getSku() === BamboraConstants::BAMBORA_SURCHARGE) {
                $feeItem = $item;
                continue;
            }
            $lines[] = $this->createInvoiceLineFromInvoice(
                $item,
                $order,
                $lineNumber,
                $roundingMode
            );
            $lineNumber++;
        }

        //Shipping discount handling
        $shippingAmount = $invoice->getBaseShippingAmount();
        if ($order->getBaseShippingDiscountAmount() > 0) {
            $invoiceShipmentAmount = $invoice->getBaseShippingAmount();
            $shipmentDiscount = $order->getBaseShippingDiscountAmount();

            if (($invoiceShipmentAmount - $shipmentDiscount) < 0) {
                $shippingAmount = 0;
            } else {
                $shippingAmount = $invoiceShipmentAmount - $shipmentDiscount;
            }
        }

        if ($shippingAmount > 0) {
            //Shipping
            $shippingId = __('Shipping');
            $shippingDescription = $order->getShippingDescription();
            $shippingQty = 1;
            $lines[] = $this->createInvoiceLine(
                $shippingDescription,
                $shippingId,
                $lineNumber,
                $shippingQty,
                $shippingDescription,
                $shippingAmount,
                $invoice->getBaseShippingTaxAmount(),
                $invoice->getBaseCurrencyCode(),
                $roundingMode
            );
            $lineNumber++;
        }

        if (isset($feeItem)) {
            $lines[] = $this->createInvoiceLineFromInvoice(
                $feeItem,
                $order,
                $lineNumber,
                $roundingMode
            );
        }

        return $lines;
    }

    /**
     * Get Refund Invoice Lines
     *
     * @param \Magento\Payment\Model\InfoInterface $payment
     * @param \Magento\Sales\Model\Order $order
     * @return \Bambora\Online\Model\Api\Checkout\Request\Models\Line[]
     */
    protected function getRefundInvoiceLines($payment, $order)
    {
        $creditMemo = $payment->getCreditmemo();
        $allItems = $creditMemo->getAllItems();
        $visibleItems = $this->filterVisibleItemsOnly($allItems);
        $roundingMode = $this->getConfigData(
            BamboraConstants::ROUNDING_MODE,
            $order->getStoreId()
        );
        //Fee item must be after shipment to keep the orginal authorize order of items
        $feeItem = null;
        $lines = [];
        $lineNumber = 1;
        foreach ($visibleItems as $item) {
            if ($item->getSku() === BamboraConstants::BAMBORA_SURCHARGE) {
                $feeItem = $item;
                continue;
            }
            $lines[] = $this->createInvoiceLineFromInvoice(
                $item,
                $order,
                $lineNumber,
                $roundingMode
            );
            $lineNumber++;
        }

        //Shipping discount handling
        $shippingAmount = $creditMemo->getBaseShippingAmount();
        if ($order->getBaseShippingDiscountAmount() > 0) {
            $creditShipmentAmount = $creditMemo->getBaseShippingAmount();
            $shipmentDiscount = $order->getBaseShippingDiscountAmount();

            if (($creditShipmentAmount - $shipmentDiscount) < 0) {
                $shippingAmount = 0;
            } else {
                $shippingAmount = $creditShipmentAmount - $shipmentDiscount;
            }
        }

        //Shipping
        if ($shippingAmount > 0) {
            $shippingId = __('Shipping');
            $shippingDescription = $order->getShippingDescription();
            $shippingQty = 1;
            $lines[] = $this->createInvoiceLine(
                $shippingDescription,
                $shippingId,
                $lineNumber,
                $shippingQty,
                $shippingDescription,
                $shippingAmount,
                $creditMemo->getBaseShippingTaxAmount(),
                $creditMemo->getBaseCurrencyCode(),
                $roundingMode
            );
            $lineNumber++;
        }

        if (isset($feeItem)) {
            $lines[] = $this->createInvoiceLineFromInvoice(
                $feeItem,
                $order,
                $lineNumber,
                $roundingMode
            );
            $lineNumber++;
        }

        //Adjustment refund and adjustment fee
        $baseAdjustmentPositive = (float)$creditMemo->getBaseAdjustmentPositive();
        $baseAdjustmentNegative = (float)$creditMemo->getBaseAdjustmentNegative();
        if ($baseAdjustmentPositive > 0) {
            $lines[] = $this->createInvoiceLine(
                __('Adjustment refund'),
                __('adjustment'),
                $lineNumber,
                1,
                "",
                $baseAdjustmentPositive,
                0,
                $creditMemo->getBaseCurrencyCode(),
                $roundingMode
            );
            $lineNumber++;
        }
        if ($baseAdjustmentNegative > 0) {
            $lines[] = $this->createInvoiceLine(
                __('Adjustment fee'),
                'adjustment_fee',
                $lineNumber,
                1,
                "",
                $baseAdjustmentNegative * -1,
                0,
                $creditMemo->getBaseCurrencyCode(),
                $roundingMode
            );
        }

        return $lines;
    }

    /**
     * Filter an itemcollection and only return the visible items with a quantity
     *
     * @param \Magento\Sales\Model\Order\Creditmemo\Item[]|\Magento\Sales\Model\Order\Invoice\Item[] $itemCollection
     * @return array
     */
    protected function filterVisibleItemsOnly($itemCollection)
    {
        $visibleItems = [];
        foreach ($itemCollection as $item) {
            if ($item->getOrderItem()->getParentItem()) {
                continue;
            }
            if ((float)$item->getQty() <= 0) {
                continue;
            }
            $visibleItems[] = $item;
        }
        return $visibleItems;
    }

    /**
     * Get Invoice Lines
     *
     * @param \Magento\Sales\Model\Order\Item $item
     * @param \Magento\Sales\Model\Order $order
     * @param int $lineNumber
     * @param string $roundingMode
     * @return \Bambora\Online\Model\Api\Checkout\Request\Models\Line
     */
    protected function createInvoiceLineFromInvoice(
        $item,
        $order,
        $lineNumber,
        $roundingMode
    ) {
        $itemName = $item->getName();
        $itemDescription = $item->getDescription();
        $invoiceLine = $this->createInvoiceLine(
            empty($itemName) ? $itemDescription : $itemName,
            $item->getSku(),
            $lineNumber,
            $item->getQty(),
            empty($itemDescription) ? $itemName : $itemDescription,
            $item->getBaseRowTotal(),
            $item->getBaseTaxAmount(),
            $order->getBaseCurrencyCode(),
            $roundingMode,
            $item->getTaxPercent(),
            $item->getBaseDiscountAmount()
        );

        return $invoiceLine;
    }

    /**
     * @inheritDoc
     */
    public function canCapture()
    {
        if ($this->_canCapture && $this->canAction($this::METHOD_REFERENCE)) {
            return true;
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function canRefund()
    {
        if ($this->_canRefund && $this->canAction($this::METHOD_REFERENCE)) {
            return true;
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    public function canVoid()
    {
        if ($this->_canVoid && $this->canAction($this::METHOD_REFERENCE)) {
            return true;
        }

        return false;
    }

    /**
     * Retrieve an url for the Bambora Checkout action
     *
     * @return string
     */
    public function getCheckoutUrl()
    {
        return $this->_urlBuilder->getUrl(
            'bambora/checkout/checkout',
            ['_secure' => $this->_request->isSecure()]
        );
    }

    /**
     * Retrieve an url for the Bambora Assets action
     *
     * @return string
     */
    public function getAssetsUrl()
    {
        return $this->_urlBuilder->getUrl(
            'bambora/checkout/assets',
            ['_secure' => $this->_request->isSecure()]
        );
    }

    /**
     * Retrieve an url for the Bambora Decline action
     *
     * @return string
     */
    public function getCancelUrl()
    {
        return $this->_urlBuilder->getUrl(
            'bambora/checkout/cancel',
            ['_secure' => $this->_request->isSecure()]
        );
    }

    /**
     * Retrieve an url for the Bambora Checkout Icon
     *
     * @return string
     */
    public function getCheckoutIconUrl()
    {
        $assetsApi = $this->_bamboraHelper->getCheckoutModel(CheckoutApi::API_ASSETS);
        return $assetsApi->getCheckoutIconUrl();
    }

    /**
     * Retrieve an url for the Worldline Online Checkout Payment window Js
     *
     * @return string
     */
    public function getCheckoutWebSdkUrl()
    {
        $assetsApi = $this->_bamboraHelper->getCheckoutModel(CheckoutApi::API_ASSETS);
        return $assetsApi->getCheckoutWebSdkUrl();
    }
}
