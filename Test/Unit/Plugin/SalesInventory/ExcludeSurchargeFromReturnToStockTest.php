<?php
namespace Bambora\Online\Test\Unit\Plugin\SalesInventory;

use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Plugin\SalesInventory\ExcludeSurchargeFromReturnToStock;
use PHPUnit\Framework\TestCase;

class ExcludeSurchargeFromReturnToStockTest extends TestCase
{
    public function testSurchargeLineIsNotReturnedToStock(): void
    {
        $creditmemo = $this->createCreditmemo([
            11 => ['MT07-S-Gray', 690],
            12 => [BamboraConstants::BAMBORA_SURCHARGE, null],
        ]);
        $order = $this->createStub(\Magento\Sales\Api\Data\OrderInterface::class);

        $result = (new ExcludeSurchargeFromReturnToStock())->beforeExecute(
            $this->createStub(\Magento\SalesInventory\Model\Order\ReturnProcessor::class),
            $creditmemo,
            $order,
            [11, 12],
            false
        );

        $this->assertSame([$creditmemo, $order, [11], false], $result);
    }

    public function testOtherLinesAreUnchanged(): void
    {
        $creditmemo = $this->createCreditmemo([
            11 => ['MT07-S-Gray', 690],
            13 => ['other-line', null],
        ]);
        $order = $this->createStub(\Magento\Sales\Api\Data\OrderInterface::class);

        $result = (new ExcludeSurchargeFromReturnToStock())->beforeExecute(
            $this->createStub(\Magento\SalesInventory\Model\Order\ReturnProcessor::class),
            $creditmemo,
            $order,
            [11, 13],
            true
        );

        $this->assertSame([$creditmemo, $order, [11, 13], true], $result);
    }

    /**
     * @param array $lines Order item id => [sku, product id]
     */
    private function createCreditmemo(array $lines): \Magento\Sales\Api\Data\CreditmemoInterface
    {
        $items = [];
        foreach ($lines as $orderItemId => [$sku, $productId]) {
            $orderItem = $this->createStub(\Magento\Sales\Model\Order\Item::class);
            $orderItem->method('getSku')->willReturn($sku);
            $orderItem->method('getProductId')->willReturn($productId);
            $item = $this->createStub(\Magento\Sales\Model\Order\Creditmemo\Item::class);
            $item->method('getOrderItemId')->willReturn($orderItemId);
            $item->method('getOrderItem')->willReturn($orderItem);
            $items[] = $item;
        }
        $creditmemo = $this->createStub(\Magento\Sales\Model\Order\Creditmemo::class);
        $creditmemo->method('getItems')->willReturn($items);
        return $creditmemo;
    }
}
