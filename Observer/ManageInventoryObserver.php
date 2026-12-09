<?php
namespace Bambora\Online\Observer;

class ManageInventoryObserver implements \Magento\Framework\Event\ObserverInterface
{
    /**
     * MSI interfaces. They are only used when Magento Inventory (MSI) is installed and enabled.
     * ::class does not load the classes, so it also works without MSI.
     */
    private const MSI_MODULE = 'Magento_InventorySales';
    private const MSI_PLACE_RESERVATIONS =
        \Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface::class;
    private const MSI_ITEM_TO_SELL_FACTORY =
        \Magento\InventorySalesApi\Api\Data\ItemToSellInterfaceFactory::class;
    private const MSI_SALES_CHANNEL_FACTORY =
        \Magento\InventorySalesApi\Api\Data\SalesChannelInterfaceFactory::class;
    private const MSI_SALES_EVENT_FACTORY =
        \Magento\InventorySalesApi\Api\Data\SalesEventInterfaceFactory::class;
    private const MSI_SALES_EVENT_EXTENSION_FACTORY =
        \Magento\InventorySalesApi\Api\Data\SalesEventExtensionFactory::class;

    /**
     * @var \Magento\CatalogInventory\Api\StockManagementInterface
     */
    protected $stockManagement;

    /**
     * @var \Magento\CatalogInventory\Model\Indexer\Stock\Processor
     */
    protected $stockIndexerProcessor;

    /**
     * @var \Bambora\Online\Logger\BamboraLogger
     */
    protected $_bamboraLogger;

    /**
     * @var \Magento\Framework\Module\Manager
     */
    private $moduleManager;

    /**
     * @var \Magento\Framework\ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var \Magento\CatalogInventory\Api\StockItemRepositoryInterface
     */
    private $stockItemRepository;

    /**
     * ManageInventoryObserver constructor.
     *
     * @param \Magento\CatalogInventory\Api\StockManagementInterface $stockManagement
     * @param \Magento\CatalogInventory\Model\Indexer\Stock\Processor $stockIndexerProcessor
     * @param \Bambora\Online\Logger\BamboraLogger $bamboraLogger
     * @param \Magento\Framework\Module\Manager $moduleManager
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param \Magento\CatalogInventory\Api\StockItemRepositoryInterface $stockItemRepository
     */
    public function __construct(
        \Magento\CatalogInventory\Api\StockManagementInterface $stockManagement,
        \Magento\CatalogInventory\Model\Indexer\Stock\Processor $stockIndexerProcessor,
        \Bambora\Online\Logger\BamboraLogger $bamboraLogger,
        \Magento\Framework\Module\Manager $moduleManager,
        \Magento\Framework\ObjectManagerInterface $objectManager,
        \Magento\CatalogInventory\Api\StockItemRepositoryInterface $stockItemRepository
    ) {
        $this->stockManagement = $stockManagement;
        $this->stockIndexerProcessor = $stockIndexerProcessor;
        $this->_bamboraLogger = $bamboraLogger;
        $this->moduleManager = $moduleManager;
        $this->objectManager = $objectManager;
        $this->stockItemRepository = $stockItemRepository;
    }

    /**
     * Subtract the un-cancelled products from the store inventory.
     *
     * With Magento Inventory (MSI) the salable quantity is calculated from reservations,
     * so a reservation is placed for the un-cancelled quantity. Without MSI the legacy stock is updated.
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return $this
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $order = $observer->getEvent()->getOrder();
        $productQty = (array)$observer->getEvent()->getProductQty();
        $skuQty = (array)$observer->getEvent()->getSkuQty();
        if ($order->getInventoryProcessed()) {
            return $this;
        }

        if ($this->isMsiEnabled()) {
            $this->placeMsiReservations($order, $skuQty);
        } else {
            $itemsForReindex = $this->stockManagement->registerProductsSale(
                $productQty,
                $order->getStore()->getWebsiteId()
            );
            $productIds = [];
            foreach ($itemsForReindex as $item) {
                $this->stockItemRepository->save($item);
                $productIds[] = $item->getProductId();
            }
            if (!empty($productIds)) {
                $this->stockIndexerProcessor->reindexList($productIds);
            }
        }
        $order->setInventoryProcessed(true);
        return $this;
    }

    /**
     * Check if Magento Inventory (MSI) is installed and enabled
     *
     * @return bool
     */
    private function isMsiEnabled()
    {
        return interface_exists(self::MSI_PLACE_RESERVATIONS)
            && $this->moduleManager->isEnabled(self::MSI_MODULE);
    }

    /**
     * Place MSI reservations for the un-cancelled quantities, the same way as when an order is placed
     *
     * @param \Magento\Sales\Model\Order $order
     * @param array $skuQty
     * @return void
     */
    private function placeMsiReservations($order, $skuQty)
    {
        $itemToSellFactory = $this->objectManager->get(self::MSI_ITEM_TO_SELL_FACTORY);
        $itemsToSell = [];
        foreach ($skuQty as $sku => $qty) {
            if ((float)$qty > 0) {
                $itemsToSell[] = $itemToSellFactory->create(['sku' => (string)$sku, 'qty' => -(float)$qty]);
            }
        }
        if (empty($itemsToSell)) {
            return;
        }

        $websiteCode = $order->getStore()->getWebsite()->getCode();
        $salesChannel = $this->objectManager->get(self::MSI_SALES_CHANNEL_FACTORY)->create([
            'data' => [
                'type' => 'website',
                'code' => $websiteCode
            ]
        ]);
        $salesEvent = $this->objectManager->get(self::MSI_SALES_EVENT_FACTORY)->create([
            'type' => 'order_placed',
            'objectType' => 'order',
            'objectId' => (string)$order->getEntityId()
        ]);
        $salesEventExtension = $this->objectManager->get(self::MSI_SALES_EVENT_EXTENSION_FACTORY)->create([
            'data' => ['objectIncrementId' => (string)$order->getIncrementId()]
        ]);
        $salesEvent->setExtensionAttributes($salesEventExtension);

        $this->objectManager->get(self::MSI_PLACE_RESERVATIONS)->execute($itemsToSell, $salesChannel, $salesEvent);
    }
}
