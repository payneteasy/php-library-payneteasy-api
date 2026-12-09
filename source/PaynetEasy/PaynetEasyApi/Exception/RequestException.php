<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

class RequestException extends PaynetException
{
    /**
     * TRUE if the connection to the gateway was ready and the request could leave.
     * Unknown means true: the gateway may have got the request. Only the gateway
     * client, which knows it, sets false.
     *
     * @var bool
     */
    protected $connected = true;

    /**
     * @param       bool        $connected
     *
     * @return      self
     */
    public function setConnected($connected)
    {
        $this->connected = (bool) $connected;

        return $this;
    }

    /**
     * True if the connection (TLS included) was ready for the request, or request data was sent:
     * the gateway may have got the request even if no answer was read
     *
     * @return      bool
     */
    public function isConnected()
    {
        return $this->connected;
    }

    /**
     * {@inheritdoc}
     */
    public function __serialize()
    {
        return array_merge(parent::__serialize(), array($this->connected));
    }

    /**
     * {@inheritdoc}
     */
    public function __unserialize(array $data)
    {
        parent::__unserialize($data);

        $this->connected = !isset($data[4]) || (bool) $data[4];
    }
}