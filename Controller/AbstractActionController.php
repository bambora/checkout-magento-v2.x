<?php
namespace Bambora\Online\Controller;

use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Model\Api\CheckoutApi;
use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment\Transaction;

abstract class AbstractActionController implements \Magento\Framework\App\ActionInterface
{
    /**
     * The longest time in seconds to wait for another request that processes the same order
     */
    protected const ORDER_LOCK_TIMEOUT = 15;

    /**
     * Seconds the Merchant API answer for a signed accept URL is kept, so a reopened URL does not call the API again
     */
    protected const ACCEPT_TRANSACTION_CACHE_LIFETIME = 600;

    /**
     * @var \Magento\Framework\App\CacheInterface
     */
    protected $_cache;

    /**
     * @var \Magento\Sales\Model\OrderFactory
     */
    protected $_orderFactory;

    /**
     * @var \Magento\Sales\Model\ResourceModel\Order
     */
    protected $_orderResource;

    /**
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    protected $_orderRepository;

    /**
     * @var \Magento\Sales\Api\OrderPaymentRepositoryInterface
     */
    protected $_paymentRepository;

    /**
     * @var \Magento\Sales\Api\OrderStatusHistoryRepositoryInterface
     */
    protected $_statusHistoryRepository;

    /**
     * @var \Magento\Checkout\Model\Session
     */
    protected $_checkoutSession;

    /**
     * @var \Bambora\Online\Helper\Data
     */
    protected $_bamboraHelper;

    /**
     * @var \Magento\Framework\Controller\Result\JsonFactory
     */
    protected $_resultJsonFactory;

    /**
     * @var \Bambora\Online\Logger\BamboraLogger
     */
    protected $_bamboraLogger;

    /**
     * @var \Magento\Payment\Helper\Data
     */
    protected $_paymentHelper;

    /**
     * @var \Magento\Sales\Model\Order\Email\Sender\OrderSender
     */
    protected $_orderSender;

    /**
     * @var \Magento\Sales\Model\Order\Email\Sender\InvoiceSender
     */
    protected $_invoiceSender;

    /**
     * Application Event Dispatcher
     *
     * @var \Magento\Framework\Event\ManagerInterface
     */
    protected $_eventManager;

    /**
     * @var \Magento\Framework\Lock\LockManagerInterface
     */
    protected $_lockManager;

    /**
     * @var \Magento\Sales\Model\ResourceModel\Order\CollectionFactory
     */
    protected $_orderCollectionFactory;

    /**
     * @var \Magento\Framework\DB\TransactionFactory
     */
    protected $_dbTransactionFactory;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    protected $_storeManager;

    /**
     * @var \Magento\Framework\App\RequestInterface
     */
    protected $request;

    /**
     * @var \Magento\Framework\Controller\Result\RedirectFactory
     */
    protected $resultRedirectFactory;

    /**
     * @var \Magento\Framework\Message\ManagerInterface
     */
    protected $messageManager;

    /**
     * AbstractActionController constructor.
     *
     * @param \Magento\Framework\App\RequestInterface $request
     * @param \Magento\Framework\Controller\Result\RedirectFactory $resultRedirectFactory
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Framework\Event\ManagerInterface $eventManager
     * @param \Magento\Sales\Model\OrderFactory $orderFactory
     * @param \Magento\Sales\Model\ResourceModel\Order $orderResource
     * @param \Magento\Sales\Api\OrderRepositoryInterface $orderRepository
     * @param \Magento\Sales\Api\OrderPaymentRepositoryInterface $paymentRepository
     * @param \Magento\Sales\Api\OrderStatusHistoryRepositoryInterface $statusHistoryRepository
     * @param \Magento\Checkout\Model\Session $checkoutSession
     * @param \Bambora\Online\Helper\Data $bamboraHelper
     * @param \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory
     * @param \Bambora\Online\Logger\BamboraLogger $bamboraLogger
     * @param \Magento\Payment\Helper\Data $paymentHelper
     * @param \Magento\Sales\Model\Order\Email\Sender\OrderSender $orderSender
     * @param \Magento\Sales\Model\Order\Email\Sender\InvoiceSender $invoiceSender
     * @param \Magento\Framework\Lock\LockManagerInterface $lockManager
     * @param \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $orderCollectionFactory
     * @param \Magento\Framework\DB\TransactionFactory $dbTransactionFactory
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Framework\App\CacheInterface $cache
     */
    public function __construct(
        \Magento\Framework\App\RequestInterface $request,
        \Magento\Framework\Controller\Result\RedirectFactory $resultRedirectFactory,
        \Magento\Framework\Message\ManagerInterface $messageManager,
        \Magento\Framework\Event\ManagerInterface $eventManager,
        \Magento\Sales\Model\OrderFactory $orderFactory,
        \Magento\Sales\Model\ResourceModel\Order $orderResource,
        \Magento\Sales\Api\OrderRepositoryInterface $orderRepository,
        \Magento\Sales\Api\OrderPaymentRepositoryInterface $paymentRepository,
        \Magento\Sales\Api\OrderStatusHistoryRepositoryInterface $statusHistoryRepository,
        \Magento\Checkout\Model\Session $checkoutSession,
        \Bambora\Online\Helper\Data $bamboraHelper,
        \Magento\Framework\Controller\Result\JsonFactory $resultJsonFactory,
        \Bambora\Online\Logger\BamboraLogger $bamboraLogger,
        \Magento\Payment\Helper\Data $paymentHelper,
        \Magento\Sales\Model\Order\Email\Sender\OrderSender $orderSender,
        \Magento\Sales\Model\Order\Email\Sender\InvoiceSender $invoiceSender,
        \Magento\Framework\Lock\LockManagerInterface $lockManager,
        \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $orderCollectionFactory,
        \Magento\Framework\DB\TransactionFactory $dbTransactionFactory,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Magento\Framework\App\CacheInterface $cache
    ) {
        $this->request = $request;
        $this->resultRedirectFactory = $resultRedirectFactory;
        $this->messageManager = $messageManager;
        $this->_eventManager = $eventManager;
        $this->_orderFactory = $orderFactory;
        $this->_orderResource = $orderResource;
        $this->_orderRepository = $orderRepository;
        $this->_paymentRepository = $paymentRepository;
        $this->_statusHistoryRepository = $statusHistoryRepository;
        $this->_checkoutSession = $checkoutSession;
        $this->_bamboraHelper = $bamboraHelper;
        $this->_resultJsonFactory = $resultJsonFactory;
        $this->_bamboraLogger = $bamboraLogger;
        $this->_paymentHelper = $paymentHelper;
        $this->_orderSender = $orderSender;
        $this->_invoiceSender = $invoiceSender;
        $this->_lockManager = $lockManager;
        $this->_orderCollectionFactory = $orderCollectionFactory;
        $this->_dbTransactionFactory = $dbTransactionFactory;
        $this->_storeManager = $storeManager;
        $this->_cache = $cache;
    }

    /**
     * Get the request
     *
     * @return \Magento\Framework\App\RequestInterface
     */
    public function getRequest(): \Magento\Framework\App\RequestInterface
    {
        return $this->request;
    }

    /**
     * Get order object
     *
     * @return \Magento\Sales\Model\Order
     */
    protected function _getOrder()
    {
        $orderId = (int)$this->_checkoutSession->getLastOrderId();
        if ($orderId <= 0) {
            return $this->_orderFactory->create();
        }
        return $this->loadFreshOrder($orderId);
    }

    /**
     * Load the order from the database
     *
     * The order repository is not used, since it returns an order it has already loaded in this request,
     * and a callback that waited for the order lock must see what the other callback saved.
     *
     * @param int $entityId
     * @return \Magento\Sales\Model\Order An empty order if the order is not found
     */
    protected function loadFreshOrder(int $entityId): \Magento\Sales\Model\Order
    {
        $order = $this->_orderFactory->create();
        $this->_orderResource->load($order, $entityId);
        return $order;
    }

    /**
     * Get order by IncrementId
     *
     * The increment id is only unique per store, so if more than one order has the increment id,
     * the order from the current store is used. An empty order is returned if the order is not found,
     * or if it can not be determined which order to use.
     *
     * @param mixed $incrementId
     * @return \Magento\Sales\Model\Order
     */
    protected function _getOrderByIncrementId($incrementId)
    {
        if (!is_scalar($incrementId) || (string)$incrementId === '') {
            return $this->_orderFactory->create();
        }

        $collection = $this->_orderCollectionFactory->create()
            ->addFieldToSelect(['entity_id', 'store_id'])
            ->addFieldToFilter('increment_id', (string)$incrementId);
        $orders = $collection->getItems();
        if (count($orders) > 1) {
            $storeId = (int)$this->_storeManager->getStore()->getId();
            $orders = array_filter(
                $orders,
                function ($order) use ($storeId) {
                    return (int)$order->getStoreId() === $storeId;
                }
            );
        }
        if (count($orders) !== 1) {
            return $this->_orderFactory->create();
        }

        return $this->loadFreshOrder((int)reset($orders)->getId());
    }

    /**
     * Set the order details
     *
     * @param \Magento\Sales\Model\Order $order
     */
    protected function setOrderDetails($order)
    {
        if (!isset($order) || !$order->getId()) {
            return;
        }
        $message = __('Order placed and is now awaiting payment authorization');
        $order->addCommentToStatusHistory($message);
        $order->setIsNotified(false);
        $this->_orderRepository->save($order);
    }

    /**
     * Get the GET parameters of the request
     *
     * Only the GET parameters are used, since they are the ones signed by Worldline.
     *
     * @return array
     */
    protected function getQueryParams()
    {
        $request = $this->request;
        if ($request instanceof \Magento\Framework\App\Request\Http) {
            $query = $request->getQuery();
            return $query ? $query->toArray() : [];
        }
        return [];
    }

    /**
     * Accept the order when the customer returns from the payment window
     *
     * Magento puts the order in the checkout session when it is placed, so the session is never written here:
     * the accept URL can be opened by anyone. The order is marked as accepted when it is the visitor's own
     * last order, or when the accept URL is signed by Worldline and the Merchant API confirms the transaction.
     *
     * A customer who returns in another browser (ex. from a banking app) does not have the order in the session.
     * They are sent to the home page with a message, and not to the success page, since it shows the customer's
     * details. Neither the signature nor the Merchant API proves who opens the URL.
     *
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    protected function acceptOrder()
    {
        $params = $this->getQueryParams();
        $incrementId = isset($params['orderid']) && is_string($params['orderid']) ? $params['orderid'] : '';
        $order = null;
        $signedParams = [];
        try {
            if ($incrementId !== '') {
                $order = $this->_getOrderByIncrementId($incrementId);
            }
            if (!isset($order) || !$this->isSessionOrder($order)) {
                // The order id is only read from the signed parameters, since the hash does not cover the names
                $order = $this->getSignedOrder($params, $signedParams);
            }
            if (isset($order) && $this->isSessionOrder($order)) {
                $this->markOrderAccepted($order);
                $order = null;
            }
        } catch (\Throwable $e) {
            $this->_bamboraLogger->addCheckoutError($incrementId, 'Accept: ' . $e->getMessage());
            $order = null;
        }

        if (!isset($order)) {
            // Magento sends visitors who do not have the order in their session to the cart
            return $this->resultRedirectFactory->create()->setPath('checkout/onepage/success');
        }

        $isConfirmed = false;
        $signedIncrementId = (string)$order->getIncrementId();
        try {
            $isConfirmed = $this->isTransactionConfirmed($signedParams, $order);
            if ($isConfirmed) {
                $this->markOrderAccepted($order);
            }
        } catch (\Throwable $e) {
            $this->_bamboraLogger->addCheckoutError($signedIncrementId, 'Accept: ' . $e->getMessage());
        }

        $this->messageManager->addSuccessMessage(
            $isConfirmed
                ? __('Thank you. Your payment for order %1 has been received.', $signedIncrementId)
                : __('Thank you. Your payment is being processed.')
        );
        return $this->resultRedirectFactory->create()->setPath('');
    }

    /**
     * Check with the Merchant API that the transaction in the signed parameters matches the order
     *
     * A signed accept URL can be opened again (ex. reloaded or shared), so the answer is cached, and the API
     * is only called once per transaction and order in ACCEPT_TRANSACTION_CACHE_LIFETIME.
     * When the API does not answer, nothing is cached, so the next request checks again.
     *
     * @param array $signedParams
     * @param \Magento\Sales\Model\Order $order
     * @return bool
     */
    protected function isTransactionConfirmed(array $signedParams, $order)
    {
        // Only the values the API check uses are in the key, so a cached answer can not be used for another
        // order, and parameters that are not checked (ex. empty ones) do not create new entries.
        $keyValues = [(string)(int)$order->getId()];
        foreach (['txnid', 'orderid', 'amount', 'currency'] as $key) {
            $keyValues[] = rawurlencode((string)($signedParams[$key] ?? ''));
        }
        $cacheId = 'bambora_accept_transaction_' . hash('sha256', implode('|', $keyValues));
        $cached = $this->_cache->load($cacheId);
        if ($cached === '1' || $cached === '0') {
            return $cached === '1';
        }

        $transactionResponse = null;
        $message = '';
        $isConfirmed = (bool)$this->validateCallbackTransaction($signedParams, $order, $transactionResponse, $message);
        if (!$isConfirmed) {
            $this->_bamboraLogger->addCheckoutError((string)$order->getIncrementId(), 'Accept: ' . $message);
        }
        if (!isset($transactionResponse->meta)) {
            // No answer from the API (ex. a timeout). Merchant::getTransaction() returns null instead of throwing.
            return $isConfirmed;
        }
        $this->_cache->save(
            $isConfirmed ? '1' : '0',
            $cacheId,
            [],
            static::ACCEPT_TRANSACTION_CACHE_LIFETIME
        );
        return $isConfirmed;
    }

    /**
     * Get the order from the parameters signed by Worldline
     *
     * Parameters after the hash are not signed, so they are removed. The accept URL can have other parameters
     * before the parameters Worldline adds, so the hash is checked both for all parameters and for the
     * parameters from txnid.
     *
     * @param array $query
     * @param array $signedParams - Output the signed parameters.
     * @return \Magento\Sales\Model\Order|null
     */
    protected function getSignedOrder(array $query, &$signedParams)
    {
        $signedParams = [];
        $params = $this->_bamboraHelper->getSignedCallbackParams($query);
        if (!is_array($params)) {
            return null;
        }

        $fromTxnid = [];
        foreach ($params as $key => $value) {
            if ($key === 'txnid' || !empty($fromTxnid)) {
                $fromTxnid[$key] = $value;
            }
        }
        $candidates = [$params];
        if (!empty($fromTxnid) && $fromTxnid !== $params) {
            $candidates[] = $fromTxnid;
        }

        foreach ($candidates as $candidate) {
            $order = null;
            $message = '';
            if ($this->validateCallbackParams($candidate, $order, $message)) {
                $signedParams = $candidate;
                return $order;
            }
        }
        return null;
    }

    /**
     * Check that the order is the last order placed in the visitor's checkout session
     *
     * @param \Magento\Sales\Model\Order $order
     * @return bool
     */
    protected function isSessionOrder($order)
    {
        return (bool)$order->getId()
            && (int)$this->_checkoutSession->getLastOrderId() === (int)$order->getId();
    }

    /**
     * Mark the payment of the order as accepted, unless the callback has already processed it
     *
     * The callback is not awaited. If it is processing the order, it saves the payment itself.
     *
     * @param \Magento\Sales\Model\Order $order
     * @return void
     */
    protected function markOrderAccepted($order)
    {
        $incrementId = (string)$order->getIncrementId();
        if (!$this->tryLockOrder($incrementId)) {
            $this->_bamboraLogger->addCheckoutInfo(
                $incrementId,
                'Accept: The order is processed by the callback, so it is not marked as accepted'
            );
            return;
        }

        try {
            // Load the order again, since the callback can have saved the payment after the first load
            $payment = $this->loadFreshOrder((int)$order->getId())->getPayment();
            if (!isset($payment)
                || $payment->getMethod() !== CheckoutPayment::METHOD_CODE
                || !empty($payment->getAdditionalInformation(CheckoutPayment::METHOD_REFERENCE))
            ) {
                return;
            }
            $payment->setAdditionalInformation(BamboraConstants::PAYMENT_STATUS_ACCEPTED, true);
            $this->_paymentRepository->save($payment);
        } finally {
            $this->unlockOrder($incrementId);
        }
    }

    /**
     * Validate the callback
     *
     * Validates the callback parameters and the MD5 hash first. Only then is the transaction
     * fetched from the Merchant API and validated against the callback.
     *
     * @param array $params
     * @param \Bambora\Online\Model\Api\Checkout\Response\Transaction $transactionResponse
     * @param \Magento\Sales\Model\Order $order
     * @param string $message
     * @return bool
     */
    protected function validateCallback(
        $params,
        &$transactionResponse,
        &$order,
        &$message
    ) {
        $validatedOrder = null;
        if (!$this->validateCallbackParams($params, $validatedOrder, $message)) {
            return false;
        }
        $order = $validatedOrder;

        return $this->validateCallbackTransaction(
            $params,
            $order,
            $transactionResponse,
            $message
        );
    }

    /**
     * Validate the callback parameters, the MD5 hash and the Magento order
     *
     * The hash is validated before the order, so an unsigned callback can not be used to find out
     * if an order exists or which payment method it is paid with.
     *
     * @param array $params
     * @param \Magento\Sales\Model\Order $order
     * @param string $message
     * @return bool
     */
    protected function validateCallbackParams($params, &$order, &$message)
    {
        if (empty($params) || !is_array($params)) {
            $message = "No GET parameters supplied to the system";
            return false;
        }

        // All values are concatenated for the MD5 hash, so they must be strings!
        foreach ($params as $key => $value) {
            if (!is_string($value)) {
                $message = "The GET parameter {$key} is not valid";
                return false;
            }
        }

        // Check required parameters exists!
        foreach (['txnid', 'orderid', 'currency', 'hash'] as $key) {
            if (!isset($params[$key]) || $params[$key] === '') {
                $message = "No {$key} was supplied to the system";
                return false;
            }
        }

        // Worldline always adds the hash last. Parameters after the hash are not part of the hash,
        // so they are not accepted! getCallbackParams() removes them first, so this only protects other callers.
        if (array_key_last($params) !== 'hash') {
            $message = "The hash is not the last parameter";
            return false;
        }

        // The amount can be 0, so empty() can not be used!
        if (!isset($params['amount']) || !ctype_digit($params['amount'])) {
            $message = "No valid amount was supplied to the system";
            return false;
        }

        // The transaction id is used in the URL of the Merchant API.
        if (!preg_match('/^[A-Za-z0-9]+$/', $params['txnid'])) {
            $message = "No valid txnid was supplied to the system";
            return false;
        }

        // The MD5 key of the order's store is used. If the order is not found, the current store's key is used.
        $magentoOrder = $this->_getOrderByIncrementId($params['orderid']);
        $orderExists = isset($magentoOrder) && $magentoOrder->getId();
        $storeId = $orderExists
            ? $magentoOrder->getStoreId()
            : $this->_storeManager->getStore()->getId();

        $md5Key = $this->_bamboraHelper->getMd5Key($storeId);
        if ($md5Key === '') {
            $message = "The MD5 key is missing. Please configure it in the module settings.";
            return false;
        }

        // Validate MD5!
        if (!$this->_bamboraHelper->isValidMd5Hash($params, $md5Key)) {
            $message = "Validation failed - Please contact Worldline support";
            return false;
        }

        // Validate Magento order!
        if (!$orderExists) {
            $message = "Could not find order with order id {$params['orderid']}";
            return false;
        }

        $payment = $magentoOrder->getPayment();
        if (!isset($payment)) {
            $message = "The Payment object is null";
            return false;
        }

        if ($payment->getMethod() !== CheckoutPayment::METHOD_CODE) {
            $message = "The order is not paid with Worldline Online Checkout";
            return false;
        }

        $order = $magentoOrder;
        return true;
    }

    /**
     * Get the transaction from the Merchant API and validate that it matches the callback
     *
     * The transaction must have the status approved (compared in lowercase).
     * The callback amount is checked both with and without the surcharge fee,
     * since the authorized amount on the transaction includes the fee.
     *
     * @param array $params
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Api\Checkout\Response\Transaction $transactionResponse
     * @param string $message
     * @return bool
     */
    protected function validateCallbackTransaction(
        $params,
        $order,
        &$transactionResponse,
        &$message
    ) {
        $apiKey = $this->_bamboraHelper->generateCheckoutApiKey(
            $order->getStoreId()
        );
        $merchantApi = $this->_bamboraHelper->getCheckoutModel(
            CheckoutApi::API_MERCHANT
        );
        $transactionResponse = $merchantApi->getTransaction($params['txnid'], $apiKey);

        $apiMessage = "";
        if (!$this->_bamboraHelper->validateCheckoutApiResult(
            $transactionResponse,
            $order->getIncrementId(),
            true,
            $apiMessage
        )) {
            $message = "Transaction is not valid: {$apiMessage}";
            return false;
        }
        $transaction = $transactionResponse->transaction;

        // Validate transaction!
        if (!isset($transaction)
            || empty($transaction->orderid)
            || empty($transaction->currency)
            || empty($transaction->status)
            || !isset($transaction->total)
            || !isset($transaction->total->authorized)
        ) {
            $message = "The transaction is missing order id, currency, status or total";
            return false;
        }

        // Validate status - only an approved transaction completes the order!
        $status = isset($transaction->status) && is_string($transaction->status)
            ? strtolower(trim($transaction->status))
            : '';
        if ($status !== 'approved') {
            $message = "The transaction is not approved (status: " . ($status === '' ? 'none' : $status) . ")";
            return false;
        }

        // Validate order id!
        $transactionOrderId = (string)$transaction->orderid;
        if ($params['orderid'] !== $transactionOrderId
            || (string)$order->getIncrementId() !== $transactionOrderId
        ) {
            $message = "The order id does not match the transaction";
            return false;
        }

        // Validate currency - accept both ISO 4217 alpha-3 (DKK) and numeric-3 (208)!
        $transactionCurrencies = [];
        if (!empty($transaction->currency->code)) {
            $transactionCurrencies[] = strtoupper((string)$transaction->currency->code);
        }
        if (!empty($transaction->currency->number)) {
            $transactionCurrencies[] = (string)$transaction->currency->number;
        }
        if (!in_array(strtoupper($params['currency']), $transactionCurrencies, true)) {
            $message = "The currency does not match the transaction";
            return false;
        }

        // Validate amount in minorunits!
        $amount = (int)$params['amount'];
        $authorized = (int)$transaction->total->authorized;
        $feeAmount = isset($transaction->total->feeamount) ? (int)$transaction->total->feeamount : 0;
        if (!in_array($amount, [$authorized, $authorized - $feeAmount], true)) {
            $message = "The amount does not match the transaction";
            return false;
        }

        return true;
    }

    /**
     * Cancel the order
     *
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    protected function cancelOrder(): \Magento\Framework\Controller\Result\Redirect
    {
        $order = $this->_getOrder();
        if (isset($order) && $order->getId() && $order->getState(
        ) != Order::STATE_CANCELED) {
            $payment = $order->getPayment();
            if (isset($payment) && $payment->getMethod() === CheckoutPayment::METHOD_CODE) {
                $checkoutReference = $payment->getAdditionalInformation(
                    CheckoutPayment::METHOD_REFERENCE
                );
                $paymentStatusAccepted = $payment->getAdditionalInformation(
                    BamboraConstants::PAYMENT_STATUS_ACCEPTED
                );
                if (empty($checkoutReference) && $paymentStatusAccepted != true) {
                    $comment = __('The order was cancelled through the payment window');
                    $orderIncrementId = $order->getIncrementId();
                    $this->_bamboraLogger->addCheckoutInfo(
                        $orderIncrementId,
                        $comment
                    );
                    $order->addCommentToStatusHistory($comment);
                    $order->cancel();

                    //Restore Quote
                    $this->_checkoutSession->restoreQuote();
                } else {
                    $comment = __('Order cancelling attempt avoided');
                    $order->addCommentToStatusHistory($comment);
                }
                $this->_orderRepository->save($order);
            }
        }

        return $this->resultRedirectFactory->create()->setPath('checkout/cart');
    }

    /**
     * Get Payment method instance object
     *
     * @param string $method
     * @return \Magento\Payment\Model\MethodInterface
     */
    protected function _getPaymentMethodInstance($method)
    {
        return $this->_paymentHelper->getMethodInstance($method);
    }

    /**
     * Lock the order, so it is only processed by one request at a time
     *
     * @param string $incrementId
     * @return bool - False if the order is processed by another request.
     */
    protected function lockOrder($incrementId)
    {
        return $this->_lockManager->lock(
            $this->getOrderLockName($incrementId),
            static::ORDER_LOCK_TIMEOUT
        );
    }

    /**
     * Lock the order without waiting for another request that processes it
     *
     * @param string $incrementId
     * @return bool - False if the order is processed by another request.
     */
    protected function tryLockOrder($incrementId)
    {
        return $this->_lockManager->lock($this->getOrderLockName($incrementId), 0);
    }

    /**
     * Unlock the order
     *
     * @param string $incrementId
     * @return void
     */
    protected function unlockOrder($incrementId)
    {
        $this->_lockManager->unlock($this->getOrderLockName($incrementId));
    }

    /**
     * Get the name of the lock for an order
     *
     * @param string $incrementId
     * @return string
     */
    protected function getOrderLockName($incrementId)
    {
        return 'bambora_checkout_order_' . $incrementId;
    }

    /**
     * Process the callback data
     *
     * The authorization is saved first. The steps after it (surcharge, mail and invoice) can not undo it,
     * so if one of them fails, the reason is added to the order as a comment.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethodInstance
     * @param string $txnId
     * @param string $methodReference
     * @param string $ccType
     * @param string $ccNumber
     * @param mixed $feeAmountInMinorUnits
     * @param mixed $minorUnits
     * @param mixed $status
     * @param boolean $isInstantCapture
     * @param \Magento\Sales\Model\Order\Payment|null $payment
     * @param int $fraudStatus
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    protected function _processCallbackData(
        $order,
        $paymentMethodInstance,
        $txnId,
        $methodReference,
        $ccType,
        $ccNumber,
        $feeAmountInMinorUnits,
        $minorUnits,
        $status,
        $isInstantCapture,
        $payment = null,
        $fraudStatus = 0
    ) {
        $storeId = $order->getStoreId();
        $this->updatePaymentData(
            $order,
            $txnId,
            $methodReference,
            $ccType,
            $ccNumber,
            $paymentMethodInstance,
            $status,
            $isInstantCapture,
            $fraudStatus
        );

        if ($paymentMethodInstance->getConfigData(
            BamboraConstants::ADD_SURCHARGE_TO_PAYMENT,
            $storeId
        ) == 1 && $feeAmountInMinorUnits > 0) {
            try {
                $this->addSurchargeToOrder(
                    $order,
                    $feeAmountInMinorUnits,
                    $minorUnits,
                    $ccType,
                    $paymentMethodInstance
                );
            } catch (\Exception $ex) {
                $this->addOrderErrorComment(
                    $order,
                    __('The surcharge fee could not be added to the order - Reason: %1', $ex->getMessage())
                );
            }
        }

        if (!$order->getEmailSent() && $paymentMethodInstance->getConfigData(
            BamboraConstants::SEND_MAIL_ORDER_CONFIRMATION,
            $storeId
        ) == 1) {
            $this->sendOrderEmail($order);
        }
        if ($isInstantCapture) {
            $this->createInvoice($order, $paymentMethodInstance, false);
        }
        if (!$isInstantCapture && $paymentMethodInstance->getConfigData(
            BamboraConstants::INSTANT_INVOICE,
            $storeId
        ) == 1) {
            $this->createInvoice($order, $paymentMethodInstance, true);
        }
    }

    /**
     * Add an error comment to the order and log it
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string|\Magento\Framework\Phrase $comment
     * @return void
     */
    protected function addOrderErrorComment($order, $comment)
    {
        $this->_bamboraLogger->addCheckoutError($order->getIncrementId(), (string)$comment);
        try {
            $history = $order->addCommentToStatusHistory($comment);
            $history->setIsCustomerNotified(0);
            $this->_orderRepository->save($order);
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError($order->getIncrementId(), $ex->getMessage());
        }
    }

    /**
     * Update the order and payment informations
     *
     * The payment is saved together with the order, so the authorization is either saved completely or not at all.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string $txnId
     * @param string $methodReference
     * @param string $ccType
     * @param string $ccNumber
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethodInstance
     * @param mixed $status
     * @param boolean $isInstantCapture
     * @param mixed $fraudStatus
     * @return void
     */
    public function updatePaymentData(
        $order,
        $txnId,
        $methodReference,
        $ccType,
        $ccNumber,
        $paymentMethodInstance,
        $status,
        $isInstantCapture,
        $fraudStatus
    ) {
        $this->savePaymentData(
            $order,
            $txnId,
            $methodReference,
            $ccType,
            $ccNumber,
            $paymentMethodInstance,
            $status,
            $isInstantCapture,
            $fraudStatus,
            null
        );
    }

    /**
     * Save the authorization on the order and the payment, and optionally put the order on hold
     *
     * When a hold note is given, the order is put on hold in the same save. A cancelled order, that is not
     * un-cancelled, can not be set to processing first, since Magento would then close it.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string $txnId
     * @param string $methodReference
     * @param string $ccType
     * @param string $ccNumber
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethodInstance
     * @param mixed $status
     * @param boolean $isInstantCapture
     * @param mixed $fraudStatus
     * @param string|null $holdNote - Put the order on hold with this note.
     * @return void
     */
    protected function savePaymentData(
        $order,
        $txnId,
        $methodReference,
        $ccType,
        $ccNumber,
        $paymentMethodInstance,
        $status,
        $isInstantCapture,
        $fraudStatus,
        $holdNote
    ) {
        $payment = $order->getPayment();
        $payment->setTransactionId($txnId);
        $payment->setIsTransactionClosed(false);
        $payment->setAdditionalInformation($methodReference, $txnId);
        $transactionComment = __('Payment authorization was a success.');
        if ($fraudStatus == 1) {
            $payment->setIsFraudDetected(true);
            $order->setStatus(Order::STATUS_FRAUD);
            $transactionComment = __('Fraud was detected on the payment');
        } else {
            $order->setStatus($status);
        }
        $storeId = $order->getStoreId();
        $orderCurrentState = $order->getState();
        if ($orderCurrentState === Order::STATE_CANCELED && $paymentMethodInstance->getConfigData(
            BamboraConstants::UNCANCEL_ORDER_LINES,
            $storeId
        ) == 1) {
            $this->unCancelOrderItems($order);
        }

        if ($holdNote !== null) {
            $isCanceled = $order->getState() === Order::STATE_CANCELED;
            $orderConfig = $order->getConfig();
            $order->setHoldBeforeState($isCanceled ? Order::STATE_CANCELED : Order::STATE_PROCESSING);
            $order->setHoldBeforeStatus(
                $isCanceled ? $orderConfig->getStateDefaultStatus(Order::STATE_CANCELED) : $order->getStatus()
            );
            $order->setState(Order::STATE_HOLDED);
            $order->setStatus($orderConfig->getStateDefaultStatus(Order::STATE_HOLDED));
            $order->addCommentToStatusHistory($holdNote);
        } else {
            $order->setState(Order::STATE_PROCESSING);
        }
        $transaction = $payment->addTransaction(Transaction::TYPE_AUTH);
        $payment->addTransactionCommentsToOrder(
            $transaction,
            $transactionComment
        );
        $payment->setCcType($ccType);
        $payment->setCcNumberEnc($ccNumber);

        $payment->setAdditionalInformation(
            BamboraConstants::INSTANT_CAPTURE,
            $isInstantCapture
        );

        // The order saves the payment in the same database transaction.
        $this->_orderRepository->save($order);
    }

    /**
     * Un-Cancel order lines
     *
     * The children of configurable products are not cancelled themselves, so their quantity
     * is calculated from the parent. The quantities are added up per product.
     *
     * @param \Magento\Sales\Model\Order $order
     */
    public function unCancelOrderItems($order)
    {
        try {
            $productStockQty = [];
            $skuQty = [];
            $addQty = function ($item, $qty) use (&$productStockQty, &$skuQty) {
                if ($qty <= 0) {
                    return;
                }
                $productId = $item->getProductId();
                $productStockQty[$productId] = ($productStockQty[$productId] ?? 0) + $qty;
                $sku = (string)$item->getSku();
                $skuQty[$sku] = ($skuQty[$sku] ?? 0) + $qty;
            };

            foreach ($order->getAllVisibleItems() as $item) {
                $itemQtyCanceled = (float)$item->getQtyCanceled();
                $children = $item->getChildrenItems();
                if (!empty($children)) {
                    foreach ($children as $child) {
                        $childQty = (float)$child->getQtyCanceled();
                        if ($childQty <= 0 && (float)$item->getQtyOrdered() > 0) {
                            $childQty = $itemQtyCanceled * (float)$child->getQtyOrdered()
                                / (float)$item->getQtyOrdered();
                        }
                        $addQty($child, $childQty);
                        $child->setQtyCanceled(0);
                        $child->setTaxCanceled(0);
                        $child->setDiscountTaxCompensationCanceled(0);
                    }
                } else {
                    $addQty($item, $itemQtyCanceled);
                }
                $item->setQtyCanceled(0);
                $item->setTaxCanceled(0);
                $item->setDiscountTaxCompensationCanceled(0);
            }
            $this->_eventManager->dispatch(
                'sales_order_manage_inventory',
                [
                    'order' => $order,
                    'product_qty' => $productStockQty,
                    'sku_qty' => $skuQty
                ]
            );
            $order->setSubtotalCanceled(0);
            $order->setBaseSubtotalCanceled(0);
            $order->setTaxCanceled(0);
            $order->setBaseTaxCanceled(0);
            $order->setShippingCanceled(0);
            $order->setBaseShippingCanceled(0);
            $order->setDiscountCanceled(0);
            $order->setBaseDiscountCanceled(0);
            $order->setTotalCanceled(0);
            $order->setBaseTotalCanceled(0);
            $comment = __('The order was un-canceled by the Worldline Online Checkout Callback');
            $order->addCommentToStatusHistory($comment, false);
            $this->_orderRepository->save($order);
            $this->_bamboraLogger->addCheckoutInfo($order->getIncrementId(), $comment);
        } catch (\Exception $ex) {
            $comment = __('The order could not be un-canceled - Reason:') . $ex->getMessage();
            $order->addCommentToStatusHistory($comment, false);
            $this->_orderRepository->save($order);
            $this->_bamboraLogger->addCheckoutInfo($order->getIncrementId(), $comment);
        }
    }

    /**
     * Add Surcharge to the order
     *
     * @param \Magento\Sales\Model\Order $order
     * @param mixed $feeAmountInMinorunits
     * @param mixed $minorunits
     * @param mixed $ccType
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethodInstance
     * @return void
     */
    public function addSurchargeToOrder(
        $order,
        $feeAmountInMinorunits,
        $minorunits,
        $ccType,
        $paymentMethodInstance
    ) {
        foreach ($order->getAllItems() as $item) {
            if ($item->getSku() === BamboraConstants::BAMBORA_SURCHARGE) {
                return;
            }
        }

        $baseFeeAmount = $this->_bamboraHelper->convertPriceFromMinorunits(
            $feeAmountInMinorunits,
            $minorunits
        );
        $feeAmount = $order->getStore()->getBaseCurrency()->convert(
            $baseFeeAmount,
            $order->getOrderCurrencyCode()
        );
        $text = $ccType . ' - ' . __('Surcharge fee');
        $storeId = $order->getStoreId();

        if ($paymentMethodInstance->getConfigData(
            BamboraConstants::SURCHARGE_MODE,
            $storeId
        ) === BamboraConstants::SURCHARGE_ORDER_LINE) {
            $feeItem = $this->_bamboraHelper->createSurchargeItem(
                $baseFeeAmount,
                $feeAmount,
                $storeId,
                $order->getId(),
                $text
            );
            $order->addItem($feeItem);
            $order->setBaseSubtotal($order->getBaseSubtotal() + $baseFeeAmount);
            $order->setBaseSubtotalInclTax(
                $order->getBaseSubtotalInclTax() + $baseFeeAmount
            );
            $order->setSubtotal($order->getSubtotal() + $feeAmount);
            $order->setSubtotalInclTax(
                $order->getSubtotalInclTax() + $feeAmount
            );
        } else {
            //Add fee to shipment
            $order->setBaseShippingAmount(
                $order->getBaseShippingAmount() + $baseFeeAmount
            );
            $order->setBaseShippingInclTax(
                $order->getBaseShippingInclTax() + $baseFeeAmount
            );
            $order->setShippingAmount($order->getShippingAmount() + $feeAmount);
            $order->setShippingInclTax(
                $order->getShippingInclTax() + $feeAmount
            );
        }

        $order->setBaseGrandTotal($order->getBaseGrandTotal() + $baseFeeAmount);
        $order->setGrandTotal($order->getGrandTotal() + $feeAmount);

        $feeMessage = $text . ' ' . __('added to order');
        $order->addCommentToStatusHistory($feeMessage);
        $this->_orderRepository->save($order);
    }

    /**
     * Send the orderconfirmation mail to the customer
     *
     * @param \Magento\Sales\Model\Order $order
     * @return void
     */
    public function sendOrderEmail($order)
    {
        try {
            $this->_orderSender->send($order);
            $history = $order->addCommentToStatusHistory(
                __("Notified customer about order #%1", $order->getIncrementId())
            );
            $history->setIsCustomerNotified(1);
            $this->_statusHistoryRepository->save($history);
        } catch (\Exception $ex) {
            $history = $order->addCommentToStatusHistory(
                __(
                    "Could not send order confirmation for order #%1",
                    $order->getIncrementId()
                )
            );
            $history->setIsCustomerNotified(0);
            $this->_statusHistoryRepository->save($history);
        }
    }

    /**
     * Create an invoice
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethodInstance
     * @param bool $isOnlineCapture
     * @return void
     */
    public function createInvoice(
        $order,
        $paymentMethodInstance,
        $isOnlineCapture = true
    ) {
        try {
            if ($order->canInvoice()) {
                $invoice = $order->prepareInvoice();

                if ($isOnlineCapture) {
                    $invoice->setRequestedCaptureCase(
                        \Magento\Sales\Model\Order\Invoice::CAPTURE_ONLINE
                    );
                } else {
                    $invoice->setRequestedCaptureCase(
                        \Magento\Sales\Model\Order\Invoice::CAPTURE_OFFLINE
                    );
                }

                $invoice->register();
                $this->_dbTransactionFactory->create()
                    ->addObject($invoice)
                    ->addObject($invoice->getOrder())
                    ->save();

                if ($paymentMethodInstance->getConfigData(
                    BamboraConstants::INSTANT_INVOICE_MAIL,
                    $order->getStoreId()
                ) == 1) {
                    $invoice->setEmailSent(1);
                    $this->_invoiceSender->send($invoice);
                    $history = $order->addCommentToStatusHistory(
                        __("Notified customer about invoice #%1", $invoice->getIncrementId())
                    );
                    $history->setIsCustomerNotified(1);
                    $this->_statusHistoryRepository->save($history);
                }
            }
        } catch (\Exception $ex) {
            $history = $order->addCommentToStatusHistory(
                __(
                    "Could not create or Capture the Invoice for order #%1 - Reason: %2",
                    $order->getIncrementId(),
                    $ex->getMessage()
                )
            );
            $history->setIsCustomerNotified(0);
            $this->_statusHistoryRepository->save($history);
        }
    }

    /**
     * Log Error
     *
     * @param string $paymentMethod
     * @param mixed $id
     * @param mixed $errorMessage
     */
    protected function _logError($paymentMethod, $id, $errorMessage)
    {
        if ($paymentMethod === CheckoutPayment::METHOD_CODE) {
            $this->_bamboraLogger->addCheckoutError($id, $errorMessage);
        } else {
            $this->_bamboraLogger->addCommonError($id, $errorMessage);
        }
    }

    /**
     * Mask the parameters that must not be written to the log
     *
     * @param array $params
     * @return array
     */
    protected function maskParamsForLog($params)
    {
        if (!is_array($params)) {
            return [];
        }
        foreach (['hash'] as $key) {
            if (isset($params[$key])) {
                $params[$key] = '***';
            }
        }
        return $params;
    }

    /**
     * Get Callback Response
     *
     * @param mixed $statusCode
     * @param mixed $message
     * @param mixed $id
     * @return mixed
     */
    protected function _createCallbackResult($statusCode, $message, $id)
    {
        $result = $this->_resultJsonFactory->create();
        $result->setHttpResponseCode($statusCode);

        $result->setData(
            [
                'id' => $id,
                'message' => $message
            ]
        );

        return $result;
    }
}
