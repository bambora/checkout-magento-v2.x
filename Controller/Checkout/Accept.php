<?php
namespace Bambora\Online\Controller\Checkout;

class Accept extends \Bambora\Online\Controller\AbstractActionController implements
    \Magento\Framework\App\Action\HttpGetActionInterface
{
    /**
     * Accept Action
     *
     * Worldline redirects the customer here after the payment.
     *
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        return $this->acceptOrder();
    }
}
