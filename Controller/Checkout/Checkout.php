<?php
namespace Bambora\Online\Controller\Checkout;

use Bambora\Online\Model\Method\Checkout\Payment as CheckoutPayment;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Sales\Model\Order;

class Checkout extends \Bambora\Online\Controller\AbstractActionController implements HttpGetActionInterface
{
    /**
     * Checkout Action
     *
     * Creates the payment window for the customer's last order. The payment window is only created
     * for an order that is paid with Worldline Online Checkout and is not paid or cancelled yet.
     */
    public function execute()
    {
        $order = $this->_getOrder();
        $error = $this->getOrderError($order);
        if ($error !== '') {
            $this->_bamboraLogger->addCheckoutError(
                $order->getId() ? $order->getIncrementId() : 0,
                "The payment window was not created: {$error}"
            );
            $result = [
                'meta' => [
                    'result' => false,
                    'message' => ['enduser' => (string)__('The order can not be paid')]
                ]
            ];
        } else {
            $this->setOrderDetails($order);
            $result = $this->toFrontendResponse($this->getPaymentWindow($order));
        }

        return $this->_resultJsonFactory->create()->setData(json_encode($result));
    }

    /**
     * Check that a payment window can be created for the order
     *
     * @param \Magento\Sales\Model\Order $order
     * @return string - Empty if the order can be paid, else the reason.
     */
    protected function getOrderError($order)
    {
        if (!isset($order) || !$order->getId()) {
            return 'No order was found in the checkout session';
        }
        $payment = $order->getPayment();
        if (!isset($payment) || $payment->getMethod() !== CheckoutPayment::METHOD_CODE) {
            return 'The order is not paid with Worldline Online Checkout';
        }
        if (!in_array($order->getState(), [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT], true)) {
            return "The order has the state {$order->getState()}";
        }
        if (!empty($payment->getAdditionalInformation(CheckoutPayment::METHOD_REFERENCE))) {
            return 'The order is already paid';
        }
        return '';
    }

    /**
     * Only return the fields the payment window needs, and not the message for the merchant
     *
     * @param \Bambora\Online\Model\Api\Checkout\Response\Checkout|null $response
     * @return array
     */
    protected function toFrontendResponse($response)
    {
        $isSuccess = isset($response, $response->meta) && $response->meta->result;
        $result = [
            'meta' => [
                'result' => (bool)$isSuccess,
                'message' => [
                    'enduser' => isset($response->meta->message) ? (string)$response->meta->message->enduser : ''
                ]
            ]
        ];
        if ($isSuccess) {
            $result['token'] = $response->token;
            $result['url'] = $response->url;
        }
        return $result;
    }

    /**
     * Get the Bambora Checkout Response
     *
     * @param \Magento\Sales\Model\Order $order
     * @return \Bambora\Online\Model\Api\Checkout\Response\Checkout|null
     */
    public function getPaymentWindow($order)
    {
        try {
            $checkoutMethod = $this->_getPaymentMethodInstance(
                $order->getPayment()->getMethod()
            );
            $paymentWindowResponse = $checkoutMethod->getPaymentWindow($order);

            return $paymentWindowResponse;
        } catch (\Exception $ex) {
            $this->_bamboraLogger->addCheckoutError(
                $order->getIncrementId(),
                $ex->getMessage()
            );
            return null;
        }
    }
}
