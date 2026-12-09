<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

/**
 * The shop can not find the transaction a gateway answer or notification is for
 */
class TransactionNotFoundByOrderId extends ResponseException
{
    /**
     * @var string
     */
    private $orderId;

    /**
     * @param       string      $orderId
     */
    public function __construct($orderId)
    {
        $this->orderId = is_scalar($orderId) ? (string) $orderId : '';

        // The id comes from a request: only a short safe part of it goes to the message
        parent::__construct(sprintf("The transaction is not found by order id '%s'", substr(preg_replace('/[^\w.-]/', '', $this->orderId), 0, 32)));
    }

    /**
     * @return      string
     */
    public function getOrderId()
    {
        return $this->orderId;
    }
}
