<?php

namespace Sequra\Core\ResourceModel;

use DateTimeImmutable;
use DateTimeInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;

/**
 * Storage of the integration-core jobs in the sequra_job table.
 *
 * @phpstan-type JobSnapshot array{id: int, status: string, attempts: int, claimed_at: ?string, payload: string}
 */
class Job
{
    public const TABLE_NAME = 'sequra_job';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_FAILED = 'failed';

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resourceConnection;

    /**
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(ResourceConnection $resourceConnection)
    {
        $this->resourceConnection = $resourceConnection;
    }

    /**
     * Inserts a queued job and returns its id.
     *
     * @param string $queueName
     * @param int $priority
     * @param string $payload
     * @param DateTimeInterface $availableAt
     * @param DateTimeInterface $createdAt
     *
     * @return int
     *
     * @throws LocalizedException
     */
    public function insert(
        string $queueName,
        int $priority,
        string $payload,
        DateTimeInterface $availableAt,
        DateTimeInterface $createdAt
    ): int {
        $connection = $this->getConnection();
        if (!$connection instanceof Mysql) {
            throw new LocalizedException(__('The sequra_job table needs a MySQL connection.'));
        }

        $connection->insert($this->getTable(), [
            'queue_name' => $queueName,
            'priority' => $priority,
            'payload' => $payload,
            'status' => self::STATUS_QUEUED,
            'attempts' => 0,
            'available_at' => $this->format($availableAt),
            'created_at' => $this->format($createdAt),
        ]);

        $id = $connection->lastInsertId($this->getTable());

        return is_numeric($id) ? (int)$id : 0;
    }

    /**
     * Returns the due or stale heads of the queues, in claim order.
     *
     * @param DateTimeInterface $now
     * @param DateTimeInterface $staleBefore
     * @param int $limit
     *
     * @return JobSnapshot[]
     */
    public function findClaimableHeads(DateTimeInterface $now, DateTimeInterface $staleBefore, int $limit): array
    {
        $connection = $this->getConnection();
        $heads = $connection->select()
            ->from($this->getTable(), ['head_id' => new Expression('MIN(id)')])
            ->where('status <> ?', self::STATUS_FAILED)
            ->group('queue_name');

        $dueQueued = $connection->quoteInto('j.status = ?', self::STATUS_QUEUED)
            . ' AND ' . $connection->quoteInto('j.available_at <= ?', $this->format($now));
        $staleRunning = $connection->quoteInto('j.status = ?', self::STATUS_RUNNING)
            . ' AND ' . $connection->quoteInto('j.claimed_at < ?', $this->format($staleBefore));

        $select = $connection->select()
            ->from(['j' => $this->getTable()], ['id', 'status', 'attempts', 'claimed_at', 'payload'])
            ->joinInner(['h' => $heads], 'h.head_id = j.id', [])
            ->where('(' . $dueQueued . ') OR (' . $staleRunning . ')')
            ->order(['j.priority DESC', 'j.available_at ASC', 'j.id ASC'])
            ->limit($limit);

        $snapshots = [];
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $snapshots[] = $this->toSnapshot($row);
            }
        }

        return $snapshots;
    }

    /**
     * Claims the row of the snapshot, unless another worker changed it since the snapshot was read.
     *
     * @param JobSnapshot $snapshot
     * @param DateTimeInterface $now
     * @param DateTimeInterface $staleBefore
     *
     * @return bool
     */
    public function claim(array $snapshot, DateTimeInterface $now, DateTimeInterface $staleBefore): bool
    {
        $connection = $this->getConnection();
        $claimable = '(' . $connection->quoteInto('status = ?', self::STATUS_QUEUED)
            . ' AND ' . $connection->quoteInto('available_at <= ?', $this->format($now)) . ')';
        if ($snapshot['claimed_at'] !== null) {
            $claimable .= ' OR (' . $connection->quoteInto('status = ?', self::STATUS_RUNNING)
                . ' AND ' . $connection->quoteInto('claimed_at = ?', $snapshot['claimed_at'])
                . ' AND ' . $connection->quoteInto('claimed_at < ?', $this->format($staleBefore)) . ')';
        }

        $affected = $connection->update(
            $this->getTable(),
            [
                'status' => self::STATUS_RUNNING,
                'claimed_at' => $this->format($now),
                'attempts' => new Expression('attempts + 1'),
            ],
            [
                'id = ?' => $snapshot['id'],
                'attempts = ?' => $snapshot['attempts'],
                '(' . $claimable . ')',
            ]
        );

        return $affected === 1;
    }

    /**
     * Fails the stale running row of the snapshot, unless another worker changed it since the snapshot was read.
     *
     * @param JobSnapshot $snapshot
     *
     * @return bool
     */
    public function failStale(array $snapshot): bool
    {
        if ($snapshot['claimed_at'] === null) {
            return false;
        }

        $affected = $this->getConnection()->update(
            $this->getTable(),
            ['status' => self::STATUS_FAILED, 'last_error' => 'Still running 15 minutes after its last claim.'],
            [
                'id = ?' => $snapshot['id'],
                'attempts = ?' => $snapshot['attempts'],
                'status = ?' => self::STATUS_RUNNING,
                'claimed_at = ?' => $snapshot['claimed_at'],
            ]
        );

        return $affected === 1;
    }

    /**
     * Deletes a row while the claim of the given attempt still holds it.
     *
     * @param int $id
     * @param int $attempt
     *
     * @return void
     */
    public function delete(int $id, int $attempt): void
    {
        $this->getConnection()->delete($this->getTable(), $this->heldClaim($id, $attempt));
    }

    /**
     * Sends a row back to the queue, due at the given time, while the claim of the given attempt still holds it.
     *
     * @param int $id
     * @param int $attempt
     * @param DateTimeInterface $availableAt
     * @param string $error
     *
     * @return void
     */
    public function requeue(int $id, int $attempt, DateTimeInterface $availableAt, string $error): void
    {
        $this->getConnection()->update(
            $this->getTable(),
            [
                'status' => self::STATUS_QUEUED,
                'available_at' => $this->format($availableAt),
                'last_error' => $error,
            ],
            $this->heldClaim($id, $attempt)
        );
    }

    /**
     * Fails a row for good while the claim of the given attempt still holds it.
     *
     * @param int $id
     * @param int $attempt
     * @param string $error
     *
     * @return void
     */
    public function fail(int $id, int $attempt, string $error): void
    {
        $this->getConnection()->update(
            $this->getTable(),
            ['status' => self::STATUS_FAILED, 'last_error' => $error],
            $this->heldClaim($id, $attempt)
        );
    }

    /**
     * Deletes the failed rows claimed strictly before the given time and returns how many it deleted.
     *
     * @param DateTimeInterface $before
     *
     * @return int
     */
    public function deleteFailedClaimedBefore(DateTimeInterface $before): int
    {
        return $this->getConnection()->delete(
            $this->getTable(),
            [
                'status = ?' => self::STATUS_FAILED,
                'claimed_at < ?' => $this->format($before),
            ]
        );
    }

    /**
     * Returns the condition that matches a row only while the claim of the given attempt still holds it.
     *
     * @param int $id
     * @param int $attempt
     *
     * @return array<string, int|string>
     */
    private function heldClaim(int $id, int $attempt): array
    {
        return [
            'id = ?' => $id,
            'attempts = ?' => $attempt,
            'status = ?' => self::STATUS_RUNNING,
        ];
    }

    /**
     * Narrows a fetched row to a snapshot.
     *
     * @param mixed[] $row
     *
     * @return JobSnapshot
     */
    private function toSnapshot(array $row): array
    {
        $id = $row['id'] ?? null;
        $attempts = $row['attempts'] ?? null;
        $status = $row['status'] ?? null;
        $claimedAt = $row['claimed_at'] ?? null;
        $payload = $row['payload'] ?? null;

        return [
            'id' => is_numeric($id) ? (int)$id : 0,
            'status' => is_string($status) ? $status : '',
            'attempts' => is_numeric($attempts) ? (int)$attempts : 0,
            'claimed_at' => is_string($claimedAt) ? $claimedAt : null,
            'payload' => is_string($payload) ? $payload : '',
        ];
    }

    /**
     * Formats a time as a UTC DATETIME value.
     *
     * @param DateTimeInterface $time
     *
     * @return string
     */
    private function format(DateTimeInterface $time): string
    {
        return (new DateTimeImmutable('@' . $time->getTimestamp()))->format(self::DATE_FORMAT);
    }

    /**
     * Returns the connection.
     *
     * @return AdapterInterface
     */
    private function getConnection(): AdapterInterface
    {
        return $this->resourceConnection->getConnection();
    }

    /**
     * Returns the prefixed table name.
     *
     * @return string
     */
    private function getTable(): string
    {
        return $this->resourceConnection->getTableName(self::TABLE_NAME);
    }
}
