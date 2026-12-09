<?php

namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\PaymentData\Payment;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use ReflectionClass;
use ReflectionMethod;

class ReversalStatusQueryTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider reversalTypeProvider
     */
    public function testReversalAnswerIsAccepted($type)
    {
        $this->assertNull($this->validate('PaynetEasy\PaynetEasyApi\Query\ReversalStatusQuery', $this->answer($type, '77')));
    }

    /**
     * @dataProvider reversalTypeProvider
     */
    public function testStatusQueryRefusesReversalAnswerForPlainPayment($type)
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate('PaynetEasy\PaynetEasyApi\Query\StatusQuery', $this->answer($type, '77')));
    }

    public function testAnswerForAnotherPaymentIsRefused()
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate('PaynetEasy\PaynetEasyApi\Query\ReversalStatusQuery', $this->answer('reversal', '99')));
    }

    public function testAnswerOfAnotherTypeIsRefused()
    {
        $answer = $this->answer('reversal', '77');
        $answer['type'] = 'sale-response';

        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate('PaynetEasy\PaynetEasyApi\Query\ReversalStatusQuery', $answer));
    }

    public function testRequestIsSentAsStatusMethod()
    {
        $query = (new QueryFactory)->getQuery('reversal-status');

        $property = new \ReflectionProperty('PaynetEasy\PaynetEasyApi\Query\Prototype\Query', 'apiMethod');
        $property->setAccessible(true);

        $this->assertSame('status', $property->getValue($query));
    }

    public function reversalTypeProvider()
    {
        return array(array('reversal'), array('chargeback'));
    }

    protected function answer($type, $paynetId)
    {
        return new Response(array
        (
            'type'              => 'status-response',
            'status'            => 'approved',
            'paynet-order-id'   =>  $paynetId,
            'merchant-order-id' => '5',
            'serial-number'     => '1',
            'transaction-type'  =>  $type,
            'amount'            => '10.00',
            'currency'          => 'EUR'
        ));
    }

    /**
     * @return      \Exception|null        The exception of the check
     */
    protected function validate($queryClass, Response $answer)
    {
        $payment = new Payment(array('client_id' => '5', 'paynet_id' => '77'));
        $paymentTransaction = new PaymentTransaction(array('payment' => $payment));

        $query  = (new ReflectionClass($queryClass))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($queryClass, 'validateResponseOnSuccess');
        $method->setAccessible(true);

        try
        {
            $method->invoke($query, $paymentTransaction, $answer);
        }
        catch (\Exception $e)
        {
            return $e;
        }

        return null;
    }
}
