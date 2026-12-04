<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use SeQura\Core\Infrastructure\TaskExecution\Interfaces\AsyncProcessService;
use SeQura\Core\Infrastructure\TaskExecution\Interfaces\Runnable;

/**
 * Background work runs from Magento cron, so no runnable is started, or run, through an HTTP request to the shop.
 */
class NoOpAsyncProcessService implements AsyncProcessService
{
    /**
     * @inheritDoc
     */
    public function start(Runnable $runner): void
    {
        unset($runner);
    }

    /**
     * @inheritDoc
     *
     * @param string $guid
     */
    public function runProcess($guid): void
    {
        unset($guid);
    }
}
