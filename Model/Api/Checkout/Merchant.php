<?php
namespace Bambora\Online\Model\Api\Checkout;

use Bambora\Online\Model\Api\Checkout\ApiEndpoints;
use Bambora\Online\Model\Api\CheckoutApiModels;

class Merchant extends Base
{
    /**
     * Get the allowed payment types
     *
     * @param string $currency
     * @param int $amount
     * @param string $apiKey
     * @return \Bambora\Online\Model\Api\Checkout\Response\ListPaymentTypes | null
     */
    public function getPaymentTypes($currency, $amount, $apiKey)
    {
        try {
            $serviceEndpoint = $this->_getEndpoint(ApiEndpoints::ENDPOINT_MERCHANT);
            $serviceUrl = "{$serviceEndpoint}/paymenttypes?" . http_build_query(
                ['currency' => $currency, 'amount' => $amount]
            );
            $resultJson = $this->_callRestService(
                $serviceUrl,
                null,
                Base::GET,
                $apiKey
            );
            $result = json_decode($resultJson, true);
            $listPaymentTypesResponse = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::RESPONSE_LISTPAYMENTTYPES
            );
            $listPaymentTypesResponse->meta = $this->_mapMeta($result);

            if ($listPaymentTypesResponse->meta->result) {
                $listPaymentTypesResponse->paymentCollections = [];

                foreach ($result['paymentcollections'] as $payment) {
                    $paymentCollection = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_PAYMENTCOLLECTION
                    );
                    $paymentCollection->displayName = $payment['displayname'];
                    $paymentCollection->id = $payment['id'];
                    $paymentCollection->name = $payment['name'];
                    $paymentCollection->paymentGroups = [];

                    foreach ($payment['paymentgroups'] as $group) {
                        $paymentGroup = $this->_bamboraHelper->getCheckoutModel(
                            CheckoutApiModels::RESPONSE_MODEL_PAYMENTGROUP
                        );
                        $paymentGroup->displayName = $group['displayname'];
                        $paymentGroup->id = $group['id'];
                        $paymentGroup->name = $group['name'];
                        $paymentGroup->paymenttypes = [];

                        foreach ($group['paymenttypes'] as $type) {
                            $paymentType = $this->_bamboraHelper->getCheckoutModel(
                                CheckoutApiModels::RESPONSE_MODEL_PAYMENTYPE
                            );
                            $paymentType->displayName = $type['displayname'];
                            $paymentType->groupid = $type['groupid'];
                            $paymentType->id = $type['id'];
                            $paymentType->name = $type['name'];
                            $fee = $this->_bamboraHelper->getCheckoutModel(
                                CheckoutApiModels::RESPONSE_MODEL_FEE
                            );
                            $fee->amount = $type['fee']['amount'];
                            $fee->id = $type['fee']['id'];
                            $paymentType->fee = $fee;
                            $paymentGroup->paymenttypes[] = $paymentType;
                        }
                        $paymentCollection->paymentGroups[] = $paymentGroup;
                    }
                    $listPaymentTypesResponse->paymentCollections[] = $paymentCollection;
                }
            }
            return $listPaymentTypesResponse;
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError("-1", $ex->getMessage());
            return null;
        }
    }

    /**
     * Returns a transaction based on the transactionid
     *
     * @param string $transactionId
     * @param string $apiKey
     * @return \Bambora\Online\Model\Api\Checkout\Response\Transaction | null
     */
    public function getTransaction($transactionId, $apiKey)
    {
        try {
            $serviceEndpoint = $this->_getEndpoint(ApiEndpoints::ENDPOINT_MERCHANT);
            $serviceUrl = "{$serviceEndpoint}/transactions/" . rawurlencode((string)$transactionId);
            $resultJson = $this->_callRestService(
                $serviceUrl,
                null,
                Base::GET,
                $apiKey
            );
            $result = json_decode($resultJson, true);
            $transactionResponse = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::RESPONSE_TRANSACTION
            );
            $transactionResponse->meta = $this->_mapMeta($result);

            if ($transactionResponse->meta->result) {
                $result = $result['transaction'];
                $transaction = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_TRANSACTION
                );
                $available = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_AVAILABLE
                );
                $available->capture = $result['available']['capture'];
                $available->credit = $result['available']['credit'];
                $transaction->available = $available;
                $transaction->canDelete = $result['candelete'];
                $transaction->createdDate = $result['createddate'];
                $currency = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_CURRENCY
                );
                $currency->code = $result['currency']['code'];
                $currency->minorunits = $result['currency']['minorunits'];
                $currency->name = $result['currency']['name'];
                $currency->number = $result['currency']['number'];
                $transaction->currency = $currency;
                $transaction->id = $result['id'];
                $information = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_INFORMATION
                );
                $information->acquirerReferences = [];
                foreach ($result['information']['acquirerreferences'] as $acqref) {
                    $acquirerReference = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_ACQUIRERREFERENCE
                    );
                    $acquirerReference->reference = $acqref['reference'];
                    $information->acquirerReferences[] = $acquirerReference;
                }
                $information->acquirers = [];
                foreach ($result['information']['acquirers'] as $acq) {
                    $acquirer = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_ACQUIRER
                    );
                    $acquirer->name = $acq['name'];
                    $information->acquirers[] = $acquirer;
                }
                $information->ecis = [];
                if (isset($result['information']['ecis'])) {
                    foreach ($result['information']['ecis'] as $ecival) {
                        $eci = $this->_bamboraHelper->getCheckoutModel(
                            CheckoutApiModels::RESPONSE_MODEL_ECI
                        );
                        $eci->value = $ecival['value'];
                        $information->ecis[] = $eci;
                    }
                }
                $information->exemptions = [];
                if (isset($result['information']['exemptions'])) {
                    foreach ($result['information']['exemptions'] as $exemp) {
                        $exemption = $this->_bamboraHelper->getCheckoutModel(
                            CheckoutApiModels::RESPONSE_MODEL_ECI
                        );
                        $exemption->value = $exemp['value'];
                        $information->exemptions[] = $exemption;
                    }
                }
                $information->paymenttypes = [];
                foreach ($result['information']['paymenttypes'] as $type) {
                    $paymentType = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_PAYMENTYPE
                    );
                    $paymentType->displayName = $type['displayname'];
                    $paymentType->groupid = $type['groupid'];
                    $paymentType->id = $type['id'];
                    $information->paymenttypes[] = $paymentType;
                }
                $information->primaryAccountnumbers = [];
                if (isset($result['information']['primaryaccountnumbers'])) {
                    foreach ($result['information']['primaryaccountnumbers'] as $accountNumber) {
                        $primaryAccountnumber = $this->_bamboraHelper->getCheckoutModel(
                            CheckoutApiModels::RESPONSE_MODEL_PRIMARYACCOUNTNUMBER
                        );
                        $primaryAccountnumber->number = $accountNumber['number'];
                        $information->primaryAccountnumbers[] = $primaryAccountnumber;
                    }
                }
                $information->wallets = [];
                foreach ($result['information']['wallets'] as $wal) {
                    $wallet = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_WALLET
                    );
                    $wallet->name = $wal['name'];
                    $information->wallets[] = $wallet;
                }
                $transaction->information = $information;

                $links = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_LINKS
                );
                $links->transactionoperations = $result['links']['transactionoperations'];
                $transaction->links = $links;
                $transaction->merchantnumber = $result['merchantnumber'];
                $transaction->orderid = $result['orderid'];
                $transaction->reference = $result['reference'];
                $transaction->status = $result['status'];
                $subscription = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_SUBSCRIPTION
                );
                if (isset($result['subscription'])) {
                    $subscription->id = $result['subscription']['id'];
                }
                $transaction->subscription = $subscription;
                $total = $this->_bamboraHelper->getCheckoutModel(
                    CheckoutApiModels::RESPONSE_MODEL_TOTAL
                );
                $total->authorized = $result['total']['authorized'];
                $total->balance = $result['total']['balance'];
                $total->captured = $result['total']['captured'];
                $total->credited = $result['total']['credited'];
                $total->declined = $result['total']['declined'];
                $total->feeamount = $result['total']['feeamount'];
                $transaction->total = $total;
                $transactionResponse->transaction = $transaction;
            }

            return $transactionResponse;
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError("-1", $ex->getMessage());
            return null;
        }
    }

    /**
     * Returns the transaction log
     *
     * @param string $transactionId
     * @param string $apiKey
     * @return \Bambora\Online\Model\Api\Checkout\Response\ListTransactionOperations | null
     */
    public function getTransactionOperations($transactionId, $apiKey)
    {
        try {
            $serviceEndpoint = $this->_getEndpoint(ApiEndpoints::ENDPOINT_MERCHANT);
            $serviceUrl = "{$serviceEndpoint}/transactions/" . rawurlencode((string)$transactionId)
                . "/transactionoperations";
            $resultJson = $this->_callRestService(
                $serviceUrl,
                null,
                Base::GET,
                $apiKey
            );
            $result = json_decode($resultJson, true);
            $transactionOperationsResponse = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::RESPONSE_LISTTRANSACTIONOPERATIONS
            );
            $transactionOperationsResponse->meta = $this->_mapMeta($result);

            if ($transactionOperationsResponse->meta->result) {
                $operations = $result['transactionoperations'];
                $transactionOperations = $this->mapTransactionOperation($operations);
                $transactionOperationsResponse->transactionOperations = $transactionOperations;
            }

            return $transactionOperationsResponse;
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError("-1", $ex->getMessage());
            return null;
        }
    }

    /**
     * Summary of mapTransactionOperation
     *
     * @param mixed $operations
     * @return \Bambora\Online\Model\Api\Checkout\Response\Models\TransactionOperation[]  | null
     */
    private function mapTransactionOperation($operations)
    {
        $transactionOperations = [];

        foreach ($operations as $operation) {
            $transactionOperation = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::RESPONSE_MODEL_TRANSACTIONOPERATION
            );
            $transactionOperation->acquirername = $operation['acquirername'];
            $transactionOperation->actioncode = $operation['actioncode'];
            $transactionOperation->actionsource = $operation['actionsource'];
            $transactionOperation->action = $operation['action'];
            $transactionOperation->subaction = $operation['subaction'];
            $transactionOperation->amount = $operation['amount'];
            $transactionOperation->createddate = $operation['createddate'];

            $currency = $this->_bamboraHelper->getCheckoutModel(
                CheckoutApiModels::RESPONSE_MODEL_CURRENCY
            );
            if (isset($operation['currency'])) {
                $currency->code = $operation['currency']['code'];
                $currency->minorunits = $operation['currency']['minorunits'];
                $currency->name = $operation['currency']['name'];
                $currency->number = $operation['currency']['number'];
            }
            $transactionOperation->currency = $currency;
            $transactionOperation->acquirername = $operation['acquirername'];
            $transactionOperation->currentbalance = $operation['currentbalance'];
            $transactionOperation->eci = $operation['eci'];
            $transactionOperation->ecis = [];
            if (isset($operation['ecis'])) {
                $ecis = $operation['ecis'];
                foreach ($ecis as $ec) {
                    $eci = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_ECI
                    );
                    $eci->value = $ec['value'];
                    $transactionOperation->ecis[] = $eci;
                }
            }
            $transactionOperation->id = $operation['id'];
            $transactionOperation->parenttransactionoperationid = $operation['parenttransactionoperationid'];
            $transactionOperation->paymenttypes = [];
            if (isset($operation['paymenttypes'])) {
                $paymenttypes = $operation['paymenttypes'];
                foreach ($paymenttypes as $type) {
                    $paymentType = $this->_bamboraHelper->getCheckoutModel(
                        CheckoutApiModels::RESPONSE_MODEL_PAYMENTYPE
                    );
                    $paymentType->id = $type['id'];
                    $transactionOperation->paymenttypes[] = $paymentType;
                }
            }
            $transactionOperation->status = $operation['status'];
            if (isset($operation['transactionoperations'])) {
                $transactionOperation->transactionoperations = $this->mapTransactionOperation(
                    $operation['transactionoperations']
                );
            }
            $transactionOperations[] = $transactionOperation;
        }
        return $transactionOperations;
    }
}
