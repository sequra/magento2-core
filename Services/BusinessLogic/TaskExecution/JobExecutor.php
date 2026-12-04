<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use DateTimeImmutable;
use JsonException;
use Magento\Framework\Exception\LocalizedException;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\BusinessTaskInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\TaskExecutorInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\TaskMetadataProviderInterface;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Models\TaskPayload;
use SeQura\Core\Infrastructure\ServiceRegister;
use SeQura\Core\Infrastructure\Utility\TimeProvider;
use Sequra\Core\ResourceModel\Job;

/**
 * Stores the integration-core jobs in the sequra_job table for the cron worker to run.
 */
class JobExecutor implements TaskExecutorInterface
{
    /**
     * @var Job
     */
    private Job $jobs;

    /**
     * @param Job $jobs
     */
    public function __construct(Job $jobs)
    {
        $this->jobs = $jobs;
    }

    /**
     * @inheritDoc
     *
     * @throws JsonException
     * @throws LocalizedException
     */
    public function enqueue(BusinessTaskInterface $task): void
    {
        $this->scheduleDelayed($task, 0);
    }

    /**
     * @inheritDoc
     *
     * @throws JsonException
     * @throws LocalizedException
     */
    public function scheduleDelayed(BusinessTaskInterface $task, int $delaySeconds): void
    {
        $config = ServiceRegister::getService(TaskMetadataProviderInterface::class)->getExecutionConfig($task);
        $payload = json_encode(
            TaskPayload::fromTask($task, $config->getContext())->toArray(),
            JSON_THROW_ON_ERROR
        );
        $now = ServiceRegister::getService(TimeProvider::class)->getCurrentLocalTime();

        $this->jobs->insert(
            $config->getQueueName(),
            $config->getPriority(),
            $payload,
            new DateTimeImmutable('@' . ($now->getTimestamp() + $delaySeconds)),
            $now
        );
    }
}
