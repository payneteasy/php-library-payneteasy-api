<?php

namespace PaynetEasy\PaynetEasyApi;

use PaynetEasy\PaynetEasyApi\Transport\GatewayClientInterface;
use PaynetEasy\PaynetEasyApi\Query\QueryFactoryInterface;
use PaynetEasy\PaynetEasyApi\Callback\CallbackFactoryInterface;

use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\Request;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use PaynetEasy\PaynetEasyApi\Transport\CallbackResponse;

use PaynetEasy\PaynetEasyApi\Transport\GatewayClient;
use PaynetEasy\PaynetEasyApi\Query\QueryFactory;
use PaynetEasy\PaynetEasyApi\Callback\CallbackFactory;
use PaynetEasy\PaynetEasyApi\Callback\AbstractCallback;
use PaynetEasy\PaynetEasyApi\Callback\CustomerReturnCallback;

use PaynetEasy\PaynetEasyApi\Exception\ValidationException;
use PaynetEasy\PaynetEasyApi\Exception\StatusNotConfirmedException;
use PaynetEasy\PaynetEasyApi\Exception\RequestException;
use RuntimeException;
use Exception;

class PaymentProcessor
{
    /**
     * Payment changed and should be saved
     */
    const HANDLER_SAVE_CHANGES      = 'save_payment';

    /**
     * Payment status not changed and should be updated
     */
    const HANDLER_STATUS_UPDATE     = 'status_update';

    /**
     * Html received and should be displayed
     */
    const HANDLER_SHOW_HTML         = 'show_html';

    /**
     * Redirect url received, customer should be to it
     */
    const HANDLER_REDIRECT          = 'redirect';

    /**
     * Payment processing ended
     */
    const HANDLER_FINISH_PROCESSING = 'finish_processing';

    /**
     * Exception handle needed
     */
    const HANDLER_CATCH_EXCEPTION   = 'catch_exception';

    /**
     * Allowed handlers list
     *
     * @var array
     */
    static protected $allowedHandlers = array
    (
        self::HANDLER_SAVE_CHANGES,
        self::HANDLER_STATUS_UPDATE,
        self::HANDLER_SHOW_HTML,
        self::HANDLER_REDIRECT,
        self::HANDLER_FINISH_PROCESSING,
        self::HANDLER_CATCH_EXCEPTION
    );

    /**
     * PaynetEasy gateway client
     *
     * @var \PaynetEasy\PaynetEasyApi\Transport\GatewayClientInterface
     */
    protected $gatewayClient;

    /**
     * API request queries factory
     *
     * @var \PaynetEasy\PaynetEasyApi\Query\QueryFactoryInterface
     */
    protected $queryFactory;

    /**
     * API callbacks factory
     *
     * @var \PaynetEasy\PaynetEasyApi\Callback\CallbackFactoryInterface
     */
    protected $callbackFactory;

    /**
     * Handlers for processing actions
     *
     * @var array
     */
    protected $handlers = array();

    /**
     * An approved callback or customer return is confirmed by a status request
     *
     * @var boolean
     */
    protected $confirmApprovedCallback = true;

    /**
     * The payment must know its amount and currency to confirm an approval and to
     * accept a callback. False: the shop checks the paid amount itself, the amount
     * and the currency are compared only when the payment knows them.
     *
     * @var boolean
     */
    protected $paymentAmountRequired = true;

    /**
     * A checked callback with the status "error" ends with an exception
     *
     * @var boolean
     */
    protected $errorCallbackThrows = false;

    /**
     * A customer return with the status "processing" is accepted (the shop handles
     * a not finished payment itself); by default it is refused
     *
     * @var boolean
     */
    protected $customerReturnProcessingAllowed = false;

    /**
     * The gateway status answer that confirmed the last approved callback
     *
     * @var Response|null
     */
    protected $confirmedStatus;

    /**
     * The request of the last executeQuery() call was sent or may have been sent
     *
     * @var boolean
     */
    protected $lastRequestSent = false;

    /**
     * @see PaymentProcessor::setHandlers()
     *
     * @param       array       $handlers         Handlers callbacks
     */
    public function __construct(array $handlers = array())
    {
        $this->setHandlers($handlers);
    }

    /**
     * Executes payment API query
     *
     * @param       string                  $queryName              Payment API query name
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction for processing
     *
     * @return      Response                                        Query response
     */
    public function executeQuery($queryName, PaymentTransaction $paymentTransaction)
    {
        $this->lastRequestSent = false;

        $query = $this->getQuery($queryName);
        $response = null;

        try
        {
            $request  = $query->createRequest($paymentTransaction);

            try
            {
                $response = $this->makeRequest($request);
            }
            catch (Exception $e)
            {
                $this->lastRequestSent = $this->isRequestSentBy($e);
                throw $e;
            }

            $this->lastRequestSent = true;
            $query->processResponse($paymentTransaction, $response);
        }
        catch (Exception $e)
        {
            $this->handleException($e, $paymentTransaction, $response);
            return;
        }

        $this->handleQueryResult($paymentTransaction, $response);

        return $response;
    }

    /**
     * Executes payment gateway processor for customer return from payment form or 3D-auth
     *
     * @param       CallbackResponse        $callbackResponse       Callback object with data from payment gateway
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction for processing
     *
     * @return      CallbackResponse                                Validated payment gateway callback
     */
    public function processCustomerReturn(CallbackResponse $callbackResponse, PaymentTransaction $paymentTransaction)
    {
        $callbackResponse->setType('customer_return');

        return $this->processPaynetEasyCallback($callbackResponse, $paymentTransaction);
    }

    /**
     * Executes payment gateway processor for PaynetEasy payment callback
     *
     * @param       CallbackResponse        $callbackResponse       Callback object with data from payment gateway
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction for processing
     *
     * @return      CallbackResponse                                Validated payment gateway callback
     */
    public function processPaynetEasyCallback(CallbackResponse $callbackResponse, PaymentTransaction $paymentTransaction)
    {
        // The answer of an earlier callback is not shown as the answer for this one
        $this->confirmedStatus = null;

        try
        {
            // A refund or chargeback notification is not the result of the payment, whatever
            // its status is (a declined refund does not decline the paid order): the
            // transaction is not changed by it and it does not reach the shop as a payment
            // result, also when the confirmation is turned off
            if (in_array($callbackResponse->getType(), array('reversal', 'chargeback'), true))
            {
                throw new ValidationException("Callback of type '{$callbackResponse->getType()}' " .
                                              "is not a payment result");
            }

            $this->getCallback($callbackResponse->getType())
                 ->processCallback($paymentTransaction, $callbackResponse);

            if ($paymentTransaction->isApproved() && $this->confirmApprovedCallback)
            {
                $this->confirmApprovedStatus($paymentTransaction);
            }
        }
        catch (Exception $e)
        {
            $this->handleException($e, $paymentTransaction, $callbackResponse);
            return;
        }

        $this->handleQueryResult($paymentTransaction, $callbackResponse);

        return $callbackResponse;
    }

    /**
     * True if the request of the last executeQuery() call was sent or may have been sent
     * to the gateway: the gateway may have the payment, so its status is asked before a
     * new attempt. False if the query failed before sending (e.g. invalid payment data)
     * or the connection to the gateway was not made. Read it in the exception handler.
     *
     * @return      boolean
     */
    public function isLastRequestSent()
    {
        return $this->lastRequestSent;
    }

    /**
     * True if the request may have reached the gateway when the gateway client threw
     * this exception. Unknown errors count as sent: a payment taken for not sent could
     * be paid twice.
     *
     * @param       Exception       $exception      Error of the gateway client
     *
     * @return      boolean
     */
    protected function isRequestSentBy(Exception $exception)
    {
        if ($exception instanceof RequestException)
        {
            return $exception->isRequestSent();
        }

        // The gateway client checks the request before sending it
        if ($exception instanceof ValidationException)
        {
            return false;
        }

        // ResponseException: an answer was read
        return true;
    }

    /**
     * The gateway status answer that confirmed the last approved callback
     *
     * @return      Response|null
     */
    public function getConfirmedStatus()
    {
        return $this->confirmedStatus;
    }

    /**
     * @see PaymentProcessor::$paymentAmountRequired
     *
     * @param       boolean     $required
     *
     * @return      self
     */
    public function setPaymentAmountRequired($required)
    {
        $this->paymentAmountRequired = (bool) $required;

        return $this;
    }

    /**
     * @see PaymentProcessor::$errorCallbackThrows
     *
     * @param       boolean     $throws
     *
     * @return      self
     */
    public function setErrorCallbackThrows($throws)
    {
        $this->errorCallbackThrows = (bool) $throws;

        return $this;
    }

    /**
     * @see PaymentProcessor::$customerReturnProcessingAllowed
     *
     * @param       boolean     $allowed
     *
     * @return      self
     */
    public function setCustomerReturnProcessingAllowed($allowed)
    {
        $this->customerReturnProcessingAllowed = (bool) $allowed;

        return $this;
    }

    /**
     * Turns the status request after an approved callback on or off.
     *
     * @param       boolean     $confirm        True to confirm approved callbacks
     *
     * @return      self
     */
    public function setConfirmApprovedCallback($confirm)
    {
        $this->confirmApprovedCallback = (bool) $confirm;

        return $this;
    }

    /**
     * Asks the gateway for the status of an approved payment. The callback
     * fields besides the signed ones are not trusted: the payment is approved
     * only if the gateway confirms it for the same payment, amount and currency.
     * Otherwise the transaction is processing again and an exception is thrown.
     *
     * @param       PaymentTransaction      $paymentTransaction     Approved payment transaction
     *
     * @throws      StatusNotConfirmedException                     Status not confirmed (a ValidationException)
     */
    protected function confirmApprovedStatus(PaymentTransaction $paymentTransaction)
    {
        $this->confirmedStatus = null;

        $payment = $paymentTransaction->getPayment();

        // Without the amount and currency of the payment the approval can not be compared
        // with the order: it is not confirmed
        $knowsMoney = is_numeric($payment->getAmount()) && (float) $payment->getAmount() > 0
                   && strlen(trim((string) $payment->getCurrency())) > 0;

        if ($this->paymentAmountRequired && !$knowsMoney)
        {
            $paymentTransaction->setStatus(PaymentTransaction::STATUS_PROCESSING);

            $exception = new StatusNotConfirmedException('Payment status was not confirmed: the payment has no amount or currency to compare');
            throw $exception->setReason(StatusNotConfirmedException::REASON_NO_PAYMENT_MONEY);
        }

        try
        {
            $request  = $this->getQuery('status')->createRequest($paymentTransaction);
            $response = $this->makeRequest($request);
        }
        catch (Exception $e)
        {
            $paymentTransaction->setStatus(PaymentTransaction::STATUS_PROCESSING);

            $exception = new StatusNotConfirmedException('Payment status was not confirmed by the gateway: ' . $e->getMessage(), 0, $e);
            throw $exception->setReason(StatusNotConfirmedException::REASON_REQUEST_FAILED);
        }

        $failed = array();
        $field  = function ($name) use ($response)
        {
            return isset($response[$name]) && is_scalar($response[$name]) ? trim((string) $response[$name]) : '';
        };

        if ($response->getType() !== 'status-response' || $response->getStatus() !== PaymentTransaction::STATUS_APPROVED)
        {
            $failed[] = 'status';
        }

        if ($field('paynet-order-id') !== (string) $payment->getPaynetId())
        {
            $failed[] = 'paynet-order-id';
        }

        // The answer must name the order, and the amount and currency when the payment knows them
        if ($field('merchant-order-id') !== (string) $payment->getClientId())
        {
            $failed[] = 'merchant-order-id';
        }

        if (strlen($field('transaction-type')) > 0
            && !in_array(strtolower($field('transaction-type')), array('sale', 'preauth', 'capture', 'transfer')))
        {
            $failed[] = 'transaction-type';
        }

        // The signed callback fields do not name the type of the operation: an approval of
        // a preauth must not confirm the capture of the same payment, so the answer for a
        // capture must say that it is a capture
        if (strtolower((string) $paymentTransaction->getProcessorName()) === 'capture'
            && strtolower($field('transaction-type')) !== 'capture')
        {
            $failed[] = 'transaction-type';
        }

        if (    (    $this->paymentAmountRequired
                 ||  (is_numeric($payment->getAmount()) && (float) $payment->getAmount() > 0))
            &&  (   !is_numeric($field('amount'))
                 || round((float) $field('amount') * 100) != round((float) $payment->getAmount() * 100)))
        {
            $failed[] = 'amount';
        }

        if (    ($this->paymentAmountRequired || strlen(trim((string) $payment->getCurrency())) > 0)
            &&  strtoupper($field('currency')) !== strtoupper(trim((string) $payment->getCurrency())))
        {
            $failed[] = 'currency';
        }

        if (!empty($failed))
        {
            $paymentTransaction->setStatus(PaymentTransaction::STATUS_PROCESSING);

            // The message text is kept as before (shops may read the field names from it)
            $exception = new StatusNotConfirmedException('Payment status was not confirmed by the gateway: ' . implode(', ', $failed));
            throw $exception->setReason(StatusNotConfirmedException::REASON_MISMATCH)
                            ->setFailedFields($failed)
                            ->setGatewayStatus($response->getStatus());
        }

        $this->confirmedStatus = $response;
    }

    /**
     * Create API query object by API query method
     *
     * @param       string              $apiQueryName                       API query method
     *
     * @return      \PaynetEasy\PaynetEasyApi\Query\QueryInterface          API query object
     */
    public function getQuery($apiQueryName)
    {
        return $this->getQueryFactory()
                    ->getQuery($apiQueryName);
    }

    /**
     * Create API callback processor by callback response
     *
     * @param       string              $callbackType                       Callback response type
     *
     * @return      \PaynetEasy\PaynetEasyApi\Callback\CallbackInterface    Callback processor
     */
    public function getCallback($callbackType)
    {
        $callback = $this->getCallbackFactory()
                         ->getCallback($callbackType);

        if ($callback instanceof AbstractCallback)
        {
            $callback->setPaymentAmountRequired($this->paymentAmountRequired)
                     ->setErrorCallbackThrows($this->errorCallbackThrows);
        }

        if ($callback instanceof CustomerReturnCallback)
        {
            $callback->setProcessingAllowed($this->customerReturnProcessingAllowed);
        }

        return $callback;
    }

    /**
     * Make request to the PaynetEasy gateway
     *
     * @param   \PaynetEasy\PaynetEasyApi\Transport\Request     $request    Request data
     *
     * @return  \PaynetEasy\PaynetEasyApi\Transport\Response                Response data
     */
    public function makeRequest(Request $request)
    {
        return $this->getGatewayClient()
                    ->makeRequest($request);
    }

    /**
     * Set handler callback for processing action.
     *
     * @see PaymentProcessor::callHandler()
     *
     * @param       string          $handlerName            Handler name
     * @param       callable        $handlerCallback        Handler callback
     *
     * @return      self
     */
    public function setHandler($handlerName, $handlerCallback)
    {
        $this->checkHandlerName($handlerName);

        if (!is_callable($handlerCallback))
        {
            throw new RuntimeException("Handler callback must be callable");
        }

        $this->handlers[$handlerName] = $handlerCallback;

        return $this;
    }

    /**
     * Set handlers. Handlers array must follow new format:
     * [<handlerName>:string => <handlerCallback>:callable]
     *
     * @see PaymentProcessor::setHandler()
     *
     * @param       array       $handlers         Handlers callbacks
     *
     * @return      self
     */
    public function setHandlers(array $handlers)
    {
        foreach ($handlers as $handlerName => $handlerCallback)
        {
            $this->setHandler($handlerName, $handlerCallback);
        }

        return $this;
    }

    /**
     * Remove handler for processing action
     *
     * @param       string          $handlerName            Handler name
     *
     * @return      self
     */
    public function removeHandler($handlerName)
    {
        $this->checkHandlerName($handlerName);

        unset($this->handlers[$handlerName]);

        return $this;
    }

    /**
     * Remove all handlers
     *
     * @return     self
     */
    public function removeHandlers()
    {
        $this->handlers = array();

        return $this;
    }

    /**
     * Set gateway client
     *
     * @param       GatewayClientInterface      $gatewayClient      Gateway client
     *
     * @return      self
     */
    public function setGatewayClient(GatewayClientInterface $gatewayClient)
    {
        $this->gatewayClient = $gatewayClient;

        return $this;
    }

    /**
     * Set query factory
     *
     * @param       QueryFactoryInterface       $queryFactory       Query factory
     *
     * @return      self
     */
    public function setQueryFactory(QueryFactoryInterface $queryFactory)
    {
        $this->queryFactory = $queryFactory;

        return $this;
    }

    /**
     * Set callback factory
     *
     * @param       CallbackFactoryInterface        $callbackFactory        Callback factory
     *
     * @return      self
     */
    public function setCallbackFactory(CallbackFactoryInterface $callbackFactory)
    {
        $this->callbackFactory = $callbackFactory;

        return $this;
    }

    /**
     * Get getaway client
     *
     * @return      GatewayClientInterface      Gateway client
     */
    public function getGatewayClient()
    {
        if (!is_object($this->gatewayClient))
        {
            $this->gatewayClient = new GatewayClient;
        }

        return $this->gatewayClient;
    }

    /**
     * Get query factory
     *
     * @return      QueryFactoryInterface       Query factory
     */
    public function getQueryFactory()
    {
        if (!is_object($this->queryFactory))
        {
            $this->queryFactory = new QueryFactory;
        }

        return $this->queryFactory;
    }

    /**
     * Get callback factory
     *
     * @return      CallbackFactoryInterface        Callback factory
     */
    public function getCallbackFactory()
    {
        if (!is_object($this->callbackFactory))
        {
            $this->callbackFactory = new CallbackFactory;
        }

        return $this->callbackFactory;
    }

    /**
     * Handle query result.
     * Method calls handlers for:
     *  - self::HANDLER_SAVE_CHANGES            always
     *  - self::HANDLER_STATUS_UPDATE           if needed payment transaction status update
     *  - self::HANDLER_SHOW_HTML               if needed to show response html
     *  - self::HANDLER_REDIRECT                if needed to redirect to response URL
     *  - self::HANDLER_FINISH_PROCESSING       if not additional action needed
     *
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     * @param       Response                $response               Query result
     */
    protected function handleQueryResult(PaymentTransaction $paymentTransaction, Response $response)
    {
        $this->callHandler(self::HANDLER_SAVE_CHANGES, $paymentTransaction, $response);

        if ($response->isRedirectNeeded())
        {
            $this->callHandler(self::HANDLER_REDIRECT, $response, $paymentTransaction);
        }
        elseif ($response->isShowHtmlNeeded())
        {
            $this->callHandler(self::HANDLER_SHOW_HTML, $response, $paymentTransaction);
        }
        elseif ($response->isStatusUpdateNeeded())
        {
            $this->callHandler(self::HANDLER_STATUS_UPDATE, $response, $paymentTransaction);
        }
        else
        {
            $this->callHandler(self::HANDLER_FINISH_PROCESSING, $paymentTransaction, $response);
        }
    }

    /**
     * Handle throwned exception. If configured self::HANDLER_CATCH_EXCEPTION, handler will be called,
     * if not - exception will be rethrowned.
     *
     * @param       Exception               $exception              Exception to handle
     * @param       PaymentTransaction      $paymentTransaction     Payment transaction
     * @param       Response                $response               Response or CallbackResponse
     *
     * @throws      Exception                                       Rethrowned exception, if has not self::HANDLER_CATCH_EXCEPTION
     */
    protected function handleException(Exception $exception, PaymentTransaction $paymentTransaction, ?Response $response = null)
    {
        $this->callHandler(self::HANDLER_SAVE_CHANGES, $paymentTransaction, $response);

        if (!$this->hasHandler(self::HANDLER_CATCH_EXCEPTION))
        {
            throw $exception;
        }

        $this->callHandler(self::HANDLER_CATCH_EXCEPTION, $exception, $paymentTransaction, $response);
    }

    /**
     * Executes handler callback.
     * Method receives at least one parameter - handler name,
     * all other parameters will be passed to handler callback.
     *
     * @param       string      $handlerName        Handler name
     *
     * @return      self
     */
    protected function callHandler($handlerName)
    {
        $this->checkHandlerName($handlerName);

        $arguments = func_get_args();
        array_shift($arguments);

        if ($this->hasHandler($handlerName))
        {
            call_user_func_array($this->handlers[$handlerName], $arguments);
        }

        return $this;
    }

    /**
     * Check if handler name is allowed
     *
     * @param       string      $handlerName        Handler name
     *
     * @throws      RuntimeException                Handler name not allowed
     */
    protected function checkHandlerName($handlerName)
    {
        if (!in_array($handlerName, static::$allowedHandlers))
        {
            throw new RuntimeException("Unknown handler name: '{$handlerName}'");
        }
    }

    /**
     * True if processor has handler callback for given handler name
     *
     * @param       string      $handlerName        Handler name
     *
     * @return      boolean
     */
    protected function hasHandler($handlerName)
    {
        return array_key_exists($handlerName, $this->handlers);
    }
}