<?php
namespace Bambora\Online\Test\Unit\Controller\Checkout;

use Bambora\Online\Controller\AbstractActionController;
use Bambora\Online\Controller\Checkout\Cancel;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class CancelTest extends TestCase
{
    public function testGetRequestIsPublicForPredispatchObservers(): void
    {
        $request = $this->createMock(\Magento\Framework\App\RequestInterface::class);
        $cancel = $this->getMockBuilder(Cancel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['_getOrder'])
            ->getMock();
        (new \ReflectionProperty(AbstractActionController::class, 'request'))->setValue($cancel, $request);

        $this->assertSame($request, $cancel->getRequest());
    }

    public function testCancelReturnsARedirectToTheCart(): void
    {
        $order = $this->createMock(\Magento\Sales\Model\Order::class);
        $order->method('getId')->willReturn(null);

        $cancel = $this->getMockBuilder(Cancel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['_getOrder'])
            ->getMock();
        $cancel->method('_getOrder')->willReturn($order);

        $redirect = $this->getMockBuilder(\Magento\Framework\Controller\Result\Redirect::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setPath'])
            ->getMock();
        $redirect->expects($this->once())->method('setPath')->with('checkout/cart')->willReturnSelf();
        $redirectFactory = $this->getMockBuilder(\Magento\Framework\Controller\Result\RedirectFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $redirectFactory->method('create')->willReturn($redirect);
        (new \ReflectionProperty(AbstractActionController::class, 'resultRedirectFactory'))
            ->setValue($cancel, $redirectFactory);

        $this->assertSame($redirect, $cancel->execute());
    }
}
