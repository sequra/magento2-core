<?php

namespace Sequra\Core\Cron;

use Sequra\Core\Services\Bootstrap;
use Sequra\Core\Services\BusinessLogic\TaskExecution\JobWorker;

/**
 * Runs the due integration-core jobs stored in sequra_job.
 */
class RunJobs
{
    /**
     * @var JobWorker
     */
    private JobWorker $worker;

    /**
     * @param Bootstrap $bootstrap
     * @param JobWorker $worker
     */
    public function __construct(Bootstrap $bootstrap, JobWorker $worker)
    {
        $this->worker = $worker;

        $bootstrap->initInstance();
    }

    /**
     * Runs the due jobs.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->worker->run();
    }
}
