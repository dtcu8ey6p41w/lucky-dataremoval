<?php
declare(strict_types=1);

namespace Lucky\DataRemoval\Block\Adminhtml\Edit;

use Lucky\DataRemoval\Model\Log;
use Magento\Backend\Block\Widget\Context;
use Magento\Customer\Block\Adminhtml\Edit\GenericButton;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * "Account gegevens verwijderen" button on the admin customer edit page.
 */
class AnonymizeButton extends GenericButton implements ButtonProviderInterface
{
    public function __construct(
        Context $context,
        Registry $registry,
        private readonly Log $log,
        private readonly TimezoneInterface $timezone
    ) {
        parent::__construct($context, $registry);
    }

    public function getButtonData(): array
    {
        $customerId = (int)$this->getCustomerId();
        if (!$customerId) {
            return [];
        }
        $done = $this->log->find($customerId);
        if ($done) {
            return [
                'label' => __('Gegevens verwijderd op %1', $this->formatDate((string)$done['anonymized_at'])),
                'class' => 'lucky-dataremoval-done',
                'id' => 'lucky-dataremoval-done',
                'disabled' => true,
                'on_click' => '',
                'sort_order' => 25,
                'aclResource' => 'Lucky_DataRemoval::anonymize',
            ];
        }
        return [
            'label' => __('Account gegevens verwijderen'),
            'class' => 'delete lucky-dataremoval',
            'id' => 'lucky-dataremoval-button',
            'data_attribute' => [
                'url' => $this->getUrl('lucky_dataremoval/customer/anonymize', ['customer_id' => $customerId]),
                'customer' => '#' . $customerId,
            ],
            'on_click' => '',
            'sort_order' => 25,
            'aclResource' => 'Lucky_DataRemoval::anonymize',
        ];
    }

    /**
     * DB timestamp (UTC) shown in the store's timezone.
     */
    private function formatDate(string $timestamp): string
    {
        try {
            return $this->timezone->formatDateTime(
                new \DateTime($timestamp, new \DateTimeZone('UTC')),
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::SHORT
            );
        } catch (\Throwable) {
            return $timestamp;
        }
    }
}
