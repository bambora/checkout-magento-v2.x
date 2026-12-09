<?php
namespace Bambora\Online\Test\Unit\Plugin\Inventory;

use Bambora\Online\Helper\BamboraConstants;
use Bambora\Online\Plugin\Inventory\SurchargeSkuFromOrderItem;
use PHPUnit\Framework\TestCase;

class SurchargeSkuFromOrderItemTest extends TestCase
{
    public function testSurchargeLineWithoutProductUsesItsOwnSku(): void
    {
        $item = $this->createOrderItem(BamboraConstants::BAMBORA_SURCHARGE, null);
        $proceeded = false;
        $proceed = function () use (&$proceeded) {
            $proceeded = true;
            return 'from-magento-inventory';
        };

        $sku = (new SurchargeSkuFromOrderItem())->aroundExecute($this->createSubject(), $proceed, $item);

        $this->assertSame(BamboraConstants::BAMBORA_SURCHARGE, $sku);
        // Magento Inventory is not asked, because it looks up the missing product id, which fails on PHP 8.5.
        $this->assertFalse($proceeded);
    }

    public function testProductLinesAreResolvedByMagentoInventory(): void
    {
        $item = $this->createOrderItem('MT07-S-Gray', 690);
        $proceed = function ($orderItem) use ($item) {
            $this->assertSame($item, $orderItem);
            return 'MT07-S-Gray-source';
        };

        $sku = (new SurchargeSkuFromOrderItem())->aroundExecute($this->createSubject(), $proceed, $item);

        $this->assertSame('MT07-S-Gray-source', $sku);
    }

    public function testAnotherLineWithoutProductIsResolvedByMagentoInventory(): void
    {
        $item = $this->createOrderItem('other-fee', null);
        $proceed = function () {
            return 'from-magento-inventory';
        };

        $sku = (new SurchargeSkuFromOrderItem())->aroundExecute($this->createSubject(), $proceed, $item);

        $this->assertSame('from-magento-inventory', $sku);
    }

    private function createSubject(): \Magento\InventorySalesApi\Model\GetSkuFromOrderItemInterface
    {
        return $this->createStub(\Magento\InventorySalesApi\Model\GetSkuFromOrderItemInterface::class);
    }

    private function createOrderItem(string $sku, ?int $productId): \Magento\Sales\Api\Data\OrderItemInterface
    {
        $item = $this->createStub(\Magento\Sales\Api\Data\OrderItemInterface::class);
        $item->method('getSku')->willReturn($sku);
        $item->method('getProductId')->willReturn($productId);
        return $item;
    }
}
