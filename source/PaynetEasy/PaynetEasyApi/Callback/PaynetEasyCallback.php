<?php
namespace PaynetEasy\PaynetEasyApi\Callback;

use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\CallbackResponse;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;

class PaynetEasyCallback extends AbstractCallback
{
    /**
     * {@inheritdoc}
     */
    static protected $callbackFieldsDefinition = array
    (
        array('orderid',        'payment.paynetId'),
        array('merchant_order', 'payment.clientId'),
        array('client_orderid', 'payment.clientId'),
        array('amount',         'payment.amount'),
        array('status',          null),
        array('type',            null),
        array('control',         null)
    );

    /**
     * {@inheritdoc}
     */
    public function processCallback(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        return parent::processCallback($paymentTransaction, $callbackResponse);
    }

    /**
     * {@inheritdoc}
     *
     * The processor is set only for a checked callback
     */
    protected function updatePaymentTransaction(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        $paymentTransaction->setProcessorType(PaymentTransaction::PROCESSOR_CALLBACK);
        $paymentTransaction->setProcessorName($callbackResponse->getType());

        parent::updatePaymentTransaction($paymentTransaction, $callbackResponse);
    }

    /**
     * {@inheritdoc}
     */
    protected function validateCallback(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        // A callback is processed while the payment is new or processing:
        // the result of a finished transaction is not changed by a repeated callback
        if ($paymentTransaction->isFinished())
        {
            throw new ValidationException("Only not finished payment transaction can be processed");
        }

        parent::validateCallback($paymentTransaction, $callbackResponse);
    }
}
