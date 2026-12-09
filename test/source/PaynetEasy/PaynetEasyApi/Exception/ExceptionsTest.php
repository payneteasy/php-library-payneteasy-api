<?php

namespace PaynetEasy\PaynetEasyApi\Exception;

class ExceptionsTest extends \PHPUnit_Framework_TestCase
{
    public function testTransactionNotFoundByOrderId()
    {
        $exception = new TransactionNotFoundByOrderId('12<script>');

        $this->assertEquals('12<script>', $exception->getOrderId());
        $this->assertFalse(strpos($exception->getMessage(), '<'));
        $this->assertFalse(strpos($exception->getMessage(), '%s'));
    }

    public function testTransactionNotFoundByPaynetId()
    {
        $exception = new TransactionNotFoundByPaynetId('77');

        $this->assertEquals('77', $exception->getPaynetId());
        $this->assertTrue(strpos($exception->getMessage(), '77') !== false);
    }

    public function testPaynetIdUndefined()
    {
        $this->assertEquals('5', (new PaynetIdUndefined('5'))->getPaynetId());
    }

    public function testTransactionHasWrongState()
    {
        $exception = new TransactionHasWrongState('done', 'explain');

        $this->assertEquals('done', $exception->getState());
        $this->assertEquals('explain', $exception->getExplain());
    }

    public function testRequestExceptionConnected()
    {
        // unknown means that the gateway may have got the request
        $this->assertTrue((new RequestException('x'))->isConnected());
        $this->assertFalse((new RequestException('x'))->setConnected(false)->isConnected());
        $this->assertTrue((new RequestException('x'))->setConnected(true)->isConnected());
    }

    public function testRequestExceptionConnectedSurvivesSerialization()
    {
        $this->assertFalse(unserialize(serialize((new RequestException('x'))->setConnected(false)))->isConnected());
        $this->assertTrue(unserialize(serialize((new RequestException('x'))->setConnected(true)))->isConnected());
    }
}
