<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\BusinessTaskInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\TaskMetadataProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Multistore\StoreContext;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Exceptions\InvalidTaskExecutionConfigException;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Models\TaskExecutionConfig;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Services\DefaultTaskMetadataProvider;
use Sequra\Core\Model\Api\Tasks\TrackingSynchronizationTask;
use Sequra\Core\Model\Api\TrackingSynchronizer;

/**
 * Puts each order's tracking synchronization in a queue of its own and leaves every other job to the core's provider.
 */
class TaskMetadataProvider implements TaskMetadataProviderInterface
{
    /**
     * Priority of a tracking synchronization job.
     */
    public const PRIORITY = 50;

    /**
     * @var DefaultTaskMetadataProvider
     */
    private $default;

    /**
     * @param DefaultTaskMetadataProvider $default
     */
    public function __construct(DefaultTaskMetadataProvider $default)
    {
        $this->default = $default;
    }

    /**
     * @inheritDoc
     *
     * @throws InvalidTaskExecutionConfigException
     */
    public function getExecutionConfig(BusinessTaskInterface $task): TaskExecutionConfig
    {
        if (!$task instanceof TrackingSynchronizationTask) {
            return $this->default->getExecutionConfig($task);
        }

        return new TaskExecutionConfig(
            TrackingSynchronizer::QUEUE_NAME_PREFIX . $task->getOrderId(),
            self::PRIORITY,
            StoreContext::getInstance()->getStoreId()
        );
    }
}
