<?php

namespace PaynetEasy\PaynetEasyApi;

use PaynetEasy\PaynetEasyApi\PaymentData\Payment;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\PaymentData\QueryConfig;
use PaynetEasy\PaynetEasyApi\Transport\Request;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use PaynetEasy\PaynetEasyApi\Transport\GatewayClientInterface;
use PaynetEasy\PaynetEasyApi\Exception\RequestException;
use PaynetEasy\PaynetEasyApi\Exception\RequestSentException;
use PaynetEasy\PaynetEasyApi\Exception\ResponseException;
use PaynetEasy\PaynetEasyApi\Exception\ValidationException;

/**
 * PaymentProcessor::isLastRequestSent() tells whether the last query left for the gateway
 * (the gateway is replaced by a stub)
 */
class PaymentProcessorRequestSentTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @var RequestSentGatewayClient
     */
    protected $client;

    protected function setUp()
    {
        $this->client = new RequestSentGatewayClient;
    }

    public function testAnsweredRequestIsSent()
    {
        $this->client->response = new Response(array
        (
            'type'              => 'status-response',
            'status'            => 'processing',
            'paynet-order-id'   => '77',
            'merchant-order-id' => '5',
            'serial-number'     => '1'
        ));

        $processor = $this->processor();
        $processor->executeQuery('status', $this->transaction());

        $this->assertTrue($processor->isLastRequestSent());
    }

    public function testInvalidPaymentIsNotSent()
    {
        $processor   = $this->processor();
        $transaction = $this->transaction();
        $transaction->getQueryConfig()->setSigningKey('');

        // a request that is not sent resets the flag of the previous one
        $this->client->exception = new ResponseException('empty');
        $processor->executeQuery('status', $this->transaction());
        $this->assertTrue($processor->isLastRequestSent());

        $processor->executeQuery('status', $transaction);
        $this->assertFalse($processor->isLastRequestSent());
    }

    public function testErrorsOfTheGatewayClient()
    {
        $cases = array
        (
            array((new RequestException('no connection'))->setConnected(false), false),
            array(new RequestException('unknown'), true),
            array(new RequestSentException('timeout'), true),
            array(new ResponseException('empty answer'), true),
            array(new ValidationException('invalid request'), false),
            array(new \RuntimeException('custom client'), true)
        );

        foreach ($cases as $case)
        {
            list($exception, $sent) = $case;

            $this->client->exception = $exception;
            $processor = $this->processor();
            $processor->executeQuery('status', $this->transaction());

            $this->assertSame($sent, $processor->isLastRequestSent(), get_class($exception));
        }
    }

    protected function processor()
    {
        $noop = function () {};

        $processor = new PaymentProcessor(array
        (
            PaymentProcessor::HANDLER_SAVE_CHANGES      => $noop,
            PaymentProcessor::HANDLER_STATUS_UPDATE     => $noop,
            PaymentProcessor::HANDLER_FINISH_PROCESSING => $noop,
            PaymentProcessor::HANDLER_CATCH_EXCEPTION   => $noop
        ));

        return $processor->setGatewayClient($this->client);
    }

    protected function transaction()
    {
        $transaction = new PaymentTransaction;
        $transaction->setPayment(new Payment(array('client_id' => '5', 'paynet_id' => '77')))
                    ->setStatus(PaymentTransaction::STATUS_PROCESSING)
                    ->setQueryConfig(new QueryConfig(array
                    (
                        'end_point'    => '1',
                        'login'        => 'login',
                        'signing_key'  => 'key'
                    )));

        return $transaction;
    }
}

class RequestSentGatewayClient implements GatewayClientInterface
{
    /**
     * @var Response|null
     */
    public $response;

    /**
     * @var \Exception|null
     */
    public $exception;

    public function makeRequest(Request $request)
    {
        if ($this->exception)
        {
            throw $this->exception;
        }

        return $this->response;
    }
}
