<?php
declare(strict_types=1);

namespace Lucky\DataRemoval\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * Small log of anonymised customers (table lucky_dataremoval_log).
 */
class Log
{
    public const TABLE = 'lucky_dataremoval_log';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Last log row for a customer, or null when the customer was never anonymised.
     *
     * @return array{log_id:int,customer_id:int,anonymized_at:string,admin_user:?string,summary:?string}|null
     */
    public function find(int $customerId): ?array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        if (!$connection->isTableExists($table)) {
            return null;
        }
        $select = $connection->select()
            ->from($table)
            ->where('customer_id = ?', $customerId)
            ->order('log_id DESC')
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row ?: null;
    }

    public function record(int $customerId, string $actor, array $summary): void
    {
        $connection = $this->resource->getConnection();
        $connection->insert($this->resource->getTableName(self::TABLE), [
            'customer_id' => $customerId,
            'admin_user' => $actor,
            'summary' => json_encode($summary),
        ]);
    }
}
