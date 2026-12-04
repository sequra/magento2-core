<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use Magento\Framework\Lock\LockManagerInterface;
use SeQura\Core\Infrastructure\Configuration\ConfigurationManager;
use SeQura\Core\Infrastructure\ServiceRegister;
use SeQura\Core\Infrastructure\TaskExecution\Exceptions\QueueItemDeserializationException;
use SeQura\Core\Infrastructure\TaskExecution\Exceptions\QueueStorageUnavailableException;
use SeQura\Core\Infrastructure\TaskExecution\Interfaces\TaskRunnerStatusStorage;
use SeQura\Core\Infrastructure\TaskExecution\QueueItem;
use SeQura\Core\Infrastructure\TaskExecution\QueueItemStarter;
use SeQura\Core\Infrastructure\TaskExecution\QueueService;
use SeQura\Core\Infrastructure\Utility\TimeProvider;

/**
 * Runs the items left in the old integration-core queue (sequra_queue) from cron, without waking the task runner.
 */
class LegacyQueueDrainer
{
    private const LOCK_NAME = 'sequra_legacy_queue_drain';
    private const LOCK_TIMEOUT_SECONDS = 0;
    private const RUN_BUDGET_SECONDS = 300;
    private const HEADS_PER_READ = 1000;

    /**
     * @var LockManagerInterface
     */
    private LockManagerInterface $lockManager;

    /**
     * @param LockManagerInterface $lockManager
     */
    public function __construct(LockManagerInterface $lockManager)
    {
        $this->lockManager = $lockManager;
    }

    /**
     * Frees the expired in-progress items, then starts the startable items until none is left or the budget is spent.
     *
     * @return void
     *
     * @throws QueueItemDeserializationException
     * @throws QueueStorageUnavailableException
     */
    public function run(): void
    {
        if (!$this->lockManager->lock(self::LOCK_NAME, self::LOCK_TIMEOUT_SECONDS)) {
            return;
        }

        try {
            $this->drain();
        } finally {
            $this->lockManager->unlock(self::LOCK_NAME);
        }
    }

    /**
     * Drains the queue, and starts no item once the built-in task runner is alive.
     *
     * @return void
     *
     * @throws QueueItemDeserializationException
     * @throws QueueStorageUnavailableException
     */
    private function drain(): void
    {
        if ($this->isRunnerAlive()) {
            return;
        }

        $queue = ServiceRegister::getService(QueueService::class);
        $start = $this->now();
        $this->freeExpiredItems($queue);

        $attempted = [];
        while (true) {
            $item = $this->nextStartableItem($queue, $attempted);
            if ($item === null || !$this->mayStartAnItem($start)) {
                return;
            }

            $id = (int) $item->getId();
            $attempted[$id] = true;
            (new QueueItemStarter($id))->run();
        }
    }

    /**
     * Tells whether the run budget is left and the built-in task runner is not alive.
     *
     * @param int $start
     *
     * @return bool
     */
    private function mayStartAnItem(int $start): bool
    {
        return $this->now() < $start + self::RUN_BUDGET_SECONDS && !$this->isRunnerAlive();
    }

    /**
     * Tells whether the built-in task runner holds a live status, by the rule of its own wake-up.
     *
     * @return bool
     */
    private function isRunnerAlive(): bool
    {
        $status = ServiceRegister::getService(TaskRunnerStatusStorage::class)->getStatus();

        return $status->getGuid() !== '' && !$status->isExpired();
    }

    /**
     * Applies the task runner's expiry rule to every in-progress item.
     *
     * @param QueueService $queue
     *
     * @return void
     *
     * @throws QueueItemDeserializationException
     * @throws QueueStorageUnavailableException
     */
    private function freeExpiredItems(QueueService $queue): void
    {
        foreach ($queue->findRunningItems() as $item) {
            try {
                $this->failOrRequeueIfExpired($queue, $item);
            } catch (QueueItemDeserializationException $e) {
                $queue->fail(
                    $item,
                    sprintf('Task %s is invalid or corrupted. Task deserialization failed.', $item->getId()),
                    true
                );
            }
        }
    }

    /**
     * Requeues an expired item whose progress grew since it last started, and fails any other expired item.
     *
     * @param QueueService $queue
     * @param QueueItem $item
     *
     * @return void
     *
     * @throws QueueItemDeserializationException
     * @throws QueueStorageUnavailableException
     */
    private function failOrRequeueIfExpired(QueueService $queue, QueueItem $item): void
    {
        $task = $item->getTask();
        if ($task === null) {
            throw new QueueItemDeserializationException('Deserialized task is null.');
        }

        if ((int) $item->getLastUpdateTimestamp() + $task->getMaxInactivityPeriod() >= $this->now()) {
            return;
        }

        ServiceRegister::getService(ConfigurationManager::class)->setContext($item->getContext());
        if ($item->getProgressBasePoints() > $item->getLastExecutionProgressBasePoints()) {
            $queue->requeue($item);

            return;
        }

        $item->reconfigureTask();
        $queue->fail(
            $item,
            sprintf(
                'Task %s failed due to extended inactivity period.',
                $item->getId() . '(' . $item->getTaskType() . ')'
            )
        );
    }

    /**
     * Gets the first queue head that is due and was not started in this run, reading the heads with a growing limit.
     *
     * @param QueueService $queue
     * @param bool[] $attempted Keyed by queue item id.
     *
     * @return QueueItem|null
     */
    private function nextStartableItem(QueueService $queue, array $attempted): ?QueueItem
    {
        $now = $this->now();
        for ($limit = self::HEADS_PER_READ;; $limit += self::HEADS_PER_READ) {
            $heads = $queue->findOldestQueuedItems($limit);
            foreach ($heads as $item) {
                $earliestStart = $item->getEarliestStartTimestamp();
                if (!isset($attempted[(int) $item->getId()]) && ($earliestStart === null || $earliestStart <= $now)) {
                    return $item;
                }
            }

            if (count($heads) < $limit) {
                return null;
            }
        }
    }

    /**
     * Gets the current timestamp of the core clock.
     *
     * @return int
     */
    private function now(): int
    {
        return ServiceRegister::getService(TimeProvider::class)->getCurrentLocalTime()->getTimestamp();
    }
}
