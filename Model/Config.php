<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Reads the module settings. Cron is global, so every value is read at default scope.
 */
class Config
{
    public const XML_ENABLED = 'mconnect_cron_watchdog/general/enabled';
    public const XML_CHECK_INTERVAL = 'mconnect_cron_watchdog/general/check_interval_minutes';
    public const XML_MAX_MINUTES_SINCE_LAST_RUN = 'mconnect_cron_watchdog/rules/max_minutes_since_last_run';
    public const XML_STUCK_MINUTES = 'mconnect_cron_watchdog/rules/stuck_minutes';
    public const XML_BACKLOG_THRESHOLD = 'mconnect_cron_watchdog/rules/backlog_threshold';
    public const XML_ALERT_ON_ERRORS = 'mconnect_cron_watchdog/rules/alert_on_errors';
    public const XML_EMAIL_ENABLED = 'mconnect_cron_watchdog/email/enabled';
    public const XML_EMAIL_RECIPIENTS = 'mconnect_cron_watchdog/email/recipients';
    public const XML_EMAIL_SENDER = 'mconnect_cron_watchdog/email/sender';
    public const XML_EMAIL_ALERT_TEMPLATE = 'mconnect_cron_watchdog/email/alert_template';
    public const XML_EMAIL_RECOVERY_TEMPLATE = 'mconnect_cron_watchdog/email/recovery_template';
    public const XML_NOTICE_ENABLED = 'mconnect_cron_watchdog/notice/enabled';
    public const XML_GENERAL_CONTACT_EMAIL = 'trans_email/ident_general/email';

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ENABLED);
    }

    public function getCheckIntervalMinutes(): int
    {
        $value = $this->getInt(self::XML_CHECK_INTERVAL);
        return $value > 0 ? $value : 15;
    }

    public function getMaxMinutesSinceLastRun(): int
    {
        return $this->getInt(self::XML_MAX_MINUTES_SINCE_LAST_RUN);
    }

    public function getStuckMinutes(): int
    {
        return $this->getInt(self::XML_STUCK_MINUTES);
    }

    public function getBacklogThreshold(): int
    {
        return $this->getInt(self::XML_BACKLOG_THRESHOLD);
    }

    public function isAlertOnErrors(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_ALERT_ON_ERRORS);
    }

    public function isEmailEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_EMAIL_ENABLED);
    }

    /**
     * @return string[]
     */
    public function getRecipients(): array
    {
        $raw = (string)$this->scopeConfig->getValue(self::XML_EMAIL_RECIPIENTS);
        $list = [];
        foreach (explode(',', $raw) as $email) {
            $email = trim($email);
            if ($email !== '') {
                $list[] = $email;
            }
        }
        if (!$list) {
            $general = trim((string)$this->scopeConfig->getValue(self::XML_GENERAL_CONTACT_EMAIL));
            if ($general !== '') {
                $list[] = $general;
            }
        }
        return array_values(array_unique($list));
    }

    public function getSenderIdentity(): string
    {
        $sender = (string)$this->scopeConfig->getValue(self::XML_EMAIL_SENDER);
        return $sender !== '' ? $sender : 'general';
    }

    public function getAlertTemplate(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_EMAIL_ALERT_TEMPLATE);
    }

    public function getRecoveryTemplate(): string
    {
        return (string)$this->scopeConfig->getValue(self::XML_EMAIL_RECOVERY_TEMPLATE);
    }

    public function isNoticeEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_NOTICE_ENABLED);
    }

    private function getInt(string $path): int
    {
        $value = (int)$this->scopeConfig->getValue($path);
        return $value > 0 ? $value : 0;
    }
}
