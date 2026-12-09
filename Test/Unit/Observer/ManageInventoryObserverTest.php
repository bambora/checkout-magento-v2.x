<?php
namespace Bambora\Online\Test\Unit\Observer;

use Bambora\Online\Observer\ManageInventoryObserver;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * Without Magento Inventory (MSI) the stock items are saved through the repository
 */
#[AllowMockObjectsWithoutExpectations]
class ManageInventoryObserverTest extends TestCase
{
    public function testStockItemsAreSavedThroughTheRepository(): void
    {
        $items = [];
        foreach ([5, 6] as $productId) {
            $item = $this->getMockBuilder(\Magento\CatalogInventory\Model\Stock\Item::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['getProductId', 'save'])
                ->getMock();
            $item->method('getProductId')->willReturn($productId);
            $item->expects($this->never())->method('save');
            $items[] = $item;
        }

        $stockManagement = $this->createMock(\Magento\CatalogInventory\Model\StockManagement::class);
        $stockManagement->expects($this->once())
            ->method('registerProductsSale')
            ->with([5 => 2.0, 6 => 1.0], 1)
            ->willReturn($items);
        $indexer = $this->getMockBuilder(\Magento\CatalogInventory\Model\Indexer\Stock\Processor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['reindexList'])
            ->getMock();
        $indexer->expects($this->once())->method('reindexList')->with([5, 6]);
        $moduleManager = $this->createMock(\Magento\Framework\Module\Manager::class);
        $moduleManager->method('isEnabled')->willReturn(false);

        $saved = [];
        $repository = $this->createMock(\Magento\CatalogInventory\Api\StockItemRepositoryInterface::class);
        $repository->expects($this->exactly(2))
            ->method('save')
            ->willReturnCallback(function ($item) use (&$saved) {
                $saved[] = $item;
                return $item;
            });

        $observer = new ManageInventoryObserver(
            $stockManagement,
            $indexer,
            $this->createMock(\Bambora\Online\Logger\BamboraLogger::class),
            $moduleManager,
            $this->createMock(\Magento\Framework\ObjectManagerInterface::class),
            $repository
        );

        $store = $this->createMock(\Magento\Store\Model\Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $order = $this->getMockBuilder(\Magento\Sales\Model\Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getStore'])
            ->getMock();
        $order->method('getStore')->willReturn($store);

        $event = new \Magento\Framework\Event(['order' => $order, 'product_qty' => [5 => 2.0, 6 => 1.0]]);
        $observer->execute(new \Magento\Framework\Event\Observer(['event' => $event]));

        $this->assertSame($items, $saved);
    }
}
