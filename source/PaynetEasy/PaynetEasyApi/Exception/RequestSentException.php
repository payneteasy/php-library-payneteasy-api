<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

/**
 * The request failed after it left, or may have left, for the gateway (no answer,
 * a broken connection, an HTTP error code): the gateway may have the payment, so
 * its status is asked before a new attempt.
 */
class RequestSentException extends RequestException
{
    /**
     * {@inheritdoc}
     */
    protected $connected = true;

    /**
     * {@inheritdoc}
     */
    protected $requestSent = true;

    /**
     * The request of this exception was always sent or may have been sent
     *
     * @return      bool
     */
    public function isRequestSent()
    {
        return true;
    }

    /**
     * The request of this exception was always sent or may have been sent
     *
     * @return      bool
     */
    public function isConnected()
    {
        return true;
    }
}
