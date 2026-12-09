<?php

namespace PaynetEasy\PaynetEasyApi;

use PaynetEasy\PaynetEasyApi\PaymentData\Payment;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\PaymentData\QueryConfig;
use PaynetEasy\PaynetEasyApi\Transport\Request;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use PaynetEasy\PaynetEasyApi\Transport\CallbackResponse;
use PaynetEasy\PaynetEasyApi\Transport\GatewayClientInterface;

/**
 * The status request that confirms an approved callback (the gateway is replaced by a stub)
 */
class PaymentProcessorConfirmationTest extends \PHPUnit_Framework_TestCase
{
    const KEY = 'key';

    /**
     * @var ConfirmationGatewayClient
     */
    protected $client;

    /**
     * @var \Exception|null
     */
    protected $caught;

    protected function setUp()
    {
        $this->client = new ConfirmationGatewayClient;
        $this->caught = null;
    }

    public function testApprovalIsConfirmedAndTheAnswerIsKept()
    {
        $processor   = $this->processor();
        $transaction = $this->transaction('10.00', 'EUR');
        $this->client->response = $this->answer();

        $processor->processPaynetEasyCallback($this->callback('approved'), $transaction);

        $this->assertTrue($transaction->isApproved());
        $this->assertNotNull($processor->getConfirmedStatus());
        $this->assertNull($this->caught);
    }

    public function testConfirmedStatusIsClearedByTheNextCallback()
    {
        $processor   = $this->processor();
        $this->client->response = $this->answer();
        $processor->processPaynetEasyCallback($this->callback('approved'), $this->transaction('10.00', 'EUR'));

        $this->assertNotNull($processor->getConfirmedStatus());

        // a callback with a wrong signature
        $bad = $this->callback('approved');
        $bad['control'] = str_repeat('0', 40);
        $processor->processPaynetEasyCallback($bad, $this->transaction('10.00', 'EUR'));

        $this->assertNull($processor->getConfirmedStatus());
        $this->assertNotNull($this->caught);
    }

    public function testPaymentWithoutMoneyIsNotConfirmedByDefault()
    {
        $transaction = $this->transaction(null, null);
        $this->client->response = $this->answer();

        $this->processor()->processPaynetEasyCallback($this->callback('approved'), $transaction);

        $this->assertFalse($transaction->isApproved());
        $this->assertTrue($transaction->isProcessing());
        $this->assertNotNull($this->caught);
    }

    public function testPaymentWithoutMoneyIsConfirmedWhenTheAmountIsNotRequired()
    {
        $transaction = $this->transaction(null, null);
        $this->client->response = $this->answer();

        $this->processor()->setPaymentAmountRequired(false)
             ->processPaynetEasyCallback($this->callback('approved'), $transaction);

        $this->assertTrue($transaction->isApproved());
        $this->assertNull($this->caught);
    }

    public function testKnownAmountIsStillComparedWhenTheAmountIsNotRequired()
    {
        $transaction = $this->transaction('10.00', 'EUR');
        $this->client->response = $this->answer(array('amount' => '11.00'));

        $this->processor()->setPaymentAmountRequired(false)
             ->processPaynetEasyCallback($this->callback('approved'), $transaction);

        $this->assertFalse($transaction->isApproved());
        $this->assertTrue($transaction->isProcessing());
        $this->assertNotNull($this->caught);
    }

    public function testKnownCurrencyIsStillComparedWhenTheAmountIsNotRequired()
    {
        $transaction = $this->transaction('10.00', 'EUR');
        $this->client->response = $this->answer(array('currency' => 'USD'));

        $this->processor()->setPaymentAmountRequired(false)
             ->processPaynetEasyCallback($this->callback('approved'), $transaction);

        $this->assertFalse($transaction->isApproved());
        $this->assertNotNull($this->caught);
    }

    public function testApprovalOfPreauthDoesNotConfirmACapture()
    {
        $transaction = $this->transaction('10.00', 'EUR');
        $this->client->response = $this->answer(array('transaction-type' => 'preauth'));

        // the signed fields are the same for the approval of a preauth: the type of the
        // callback comes from the request
        $this->processor()->processPaynetEasyCallback($this->callback('approved', 'capture'), $transaction);

        $this->assertFalse($transaction->isApproved());
        $this->assertNotNull($this->caught);
    }

    public function testApprovalOfCaptureConfirmsACapture()
    {
        $transaction = $this->transaction('10.00', 'EUR');
        $this->client->response = $this->answer(array('transaction-type' => 'capture'));

        $this->processor()->processPaynetEasyCallback($this->callback('approved', 'capture'), $transaction);

        $this->assertTrue($transaction->isApproved());
        $this->assertNull($this->caught);
    }

    /**
     * @return PaymentProcessor
     */
    protected function processor()
    {
        $caught = &$this->caught;
        $noop   = function () {};

        $processor = new PaymentProcessor(array
        (
            PaymentProcessor::HANDLER_SAVE_CHANGES      => $noop,
            PaymentProcessor::HANDLER_REDIRECT          => $noop,
            PaymentProcessor::HANDLER_SHOW_HTML         => $noop,
            PaymentProcessor::HANDLER_STATUS_UPDATE     => $noop,
            PaymentProcessor::HANDLER_FINISH_PROCESSING => $noop,
            PaymentProcessor::HANDLER_CATCH_EXCEPTION   => function ($exception) use (&$caught) { $caught = $exception; }
        ));

        return $processor->setGatewayClient($this->client);
    }

    protected function transaction($amount, $currency)
    {
        $payment = new Payment;
        $payment->setClientId('5')->setPaynetId('77');

        if ($amount !== null)
        {
            $payment->setAmount($amount);
        }

        if ($currency !== null)
        {
            $payment->setCurrency($currency);
        }

        $transaction = new PaymentTransaction;
        $transaction->setPayment($payment)
                    ->setStatus(PaymentTransaction::STATUS_PROCESSING)
                    ->setQueryConfig(new QueryConfig(array
                    (
                        'end_point'    => '1',
                        'login'        => 'login',
                        'signing_key'  => self::KEY,
                        'redirect_url' => 'http://example.com',
                        'site_url'     => 'http://example.com'
                    )));

        return $transaction;
    }

    protected function callback($status, $type = 'sale')
    {
        return new CallbackResponse(array
        (
            'type'           => $type,
            'status'         => $status,
            'orderid'        => '77',
            'merchant_order' => '5',
            'client_orderid' => '5',
            'amount'         => '10.00',
            'control'        => sha1($status . '77' . '5' . self::KEY)
        ));
    }

    protected function answer(array $override = array())
    {
        return new Response($override + array
        (
            'type'              => 'status-response',
            'status'            => 'approved',
            'paynet-order-id'   => '77',
            'merchant-order-id' => '5',
            'serial-number'     => '1',
            'transaction-type'  => 'sale',
            'amount'            => '10.00',
            'currency'          => 'EUR'
        ));
    }
}

class ConfirmationGatewayClient implements GatewayClientInterface
{
    public $response;

    public function makeRequest(Request $request)
    {
        return $this->response;
    }
}
