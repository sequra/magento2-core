<?php

namespace Sequra\Core\Cron;

use SeQura\Core\BusinessLogic\Domain\TaskExecution\Services\RecurringWorkRunner;
use SeQura\Core\Infrastructure\ServiceRegister;
use Sequra\Core\Services\Bootstrap;
use Sequra\Core\Services\BusinessLogic\OrderCleanup\OrderCleanupScheduler;

class RecurringWork
{
    /**
     * @var OrderCleanupScheduler
     */
    private $orderCleanupScheduler;

    /**
     * @param Bootstrap $bootstrap
     * @param OrderCleanupScheduler $orderCleanupScheduler
     */
    public function __construct(Bootstrap $bootstrap, OrderCleanupScheduler $orderCleanupScheduler)
    {
        $this->orderCleanupScheduler = $orderCleanupScheduler;

        $bootstrap->initInstance();
    }

    /**
     * @inheritDoc
     */
    public function execute(): void
    {
        $this->orderCleanupScheduler->ensureScheduled();

        /** @var RecurringWorkRunner $runner */
        $runner = ServiceRegister::getService(RecurringWorkRunner::class);
        $runner->runDue();
    }
}
