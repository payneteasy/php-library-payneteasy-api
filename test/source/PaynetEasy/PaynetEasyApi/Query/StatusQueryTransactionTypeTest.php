<?php

namespace PaynetEasy\PaynetEasyApi\Query;

use PaynetEasy\PaynetEasyApi\PaymentData\Payment;
use PaynetEasy\PaynetEasyApi\PaymentData\PaymentTransaction;
use PaynetEasy\PaynetEasyApi\Transport\Response;
use ReflectionClass;
use ReflectionMethod;

/**
 * An approved status answer is an approval of the payment only for a payment operation
 */
class StatusQueryTransactionTypeTest extends \PHPUnit_Framework_TestCase
{
    /**
     * @dataProvider paymentTypeProvider
     */
    public function testApprovedPaymentOperationIsAccepted($type)
    {
        $this->assertNull($this->validate($this->answer($type)));
    }

    /**
     * @dataProvider afterPaymentTypeProvider
     */
    public function testApprovedOperationAfterPaymentIsRefused($type)
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate($this->answer($type)));
    }

    public function testUnknownTypeIsRefused()
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate($this->answer('something-else')));
    }

    public function testTypeOfTheTransactionOperationIsAccepted()
    {
        $this->assertNull($this->validate($this->answer('account-verification'), 'sync-account-verification'));
    }

    public function testCancelIsRefusedWhateverTheTransactionOperation()
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate($this->answer('cancel'), 'cancel'));
    }

    public function testReversalIsAcceptedForReturnedPayment()
    {
        $this->assertNull($this->validate($this->answer('reversal'), 'return', Payment::STATUS_RETURN));
    }

    /**
     * @dataProvider cancelTypeProvider
     */
    public function testCancelIsRefusedForReturnedPayment($type)
    {
        $this->assertInstanceOf('PaynetEasy\PaynetEasyApi\Exception\ValidationException',
                                $this->validate($this->answer($type), 'return', Payment::STATUS_RETURN));
    }

    public function paymentTypeProvider()
    {
        return array(array(''), array('sale'), array('SALE'), array('preauth'), array('capture'), array('transfer'));
    }

    public function afterPaymentTypeProvider()
    {
        return array(array('cancel'), array('void'), array('reversal'), array('return'), array('chargeback'));
    }

    public function cancelTypeProvider()
    {
        return array(array('cancel'), array('void'), array('chargeback'));
    }

    protected function answer($type)
    {
        $fields = array
        (
            'type'              => 'status-response',
            'status'            => 'approved',
            'paynet-order-id'   => '77',
            'merchant-order-id' => '5',
            'serial-number'     => '1',
            'amount'            => '10.00',
            'currency'          => 'EUR'
        );

        if ($type !== '')
        {
            $fields['transaction-type'] = $type;
        }

        return new Response($fields);
    }

    /**
     * @return      \Exception|null        The exception of the check
     */
    protected function validate(Response $answer, $processorName = 'sale', $paymentStatus = null)
    {
        $payment = new Payment(array('client_id' => '5', 'paynet_id' => '77', 'amount' => '10.00', 'currency' => 'EUR'));

        if ($paymentStatus !== null)
        {
            $payment->setStatus($paymentStatus);
        }

        $paymentTransaction = new PaymentTransaction(array('payment' => $payment));
        $paymentTransaction->setProcessorType(PaymentTransaction::PROCESSOR_QUERY);
        $paymentTransaction->setProcessorName($processorName);

        $query  = (new ReflectionClass('PaynetEasy\PaynetEasyApi\Query\StatusQuery'))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod('PaynetEasy\PaynetEasyApi\Query\StatusQuery', 'validateResponseOnSuccess');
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
