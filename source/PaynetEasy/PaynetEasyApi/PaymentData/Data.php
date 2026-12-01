<?php

namespace PaynetEasy\PaynetEasyApi\PaymentData;

use PaynetEasy\PaynetEasyApi\Util\StringHelper;
use PaynetEasy\PaynetEasyApi\Util\PropertyAccessor;
use PaynetEasy\PaynetEasyApi\Util\Serialization;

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

        foreach ($this as $propertyName => $propertyValue)
        {
            if (    is_scalar($propertyValue)
                ||  is_array($propertyValue)
                ||  $propertyValue instanceof Serializable)
            {
                $objectData[$propertyName] = $propertyValue;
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
     * Restore object from serialized data (PHP 7.4+)
     *
     * @param       array       $objectData     Object data
     */
    public function __unserialize(array $objectData)
    {
        foreach ($objectData as $propertyName => $propertyValue)
        {
            // Only the properties of this class are restored
            if (!is_string($propertyName) || !property_exists($this, $propertyName))
            {
                continue;
            }

            $this->{$propertyName} = $propertyValue;
        }
    }
}