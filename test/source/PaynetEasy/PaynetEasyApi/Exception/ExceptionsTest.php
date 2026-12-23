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

    public function testRequestExceptionRequestSent()
    {
        // unknown means sent, not connected means not sent
        $this->assertTrue((new RequestException('x'))->isRequestSent());
        $this->assertFalse((new RequestException('x'))->setConnected(false)->isRequestSent());
        $this->assertFalse((new RequestException('x'))->setRequestSent(false)->isRequestSent());
        $this->assertTrue((new RequestException('x'))->setConnected(false)->setRequestSent(true)->isRequestSent());
    }

    public function testRequestSentException()
    {
        $exception = new RequestSentException('x', 500);

        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\RequestException', $exception);
        $this->assertTrue($exception->isRequestSent());
        $this->assertTrue($exception->isConnected());
        $this->assertTrue($exception->setConnected(false)->setRequestSent(false)->isRequestSent());
    }

    public function testRequestExceptionCodesSurviveSerialization()
    {
        $exception = (new RequestException('x', 7))->setConnected(false)->setRequestSent(false)->setHttpCode(0)->setCurlErrno(7);
        $restored  = unserialize(serialize($exception));

        $this->assertSame(0, (new RequestException('x'))->getHttpCode());
        $this->assertSame(0, (new RequestException('x'))->getCurlErrno());
        $this->assertSame(7, $restored->getCurlErrno());
        $this->assertSame(0, $restored->getHttpCode());
        $this->assertFalse($restored->isRequestSent());

        $restored = \PaynetEasy\PaynetEasyApi\Util\Serialization::unserialize(serialize((new RequestSentException('x'))->setHttpCode(502)));

        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\RequestSentException', $restored);
        $this->assertSame(502, $restored->getHttpCode());
        $this->assertTrue($restored->isRequestSent());
    }

    public function testRequestExceptionOfAnOlderVersionIsRestored()
    {
        // data of 1.1.9: message, code, file, line, connected
        $exception = new RequestException('x');
        $exception->__unserialize(array('x', 1, 'f', 1, false));

        $this->assertFalse($exception->isConnected());
        $this->assertFalse($exception->isRequestSent());
        $this->assertSame(0, $exception->getHttpCode());
    }

    public function testStatusNotConfirmedException()
    {
        $exception = (new StatusNotConfirmedException('x'))
            ->setFailedFields(array('amount', 'currency', 'amount'))
            ->setGatewayStatus(' Approved ');

        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException', $exception);
        $this->assertSame(StatusNotConfirmedException::REASON_MISMATCH, $exception->getReason());
        $this->assertSame(array('amount', 'currency'), $exception->getFailedFields());
        $this->assertSame('approved', $exception->getGatewayStatus());
        $this->assertFalse($exception->isStatusOnly());
        $this->assertTrue((new StatusNotConfirmedException('x'))->setFailedFields(array('status'))->isStatusOnly());

        $restored = \PaynetEasy\PaynetEasyApi\Util\Serialization::unserialize(serialize($exception));

        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\StatusNotConfirmedException', $restored);
        $this->assertSame(array('amount', 'currency'), $restored->getFailedFields());
        $this->assertSame('approved', $restored->getGatewayStatus());
    }
}
