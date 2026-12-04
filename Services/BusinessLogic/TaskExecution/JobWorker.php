<?php

namespace Sequra\Core\Services\BusinessLogic\TaskExecution;

use DateTimeImmutable;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Exceptions\InvalidTaskPayloadException;
use SeQura\Core\BusinessLogic\Domain\TaskExecution\Services\BusinessTaskRunner;
use SeQura\Core\Infrastructure\Logger\Logger;
use SeQura\Core\Infrastructure\ServiceRegister;
use SeQura\Core\Infrastructure\Utility\TimeProvider;
use Sequra\Core\ResourceModel\Job;
use Throwable;

/**
 * Claims the due sequra_job rows one at a time and runs them through the core's BusinessTaskRunner.
 *
 * @phpstan-import-type JobSnapshot from Job
 */
class JobWorker
{
    public const MAX_ATTEMPTS = 5;
    public const RETRY_DELAYS_MINUTES = [1 => 1, 2 => 5, 3 => 15, 4 => 60];
    public const STALE_AFTER_SECONDS = 900;
    public const RUN_BUDGET_SECONDS = 300;
    public const FAILED_RETENTION_DAYS = 30;

    private const HEADS_PER_READ = 10;
    private const SECONDS_PER_DAY = 86400;
    private const INVALID_PAYLOAD_ERROR = 'Invalid payload: not a JSON object.';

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
     * Runs due jobs until none is claimable or the run budget is spent, after deleting expired failed jobs.
     *
     * @return void
     */
    public function run(): void
    {
        $start = $this->now();
        $this->jobs->deleteFailedClaimedBefore(
            $this->at($start - self::FAILED_RETENTION_DAYS * self::SECONDS_PER_DAY)
        );

        while ($this->now() < $start + self::RUN_BUDGET_SECONDS && $this->claimAndRunNext()) {
            continue;
        }
    }

    /**
     * Claims and runs the first claimable head, and tells whether it changed any row.
     *
     * @return bool
     */
    private function claimAndRunNext(): bool
    {
        $now = $this->now();
        $nowAt = $this->at($now);
        $staleBefore = $this->at($now - self::STALE_AFTER_SECONDS);

        foreach ($this->jobs->findClaimableHeads($nowAt, $staleBefore, self::HEADS_PER_READ) as $head) {
            if ($this->isExhaustedStaleHead($head)) {
                if ($this->jobs->failStale($head)) {
                    return true;
                }

                continue;
            }

            if ($this->jobs->claim($head, $nowAt, $staleBefore)) {
                $this->runClaimed($head['id'], $head['attempts'] + 1, $head['payload']);

                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether the head is a stale running row that has used every attempt.
     *
     * @param JobSnapshot $head
     *
     * @return bool
     */
    private function isExhaustedStaleHead(array $head): bool
    {
        return $head['status'] === Job::STATUS_RUNNING && $head['attempts'] >= self::MAX_ATTEMPTS;
    }

    /**
     * Runs a claimed row and deletes, requeues or fails it.
     *
     * @param int $id
     * @param int $attempt
     * @param string $json
     *
     * @return void
     */
    private function runClaimed(int $id, int $attempt, string $json): void
    {
        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            $this->failInvalid($id, $attempt, self::INVALID_PAYLOAD_ERROR);

            return;
        }

        try {
            ServiceRegister::getService(BusinessTaskRunner::class)->run($payload);
        } catch (InvalidTaskPayloadException $e) {
            $this->failInvalid($id, $attempt, $e->getMessage());

            return;
        } catch (Throwable $e) {
            $this->retryOrFail($id, $attempt, $e->getMessage());

            return;
        }

        $this->jobs->delete($id, $attempt);
    }

    /**
     * Fails a row whose payload cannot be turned back into a job, and logs it.
     *
     * @param int $id
     * @param int $attempt
     * @param string $error
     *
     * @return void
     */
    private function failInvalid(int $id, int $attempt, string $error): void
    {
        $this->jobs->fail($id, $attempt, $error);
        Logger::logError(sprintf('seQura job %d failed: %s', $id, $error));
    }

    /**
     * Requeues a failed attempt after its retry delay, or fails the row after its last attempt.
     *
     * @param int $id
     * @param int $attempt
     * @param string $error
     *
     * @return void
     */
    private function retryOrFail(int $id, int $attempt, string $error): void
    {
        if ($attempt >= self::MAX_ATTEMPTS || !isset(self::RETRY_DELAYS_MINUTES[$attempt])) {
            $this->jobs->fail($id, $attempt, $error);

            return;
        }

        $this->jobs->requeue(
            $id,
            $attempt,
            $this->at($this->now() + self::RETRY_DELAYS_MINUTES[$attempt] * 60),
            $error
        );
    }

    /**
     * Returns the current timestamp of the core clock.
     *
     * @return int
     */
    private function now(): int
    {
        return ServiceRegister::getService(TimeProvider::class)->getCurrentLocalTime()->getTimestamp();
    }

    /**
     * Returns the time of a timestamp.
     *
     * @param int $timestamp
     *
     * @return DateTimeImmutable
     */
    private function at(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $timestamp);
    }
}
