<?php
namespace PaynetEasy\PaynetEasyApi\Exception;

/**
 * The transaction is in a state that does not allow the requested operation
 */
class TransactionHasWrongState extends ResponseException
{
    /**
     * @var string
     */
    private $state;

    /**
     * @var string
     */
    private $explain;

    /**
     * @param       string      $state
     * @param       string      $explain
     */
    public function __construct($state, $explain = '')
    {
        $this->state    = is_scalar($state) ? (string) $state : '';
        $this->explain  = is_scalar($explain) ? (string) $explain : '';

        // The state and the explanation may come from a request: only a short safe part goes to the message
        parent::__construct(sprintf("The transaction has wrong state '%s' (%s)",
                                    substr(preg_replace('/[^\w.-]/', '', $this->state), 0, 32),
                                    substr(preg_replace('/[^\w .,;:()-]/', '', $this->explain), 0, 200)));
    }

    /**
     * @return      string
     */
    public function getState()
    {
        return $this->state;
    }

    /**
     * @return      string
     */
    public function getExplain()
    {
        return $this->explain;
    }
}
