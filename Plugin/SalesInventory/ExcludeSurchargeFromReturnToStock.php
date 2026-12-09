<?php
namespace Bambora\Online\Plugin\SalesInventory;

use Bambora\Online\Helper\BamboraConstants;

/**
 * The surcharge fee order line has no product and no stock. When it is returned to stock on a credit memo
 * (ex. a refund through the API with return_to_stock_items; the admin form has no check box for the fee line),
 * Magento Inventory (MSI) looks for a source item with the SKU surcharge_fee, and the refund fails with
 * "Source item not found by source code: default and sku: surcharge_fee".
 *
 * The plugin runs before MSI's plugin on the same method (lower sortOrder in di.xml).
 */
class ExcludeSurchargeFromReturnToStock
{
    /**
     * Remove the surcharge fee line from the order lines that are returned to stock
     *
     * @param \Magento\SalesInventory\Model\Order\ReturnProcessor $subject
     * @param \Magento\Sales\Api\Data\CreditmemoInterface $creditmemo
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @param array $returnToStockItems Order item ids
     * @param bool $isAutoReturn
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeExecute(
        $subject,
        \Magento\Sales\Api\Data\CreditmemoInterface $creditmemo,
        \Magento\Sales\Api\Data\OrderInterface $order,
        array $returnToStockItems = [],
        $isAutoReturn = false
    ) {
        $surchargeItemIds = [];
        foreach ($creditmemo->getItems() as $item) {
            $orderItem = $item->getOrderItem();
            if ($orderItem
                && !$orderItem->getProductId()
                && $orderItem->getSku() === BamboraConstants::BAMBORA_SURCHARGE
            ) {
                $surchargeItemIds[] = (int)$item->getOrderItemId();
            }
        }
        $returnToStockItems = array_values(array_filter(
            $returnToStockItems,
            function ($orderItemId) use ($surchargeItemIds) {
                return !in_array((int)$orderItemId, $surchargeItemIds, true);
            }
        ));

        return [$creditmemo, $order, $returnToStockItems, $isAutoReturn];
    }
}
