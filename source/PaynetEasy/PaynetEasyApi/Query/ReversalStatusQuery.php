<?php
namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\Query\Prototype\Query;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\Response;

/**
 * The status request that asks what happened to a payment after it was paid:
 * the answer may be a reversal or a chargeback of the payment. Such an answer is
 * not a result of the payment, so the transaction of this request must not be used
 * as a payment (the shop reads the answer itself). The request is the same as
 * the status request, it differs only in the checks of the answer.
 */
class ReversalStatusQuery extends StatusQuery
{
    /**
     * The gateway has one status method: "reversal-status" is a name for the library
     * only, the request is sent as "status"
     *
     * @param       string      $apiMethod      Query name
     */
    public function __construct($apiMethod)
    {
        parent::__construct(str_replace('_', '-', strtolower((string) $apiMethod)) === 'reversal-status' ? 'status' : $apiMethod);
    }

    protected function validateResponseOnSuccess(PaymentTransaction $paymentTransaction, Response $response)
    {
        // The checks of the status query for a payment answer are skipped:
        // only the type of the answer, its fields and the paynet id are checked
        Query::validateResponseOnSuccess($paymentTransaction, $response);
        $this->validatePaynetId($paymentTransaction, $response);
    }
}
