<?php

namespace PaynetEasy\PaynetEasyApi\PaymentData;

use PaynetEasy\PaynetEasyApi\Exception\PaynetException;
use RuntimeException;

class DataTest extends \PHPUnit_Framework_TestCase
{
    public function testCreditCardSerializationHasNoNumberAndCvv()
    {
        $card = new CreditCard;
        $card->setCreditCardNumber('4444555566661111');
        $card->setCvv2('987');
        $card->setCardPrintedName('Vasya Pupkin');

        $serialized = serialize($card);

        $this->assertFalse(strpos($serialized, '4444555566661111') !== false);
        $this->assertFalse(strpos($serialized, '987') !== false);
        $this->assertTrue(strpos($serialized, 'Vasya Pupkin') !== false);
    }

    public function testRecurrentCardSerializationHasNoCvv()
    {
        $card = new RecurrentCard;
        $card->setPaynetId(77);
        $card->setCvv2('123');

        $serialized = serialize($card);

        $this->assertFalse(strpos($serialized, 'cvv2') !== false);
        $this->assertEquals(77, unserialize($serialized)->getPaynetId());
    }

    public function testDebugOutputHasNoNumberAndCvv()
    {
        $card = new CreditCard;
        $card->setCreditCardNumber('4444555566661111');
        $card->setCvv2('987');

        $output = print_r($card, true);

        $this->assertFalse(strpos($output, '4444555566661111') !== false);
        $this->assertFalse(strpos($output, '987') !== false);
        $this->assertTrue(strpos($output, '1111') !== false);
    }

    public function testSerializedErrorsKeepNoTrace()
    {
        $transaction = new PaymentTransaction;
        $transaction->addError(new RuntimeException('failed'));

        $serialized = serialize($transaction);

        $this->assertFalse(strpos($serialized, 'trace') !== false);
        $this->assertTrue(strpos($serialized, 'RuntimeException: failed') !== false);
        $this->assertTrue(unserialize($serialized)->hasErrors());
    }

    public function testStaticPropertiesAreNotRestored()
    {
        $statusBefore = $this->readAttribute('PaynetEasy\PaynetEasyApi\PaymentData\Payment', 'allowedStatuses');

        $payment = new Payment;
        $payment->__unserialize(array('allowedStatuses' => array('x')));

        $this->assertEquals($statusBefore, $this->readAttribute('PaynetEasy\PaynetEasyApi\PaymentData\Payment', 'allowedStatuses'));
    }
}
