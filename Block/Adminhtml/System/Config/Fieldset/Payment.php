<?php
namespace Bambora\Online\Block\Adminhtml\System\Config\Fieldset;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\ScopeInterface;

/**
 * Fieldset renderer for the Worldline Online Checkout payment solution.
 *
 * Renders the header the same way Magento renders its own payment solutions:
 * logo, title, description and a Configure / Close button.
 */
class Payment extends \Magento\Config\Block\System\Config\Form\Fieldset
{
    private const LOGO_URL = 'https://static.bambora.com/assets/bambora/worldline-logo.svg';
    private const XML_PATH_ACTIVE = 'payment/bambora_checkout/active';

    /**
     * @var \Magento\Config\Model\Config
     */
    protected $_backendConfig;

    /**
     * @var \Bambora\Online\Helper\Data
     */
    private $bamboraHelper;

    /**
     * @param \Magento\Backend\Block\Context $context
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\Framework\View\Helper\Js $jsHelper
     * @param \Magento\Config\Model\Config $backendConfig
     * @param \Bambora\Online\Helper\Data $bamboraHelper
     * @param array $data
     */
    public function __construct(
        \Magento\Backend\Block\Context $context,
        \Magento\Backend\Model\Auth\Session $authSession,
        \Magento\Framework\View\Helper\Js $jsHelper,
        \Magento\Config\Model\Config $backendConfig,
        \Bambora\Online\Helper\Data $bamboraHelper,
        array $data = []
    ) {
        $this->_backendConfig = $backendConfig;
        $this->bamboraHelper = $bamboraHelper;
        parent::__construct($context, $authSession, $jsHelper, $data);
    }

    /**
     * Add the css classes Magento uses for payment solutions with a Configure button
     *
     * The "enabled" class makes Magento show its green check mark next to the title.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getFrontendClass($element)
    {
        $class = parent::_getFrontendClass($element) . ' with-button';
        if ($this->isActiveInCurrentScope()) {
            $class .= ' enabled';
        }

        return $class;
    }

    /**
     * Return header title part of html for payment solution
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getHeaderTitleHtml($element)
    {
        $htmlId = $element->getHtmlId();
        $stateUrl = $this->getUrl('adminhtml/*/state');

        $html = '<div class="config-heading">';
        $html .= '<div class="button-container">'
            . '<button type="button" class="button action-configure"'
            . ' id="' . $this->_escaper->escapeHtmlAttr($htmlId) . '-head"'
            . ' onclick="bamboraToggle.call(this, \'' . $this->_escaper->escapeJs($htmlId) . '\', \''
            . $this->_escaper->escapeJs($stateUrl) . '\'); return false;">'
            . '<span class="state-closed">' . $this->_escaper->escapeHtml(__('Configure')) . '</span>'
            . '<span class="state-opened">' . $this->_escaper->escapeHtml(__('Close')) . '</span>'
            . '</button></div>';

        $html .= '<div class="heading">';
        $html .= '<div class="bambora-config-heading">';
        $html .= '<img class="bambora-config-heading__logo" src="' . $this->_escaper->escapeUrl(self::LOGO_URL)
            . '" alt="Worldline" width="127" height="35" />';
        $html .= '<div class="bambora-config-heading__text">';
        $html .= '<strong class="bambora-config-heading__title">' . $element->getLegend() . '</strong>';
        $version = $this->bamboraHelper->getModuleVersion();
        if ($version) {
            $html .= '<span class="bambora-config-heading__version">'
                . $this->_escaper->escapeHtml(__('Version %1', $version)) . '</span>';
        }
        if ($element->getComment()) {
            $html .= '<span class="heading-intro">' . $element->getComment() . '</span>';
        }
        $html .= '<span class="bambora-config-heading__meta">'
            . $this->_escaper->escapeHtml(__('Errors and events are logged to %1', 'var/log/bambora.log'))
            . '</span>';
        $html .= '</div></div>';
        $html .= '<div class="config-alt"></div>';
        $html .= '</div></div>';

        return $html;
    }

    /**
     * Return header comment part of html for payment solution
     *
     * @param AbstractElement $element
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    protected function _getHeaderCommentHtml($element)
    {
        return '';
    }

    /**
     * Get collapsed state on-load
     *
     * @param AbstractElement $element
     * @return false
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    protected function _isCollapseState($element)
    {
        return false;
    }

    /**
     * Get Extra JS
     *
     * @param AbstractElement $element
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    protected function _getExtraJs($element)
    {
        $script = "require(['jquery', 'prototype'], function(jQuery){
            window.bamboraToggle = function (id, url) {
                var doScroll = false;
                Fieldset.toggleCollapse(id, url);
                if ($(this).hasClassName(\"open\")) {
                    $$(\".with-button button.button\").each(function(anotherButton) {
                        if (anotherButton != this && $(anotherButton).hasClassName(\"open\")) {
                            $(anotherButton).click();
                            doScroll = true;
                        }
                    }.bind(this));
                }
                if (doScroll) {
                    var pos = Element.cumulativeOffset($(this));
                    window.scrollTo(pos[0], pos[1] - 45);
                }
            }
        });";

        return $this->_jsHelper->getScript($script);
    }

    /**
     * Whether the payment method is enabled in the scope the config page shows
     *
     * @return bool
     */
    private function isActiveInCurrentScope()
    {
        $store = $this->getRequest()->getParam('store');
        if ($store) {
            return $this->_scopeConfig->isSetFlag(self::XML_PATH_ACTIVE, ScopeInterface::SCOPE_STORE, $store);
        }
        $website = $this->getRequest()->getParam('website');
        if ($website) {
            return $this->_scopeConfig->isSetFlag(self::XML_PATH_ACTIVE, ScopeInterface::SCOPE_WEBSITE, $website);
        }

        return $this->_scopeConfig->isSetFlag(self::XML_PATH_ACTIVE, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
    }
}
