<?php

namespace PaynetEasy\PaynetEasyApi\Callback;

use PaynetEasy\PaynetEasyApi\Util\PropertyAccessor;

use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\CallbackResponse;

use PaynetEasy\PaynetEasyApi\Exception\PaynetException;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;
use RuntimeException;
use Exception;

abstract class AbstractCallback implements CallbackInterface
{
    /**
     * Callback type
     *
     * @var string
     */
    protected $callbackType;

    /**
     * Allowed callback statuses
     *
     * @var array
     */
    static protected $allowedStatuses = array
    (
        PaymentTransaction::STATUS_APPROVED,
        PaymentTransaction::STATUS_DECLINED,
        PaymentTransaction::STATUS_FILTERED,
        PaymentTransaction::STATUS_ERROR
    );

    /**
     * Callback fields definition if format:
     * [
     *     [<first callback field name>:string, <first payment transaction property path>:string]
     *     [<second callback field name>:string, <second payment transaction property path>:string]
     *     ...
     *     [<last callback field name>:string, <last payment transaction property path>:string]
     * ]
     *
     * If property name present in field definition,
     * callback response field value and payment transaction property value will be compared.
     * If values not equal validation exception will be throwned.
     *
     * @var array
     */
    static protected $callbackFieldsDefinition = array();

    /**
     * True: the callback must carry the amount and it must equal the payment amount.
     * False: a callback without the amount is accepted, and the amount is compared
     * only when the payment knows its amount (the shop checks the paid amount itself).
     *
     * @var boolean
     */
    protected $paymentAmountRequired = true;

    /**
     * True: a checked callback with the status "error" ends with an exception
     * (the transaction has the status already). False: it is a final result
     * of the payment, like "declined", and no exception is thrown.
     *
     * @var boolean
     */
    protected $errorCallbackThrows = false;

    /**
     * @param       string      $callbackType       Callback type
     */
    public function __construct($callbackType)
    {
        $this->callbackType = $callbackType;
        $this->validateCallbackDefinition();
    }

    /**
     * @see AbstractCallback::$paymentAmountRequired
     *
     * @param       boolean     $required
     *
     * @return      self
     */
    public function setPaymentAmountRequired($required)
    {
        $this->paymentAmountRequired = (bool) $required;

        return $this;
    }

    /**
     * @see AbstractCallback::$errorCallbackThrows
     *
     * @param       boolean     $throws
     *
     * @return      self
     */
    public function setErrorCallbackThrows($throws)
    {
        $this->errorCallbackThrows = (bool) $throws;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function processCallback(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        // A callback that did not pass the checks (e.g. without a valid signature)
        // does not change the transaction: anybody can send such a request
        $this->validateCallback($paymentTransaction, $callbackResponse);

        // A checked callback with the status "error" is a final result of the payment,
        // like "declined": the transaction gets the status; the exception is thrown only
        // if the processor is set to do it (setErrorCallbackThrows)
        $this->updatePaymentTransaction($paymentTransaction, $callbackResponse);

        if ($this->errorCallbackThrows && $callbackResponse->isError())
        {
            $error = $callbackResponse->getError();

            // The error text comes from the request (it is not signed): only a short safe
            // part of it goes to the exception, the transaction keeps the whole text
            throw new PaynetException(substr(preg_replace('/[^\w .,;:()-]/', '', $error->getMessage()), 0, 200),
                                      $error->getCode());
        }

        return $callbackResponse;
    }

    /**
     * Callback statuses that this callback accepts
     *
     * @return      array
     */
    protected function getAllowedStatuses()
    {
        return static::$allowedStatuses;
    }

    /**
     * Validates callback object definition
     *
     * @throws      RuntimeException
     */
    protected function validateCallbackDefinition()
    {
        if (empty(static::$allowedStatuses))
        {
            throw new RuntimeException('You must configure allowedStatuses property');
        }

        if (empty(static::$callbackFieldsDefinition))
        {
            throw new RuntimeException('You must configure callbackFieldsDefinition property');
        }
    }

    /**
     * Validates payment transaction query config
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     *
     * @throws      RuntimeException                                Some query config property is empty
     */
    public function validateQueryConfig(PaymentTransaction $paymentTransaction)
    {
        if(strlen((string) $paymentTransaction->getQueryConfig()->getSigningKey()) === 0)
        {
            throw new ValidationException("Property 'signingKey' does not defined in PaymentTransaction property 'queryConfig'");
        }
    }

    /**
     * Validates callback
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     * @param       CallbackResponse        $callbackResponse       Callback from PaynetEasy
     *
     * @throws      ValidationException                             Validation error
     */
    protected function validateCallback(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        $this->validateQueryConfig($paymentTransaction);
        $this->validateFieldAliases($callbackResponse);
        $this->validateSignature($paymentTransaction, $callbackResponse);

        if (!in_array($callbackResponse->getStatus(), $this->getAllowedStatuses()))
        {
            throw new ValidationException("Invalid callback status: '{$callbackResponse->getStatus()}'");
        }

        $errorMessage   = '';
        $missedFields   = array();
        $unequalValues  = array();

        foreach (static::$callbackFieldsDefinition as $fieldDefinition)
        {
            list($fieldName, $propertyPath) = $fieldDefinition;

            // The amount is optional when the shop checks it itself
            $amountOptional = !$this->paymentAmountRequired && $propertyPath === 'payment.amount';

            if ($amountOptional && empty($callbackResponse[$fieldName]))
            {
                continue;
            }

            if (empty($callbackResponse[$fieldName]))
            {
                $missedFields[] = $fieldName;
            }
            elseif ($propertyPath)
            {
                $propertyValue = PropertyAccessor::getValue($paymentTransaction, $propertyPath, false);

                if ($amountOptional && ($propertyValue === null || trim((string) $propertyValue) === ''))
                {
                    continue;
                }
                $callbackValue = $callbackResponse[$fieldName];

                if (!static::isEqualValue($propertyPath, $propertyValue, $callbackValue))
                {
                    // The value comes from a request: only a short safe part of it goes to the message
                    $shownValue = substr(preg_replace('/[^\w.,-]/', '', (string) $callbackValue), 0, 32);

                    $unequalValues[] = "CallbackResponse field '{$fieldName}' value '{$shownValue}' does not " .
                                       "equal PaymentTransaction property '{$propertyPath}' value '{$propertyValue}'";
                }
            }
        }

        if (!empty($missedFields))
        {
            $errorMessage .= "Some required fields missed or empty in CallbackResponse: \n" .
                             implode(', ', $missedFields) . ".\n";
        }

        if (!empty($unequalValues))
        {
            $errorMessage .= "Some fields from CallbackResponse unequal properties from PaymentTransaction: \n" .
                             implode("\n", $unequalValues) . " \n";
        }

        if (!empty($errorMessage))
        {
            throw new ValidationException($errorMessage);
        }
    }

    /**
     * The gateway sends the same id under different field names, depending on
     * the callback kind. When several of them are present, they must be equal:
     * the control code and the field checks must read the same value.
     *
     * @param       CallbackResponse        $callbackResponse       Callback from PaynetEasy
     *
     * @throws      ValidationException                             The names of one id have different values
     */
    protected function validateFieldAliases(CallbackResponse $callbackResponse)
    {
        $aliasGroups = array
        (
            array('merchant-order-id', 'client_orderid', 'merchant_order'),
            array('orderid', 'paynet-order-id'),
            array('control', 'merchant_control'),
            array('status')
        );

        foreach ($aliasGroups as $aliases)
        {
            $values = array();

            foreach ($aliases as $alias)
            {
                if (isset($callbackResponse[$alias]))
                {
                    if (!is_scalar($callbackResponse[$alias]))
                    {
                        throw new ValidationException("CallbackResponse field '{$alias}' is not a string");
                    }

                    $values[(string) $callbackResponse[$alias]] = true;
                }
            }

            if (count($values) > 1)
            {
                throw new ValidationException("CallbackResponse fields '" . implode("', '", $aliases) .
                                              "' have different values");
            }
        }
    }

    /**
     * Updates Payment transaction by Callback data
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction for updating
     * @param       CallbackResponse        $response               Callback for payment transaction updating
     */
    protected function updatePaymentTransaction(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        $paymentTransaction->setStatus($callbackResponse->getStatus());
        $paymentTransaction->getPayment()->setPaynetId($callbackResponse->getPaymentPaynetId());

        if ($callbackResponse->isError() || $callbackResponse->isDeclined())
        {
            $paymentTransaction->addError($callbackResponse->getError());
        }
    }

    /**
     * Compares a callback field with the transaction property.
     * Amounts are compared as money (the gateway sends "100.00" for 100),
     * other fields as strings (loose == treats e.g. "1e1" and "10" as equal).
     *
     * @param       string      $propertyPath       Transaction property path
     * @param       mixed       $propertyValue      Transaction property value
     * @param       mixed       $callbackValue      Callback field value
     *
     * @return      boolean
     */
    static protected function isEqualValue($propertyPath, $propertyValue, $callbackValue)
    {
        $callbackValue = trim((string) $callbackValue);

        if (substr($propertyPath, -strlen('amount')) === 'amount')
        {
            return     is_numeric($propertyValue)
                    && preg_match('/^\d+(\.\d{1,2})?$/', $callbackValue)
                    && round((float) $propertyValue * 100) == round((float) $callbackValue * 100);
        }

        return (string) $propertyValue === $callbackValue;
    }

    /**
     * Validate callback response control code
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction for control code checking
     * @param       CallbackResponse        $callbackResponse       Callback for control code checking
     *
     * @throws      ValidationException                             Invalid control code
     */
    protected function validateSignature(PaymentTransaction $paymentTransaction, CallbackResponse $callbackResponse)
    {
        // This is SHA-1 checksum of the concatenation
        // status + orderid + client_orderid + merchant-control.
        $expectedControlCode = sha1
        (
            $callbackResponse->getStatus() .
            $callbackResponse->getPaymentPaynetId() .
            $callbackResponse->getPaymentClientId() .
            $paymentTransaction->getQueryConfig()->getSigningKey()
        );

        // Constant-time comparison; never disclose the expected control code
        if(!hash_equals($expectedControlCode, (string) $callbackResponse->getControlCode()))
        {
            throw new ValidationException('Invalid callback control code');
        }
    }
}