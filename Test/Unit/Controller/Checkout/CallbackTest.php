<?php
namespace Bambora\Online\Test\Unit\Controller\Checkout;

use Bambora\Online\Controller\Checkout\Callback;
use Bambora\Online\Helper\Data;
use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CallbackTest extends TestCase
{
    private const MD5_KEY = 'secret';

    /**
     * @var Callback|MockObject
     */
    private $callback;

    /**
     * @var Order|null
     */
    private $order;

    protected function setUp(): void
    {
        $this->order = null;
        $this->callback = $this->getMockBuilder(Callback::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['_getOrderByIncrementId'])
            ->getMock();
        $this->callback->method('_getOrderByIncrementId')->willReturnCallback(function () {
            return $this->order ?? $this->createOrder(null, null);
        });

        $helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getMd5Key'])
            ->getMock();
        $helper->method('getMd5Key')->willReturn(self::MD5_KEY);

        $store = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(\Magento\Store\Model\StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $this->setProperty('_bamboraHelper', $helper);
        $this->setProperty('_storeManager', $storeManager);
        $this->setProperty('_bamboraLogger', $this->createMock(\Bambora\Online\Logger\BamboraLogger::class));
    }

    public function testUnsignedCallbackDoesNotTellIfTheOrderExists(): void
    {
        $this->assertValidationMessage($this->params(['orderid' => 'NO-SUCH-ORDER'], 'wrong-key'), 'Validation failed');
    }

    public function testUnsignedCallbackDoesNotTellThePaymentMethod(): void
    {
        $this->order = $this->createOrder(1, 'checkmo');
        $this->assertValidationMessage($this->params([], 'wrong-key'), 'Validation failed');
    }

    public function testSignedCallbackForUnknownOrder(): void
    {
        $this->assertValidationMessage($this->params(['orderid' => 'NO-SUCH-ORDER']), 'Could not find order');
    }

    public function testSignedCallbackForOtherPaymentMethod(): void
    {
        $this->order = $this->createOrder(1, 'checkmo');
        $this->assertValidationMessage($this->params(), 'The order is not paid with Worldline Online Checkout');
    }

    public function testSignedCallbackForWorldlineOrderIsValid(): void
    {
        $this->order = $this->createOrder(1, CheckoutPayment::METHOD_CODE);
        $order = null;
        $message = '';
        $this->assertTrue($this->validate($this->params(), $order, $message), $message);
        $this->assertSame($this->order, $order);
    }

    public function testTransactionIdMustBeAlphanumeric(): void
    {
        $this->order = $this->createOrder(1, CheckoutPayment::METHOD_CODE);
        $this->assertValidationMessage($this->params(['txnid' => '../123']), 'No valid txnid');
    }

    public function testHashMustBeTheLastParameter(): void
    {
        $this->order = $this->createOrder(1, CheckoutPayment::METHOD_CODE);
        $this->assertValidationMessage($this->params() + ['extra' => '1'], 'The hash is not the last parameter');
    }

    public function testParametersAfterTheHashAreRemovedAndTheCallbackIsValid(): void
    {
        $this->order = $this->createOrder(1, CheckoutPayment::METHOD_CODE);
        $logger = $this->createMock(\Bambora\Online\Logger\BamboraLogger::class);
        $logger->expects($this->once())
            ->method('addCheckoutInfo')
            ->with('000000001', $this->stringContains('q, utm'));
        $this->setProperty('_bamboraLogger', $logger);

        $params = $this->callbackParams($this->params() + ['q' => '/', 'utm' => 'x']);

        $this->assertSame($this->params(), $params);
        $order = null;
        $message = '';
        $this->assertTrue($this->validate($params, $order, $message), $message);
    }

    public function testParametersMustBeStrings(): void
    {
        $params = $this->params();
        $params['txnid'] = ['123'];
        $this->assertValidationMessage($params, 'The GET parameter txnid is not valid');
    }

    /**
     * Callback parameters as Worldline sends them, signed with the MD5 key
     *
     * @param array $values
     * @param string $md5Key
     * @return array
     */
    private function params(array $values = [], string $md5Key = self::MD5_KEY): array
    {
        $params = array_merge(
            ['txnid' => '123456', 'orderid' => '000000001', 'amount' => '3900', 'currency' => 'DKK'],
            $values
        );
        $params['hash'] = hash('md5', implode('', $params) . $md5Key);
        return $params;
    }

    /**
     * The parameters the callback uses, when the request has these GET parameters
     *
     * @param array $query
     * @return array
     */
    private function callbackParams(array $query): array
    {
        $callback = $this->getMockBuilder(Callback::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQueryParams'])
            ->getMock();
        $callback->method('getQueryParams')->willReturn($query);
        $helper = $this->getMockBuilder(Data::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $properties = ['_bamboraHelper' => $helper, '_bamboraLogger' => $this->getProperty('_bamboraLogger')];
        foreach ($properties as $name => $value) {
            $property = new \ReflectionProperty(\Bambora\Online\Controller\AbstractActionController::class, $name);
            $property->setValue($callback, $value);
        }

        return (new \ReflectionMethod(Callback::class, 'getCallbackParams'))->invoke($callback);
    }

    private function assertValidationMessage(array $params, string $expected): void
    {
        $order = null;
        $message = '';
        $this->assertFalse($this->validate($params, $order, $message));
        $this->assertStringContainsString($expected, $message);
        $this->assertNull($order, 'The order must only be set for a valid callback');
    }

    private function validate(array $params, &$order, &$message): bool
    {
        $method = new \ReflectionMethod(Callback::class, 'validateCallbackParams');
        return $method->invokeArgs($this->callback, [$params, &$order, &$message]);
    }

    private function createOrder($id, $paymentMethod): Order
    {
        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getStoreId', 'getPayment'])
            ->getMock();
        $order->method('getId')->willReturn($id);
        $order->method('getStoreId')->willReturn(1);
        $payment = $this->getMockBuilder(\Magento\Sales\Model\Order\Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getMethod'])
            ->getMock();
        $payment->method('getMethod')->willReturn($paymentMethod);
        $order->method('getPayment')->willReturn($payment);
        return $order;
    }

    private function getProperty(string $name)
    {
        $property = new \ReflectionProperty(\Bambora\Online\Controller\AbstractActionController::class, $name);
        return $property->getValue($this->callback);
    }

    private function setProperty(string $name, $value): void
    {
        $property = new \ReflectionProperty(\Bambora\Online\Controller\AbstractActionController::class, $name);
        $property->setValue($this->callback, $value);
    }
}
