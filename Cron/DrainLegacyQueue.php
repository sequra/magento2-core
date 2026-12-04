<?php

namespace Sequra\Core\Cron;

use SeQura\Core\Infrastructure\TaskExecution\Exceptions\QueueItemDeserializationException;
use SeQura\Core\Infrastructure\TaskExecution\Exceptions\QueueStorageUnavailableException;
use Sequra\Core\Services\Bootstrap;
use Sequra\Core\Services\BusinessLogic\TaskExecution\LegacyQueueDrainer;

/**
 * Runs the items left in the old integration-core queue sequra_queue.
 */
class DrainLegacyQueue
{
    /**
     * @var LegacyQueueDrainer
     */
    private LegacyQueueDrainer $drainer;

    /**
     * @param Bootstrap $bootstrap
     * @param LegacyQueueDrainer $drainer
     */
    public function __construct(Bootstrap $bootstrap, LegacyQueueDrainer $drainer)
    {
        $this->drainer = $drainer;

        $bootstrap->initInstance();
    }

    /**
     * Drains the old queue.
     *
     * @return void
     *
     * @throws QueueItemDeserializationException
     * @throws QueueStorageUnavailableException
     */
    public function execute(): void
    {
        $this->drainer->run();
    }
}
