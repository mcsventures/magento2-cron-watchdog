<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model;

/**
 * Result of one cron health check. All dates are UTC strings in "Y-m-d H:i:s" format.
 */
class Status
{
    public const REASON_NEVER_RAN = 'never_ran';
    public const REASON_LAST_RUN_LATE = 'last_run_late';
    public const REASON_STUCK = 'stuck';
    public const REASON_BACKLOG = 'backlog';
    public const REASON_ERRORS = 'errors';

    /**
     * @var string
     */
    private $checkedAt;

    /**
     * @var string|null
     */
    private $lastRunAt;

    /**
     * @var int
     */
    private $totalRows;

    /**
     * @var int
     */
    private $stuckCount;

    /**
     * @var int
     */
    private $backlogCount;

    /**
     * @var int
     */
    private $errorCount;

    /**
     * @var array<string, string> reason code => human readable text
     */
    private $reasons;

    /**
     * @param string $checkedAt
     * @param string|null $lastRunAt
     * @param int $totalRows
     * @param int $stuckCount
     * @param int $backlogCount
     * @param int $errorCount
     * @param array $reasons
     */
    public function __construct(
        string $checkedAt,
        ?string $lastRunAt,
        int $totalRows,
        int $stuckCount,
        int $backlogCount,
        int $errorCount,
        array $reasons
    ) {
        $this->checkedAt = $checkedAt;
        $this->lastRunAt = $lastRunAt;
        $this->totalRows = $totalRows;
        $this->stuckCount = $stuckCount;
        $this->backlogCount = $backlogCount;
        $this->errorCount = $errorCount;
        $this->reasons = $reasons;
    }

    public function isHealthy(): bool
    {
        return empty($this->reasons);
    }

    public function getCheckedAt(): string
    {
        return $this->checkedAt;
    }

    public function getLastRunAt(): ?string
    {
        return $this->lastRunAt;
    }

    public function getTotalRows(): int
    {
        return $this->totalRows;
    }

    public function getStuckCount(): int
    {
        return $this->stuckCount;
    }

    public function getBacklogCount(): int
    {
        return $this->backlogCount;
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    /**
     * @return array<string, string>
     */
    public function getReasons(): array
    {
        return $this->reasons;
    }
}
