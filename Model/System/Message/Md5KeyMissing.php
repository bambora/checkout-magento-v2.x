<?php
namespace Bambora\Online\Model\System\Message;

/**
 * Admin system message shown when Worldline Online Checkout is enabled without an MD5 key.
 * The payment method is not offered to the customers in that case.
 */
class Md5KeyMissing implements \Magento\Framework\Notification\MessageInterface
{
    /**
     * @var \Bambora\Online\Helper\Data
     */
    private $bamboraHelper;

    /**
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var \Magento\Framework\UrlInterface
     */
    private $urlBuilder;

    /**
     * @var \Magento\Framework\AuthorizationInterface
     */
    private $authorization;

    /**
     * @var \Magento\Framework\Escaper
     */
    private $escaper;

    /**
     * @var string[]|null
     */
    private $storeNames;

    /**
     * @param \Bambora\Online\Helper\Data $bamboraHelper
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Magento\Framework\UrlInterface $urlBuilder
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Magento\Framework\Escaper $escaper
     */
    public function __construct(
        \Bambora\Online\Helper\Data $bamboraHelper,
        \Magento\Store\Model\StoreManagerInterface $storeManager,
        \Magento\Framework\UrlInterface $urlBuilder,
        \Magento\Framework\AuthorizationInterface $authorization,
        \Magento\Framework\Escaper $escaper
    ) {
        $this->bamboraHelper = $bamboraHelper;
        $this->storeManager = $storeManager;
        $this->urlBuilder = $urlBuilder;
        $this->authorization = $authorization;
        $this->escaper = $escaper;
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return 'bambora_checkout_md5key_missing';
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        if (!$this->authorization->isAllowed('Magento_Payment::payment')) {
            return false;
        }
        return count($this->getStoreNamesWithoutMd5Key()) > 0;
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        $url = $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'payment']);
        $storeNames = implode(', ', $this->getStoreNamesWithoutMd5Key());

        return $this->escaper->escapeHtml((string)__(
            // phpcs:ignore Generic.Files.LineLength.TooLong -- translation key
            'Worldline Online Checkout is not offered to your customers in these store views, because the MD5 key is missing: %1. Configure the same MD5 key in the module settings and in the Worldline administration.',
            $storeNames
        )) . ' <a href="' . $this->escaper->escapeUrl($url) . '">' .
            $this->escaper->escapeHtml((string)__('Open the module settings')) . '</a>';
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }

    /**
     * Get the names of the store views where the module is enabled without an MD5 key
     *
     * @return string[]
     */
    private function getStoreNamesWithoutMd5Key()
    {
        if ($this->storeNames === null) {
            $this->storeNames = [];
            foreach ($this->storeManager->getStores() as $store) {
                $storeId = $store->getId();
                if ($this->bamboraHelper->getBamboraCheckoutConfigData('active', $storeId)
                    && !$this->bamboraHelper->hasMd5Key($storeId)
                ) {
                    $this->storeNames[] = $store->getName();
                }
            }
        }
        return $this->storeNames;
    }
}
