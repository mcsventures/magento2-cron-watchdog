<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model;

use Magento\Framework\FlagManager;
use Psr\Log\LoggerInterface;

/**
 * Runs the check, keeps the incident state in the flag table and sends one email per state change.
 */
class Watchdog
{
    public const FLAG_STATE = 'mconnect_cron_watchdog_state';

    /**
     * No problem email is sent until the module has been checking for this long.
     * Avoids an email on a fresh or development install where cron was never set up.
     */
    public const EMAIL_GRACE_SECONDS = 3600;

    /**
     * @var Checker
     */
    private $checker;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var FlagManager
     */
    private $flagManager;

    /**
     * @var Notifier
     */
    private $notifier;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Checker $checker
     * @param Config $config
     * @param FlagManager $flagManager
     * @param Notifier $notifier
     * @param LoggerInterface $logger
     */
    public function __construct(
        Checker $checker,
        Config $config,
        FlagManager $flagManager,
        Notifier $notifier,
        LoggerInterface $logger
    ) {
        $this->checker = $checker;
        $this->config = $config;
        $this->flagManager = $flagManager;
        $this->notifier = $notifier;
        $this->logger = $logger;
    }

    /**
     * @param bool $record update the stored state and send emails (only when the module is enabled)
     * @return Status
     */
    public function run(bool $record): Status
    {
        $status = $this->checker->check();
        if ($record && $this->config->isEnabled()) {
            $this->record($status);
        }
        return $status;
    }

    /**
     * @return array
     */
    public function getState(): array
    {
        $state = $this->flagManager->getFlagData(self::FLAG_STATE);
        return is_array($state) ? $state : [];
    }

    private function record(Status $status): void
    {
        $state = $this->getState();
        $now = $status->getCheckedAt();
        if (empty($state['first_check_at'])) {
            $state['first_check_at'] = $now;
        }
        $wasHealthy = !array_key_exists('healthy', $state) || (bool)$state['healthy'];

        if (!$status->isHealthy()) {
            if ($wasHealthy) {
                $state['since'] = $now;
                $state['alert_sent'] = false;
                $this->logger->warning('Cron unhealthy: ' . implode(' ', $status->getReasons()));
            }
            if (empty($state['alert_sent']) && $this->config->isEmailEnabled()) {
                $installedFor = time() - (int)strtotime($state['first_check_at'] . ' UTC');
                if ($installedFor >= self::EMAIL_GRACE_SECONDS) {
                    $state['alert_sent'] = $this->notifier->sendAlert($status, (string)$state['since']);
                }
            }
            $state['healthy'] = false;
        } else {
            if (!$wasHealthy) {
                $this->logger->info(sprintf('Cron recovered. Unhealthy since %s UTC.', (string)($state['since'] ?? '')));
                if (!empty($state['alert_sent']) && $this->config->isEmailEnabled()) {
                    $this->notifier->sendRecovery($status, (string)($state['since'] ?? ''));
                }
            }
            $state['healthy'] = true;
            $state['since'] = null;
            $state['alert_sent'] = false;
        }

        $state['last_check_at'] = $now;
        $state['last_run_at'] = $status->getLastRunAt();
        $state['reasons'] = $status->getReasons();
        $this->flagManager->saveFlag(self::FLAG_STATE, $state);
    }
}
