<?php

namespace PaynetEasy\PaynetEasyApi\PaymentData;

use PaynetEasy\PaynetEasyApi\Util\StringHelper;
use PaynetEasy\PaynetEasyApi\Util\PropertyAccessor;
use PaynetEasy\PaynetEasyApi\Util\Serialization;

use PaynetEasy\PaynetEasyApi\Exception\PaynetException;

use Exception;
use ReflectionProperty;
use Serializable;
use RuntimeException;

class Data implements Serializable
{
    /**
     * Initialize object from input array.
     * For each array field will be called property setter.
     * If the setter is not found, and $failOnUnknownField = true,
     * exception will be trown.
     *
     * :NOTICE:         Imenem          20.06.13
     *
     * Every child class can have own logic
     * to find setter by array field name
     *
     * @param       array       $array                  Input array with object data
     * @param       boolean     $failOnUnknownField     If true, exception will be trown if the setter is not found
     *
     * @throws      RuntimeException                    Setter is not found
     */
    public function __construct($array = array(), $failOnUnknownField = true)
    {
        foreach ($array as $fieldName => $fieldValue)
        {
            $propertyName = $this->getPropertyByField($fieldName);
            PropertyAccessor::setValue($this, $propertyName, $fieldValue, $failOnUnknownField);
        }
    }

    /**
     * Get property setter name by input array field name
     *
     * @param       string      $fieldName          Input array field name
     *
     * @return      string                          Property setter name
     */
    protected function getPropertyByField($fieldName)
    {
        return StringHelper::camelize($fieldName);
    }

    /**
     * Serialize all object scalar properties to string
     *
     * @return      string
     */
    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /**
     * Object data for serialization (PHP 7.4+)
     *
     * @return      array
     */
    public function __serialize()
    {
        $objectData = array();

        $sensitive = $this->getSensitiveProperties();

        foreach ($this as $propertyName => $propertyValue)
        {
            if (in_array($propertyName, $sensitive, true))
            {
                continue;
            }

            if (    is_scalar($propertyValue)
                ||  is_array($propertyValue)
                ||  $propertyValue instanceof Serializable)
            {
                $objectData[$propertyName] = is_array($propertyValue) ? $this->withoutTraces($propertyValue) : $propertyValue;
            }
        }

        return $objectData;
    }

    /**
     * Unserialize object from string
     *
     * @param       string      $serialized     Object data
     */
    public function unserialize($serialized)
    {
        $this->__unserialize((array) Serialization::unserialize($serialized));
    }

    /**
     * Replaces the errors that keep a stack trace (the exceptions that are not
     * PaynetException) by PaynetException with the class, message and code of the error:
     * a serialized transaction (session, database) keeps no stack trace and no call arguments
     *
     * @param       array       $values     Property value
     *
     * @return      array
     */
    protected function withoutTraces(array $values)
    {
        foreach ($values as $key => $value)
        {
            if ($value instanceof Exception && !($value instanceof PaynetException))
            {
                $values[$key] = new PaynetException(get_class($value) . ': ' . $value->getMessage(), (int) $value->getCode());
            }
            elseif (is_array($value))
            {
                $values[$key] = $this->withoutTraces($value);
            }
        }

        return $values;
    }

    /**
     * Shows the properties for var_dump() and print_r() without the card data: the
     * card number is masked to its last 4 digits, the other sensitive values are hidden
     *
     * @return      array
     */
    public function __debugInfo()
    {
        $sensitive  = $this->getSensitiveProperties();
        $info       = array();

        foreach (get_object_vars($this) as $propertyName => $propertyValue)
        {
            if (!in_array($propertyName, $sensitive, true) || $propertyValue === null || $propertyValue === '')
            {
                $info[$propertyName] = $propertyValue;
            }
            elseif ($propertyName === 'creditCardNumber' && is_scalar($propertyValue) && strlen((string) $propertyValue) > 4)
            {
                $info[$propertyName] = str_repeat('*', strlen((string) $propertyValue) - 4) . substr((string) $propertyValue, -4);
            }
            else
            {
                $info[$propertyName] = '***';
            }
        }

        return $info;
    }

    /**
     * Names of the properties that are never serialized (card data that must not
     * be stored in a session or a database)
     *
     * @return      array
     */
    protected function getSensitiveProperties()
    {
        return array();
    }

    /**
     * Restore object from serialized data (PHP 7.4+)
     *
     * @param       array       $objectData     Object data
     */
    public function __unserialize(array $objectData)
    {
        foreach ($objectData as $propertyName => $propertyValue)
        {
            // Only the properties of this class are restored (not the static ones)
            if (!is_string($propertyName) || !property_exists($this, $propertyName)
                || (new ReflectionProperty($this, $propertyName))->isStatic())
            {
                continue;
            }

            $this->{$propertyName} = $propertyValue;
        }
    }
}