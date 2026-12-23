<?php
namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\Query\Prototype\Query;
use PaynetEasy\PaynetEasyApi\Util\Validator;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;

/**
 * @see http://wiki.payneteasy.com/index.php/PnE:Sale_Transactions#Payment_status
 */
class StatusQuery extends Query
{
    /**
     * {@inheritdoc}
     */
    static protected $requestFieldsDefinition = array
    (
        // mandatory
        array('client_orderid',     'payment.clientId',                 true,    Validator::ID),
        array('orderid',            'payment.paynetId',                 true,    Validator::ID),
        array('login',              'queryConfig.login',                true,    Validator::MEDIUM_STRING)
    );

    /**
     * {@inheritdoc}
     */
    static protected $signatureDefinition = array
    (
        'queryConfig.login',
        'payment.clientId',
        'payment.paynetId',
        'queryConfig.signingKey'
    );

    /**
     * {@inheritdoc}
     */
    static protected $responseFieldsDefinition = array
    (
        'type',
        'status',
        'paynet-order-id',
        'merchant-order-id',
        'serial-number'
    );

    /**
     * {@inheritdoc}
     */
    static protected $successResponseType = 'status-response';

    /**
     * {@inheritdoc}
     */
    protected function validateResponseOnSuccess(PaymentTransaction $paymentTransaction, Response $response)
    {
        parent::validateResponseOnSuccess($paymentTransaction, $response);
        $this->validatePaynetId($paymentTransaction, $response);

        // An approval of a payment is for the amount and currency of the payment, when the
        // payment knows them: the answer must name them (a reversal or a chargeback answer
        // is for the money returned, its amount is checked only when it is given)
        if ($response->getStatus() === PaymentTransaction::STATUS_APPROVED)
        {
            $type = strtolower(isset($response['transaction-type']) && is_scalar($response['transaction-type'])
                               ? trim((string) $response['transaction-type']) : '');

            $payment  = $paymentTransaction->getPayment();

            // Only the payment of a return request expects an approved reversal (refund)
            $afterPayment = $payment->isReturned() && in_array($type, array('reversal', 'return'), true);

            // An approved answer is an approval of the payment only for a payment operation
            // (an old answer has no type): an approved cancel, void, chargeback or another
            // operation after the payment is not
            if (!$afterPayment && !$this->isPaymentApprovalType($paymentTransaction, $type))
            {
                throw new ValidationException("Approved answer is for the operation '" .
                                              substr(preg_replace('/[^\w-]/', '', $type), 0, 32) .
                                              "', it is not an approval of the payment");
            }

            $amount   = isset($response['amount'])   && is_scalar($response['amount'])   ? trim((string) $response['amount'])   : '';
            $currency = isset($response['currency']) && is_scalar($response['currency']) ? trim((string) $response['currency']) : '';

            if (    is_numeric($payment->getAmount()) && (float) $payment->getAmount() > 0
                &&  (!$afterPayment || $amount !== '')
                &&  (!is_numeric($amount) || round((float) $amount * 100) != round((float) $payment->getAmount() * 100)))
            {
                throw new ValidationException("Approved amount '{$amount}' does not equal the payment amount");
            }

            if (    strlen(trim((string) $payment->getCurrency())) > 0
                &&  (!$afterPayment || $currency !== '')
                &&  strtoupper($currency) !== strtoupper(trim((string) $payment->getCurrency())))
            {
                throw new ValidationException("Approved currency '{$currency}' does not equal the payment currency");
            }
        }
    }

    /**
     * True if an approved answer of this type approves the payment: a payment operation
     * (sale, preauth, capture, transfer), no type (old answers), or the operation the
     * transaction itself was made by (e.g. an account verification). An operation after
     * the payment (cancel, void, reversal, chargeback) never approves it.
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     * @param       string                  $type                   Lower case transaction-type of the answer
     *
     * @return      bool
     */
    protected function isPaymentApprovalType(PaymentTransaction $paymentTransaction, $type)
    {
        if (in_array($type, array('', 'sale', 'preauth', 'capture', 'transfer'), true))
        {
            return true;
        }

        if (in_array($type, array('cancel', 'void', 'reversal', 'return', 'chargeback'), true))
        {
            return false;
        }

        // The query name of the transaction without "sync-" and "-form" (e.g. "sync-account-verification")
        $processor = strtolower(trim((string) $paymentTransaction->getProcessorName()));
        $processor = preg_replace('/^sync-|-form$/', '', $processor);

        return strlen($processor) > 0 && $type === $processor;
    }

    /**
     * {@inheritdoc}
     */
    protected function validateResponseOnError(PaymentTransaction $paymentTransaction, Response $response)
    {
        parent::validateResponseOnError($paymentTransaction, $response);
        $this->validatePaynetId($paymentTransaction, $response);
    }

    /**
     * The status is asked for one payment: the answer about another payment
     * must not change the transaction or replace the stored PaynetEasy id.
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     * @param       Response                $response               Query response
     *
     * @throws      ValidationException                             The answer names another payment
     */
    protected function validatePaynetId(PaymentTransaction $paymentTransaction, Response $response)
    {
        $paymentPaynetId  = (string) $paymentTransaction->getPayment()->getPaynetId();
        $responsePaynetId = trim((string) $response->getPaymentPaynetId());

        if (strlen($responsePaynetId) > 0 && $responsePaynetId !== $paymentPaynetId)
        {
            throw new ValidationException("Response paynet id '{$responsePaynetId}' does " .
                                          "not match Payment paynet id '{$paymentPaynetId}'");
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function updatePaymentTransactionOnSuccess(PaymentTransaction $paymentTransaction, Response $response)
    {
        parent::updatePaymentTransactionOnSuccess($paymentTransaction, $response);

        $this->setNeededAction($response);
        $this->setFieldsFromResponse($paymentTransaction, $response);
    }

    /**
     * Sets action, that library client have to execute.
     *
     * @param       Response        $response       PaynetEasy response.
     */
    protected function setNeededAction(Response $response) {
        if ($response->hasHtml())
        {
            $response->setNeededAction(Response::NEEDED_SHOW_HTML);
        }
        elseif ($response->isProcessing())
        {
            $response->setNeededAction(Response::NEEDED_STATUS_UPDATE);
        }
    }

    /**
     * Fill fields of payment data objects by date from PaynetEasy response.
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction to fill.
     * @param       Response                $response               PaynetEasy response to get data from.
     */
    protected function setFieldsFromResponse(PaymentTransaction $paymentTransaction, Response $response) {
        $payment = $paymentTransaction->getPayment();
        $card = $payment->getRecurrentCardFrom();

        if ($response->offsetExists('card-ref-id'))
        {
            $card->setPaynetId($response['card-ref-id']);
        }

        if ($response->offsetExists('last-four-digits'))
        {
            $card->setLastFourDigits($response['last-four-digits']);
        }

        if ($response->offsetExists('bin'))
        {
            $card->setBin($response['bin']);
        }

        if ($response->offsetExists('cardholder-name'))
        {
            $card->setCardPrintedName($response['cardholder-name']);
        }

        if ($response->offsetExists('card-exp-month'))
        {
            $card->setExpireMonth($response['card-exp-month']);
        }

        if ($response->offsetExists('card-exp-year'))
        {
            $card->setExpireYear($response['card-exp-year']);
        }

        if ($response->offsetExists('card-hash-id'))
        {
            $card->setCardHashId($response['card-hash-id']);
        }

        if ($response->offsetExists('card-type'))
        {
            $card->setCardType($response['card-type']);
        }
    }
}