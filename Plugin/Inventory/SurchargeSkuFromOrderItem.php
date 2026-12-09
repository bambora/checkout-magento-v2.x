<?php
namespace Bambora\Online\Plugin\Inventory;

use Bambora\Online\Helper\BamboraConstants;

/**
 * The surcharge fee order line has no product. Magento Inventory (MSI) looks up the SKU by the product id when an
 * invoice, a credit memo or a cancellation is processed. With a missing product id that fails on PHP 8.5
 * ("Using null as an array offset"), so the invoice can not be saved. Before PHP 8.5 the lookup failed silently
 * and Magento Inventory used the SKU of the order line, which is what this plugin returns.
 *
 * The plugin is declared on an MSI interface. Without Magento Inventory the interface does not exist, and
 * Magento ignores the plugin.
 */
class SurchargeSkuFromOrderItem
{
    /**
     * Use the SKU of the surcharge fee line instead of looking up its product
     *
     * @param \Magento\InventorySalesApi\Model\GetSkuFromOrderItemInterface $subject
     * @param callable $proceed
     * @param \Magento\Sales\Api\Data\OrderItemInterface $orderItem
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(
        $subject,
        callable $proceed,
        \Magento\Sales\Api\Data\OrderItemInterface $orderItem
    ) {
        if (!$orderItem->getProductId() && $orderItem->getSku() === BamboraConstants::BAMBORA_SURCHARGE) {
            return (string)$orderItem->getSku();
        }
        return $proceed($orderItem);
    }
}
