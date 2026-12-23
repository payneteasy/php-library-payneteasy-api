<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

/**
 * An approved callback or customer return was not confirmed by the gateway status
 * answer. The reason is machine readable:
 *
 *  - REASON_NO_PAYMENT_MONEY:  the payment has no amount or currency to compare
 *  - REASON_REQUEST_FAILED:    the status request failed (getPrevious() is the error)
 *  - REASON_MISMATCH:          the answer differs, getFailedFields() names the fields
 *                              ('status', 'paynet-order-id', 'merchant-order-id',
 *                              'transaction-type', 'amount', 'currency')
 *
 * A mismatch of 'status' alone means the gateway does not (yet) report the payment as
 * approved: getGatewayStatus() gives its status ('processing', 'declined', ...).
 * Any other failed field is a mismatch with the order.
 */
class StatusNotConfirmedException extends ValidationException
{
    const REASON_NO_PAYMENT_MONEY   = 'no-payment-money';
    const REASON_REQUEST_FAILED     = 'request-failed';
    const REASON_MISMATCH           = 'mismatch';

    /**
     * @var string
     */
    protected $reason = self::REASON_MISMATCH;

    /**
     * @var array
     */
    protected $failedFields = array();

    /**
     * @var string
     */
    protected $gatewayStatus = '';

    /**
     * @param       string      $reason
     *
     * @return      self
     */
    public function setReason($reason)
    {
        $this->reason = (string) $reason;

        return $this;
    }

    /**
     * One of the REASON_* constants
     *
     * @return      string
     */
    public function getReason()
    {
        return $this->reason;
    }

    /**
     * @param       array       $failedFields
     *
     * @return      self
     */
    public function setFailedFields(array $failedFields)
    {
        $this->failedFields = array_values(array_unique(array_map('strval', $failedFields)));

        return $this;
    }

    /**
     * Names of the answer fields that did not match (empty unless the reason is a mismatch)
     *
     * @return      array
     */
    public function getFailedFields()
    {
        return $this->failedFields;
    }

    /**
     * @param       string      $status
     *
     * @return      self
     */
    public function setGatewayStatus($status)
    {
        $this->gatewayStatus = is_scalar($status) ? strtolower(trim((string) $status)) : '';

        return $this;
    }

    /**
     * Status of the payment in the gateway answer, '' if there was no answer
     *
     * @return      string
     */
    public function getGatewayStatus()
    {
        return $this->gatewayStatus;
    }

    /**
     * True if the answer is for this payment and only its status is not "approved"
     * (e.g. still processing): not a mismatch with the order
     *
     * @return      bool
     */
    public function isStatusOnly()
    {
        return $this->reason === self::REASON_MISMATCH && $this->failedFields === array('status');
    }

    /**
     * {@inheritdoc}
     */
    public function __serialize()
    {
        return array_merge(parent::__serialize(), array($this->reason, $this->failedFields, $this->gatewayStatus));
    }

    /**
     * {@inheritdoc}
     */
    public function __unserialize(array $data)
    {
        parent::__unserialize($data);

        $this->reason           = isset($data[4]) && is_string($data[4]) ? $data[4] : self::REASON_MISMATCH;
        $this->failedFields     = isset($data[5]) && is_array($data[5]) ? array_values(array_filter($data[5], 'is_string')) : array();
        $this->gatewayStatus    = isset($data[6]) && is_string($data[6]) ? $data[6] : '';
    }
}
