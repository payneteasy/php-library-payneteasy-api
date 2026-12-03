<?php
namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\Query\Prototype\PaymentQuery;
use PaynetEasy\PaynetEasyApi\Util\Validator;
use PaynetEasy\PaynetEasyApi\PaymentData\Payment;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;

/**
 * @see http://wiki.payneteasy.com/index.php/PnE:Preauth/Capture_Transactions#Process_Capture_Transaction
 */
class CaptureQuery extends PaymentQuery
{
    /**
     * {@inheritdoc}
     */
    static protected $requestFieldsDefinition = array
    (
        // mandatory
        array('client_orderid',     'payment.clientId',             true,   Validator::ID),
        array('orderid',            'payment.paynetId',             true,   Validator::ID),
        array('login',              'queryConfig.login',            true,   Validator::MEDIUM_STRING),
        // optional: a partial capture
        array('amount',             'payment.amount',               false,  Validator::AMOUNT),
        array('currency',           'payment.currency',             false,  Validator::CURRENCY)
    );

    /**
     * {@inheritdoc}
     */
    static protected $signatureDefinition = array
    (
        'queryConfig.login',
        'payment.clientId',
        'payment.paynetId',
        'payment.amountInCents',
        'payment.currency',
        'queryConfig.signingKey'
    );

    /**
     * {@inheritdoc}
     */
    static protected $paymentStatus = Payment::STATUS_CAPTURE;

    /**
     * The control code of the gateway: login, client order id, gateway order id,
     * then the amount in cents and the currency only when the amount is sent
     *
     * {@inheritdoc}
     */
    protected function createSignature(PaymentTransaction $paymentTransaction)
    {
        $payment     = $paymentTransaction->getPayment();
        $queryConfig = $paymentTransaction->getQueryConfig();

        $controlCode = $queryConfig->getLogin()
                     . $payment->getClientId()
                     . $payment->getPaynetId();

        if (!empty($payment->getAmount()))
        {
            $controlCode .= $payment->getAmountInCents() . $payment->getCurrency();
        }

        return sha1($controlCode . $queryConfig->getSigningKey());
    }
}