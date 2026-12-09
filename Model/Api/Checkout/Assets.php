<?php
namespace Bambora\Online\Model\Api\Checkout;

use Bambora\Online\Model\Api\Checkout\ApiEndpoints;

class Assets extends Base
{
    /**
     * Get Bambora Checkout payment window js url
     *
     * @return string
     */
    public function getCheckoutWebSdkUrl()
    {
        $serviceEndpoint = $this->_getEndpoint(ApiEndpoints::ENDPOINT_CHECKOUT_CDN);
        return "{$serviceEndpoint}/checkout-sdk-web/latest/checkout-sdk-web.min.js";
    }

    /**
     * Get the url of the Worldline logo shown next to the payment method in the checkout
     *
     * @return string
     */
    public function getCheckoutIconUrl()
    {
        $serviceEndpoint = $this->_getEndpoint(ApiEndpoints::ENDPOINT_GLOBAL_ASSETS);
        return "{$serviceEndpoint}/worldline-logo.svg";
    }
}
