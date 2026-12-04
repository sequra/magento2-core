<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use SeQura\Core\Infrastructure\TaskExecution\Interfaces\TaskRunnerWakeup;

/**
 * Background work runs from Magento cron, so integration-core's HTTP self-requesting runner is never woken.
 */
class NoOpTaskRunnerWakeup implements TaskRunnerWakeup
{
    /**
     * @inheritDoc
     */
    public function wakeup(): void
    {
        ;
    }
}
