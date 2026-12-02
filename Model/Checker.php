<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model;

use Magento\Cron\Model\Schedule;
use Magento\Framework\App\ResourceConnection;

/**
 * Reads cron_schedule with a single aggregate query and decides whether cron is healthy.
 *
 * Magento writes executed_at, finished_at and scheduled_at as UTC strings built in PHP
 * (see Magento\Cron\Observer\ProcessCronQueueObserver), so all cut-off times here are
 * built with gmdate() and compared as strings.
 */
class Checker
{
    /**
     * Pending jobs older than this many minutes count toward the backlog.
     */
    public const BACKLOG_AGE_MINUTES = 30;

    /**
     * Window for counting error and missed jobs.
     */
    public const ERROR_WINDOW_HOURS = 24;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var Config
     */
    private $config;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     */
    public function __construct(ResourceConnection $resource, Config $config)
    {
        $this->resource = $resource;
        $this->config = $config;
    }

    public function check(): Status
    {
        $now = time();
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('cron_schedule');

        $stuckMinutes = $this->config->getStuckMinutes();
        $stuckCut = gmdate('Y-m-d H:i:s', $now - max($stuckMinutes, 1) * 60);
        $backlogCut = gmdate('Y-m-d H:i:s', $now - self::BACKLOG_AGE_MINUTES * 60);
        $errorCut = gmdate('Y-m-d H:i:s', $now - self::ERROR_WINDOW_HOURS * 3600);

        $stuckExpr = $connection->quoteInto(
            'SUM(CASE WHEN status = ? ',
            Schedule::STATUS_RUNNING
        ) . $connection->quoteInto('AND executed_at < ? THEN 1 ELSE 0 END)', $stuckCut);
        $backlogExpr = $connection->quoteInto(
            'SUM(CASE WHEN status = ? ',
            Schedule::STATUS_PENDING
        ) . $connection->quoteInto('AND scheduled_at < ? THEN 1 ELSE 0 END)', $backlogCut);
        $errorExpr = $connection->quoteInto(
            'SUM(CASE WHEN status IN (?) ',
            [Schedule::STATUS_ERROR, Schedule::STATUS_MISSED]
        ) . $connection->quoteInto('AND scheduled_at >= ? THEN 1 ELSE 0 END)', $errorCut);

        $select = $connection->select()->from(
            $table,
            [
                'total_rows' => new \Zend_Db_Expr('COUNT(*)'),
                'last_finished' => new \Zend_Db_Expr('MAX(finished_at)'),
                'last_executed' => new \Zend_Db_Expr('MAX(executed_at)'),
                'stuck' => new \Zend_Db_Expr($stuckExpr),
                'backlog' => new \Zend_Db_Expr($backlogExpr),
                'errors' => new \Zend_Db_Expr($errorExpr),
            ]
        );
        $row = $connection->fetchRow($select);
        if (!is_array($row)) {
            $row = [];
        }

        $lastRunAt = $this->latest(
            isset($row['last_finished']) ? (string)$row['last_finished'] : '',
            isset($row['last_executed']) ? (string)$row['last_executed'] : ''
        );
        $totalRows = (int)($row['total_rows'] ?? 0);
        $stuck = (int)($row['stuck'] ?? 0);
        $backlog = (int)($row['backlog'] ?? 0);
        $errors = (int)($row['errors'] ?? 0);

        $reasons = [];
        $maxMinutes = $this->config->getMaxMinutesSinceLastRun();
        if ($lastRunAt === null) {
            $reasons[Status::REASON_NEVER_RAN] = $totalRows === 0
                ? 'No cron runs recorded: the cron_schedule table is empty. Cron has probably never been set up.'
                : 'No cron runs recorded: cron_schedule has jobs, but none has started yet.';
        } elseif ($maxMinutes > 0) {
            $lastRunTs = strtotime($lastRunAt . ' UTC');
            if ($lastRunTs !== false && ($now - $lastRunTs) > $maxMinutes * 60) {
                $reasons[Status::REASON_LAST_RUN_LATE] = sprintf(
                    'Cron has not run since %s UTC (%d minutes ago, limit %d).',
                    $lastRunAt,
                    (int)floor(($now - $lastRunTs) / 60),
                    $maxMinutes
                );
            }
        }
        if ($stuckMinutes > 0 && $stuck > 0) {
            $reasons[Status::REASON_STUCK] = sprintf(
                '%d job(s) have had status "running" for more than %d minutes.',
                $stuck,
                $stuckMinutes
            );
        }
        $backlogThreshold = $this->config->getBacklogThreshold();
        if ($backlogThreshold > 0 && $backlog >= $backlogThreshold) {
            $reasons[Status::REASON_BACKLOG] = sprintf(
                '%d job(s) are still pending more than %d minutes after their scheduled time (threshold %d).',
                $backlog,
                self::BACKLOG_AGE_MINUTES,
                $backlogThreshold
            );
        }
        if ($this->config->isAlertOnErrors() && $errors > 0) {
            $reasons[Status::REASON_ERRORS] = sprintf(
                '%d job(s) ended with status "error" or "missed" in the last %d hours.',
                $errors,
                self::ERROR_WINDOW_HOURS
            );
        }

        return new Status(
            gmdate('Y-m-d H:i:s', $now),
            $lastRunAt,
            $totalRows,
            $stuck,
            $backlog,
            $errors,
            $reasons
        );
    }

    private function latest(string $a, string $b): ?string
    {
        if ($a === '' && $b === '') {
            return null;
        }
        if ($a === '') {
            return $b;
        }
        if ($b === '') {
            return $a;
        }
        return strcmp($a, $b) >= 0 ? $a : $b;
    }
}
