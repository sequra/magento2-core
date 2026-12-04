<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use Magento\Framework\Lock\LockManagerInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\TaskExecution\RecurringWorkLockInterface;

class RecurringWorkLock implements RecurringWorkLockInterface
{
    private const NAME = 'sequra_recurring_work';

    private const TIMEOUT_SECONDS = 0;

    /**
     * @var LockManagerInterface
     */
    private LockManagerInterface $lockManager;

    /**
     * @var bool
     */
    private bool $held = false;

    /**
     * @param LockManagerInterface $lockManager
     */
    public function __construct(LockManagerInterface $lockManager)
    {
        $this->lockManager = $lockManager;
    }

    /**
     * @inheritDoc
     */
    public function tryAcquire(): bool
    {
        $this->held = $this->lockManager->lock(self::NAME, self::TIMEOUT_SECONDS);

        return $this->held;
    }

    /**
     * @inheritDoc
     */
    public function release(): void
    {
        if (!$this->held) {
            return;
        }

        $this->lockManager->unlock(self::NAME);
        $this->held = false;
    }
}
