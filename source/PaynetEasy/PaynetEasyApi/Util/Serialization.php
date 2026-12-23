<?php

namespace PaynetEasy\PaynetEasyApi\Util;

/**
 * Classes that may be restored from the serialized payment data
 */
class Serialization
{
    /**
     * Library classes stored inside payment data objects,
     * and the exceptions kept as payment transaction errors.
     *
     * @var array
     */
    static protected $allowedClasses = array
    (
        'PaynetEasy\PaynetEasyApi\PaymentData\BillingAddress',
        'PaynetEasy\PaynetEasyApi\PaymentData\CreditCard',
        'PaynetEasy\PaynetEasyApi\PaymentData\Customer',
        'PaynetEasy\PaynetEasyApi\PaymentData\Payment',
        'PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction',
        'PaynetEasy\PaynetEasyApi\PaymentData\QueryConfig',
        'PaynetEasy\PaynetEasyApi\PaymentData\RecurrentCard',
        'PaynetEasy\PaynetEasyApi\Exception\PaynetException',
        'PaynetEasy\PaynetEasyApi\Exception\PaynetIdUndefined',
        'PaynetEasy\PaynetEasyApi\Exception\RequestException',
        'PaynetEasy\PaynetEasyApi\Exception\RequestSentException',
        'PaynetEasy\PaynetEasyApi\Exception\ResponseException',
        'PaynetEasy\PaynetEasyApi\Exception\StatusNotConfirmedException',
        'PaynetEasy\PaynetEasyApi\Exception\TransactionHasWrongState',
        'PaynetEasy\PaynetEasyApi\Exception\TransactionNotFoundByOrderId',
        'PaynetEasy\PaynetEasyApi\Exception\TransactionNotFoundByPaynetId',
        'PaynetEasy\PaynetEasyApi\Exception\ValidationException',
        'Exception',
        'RuntimeException'
    );

    /**
     * Unserializes a string, creating only the allowed classes
     *
     * @param       string      $serialized     Serialized data
     *
     * @return      mixed
     */
    static public function unserialize($serialized)
    {
        return unserialize((string) $serialized, array('allowed_classes' => static::$allowedClasses));
    }
}
