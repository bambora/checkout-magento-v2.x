<?php
namespace Bambora\Online\Block\Adminhtml\Sales\Order\View;

use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Bambora\Online\Helper\BamboraConstants;

class PaymentInfo extends \Magento\Backend\Block\Template
{
    /**
     * @var \Magento\Framework\Registry
     */
    protected $_registry;

    /**
     * @var \Magento\Framework\Pricing\Helper\Data
     */
    protected $_priceHelper;

    /**
     * @var \Bambora\Online\Helper\Data
     */
    protected $_bamboraHelper;

    /**
     * @var \Bambora\Online\Logger\BamboraLogger
     */
    protected $_bamboraLogger;

    /**
     * @var array|null
     */
    private $transactionResult;

    /**
     * @var array|null
     */
    private $historyResult;

    /**
     * PaymentInfo constructor.
     *
     * @param \Magento\Backend\Block\Template\Context $context
     * @param \Magento\Framework\Registry $registry
     * @param \Magento\Framework\Pricing\Helper\Data $priceHelper
     * @param \Bambora\Online\Helper\Data $bamboraHelper
     * @param \Bambora\Online\Logger\BamboraLogger $bamboraLogger
     * @param array $data
     */
    public function __construct(
        \Magento\Backend\Block\Template\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Pricing\Helper\Data $priceHelper,
        \Bambora\Online\Helper\Data $bamboraHelper,
        \Bambora\Online\Logger\BamboraLogger $bamboraLogger,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->_registry = $registry;
        $this->_priceHelper = $priceHelper;
        $this->_bamboraHelper = $bamboraHelper;
        $this->_bamboraLogger = $bamboraLogger;
    }

    /**
     * Prepare HTML output
     *
     * @return string
     */
    protected function _toHtml()
    {
        return $this->getOrder()->getPayment()->getMethod() === CheckoutPayment::METHOD_CODE ? parent::_toHtml() : '';
    }

    /**
     * Get Current Order
     *
     * @return \Magento\Sales\Model\Order
     */
    public function getOrder()
    {
        return $this->_registry->registry('current_order');
    }

    /**
     * Fetch the Worldline transaction of the order
     *
     * @return array{transaction: object|null, error: string|null}
     */
    public function getTransactionResult()
    {
        if ($this->transactionResult !== null) {
            return $this->transactionResult;
        }

        $transactionId = '';
        $result = ['transaction' => null, 'error' => (string)__('Can not display transaction information')];
        try {
            $order = $this->getOrder();
            $storeId = $order->getStoreId();
            $payment = $order->getPayment();
            $checkoutMethod = $payment->getMethodInstance();
            if ($payment->getMethod() === CheckoutPayment::METHOD_CODE && isset($checkoutMethod)) {
                $transactionId = $payment->getAdditionalInformation($checkoutMethod::METHOD_REFERENCE);
                if (!empty($transactionId)) {
                    $message = "";
                    $transaction = $checkoutMethod->getTransaction($transactionId, $storeId, $message);

                    if (isset($transaction)) {
                        $result = ['transaction' => $transaction, 'error' => null];
                    } elseif ($checkoutMethod->getConfigData(BamboraConstants::REMOTE_INTERFACE, $storeId) == 0) {
                        $result['error'] .= ' '
                            . __('Please enable remote payment processing from the module configuration');
                    } else {
                        $result['error'] .= ': ' . $message;
                    }
                }
            }
        } catch (\Exception $ex) {
            $errorMessage = $ex->getMessage();
            $result['error'] = (string)__(
                'An error occurred while fetching the transaction information. '
                . 'Please see the Bambora log file for more information.'
            );
            $this->_bamboraLogger->addCommonError(
                $transactionId,
                "An error occurred while fetching the transaction information. Error: {$errorMessage}"
            );
        }

        return $this->transactionResult = $result;
    }

    /**
     * Get the amounts of the transaction, formatted
     *
     * The surcharge fee is part of the authorized amount, so it is shown as a note on that amount,
     * like the payment window shows it, instead of as an amount of its own.
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @return array<int, array{label: string, amount: string, zero: bool, note: string|null}>
     */
    public function getTransactionAmounts($transaction)
    {
        $minorUnits = $transaction->currency->minorunits;
        $feeAmount = (int)$transaction->total->feeamount;
        $feeNote = $feeAmount > 0
            ? (string)__('incl. %1 fee', $this->formatMinorUnits($feeAmount, $minorUnits))
            : null;
        $amounts = [
            [__('Authorized amount'), $transaction->total->authorized, $feeNote],
            [__('Captured'), $transaction->total->captured, null],
            [__('Refunded'), $transaction->total->credited, null],
        ];

        return array_map(
            function ($amount) use ($minorUnits) {
                return [
                    'label' => (string)$amount[0],
                    'amount' => $this->formatMinorUnits($amount[1], $minorUnits),
                    'zero' => (int)$amount[1] === 0,
                    'note' => $amount[2],
                ];
            },
            $amounts
        );
    }

    /**
     * Get the url of the Worldline logo shown in the header of the panel
     *
     * @return string
     */
    public function getWorldlineLogoUrl()
    {
        try {
            return (string)$this->getOrder()->getPayment()->getMethodInstance()->getCheckoutIconUrl();
        } catch (\Exception $ex) {
            return '';
        }
    }

    /**
     * Get the details of the transaction
     *
     * The payment type, card number and transaction ID are left out, since the payment information
     * of the order already shows them, together with the logo of the payment type.
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\Transaction $transaction
     * @return array<int, array{label: string, value: string}> Plain text values
     */
    public function getTransactionDetails($transaction)
    {
        $information = $transaction->information;
        $details = [];
        $add = function ($label, $value) use (&$details) {
            $details[] = ['label' => (string)$label, 'value' => (string)$value];
        };

        if (!empty($information->acquirerReferences) && is_array($information->acquirerReferences)) {
            $add(__('Acquirer Reference'), $information->acquirerReferences[0]->reference);
        }
        $add(__('Transaction date'), $this->formatDate($transaction->createdDate, \IntlDateFormatter::SHORT, true));
        if (!empty($information->acquirers) && is_array($information->acquirers)) {
            $add(__('Acquirer'), str_replace('CollectorBank', 'Walley', (string)$information->acquirers[0]->name));
        }
        if (!empty($information->ecis) && is_array($information->ecis)) {
            $add(__('ECI'), $this->getLowestECI($information->ecis));
        }
        if (!empty($information->exemptions) && is_array($information->exemptions)) {
            $add(__('Exemption'), $this->getDistinctExemptions($information->exemptions));
        }
        $add(__('Status'), $this->checkoutStatus($transaction->status));

        return $details;
    }

    /**
     * Get the history of operations on the transaction
     *
     * @return array{entries: array<int, array>, error: string|null}
     */
    public function getTransactionHistory()
    {
        if ($this->historyResult !== null) {
            return $this->historyResult;
        }

        $transactionId = '';
        $result = ['entries' => [], 'error' => null];
        try {
            $order = $this->getOrder();
            $storeId = $order->getStoreId();
            $payment = $order->getPayment();
            $checkoutMethod = $payment->getMethodInstance();
            if ($payment->getMethod() === CheckoutPayment::METHOD_CODE && isset($checkoutMethod)) {
                $transactionId = $payment->getAdditionalInformation($checkoutMethod::METHOD_REFERENCE);
                if (!empty($transactionId)) {
                    $message = "";
                    $operations = $checkoutMethod->getTransactionOperations($transactionId, $storeId, $message);
                    if (!empty($operations)) {
                        $this->collectHistoryEntries($operations, $storeId, $checkoutMethod, $result['entries']);
                    }
                }
            }
        } catch (\Exception $ex) {
            $errorMessage = $ex->getMessage();
            $result['error'] = (string)__(
                'An error occurred while fetching the transaction history. '
                . 'Please see the Bambora log file for more information.'
            );
            $this->_bamboraLogger->addCommonError(
                $transactionId,
                "An error occurred while fetching the transaction history. Error: {$errorMessage}"
            );
        }

        return $this->historyResult = $result;
    }

    /**
     * Flatten the (nested) transaction operations into history entries
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Models\TransactionOperation[] $operations
     * @param string|int $storeId
     * @param mixed $checkoutMethod
     * @param array $entries
     * @return void
     */
    private function collectHistoryEntries($operations, $storeId, $checkoutMethod, array &$entries)
    {
        foreach ($operations as $operation) {
            $eventInfo = $this->getEventText($operation);

            if (!empty($eventInfo['description'])) {
                $approved = $operation->status == 'approved';
                $amount = $this->_bamboraHelper->convertPriceFromMinorunits(
                    $operation->amount,
                    $operation->currency->minorunits
                );
                $entries[] = [
                    'date' => (string)$this->formatDate($operation->createddate, \IntlDateFormatter::SHORT, true),
                    'title' => $this->cleanEventText($eventInfo['title']),
                    'description' => $this->cleanEventText($eventInfo['description']),
                    'amount' => $amount > 0 ? $this->_priceHelper->currency($amount, true, false) : null,
                    'failed' => !$approved,
                    'error' => $approved
                        ? ''
                        : $this->cleanEventText($this->getEventExtra($operation, $storeId, $checkoutMethod)),
                ];
            }

            if (!empty($operation->transactionoperations)) {
                $this->collectHistoryEntries($operation->transactionoperations, $storeId, $checkoutMethod, $entries);
            }
        }
    }

    /**
     * Collapse the whitespace of an event text and use the current name of the acquirer
     *
     * @param string|null $text
     * @return string
     */
    private function cleanEventText($text)
    {
        return str_replace('CollectorBank', 'Walley', trim((string)preg_replace('/\s+/', ' ', (string)$text)));
    }

    /**
     * Format an amount in minor units in the currency of the order
     *
     * @param int|string $amount
     * @param int|string $minorUnits
     * @return string
     */
    private function formatMinorUnits($amount, $minorUnits)
    {
        return (string)$this->_priceHelper->currency(
            $this->_bamboraHelper->convertPriceFromMinorunits($amount, $minorUnits),
            true,
            false
        );
    }

    /**
     * Get the payment group (card brand) of the transaction, ex. 2 for Visa
     *
     * The operations only have the id of the payment type, which is not the same as the group.
     *
     * @return int|null
     */
    private function getPaymentGroupId()
    {
        $transaction = $this->getTransactionResult()['transaction'];
        $paymentTypes = $transaction->information->paymenttypes ?? null;
        if (empty($paymentTypes) || !is_array($paymentTypes) || !isset($paymentTypes[0]->groupid)) {
            return null;
        }

        return (int)$paymentTypes[0]->groupid;
    }

    /**
     * Get Card Authentication Brand Name
     *
     * @param mixed $paymentGroupId
     * @return string
     */
    private function getCardAuthenticationBrandName($paymentGroupId)
    {
        switch ($paymentGroupId) {
            case 1:
                return 'Dankort Secured by Nets';
            case 2:
                return 'Verified by Visa';
            case 3: // Mastercard
            case 4: // Maestro
                return 'MasterCard SecureCode';
            case 5:
                return 'J/Secure';
            case 6:
                return 'American Express SafeKey';
            default:
                return '3D Secure';
        }
    }

    /**
     * Get Distinct Exemptions
     *
     * @param mixed $exemptions
     * @return string
     */
    private function getDistinctExemptions($exemptions)
    {
        $exemptionValues = null;
        foreach ($exemptions as $exemption) {
            $exemptionValues[] = $exemption->value;
        }
        return implode(',', array_unique($exemptionValues));
    }

    /**
     * Get Lowerst ECI
     *
     * @param mixed $ecis
     */
    private function getLowestECI($ecis)
    {
        foreach ($ecis as $eci) {
            $eciValues[] = $eci->value;
        }
        return min($eciValues);
    }

    /**
     * Get Event Extra
     *
     * @param mixed $operation
     * @param mixed $storeId
     * @param mixed $checkoutMethod
     * @return string
     */
    private function getEventExtra($operation, $storeId, &$checkoutMethod)
    {
        $source = $operation->actionsource;
        $actionCode = $operation->actioncode;
        $merchantLabel = "";
        if (!empty($source)) {
            $message = "";
            $responseCode = $checkoutMethod->getResponseCodeDetails(
                $source,
                $actionCode,
                $storeId,
                $message
            );
            if (isset($responseCode)) {
                $merchantLabel = "{$responseCode->merchantlabel} - {$source} {$actionCode}";
            }
        }
        return $merchantLabel;
    }

    /**
     *  Get event Log text.
     *
     * @param object $operation
     *
     * @return array
     */
    private function getEventText($operation)
    {
        $action = strtolower($operation->action);
        $subAction = strtolower($operation->subaction);
        $approved = $operation->status == 'approved';
        $threeDSecureBrandName = "";
        $eventInfo = [];

        if ($action === 'authorize') {
            $threeDSecureBrandName = $this->getCardAuthenticationBrandName($this->getPaymentGroupId());

            $thirdPartyName = (string)$operation->acquirername;
            if (in_array(strtolower($thirdPartyName), ['lindorff', 'collectorbank'], true)) {
                $thirdPartyName = 'Walley';
            }

            switch ($subAction) {
                case 'threed':
                    $title = $approved ?
                        "Payment completed ({$threeDSecureBrandName})" :
                        "Payment failed ({$threeDSecureBrandName})";
                    $eci = isset($operation->ecis[0]->value) ? (string)$operation->ecis[0]->value : '';
                    $statusText = $approved
                        ? 'completed successfully.'
                        : 'failed.';
                    $description = "";
                    if ($eci === '7') {
                        $description = "Authentication was either not attempted or unsuccessful. 
                            Either the card does not support {$threeDSecureBrandName} or 
                            the issuing bank does not handle it as a {$threeDSecureBrandName} payment. 
                            Payment {$statusText} at ECI level {$eci}";
                    }
                    if ($eci === '6') {
                        $description = "Authentication was attempted but failed. 
                        Either cardholder or card issuing bank is not enrolled for {$threeDSecureBrandName}. 
                        Payment {$statusText} at ECI level {$eci}";
                    }
                    if ($eci === '5') {
                        $description = $approved
                            ? "Payment was authenticated at ECI level {$eci} 
                                via {$threeDSecureBrandName} and {$statusText}"
                            : "Payment was did not authenticate via 
                                {$threeDSecureBrandName} and {$statusText}";
                    }
                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'ssl':
                    $title = $approved
                        ? 'Payment completed'
                        : 'Payment failed';

                    $description = $approved
                        ? 'Payment was completed and authorized via SSL.'
                        : 'Authorization was attempted via SSL, but failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
                case "recurring":
                    $title = $approved
                        ? 'Subscription payment completed'
                        : 'Subscription payment failed';

                    $description = $approved
                        ? 'Payment was completed and authorized on a subscription.'
                        : 'Authorization was attempted on a subscription, but failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'update':
                    $title = $approved
                        ? 'Payment updated'
                        : 'Payment update failed';

                    $description = $approved
                        ? 'The payment was successfully updated.'
                        : 'The payment update failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'return':
                    $title = $approved
                        ? 'Payment completed'
                        : 'Payment failed';
                    $statusText = $approved
                        ? 'successful'
                        : 'failed';

                    $description = "Returned from {$thirdPartyName} authentication with a {$statusText} authorization.";
                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'redirect':
                    $statusText = $approved
                        ? 'Successfully'
                        : 'Unsuccessfully';
                    $eventInfo['title'] = "Redirect to {$thirdPartyName}";
                    $eventInfo['description'] = "{$statusText} redirected to {$thirdPartyName} for authentication.";

                    return $eventInfo;
            }
        }
        if ($action === 'capture') {
            $captureMultiText = (($subAction === 'multi' || $subAction === 'multiinstant')
                && $operation->currentbalance > 0)
                ? 'Further captures are possible.'
                : 'Further captures are no longer possible.';

            switch ($subAction) {
                case 'full':
                    $title = $approved
                        ? 'Captured full amount'
                        : 'Capture failed';

                    $description = $approved
                        ? 'The full amount was successfully captured.'
                        : 'The capture attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'fullinstant':
                    $title = $approved
                        ? 'Instantly captured full amount'
                        : 'Instant capture failed';

                    $description = $approved
                        ? 'The full amount was successfully captured.'
                        : 'The instant capture attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
                case 'partly':
                case 'multi':
                    $title = $approved
                        ? 'Captured partial amount'
                        : 'Capture failed';

                    $description = $approved
                        ? "The partial amount was successfully captured. {$captureMultiText}"
                        : 'The partial capture attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
                case 'partlyinstant':
                case 'multiinstant':
                    $title = $approved
                        ? 'Instantly captured partial amount'
                        : 'Instant capture failed';
                    $description = $approved
                        ? "The partial amount was successfully captured. {$captureMultiText}"
                        : 'The instant partial capture attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
            }
        }

        if ($action === 'credit') {
            switch ($subAction) {
                case 'full':
                    $title = $approved
                        ? 'Refunded full amount'
                        : 'Refund failed';
                    $description = $approved
                        ? 'The full amount was successfully refunded.'
                        : 'The refund attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
                case 'partly':
                case 'multi':
                    $title = $approved
                        ? 'Refunded partial amount'
                        : 'Refund failed';

                    $refundMultiText = $subAction === 'multi'
                        ? "Further refunds are possible."
                        : "Further refunds are no longer possible.";

                    $description = $approved
                        ? "The amount was successfully refunded. {$refundMultiText}"
                        : 'The partial refund attempt failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
            }
        }
        if ($action === 'delete') {
            switch ($subAction) {
                case 'instant':
                    $title = $approved
                        ? 'Canceled'
                        : 'Cancellation failed';

                    $description = $approved
                        ? 'The payment was canceled.'
                        : 'The cancellation failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;
                    return $eventInfo;
                case 'delay':
                    $title = $approved
                        ? 'Cancellation scheduled'
                        : 'Cancellation scheduling failed';

                    $description = $approved
                        ? 'The payment was canceled.'
                        : 'The cancellation failed.';

                    $eventInfo['title'] = $title;
                    $eventInfo['description'] = $description;

                    return $eventInfo;
            }
        }
        $eventInfo['title'] = "{$action}:{$subAction}";
        $eventInfo['description'] = null;

        return $eventInfo;
    }

    /**
     * Set the first letter to uppercase
     *
     * @param string $status
     * @return string
     */
    public function checkoutStatus($status)
    {
        if (!isset($status)) {
            return "";
        }
        return ucfirst((string)$status);
    }
}
