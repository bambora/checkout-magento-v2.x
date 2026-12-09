<?php
namespace Bambora\Online\Controller\Adminhtml\Order;

class MassCancelVoid extends \Magento\Sales\Controller\Adminhtml\Order\AbstractMassAction
{
    /**
     * Authorization level of a basic admin session
     *
     * @see _isAllowed()
     */
    public const ADMIN_RESOURCE = 'Magento_Sales::cancel';

    /**
     * @var \Magento\Sales\Api\OrderRepositoryInterface
     */
    private $orderRepository;

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\Ui\Component\MassAction\Filter $filter
     * @param \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $collectionFactory
     * @param \Magento\Sales\Api\OrderRepositoryInterface $orderRepository
     */
    public function __construct(
        \Magento\Backend\App\Action\Context $context,
        \Magento\Ui\Component\MassAction\Filter $filter,
        \Magento\Sales\Model\ResourceModel\Order\CollectionFactory $collectionFactory,
        \Magento\Sales\Api\OrderRepositoryInterface $orderRepository
    ) {
        parent::__construct($context, $filter);
        $this->collectionFactory = $collectionFactory;
        $this->orderRepository = $orderRepository;
    }

    /**
     * Cancel the selected orders and void the payments
     *
     * @param \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection $collection
     * @return \Magento\Backend\Model\View\Result\Redirect
     */
    protected function massAction(
        \Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection $collection
    ) {
        $countCanceledOrder = 0;
        $canceled = [];
        $notCanceled = [];
        $collectionItems = $collection->getItems();
        foreach ($collectionItems as $order) {
            try {
                if (!$order->canCancel()) {
                    $notCanceled[] = $order->getIncrementId() . '(' .
                    __('Cancel not available') . ')';
                    continue;
                }

                $order->cancel();
                $this->orderRepository->save($order);
                $countCanceledOrder++;
                $canceled[] = $order->getIncrementId();
            } catch (\Exception $ex) {
                $notCanceled[] = $order->getIncrementId() . '(' . $ex->getMessage(
                ) . ')';
                continue;
            }
        }

        $countNonCanceledOrder = count($collectionItems) - $countCanceledOrder;

        if ($countNonCanceledOrder && $countCanceledOrder) {
            $this->messageManager->addErrorMessage(
                __(
                    "%1 order(s) were not canceled or voided.",
                    $countNonCanceledOrder
                ) . ' (' . implode(" , ", $notCanceled) . ')'
            );
        } elseif ($countNonCanceledOrder) {
            $this->messageManager->addErrorMessage(
                __("No order(s) were canceled or voided.") . ' (' . implode(
                    " , ",
                    $notCanceled
                ) . ')'
            );
        }

        if ($countCanceledOrder) {
            $this->messageManager->addSuccessMessage(
                __(
                    "You have canceled and voided %1 order(s).",
                    $countCanceledOrder
                ) . ' (' . implode(" , ", $canceled) . ')'
            );
        }

        $resultRedirect = $this->resultRedirectFactory->create();
        $resultRedirect->setPath($this->getComponentRefererUrl());
        return $resultRedirect;
    }
}
