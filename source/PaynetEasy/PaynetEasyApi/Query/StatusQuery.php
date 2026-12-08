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
            $afterPayment = in_array($type, array('reversal', 'chargeback'), true);

            $payment  = $paymentTransaction->getPayment();

            // An approved reversal or chargeback is not an approval of the payment (only the
            // payment of a return request expects a reversal)
            if ($afterPayment && !($payment->isReturned() && $type === 'reversal'))
            {
                throw new ValidationException("Approved answer is for a reversal or a chargeback, " .
                                              "it is not an approval of the payment");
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