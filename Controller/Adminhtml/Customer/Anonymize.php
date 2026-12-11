<?php
declare(strict_types=1);

namespace Lucky\DataRemoval\Controller\Adminhtml\Customer;

use Lucky\DataRemoval\Model\Anonymizer;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;

class Anonymize extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Lucky_DataRemoval::anonymize';

    public function __construct(
        Context $context,
        private readonly Anonymizer $anonymizer
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $customerId = (int)$this->getRequest()->getParam('customer_id');
        $redirect = $this->resultRedirectFactory->create();
        if (!$customerId) {
            $this->messageManager->addErrorMessage(__('Geen klant opgegeven.'));
            return $redirect->setPath('customer/index');
        }

        try {
            $user = $this->_auth->getUser();
            $actor = $user ? (string)$user->getUserName() : 'admin';
            $summary = $this->anonymizer->anonymize($customerId, $actor);
            $this->messageManager->addSuccessMessage(__(
                'Gegevens van klant #%1 zijn verwijderd. Adressen: %2, klantattributen: %3, orders: %4, orderadressen: %5, winkelwagens: %6.',
                $customerId,
                $summary['addresses'],
                $summary['customer_attributes'],
                $summary['orders'],
                $summary['order_addresses'],
                $summary['quotes']
            ));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Gegevens verwijderen is mislukt: %1', $e->getMessage()));
        }

        return $redirect->setPath('customer/index/edit', ['id' => $customerId]);
    }
}
