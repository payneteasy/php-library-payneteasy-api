<?php

namespace PaynetEasy\PaynetEasyApi\Callback;

use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\CallbackResponse;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;
use PaynetEasy\PaynetEasyApi\Util\PropertyAccessor;

class CustomerReturnCallback extends AbstractCallback
{
    static protected $allowedStatuses = array
    (
        PaymentTransaction::STATUS_APPROVED,
        PaymentTransaction::STATUS_DECLINED,
        PaymentTransaction::STATUS_FILTERED,
        PaymentTransaction::STATUS_ERROR
    );

    /**
     * A customer may return while the payment is still processing. By default such a
     * return is refused (the shop sees an exception and leaves the order as it is);
     * a shop that handles a not finished payment itself turns it on.
     *
     * @var boolean
     */
    protected $processingAllowed = false;

    /**
     * @see CustomerReturnCallback::$processingAllowed
     *
     * @param       boolean     $allowed
     *
     * @return      self
     */
    public function setProcessingAllowed($allowed)
    {
        $this->processingAllowed = (bool) $allowed;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    protected function getAllowedStatuses()
    {
        $statuses = parent::getAllowedStatuses();

        if ($this->processingAllowed)
        {
            $statuses[] = PaymentTransaction::STATUS_PROCESSING;
        }

        return $statuses;
    }

    /**
     * {@inheritdoc}
     */
    static protected $callbackFieldsDefinition = array
    (
        array('orderid',        'payment.paynetId'),
        array('merchant_order', 'payment.clientId'),
        array('client_orderid', 'payment.clientId'),
        array('status',          null),
        array('control',         null)
    );

    /**
     * {@inheritdoc}
     */
    protected function validateCallback(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        if (!$paymentTransaction->isProcessing())
        {
            throw new ValidationException("Only processing payment transaction can be processed");
        }

        parent::validateCallback($paymentTransaction, $callbackResponse);

        // The customer return carries the amount (but no currency). It is compared
        // when present, like in the server callback: a return for another amount,
        // e.g. after the order was changed, does not finish the payment.
        if (isset($callbackResponse['amount']) && trim((string) $callbackResponse['amount']) !== '')
        {
            $amount = PropertyAccessor::getValue($paymentTransaction, 'payment.amount', false);

            // The shop that checks the amount itself may load the transaction without it
            if (!$this->paymentAmountRequired && ($amount === null || trim((string) $amount) === ''))
            {
                return;
            }

            if (!static::isEqualValue('payment.amount', $amount, $callbackResponse['amount']))
            {
                throw new ValidationException('CallbackResponse amount does not equal the payment amount');
            }
        }
    }
}