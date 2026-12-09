<?php
namespace Bambora\Online\Controller\Checkout;

use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Model\PaymentLogos;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Webapi\Exception;
use Magento\Framework\Webapi\Response;

class Callback extends \Bambora\Online\Controller\AbstractActionController implements HttpGetActionInterface
{
    /**
     * @var \Magento\Framework\Controller\Result\Json
     */
    protected $_callbackResult;

    /**
     * Callback Action
     *
     * Worldline calls the callback server to server. The parameters are signed with the MD5 key
     * and validated, together with the transaction from the Merchant API, before they are used.
     * The order is locked while the callback is processed, so the same payment is only processed once.
     */
    public function execute()
    {
        $params = $this->getCallbackParams();
        $order = null;
        $transactionResponse = null;
        $message = "";
        $errorMessage = "";
        $responseCode = Exception::HTTP_BAD_REQUEST;
        try {
            if ($this->validateCallback(
                $params,
                $transactionResponse,
                $order,
                $message
            )) {
                $incrementId = $order->getIncrementId();
                if (!$this->lockOrder($incrementId)) {
                    $message = "Callback Failed: The order is processed by another request";
                    $responseCode = Exception::HTTP_INTERNAL_ERROR;
                } else {
                    try {
                        // Load the order again, since another callback may have processed it while this one waited.
                        $order = $this->loadFreshOrder((int)$order->getId());
                        $message = $this->processCallback(
                            $transactionResponse,
                            $order,
                            $responseCode
                        );
                    } finally {
                        $this->unlockOrder($incrementId);
                    }
                }
                $errorMessage = $message;
            } else {
                $message = "Callback Failed: {$message}";
                $errorMessage = $message;
            }
        } catch (\Throwable $ex) {
            $message = "Callback Failed: An internal error occurred - see log for more information";
            $errorMessage = "Callback Failed: " . $ex->getMessage();
            $responseCode = Exception::HTTP_INTERNAL_ERROR;
        }

        // The order is only set when the callback is signed with the MD5 key,
        // so unsigned callbacks can not add comments to an order.
        $id = isset($order) ? $order->getIncrementId() : 0;
        $callBackResult = $this->_createCallbackResult($responseCode, $message, $id);
        if ($responseCode !== Response::HTTP_OK) {
            $this->_logError(
                CheckoutPayment::METHOD_CODE,
                $id,
                "{$errorMessage} - GET params: ?" . http_build_query($this->maskParamsForLog($params))
            );
            if (isset($order)) {
                $this->addCallbackErrorComment($order, $message);
            }
        }

        return $callBackResult;
    }

    /**
     * Add the callback error to the order
     *
     * The order is loaded again, so changes from a failed callback, that are only in memory, are not saved.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string $message
     * @return void
     */
    protected function addCallbackErrorComment($order, $message)
    {
        try {
            $savedOrder = $this->loadFreshOrder((int)$order->getId());
            if ($savedOrder->getId()) {
                $savedOrder->addCommentToStatusHistory($message);
                $this->_orderRepository->save($savedOrder);
            }
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError($order->getIncrementId(), $ex->getMessage());
        }
    }

    /**
     * Get the callback parameters
     *
     * Only the GET parameters are used, since they are the ones signed by Worldline. Parameters after
     * the hash are not signed (ex. added by a rewrite rule at the hosting), so they are removed.
     *
     * @return array
     */
    protected function getCallbackParams()
    {
        $unsignedKeys = [];
        $params = $this->_bamboraHelper->getSignedCallbackParams($this->getQueryParams(), $unsignedKeys);
        if (!empty($unsignedKeys)) {
            // The values are not validated yet, so only safe characters are logged.
            $safe = static function ($value) {
                return substr((string)preg_replace('/[^A-Za-z0-9_\-\[\]]/', '?', (string)$value), 0, 64);
            };
            $orderId = is_string($params['orderid'] ?? null) ? $safe($params['orderid']) : '';
            $this->_bamboraLogger->addCheckoutInfo(
                $orderId,
                'Callback - ignored parameters after the hash, they are not signed: '
                . implode(', ', array_map($safe, $unsignedKeys))
            );
        }

        return $params;
    }

    /**
     * Process the callback from Bambora
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Transaction $transactionResponse
     * @param \Magento\Sales\Model\Order $order
     * @param int $responseCode
     * @return string
     */
    protected function processCallback($transactionResponse, $order, &$responseCode)
    {
        $transaction = $transactionResponse->transaction;
        $bamboraTransactionId = $transaction->id;
        $payment = $order->getPayment();
        $storeId = $order->getStoreId();

        $pspReference = $payment->getAdditionalInformation(
            CheckoutPayment::METHOD_REFERENCE
        );
        if (!empty($pspReference)) {
            $responseCode = Response::HTTP_OK;
            return 'Callback Success - Order already created';
        }

        try {
            $paymentMethod = $this->_getPaymentMethodInstance(
                $payment->getMethod()
            );
            $isInstantCapture = (int)$transaction->total->authorized - (int)$transaction->total->captured === 0;
            $paymentTypeDisplayName = "N/A";
            $paymentTypeAccountNumber = "";
            if (is_array($transaction->information->paymenttypes)
                && count($transaction->information->paymenttypes) > 0
            ) {
                $paymentTypeDisplayName = $transaction->information->paymenttypes[0]->displayName;
            }
            if (is_array($transaction->information->primaryAccountnumbers)
                && count($transaction->information->primaryAccountnumbers) > 0
            ) {
                $paymentTypeAccountNumber = $transaction->information->primaryAccountnumbers[0]->number;
            }
            // Saved together with the order, so the payment information can show the logos.
            $payment->setAdditionalInformation(
                PaymentLogos::ADDITIONAL_INFORMATION_KEY,
                PaymentLogos::fromTransaction($transaction)
            );
            $orderStatus = $this->_bamboraHelper->getBamboraCheckoutConfigData(
                BamboraConstants::ORDER_STATUS,
                $storeId
            );

            $holdNote = "";
            if ($this->isAmountMismatch($order, $transaction, $holdNote)) {
                $this->holdOrderOnAmountMismatch(
                    $order,
                    $paymentMethod,
                    $bamboraTransactionId,
                    $paymentTypeDisplayName,
                    $paymentTypeAccountNumber,
                    $isInstantCapture,
                    $holdNote
                );
                $message = 'Callback Success - Order on hold - amount mismatch';
            } elseif ($this->isPaidAfterCancel($order, $paymentMethod, $transaction, $holdNote)) {
                $this->holdOrder(
                    $order,
                    $paymentMethod,
                    $bamboraTransactionId,
                    $paymentTypeDisplayName,
                    $paymentTypeAccountNumber,
                    $isInstantCapture,
                    $holdNote
                );
                $message = 'Callback Success - Order on hold - the order was cancelled';
            } else {
                $this->_processCallbackData(
                    $order,
                    $paymentMethod,
                    $bamboraTransactionId,
                    CheckoutPayment::METHOD_REFERENCE,
                    $paymentTypeDisplayName,
                    $paymentTypeAccountNumber,
                    $transaction->total->feeamount,
                    $transaction->currency->minorunits,
                    $orderStatus,
                    $isInstantCapture,
                    $payment
                );

                $message = 'Callback Success - Order created';
            }
            $responseCode = Response::HTTP_OK;
        } catch (\Exception $ex) {
            // The authorization is saved together with the order, so nothing is saved when it fails,
            // and Worldline calls again.
            $message = "Callback Failed - " . $ex->getMessage();
            $responseCode = Exception::HTTP_INTERNAL_ERROR;
        }

        return $message;
    }

    /**
     * Validate the authorized amount and the currency of the transaction against the order
     *
     * Extension point: add an after plugin on this method that returns false
     * to turn off the validation of the authorized amount and currency against the order.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @return bool
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function isCallbackAmountValidationEnabled($order, $transaction)
    {
        return true;
    }

    /**
     * Check if the authorized amount or the currency of the transaction does not match the order
     *
     * The callback is signed by Worldline, but the amount is compared with the order as well,
     * so a payment for another amount is not accepted automatically.
     * The authorized amount includes the surcharge fee, so the amount is accepted both with and without the fee.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @param string $note - Output order note when the amount does not match.
     * @return bool - True if the transaction does not match the order.
     */
    protected function isAmountMismatch($order, $transaction, &$note)
    {
        if (!$this->isCallbackAmountValidationEnabled($order, $transaction)) {
            return false;
        }

        // The payment request is created with the base currency and the base total due.
        $orderCurrency = strtoupper((string)$order->getBaseCurrencyCode());
        $minorunits = $this->_bamboraHelper->getCurrencyMinorunits($orderCurrency);
        $roundingMode = $this->_bamboraHelper->getBamboraCheckoutConfigData(
            BamboraConstants::ROUNDING_MODE,
            $order->getStoreId()
        );
        $orderTotal = (int)$this->_bamboraHelper->convertPriceToMinorunits(
            $order->getBaseTotalDue(),
            $minorunits,
            $roundingMode
        );
        $authorized = (int)$transaction->total->authorized;
        $feeAmount = isset($transaction->total->feeamount) ? (int)$transaction->total->feeamount : 0;
        $transactionCurrency = !empty($transaction->currency->code)
            ? strtoupper((string)$transaction->currency->code)
            : $orderCurrency;

        if ($orderCurrency === $transactionCurrency
            && in_array($orderTotal, [$authorized, $authorized - $feeAmount], true)
        ) {
            return false;
        }

        $note = (string)__(
            // phpcs:ignore Generic.Files.LineLength.TooLong -- translation key
            'Worldline Online Checkout payment with transaction id %1 was not accepted automatically: the authorized amount %2 does not match the order total %3. Check the payment before you process the order.',
            $transaction->id,
            $this->formatMinorunits($authorized, $minorunits) . " {$transactionCurrency}",
            $this->formatMinorunits($orderTotal, $minorunits) . " {$orderCurrency}"
        );

        return true;
    }

    /**
     * Check if the payment is for an order that is cancelled, and the order lines are not un-cancelled
     *
     * This happens when the customer cancels in the payment window, or the order is cancelled in Magento,
     * and the payment is completed afterwards. The order lines, totals and stock are still cancelled,
     * so the order must be checked by the merchant.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethod
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @param string $note - Output order note when the order is cancelled.
     * @return bool
     */
    protected function isPaidAfterCancel($order, $paymentMethod, $transaction, &$note)
    {
        if ($order->getState() !== \Magento\Sales\Model\Order::STATE_CANCELED) {
            return false;
        }
        if ($paymentMethod->getConfigData(BamboraConstants::UNCANCEL_ORDER_LINES, $order->getStoreId()) == 1) {
            return false;
        }

        $note = (string)__(
            // phpcs:ignore Generic.Files.LineLength.TooLong -- translation key
            'Worldline Online Checkout payment with transaction id %1 was received for a cancelled order. The order lines are still cancelled. Check the order, and void or keep the payment in the Worldline administration.',
            $transaction->id
        );
        return true;
    }

    /**
     * Format an amount in minorunits for an order note. Ex. 3900 => 39.00
     *
     * @param int $amount
     * @param int $minorunits
     * @return string
     */
    protected function formatMinorunits($amount, $minorunits)
    {
        return number_format(
            (float)$this->_bamboraHelper->convertPriceFromMinorunits($amount, $minorunits),
            (int)$minorunits,
            '.',
            ''
        );
    }

    /**
     * Put the order on hold, because the transaction does not match the order
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethod
     * @param string $bamboraTransactionId
     * @param string $paymentTypeDisplayName
     * @param string $paymentTypeAccountNumber
     * @param bool $isInstantCapture
     * @param string $note
     * @return void
     */
    protected function holdOrderOnAmountMismatch(
        $order,
        $paymentMethod,
        $bamboraTransactionId,
        $paymentTypeDisplayName,
        $paymentTypeAccountNumber,
        $isInstantCapture,
        $note
    ) {
        $this->holdOrder(
            $order,
            $paymentMethod,
            $bamboraTransactionId,
            $paymentTypeDisplayName,
            $paymentTypeAccountNumber,
            $isInstantCapture,
            $note
        );
    }

    /**
     * Save the transaction on the order and put the order on hold
     *
     * The transaction is stored on the order, so it is shown in the order administration
     * where it can be captured or voided. The order is not invoiced, no surcharge is added
     * and no order confirmation is sent.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param \Bambora\Online\Model\Method\AbstractPayment $paymentMethod
     * @param string $bamboraTransactionId
     * @param string $paymentTypeDisplayName
     * @param string $paymentTypeAccountNumber
     * @param bool $isInstantCapture
     * @param string $note
     * @return void
     */
    protected function holdOrder(
        $order,
        $paymentMethod,
        $bamboraTransactionId,
        $paymentTypeDisplayName,
        $paymentTypeAccountNumber,
        $isInstantCapture,
        $note
    ) {
        $this->_bamboraLogger->addCheckoutError($order->getIncrementId(), $note);

        $this->savePaymentData(
            $order,
            $bamboraTransactionId,
            CheckoutPayment::METHOD_REFERENCE,
            $paymentTypeDisplayName,
            $paymentTypeAccountNumber,
            $paymentMethod,
            $this->_bamboraHelper->getBamboraCheckoutConfigData(
                BamboraConstants::ORDER_STATUS,
                $order->getStoreId()
            ),
            $isInstantCapture,
            0,
            $note
        );
    }
}
