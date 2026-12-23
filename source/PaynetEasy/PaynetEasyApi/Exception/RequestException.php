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
     * TRUE if the request was sent, or may have been sent, to the gateway. NULL means
     * not set: the value of $connected is used.
     *
     * @var bool|null
     */
    protected $requestSent;

    /**
     * HTTP code of the gateway answer, 0 if no answer was read
     *
     * @var int
     */
    protected $httpCode = 0;

    /**
     * cURL error number, 0 if cURL reported no error
     *
     * @var int
     */
    protected $curlErrno = 0;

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
     * @param       bool        $sent
     *
     * @return      self
     */
    public function setRequestSent($sent)
    {
        $this->requestSent = (bool) $sent;

        return $this;
    }

    /**
     * True if the request was sent or may have been sent: the gateway may have the
     * payment, so its status is asked before a new attempt. False only when the request
     * surely did not leave (no connection, or it failed before sending): a new attempt
     * is safe.
     *
     * When nobody set it (e.g. the exception was made outside the gateway client), the
     * answer is isConnected(), which is true by default: an unknown state is treated as
     * "sent", because a payment taken for not sent could be paid twice.
     *
     * @return      bool
     */
    public function isRequestSent()
    {
        return $this->requestSent === null ? $this->connected : $this->requestSent;
    }

    /**
     * @param       int         $httpCode
     *
     * @return      self
     */
    public function setHttpCode($httpCode)
    {
        $this->httpCode = (int) $httpCode;

        return $this;
    }

    /**
     * HTTP code of the gateway answer, 0 if no answer was read
     *
     * @return      int
     */
    public function getHttpCode()
    {
        return $this->httpCode;
    }

    /**
     * @param       int         $curlErrno
     *
     * @return      self
     */
    public function setCurlErrno($curlErrno)
    {
        $this->curlErrno = (int) $curlErrno;

        return $this;
    }

    /**
     * cURL error number (CURLE_* constant), 0 if cURL reported no error
     *
     * @return      int
     */
    public function getCurlErrno()
    {
        return $this->curlErrno;
    }

    /**
     * {@inheritdoc}
     */
    public function __serialize()
    {
        return array_merge(parent::__serialize(), array($this->connected, $this->requestSent, $this->httpCode, $this->curlErrno));
    }

    /**
     * {@inheritdoc}
     */
    public function __unserialize(array $data)
    {
        parent::__unserialize($data);

        $this->connected    = !isset($data[4]) || (bool) $data[4];
        $this->requestSent  = isset($data[5]) ? (bool) $data[5] : null;
        $this->httpCode     = isset($data[6]) && is_numeric($data[6]) ? (int) $data[6] : 0;
        $this->curlErrno    = isset($data[7]) && is_numeric($data[7]) ? (int) $data[7] : 0;
    }
}
