<?php
namespace Bambora\Online\Test\Unit\Model\Method\Checkout;

use Bambora\Online\Model\Method\Checkout\Payment;
use Magento\Framework\DataObject;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PaymentTest extends TestCase
{
    /**
     * @var Payment
     */
    private $payment;

    protected function setUp(): void
    {
        $this->payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getConfigData'])
            ->getMock();
        // The payment action can not be changed in the configuration, so the order is always pending payment.
        $this->payment->method('getConfigData')->willReturn(null);
    }

    public function testPlacedOrderWaitsForThePayment(): void
    {
        // Magento only calls initialize() when the method has a payment action and needs initialization.
        $this->assertNotEmpty($this->payment->getConfigPaymentAction());
        $this->assertTrue($this->payment->isInitializeNeeded());

        $stateObject = new DataObject();
        $this->payment->initialize($this->payment->getConfigPaymentAction(), $stateObject);

        // Magento's cron (sales_clean_orders) cancels orders with the status pending_payment after the
        // Pending Payment Order Lifetime, which releases the stock of abandoned payments.
        $this->assertSame(Order::STATE_PENDING_PAYMENT, $stateObject->getData('state'));
        $this->assertSame(Order::STATE_PENDING_PAYMENT, $stateObject->getData('status'));
        $this->assertFalse($stateObject->getData('is_notified'));
    }

    public function testNoPaymentCardIdsWithoutACart(): void
    {
        // Without a cart (ex. the assets endpoint opened directly) the quote has no currency.
        $quote = $this->getMockBuilder(\Magento\Quote\Model\Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStoreId'])
            ->getMock();
        $quote->method('getStoreId')->willReturn(1);

        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQuote', 'getApiKey', 'fetchPaymentCardIds'])
            ->getMock();
        $payment->method('getQuote')->willReturn($quote);
        $payment->method('getApiKey')->willReturn('api-key');
        $payment->expects($this->never())->method('fetchPaymentCardIds');

        $helper = $this->createMock(\Bambora\Online\Helper\Data::class);
        $helper->method('loadFromCache')->willReturn(null);
        $helper->expects($this->never())->method('saveInCache');
        (new \ReflectionProperty($payment, '_bamboraHelper'))->setValue($payment, $helper);

        $this->assertSame([], $payment->getPaymentCardIds());
    }
}
