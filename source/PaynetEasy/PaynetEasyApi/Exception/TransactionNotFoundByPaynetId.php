<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

/**
 * The shop can not find the transaction a gateway answer or notification is for
 */
class TransactionNotFoundByPaynetId extends ResponseException
{
    /**
     * @var string
     */
    private $paynetId;

    /**
     * @param       string      $paynetId
     */
    public function __construct($paynetId)
    {
        $this->paynetId = is_scalar($paynetId) ? (string) $paynetId : '';

        // The id comes from a request: only a short safe part of it goes to the message
        parent::__construct(sprintf("The transaction is not found by paynet id '%s'", substr(preg_replace('/[^\w.-]/', '', $this->paynetId), 0, 32)));
    }

    /**
     * @return      string
     */
    public function getPaynetId()
    {
        return $this->paynetId;
    }
}
