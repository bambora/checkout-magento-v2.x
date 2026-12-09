<?php
namespace Bambora\Online\Controller\Checkout;

class Cancel extends \Bambora\Online\Controller\AbstractActionController implements
    \Magento\Framework\App\Action\HttpGetActionInterface
{
    /**
     * Cancel Action
     *
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        return $this->cancelOrder();
    }
}
