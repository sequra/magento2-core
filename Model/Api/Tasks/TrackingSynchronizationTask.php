<?php

namespace Sequra\Core\Model\Api\Tasks;

use Generator;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\BusinessTaskInterface;
use SeQura\Core\BusinessLogic\TransactionLog\Models\TransactionData;
use SeQura\Core\BusinessLogic\TransactionLog\Tasks\TransactionalTask;
use SeQura\Core\Infrastructure\ServiceRegister;
use Sequra\Core\Model\Api\Exception\OrderUpdateFailedException;
use Sequra\Core\Model\Api\TrackingSynchronizer;

/**
 * Order job that sends the current tracking list of an order to seQura, recorded in the transaction log.
 */
class TrackingSynchronizationTask extends TransactionalTask
{
    /**
     * Event code of the order's transaction log row.
     */
    public const EVENT_CODE = 'shipment_tracking';

    /**
     * @var int
     */
    private $orderId;

    /**
     * @var TransactionData
     */
    private $transactionData;

    /**
     * @param int $orderId
     * @param TransactionData $transactionData
     */
    public function __construct(int $orderId, TransactionData $transactionData)
    {
        $this->orderId = $orderId;
        $this->transactionData = $transactionData;
    }

    /**
     * Returns the order whose tracking list the job sends.
     *
     * @return int
     */
    public function getOrderId(): int
    {
        return $this->orderId;
    }

    /**
     * @inheritDoc
     */
    public function getTransactionData(): TransactionData
    {
        return $this->transactionData;
    }

    /**
     * Sends the order's tracking list, raising an update seQura refuses so the job fails.
     *
     * @return Generator<int, int|null, mixed, void>
     *
     * @throws OrderUpdateFailedException|\Exception When seQura or integration-core did not accept the update.
     */
    public function execute(): Generator
    {
        /** @var TrackingSynchronizer $synchronizer */
        $synchronizer = ServiceRegister::getService(TrackingSynchronizer::class);
        $synchronizer->synchronize($this->orderId);

        yield 100;
    }

    /**
     * @inheritDoc
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'orderId' => $this->orderId,
            'transactionData' => $this->transactionData->toArray(),
            'transactionLogId' => $this->transactionLogId,
        ];
    }

    /**
     * Restores the job from the array toArray() returned.
     *
     * @param mixed[] $data
     *
     * @return BusinessTaskInterface
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- integration-core restores tasks statically.
    public static function fromArray(array $data): BusinessTaskInterface
    {
        $orderId = $data['orderId'] ?? 0;
        $transactionData = $data['transactionData'] ?? [];
        $transactionLogId = $data['transactionLogId'] ?? null;

        $task = new self(
            is_numeric($orderId) ? (int)$orderId : 0,
            TransactionData::fromArray(is_array($transactionData) ? $transactionData : [])
        );

        if (is_numeric($transactionLogId)) {
            $task->setTransactionLogId((int)$transactionLogId);
        }

        return $task;
    }
}
