<?php
declare(strict_types=1);

namespace Lucky\DataRemoval\Model;

use Magento\Customer\Model\Customer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerRegistry;

/**
 * Wipes the personal data of a customer while keeping the account (customer ID) and its orders.
 *
 * Customer: name, e-mail, date of birth, gender, VAT number, password, addresses and all custom
 * (EAV) attributes are removed or replaced.  Orders: e-mail, telephone, fax and IP address are
 * removed; the orders stay linked to the customer ID.  Quotes and the newsletter subscription
 * are cleaned as well.  Every statement checks whether the table/column exists, so the module
 * works on any Magento installation.
 */
class Anonymizer
{
    public const PLACEHOLDER_FIRSTNAME = 'Verwijderde';
    public const PLACEHOLDER_LASTNAME = 'klant %d';
    public const PLACEHOLDER_EMAIL = 'verwijderd-%d@example.com';

    private ?AdapterInterface $connection = null;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly Log $log
    ) {
    }

    /**
     * Placeholder e-mail address that replaces the real one (unique per customer ID).
     */
    public function placeholderEmail(int $customerId): string
    {
        return sprintf(self::PLACEHOLDER_EMAIL, $customerId);
    }

    /**
     * Anonymise one customer.  Returns a summary with the number of affected rows per step.
     *
     * @throws LocalizedException when the customer does not exist
     */
    public function anonymize(int $customerId, string $actor = 'cli'): array
    {
        $db = $this->db();
        $customerTable = $this->table('customer_entity');
        $customer = $db->fetchRow($db->select()->from($customerTable)->where('entity_id = ?', $customerId));
        if (!$customer) {
            throw new LocalizedException(__('Klant met ID %1 bestaat niet.', $customerId));
        }

        $oldEmail = (string)($customer['email'] ?? '');
        $newEmail = $this->placeholderEmail($customerId);
        $summary = [];

        $db->beginTransaction();
        try {
            $summary['customer'] = $this->anonymizeCustomer($customerId, $newEmail);
            $summary['addresses'] = $this->deleteWhere('customer_address_entity', ['parent_id = ?' => $customerId]);
            $summary['customer_attributes'] = $this->deleteCustomerAttributes($customerId);
            $summary['customer_comments'] = $this->deleteWhere('customer_comment', ['customer_id = ?' => $customerId]);
            $summary['api_tokens'] = $this->deleteWhere('oauth_token', ['customer_id = ?' => $customerId]);
            $summary['orders'] = $this->anonymizeOrders($customerId, $newEmail);
            $summary['order_addresses'] = $this->anonymizeOrderAddresses($customerId);
            $summary['order_grids'] = $this->anonymizeSalesGrids($customerId, $newEmail);
            $summary['quotes'] = $this->anonymizeQuotes($customerId, $newEmail);
            $summary['newsletter'] = $this->deleteNewsletter($customerId, $oldEmail);
            $this->log->record($customerId, $actor, $summary);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        $this->reindexCustomerGrid($customerId);

        return $summary;
    }

    private function anonymizeCustomer(int $customerId, string $newEmail): int
    {
        $values = [
            'email' => $newEmail,
            'firstname' => self::PLACEHOLDER_FIRSTNAME,
            'lastname' => sprintf(self::PLACEHOLDER_LASTNAME, $customerId),
            'middlename' => null,
            'prefix' => null,
            'suffix' => null,
            'dob' => null,
            'gender' => null,
            'taxvat' => null,
            'password_hash' => null,
            'rp_token' => null,
            'rp_token_created_at' => null,
            'confirmation' => null,
            'default_billing' => null,
            'default_shipping' => null,
            'failures_num' => 0,
            'first_failure' => null,
            'lock_expires' => null,
        ];
        return $this->updateWhere('customer_entity', $values, ['entity_id = ?' => $customerId]);
    }

    /**
     * Removes every custom/EAV attribute value of the customer (e.g. "klantinformatie", notes, ...).
     */
    private function deleteCustomerAttributes(int $customerId): int
    {
        $count = 0;
        foreach (['varchar', 'text', 'int', 'datetime', 'decimal'] as $type) {
            $count += $this->deleteWhere('customer_entity_' . $type, ['entity_id = ?' => $customerId]);
        }
        return $count;
    }

    private function anonymizeOrders(int $customerId, string $newEmail): int
    {
        return $this->updateWhere('sales_order', [
            'customer_email' => $newEmail,
            'remote_ip' => null,
            'x_forwarded_for' => null,
        ], ['customer_id = ?' => $customerId]);
    }

    /**
     * Telephone, fax and e-mail of billing/shipping addresses of the customer's orders.
     * Joined through sales_order because sales_order_address.customer_id is often empty.
     */
    private function anonymizeOrderAddresses(int $customerId): int
    {
        $orderIds = $this->orderIds($customerId);
        if (!$orderIds) {
            return 0;
        }
        $count = 0;
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $count += $this->updateWhere('sales_order_address', [
                'telephone' => null,
                'fax' => null,
                'email' => null,
            ], ['parent_id IN (?)' => $chunk]);
        }
        return $count;
    }

    /**
     * sales_order_grid (by customer_id) and the invoice/shipment/creditmemo grids (by order_id).
     */
    private function anonymizeSalesGrids(int $customerId, string $newEmail): int
    {
        $count = $this->updateWhere('sales_order_grid', ['customer_email' => $newEmail], ['customer_id = ?' => $customerId]);
        $orderIds = $this->orderIds($customerId);
        if (!$orderIds) {
            return $count;
        }
        foreach (['sales_invoice_grid', 'sales_shipment_grid', 'sales_creditmemo_grid'] as $grid) {
            foreach (array_chunk($orderIds, 500) as $chunk) {
                $count += $this->updateWhere($grid, ['customer_email' => $newEmail], ['order_id IN (?)' => $chunk]);
            }
        }
        return $count;
    }

    private function anonymizeQuotes(int $customerId, string $newEmail): int
    {
        $db = $this->db();
        $quoteTable = $this->table('quote');
        if (!$db->isTableExists($quoteTable)) {
            return 0;
        }
        $count = $this->updateWhere('quote', [
            'customer_email' => $newEmail,
            'customer_firstname' => self::PLACEHOLDER_FIRSTNAME,
            'customer_lastname' => sprintf(self::PLACEHOLDER_LASTNAME, $customerId),
            'customer_middlename' => null,
            'customer_prefix' => null,
            'customer_suffix' => null,
            'customer_dob' => null,
            'customer_gender' => null,
            'customer_taxvat' => null,
            'remote_ip' => null,
        ], ['customer_id = ?' => $customerId]);

        $quoteIds = $db->fetchCol($db->select()->from($quoteTable, 'entity_id')->where('customer_id = ?', $customerId));
        foreach (array_chunk($quoteIds, 500) as $chunk) {
            $count += $this->updateWhere('quote_address', [
                'email' => null,
                'telephone' => null,
                'fax' => null,
            ], ['quote_id IN (?)' => $chunk]);
        }
        return $count;
    }

    private function deleteNewsletter(int $customerId, string $oldEmail): int
    {
        $db = $this->db();
        $table = $this->table('newsletter_subscriber');
        if (!$db->isTableExists($table)) {
            return 0;
        }
        $where = ['customer_id = ?' => $customerId];
        if ($oldEmail !== '') {
            $where = [$db->quoteInto('customer_id = ?', $customerId) . ' OR ' . $db->quoteInto('subscriber_email = ?', $oldEmail)];
        }
        return $db->delete($table, $where);
    }

    private function reindexCustomerGrid(int $customerId): void
    {
        try {
            $this->indexerRegistry->get(Customer::CUSTOMER_GRID_INDEXER_ID)->reindexRow($customerId);
        } catch (\Throwable) {
            // Grid will catch up on the next full reindex.
        }
    }

    /** @return int[] */
    private function orderIds(int $customerId): array
    {
        $db = $this->db();
        $table = $this->table('sales_order');
        if (!$db->isTableExists($table)) {
            return [];
        }
        return array_map('intval', $db->fetchCol(
            $db->select()->from($table, 'entity_id')->where('customer_id = ?', $customerId)
        ));
    }

    /**
     * UPDATE with only the columns that exist in this installation; 0 when the table is missing.
     */
    private function updateWhere(string $tableName, array $values, array $where): int
    {
        $db = $this->db();
        $table = $this->table($tableName);
        if (!$db->isTableExists($table)) {
            return 0;
        }
        $columns = array_keys($db->describeTable($table));
        $values = array_intersect_key($values, array_flip($columns));
        if (!$values) {
            return 0;
        }
        return (int)$db->update($table, $values, $where);
    }

    private function deleteWhere(string $tableName, array $where): int
    {
        $db = $this->db();
        $table = $this->table($tableName);
        if (!$db->isTableExists($table)) {
            return 0;
        }
        return (int)$db->delete($table, $where);
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }

    private function db(): AdapterInterface
    {
        return $this->connection ??= $this->resource->getConnection();
    }
}
