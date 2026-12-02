<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model\System\Message;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\FlagManager;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;
use Mconnect\CronWatchdog\Model\Config;
use Mconnect\CronWatchdog\Model\Status;
use Mconnect\CronWatchdog\Model\Watchdog;

/**
 * Admin system message shown while the last recorded check found cron unhealthy.
 * Reads only the stored state (one flag row); it does not run the check itself.
 */
class CronUnhealthy implements MessageInterface
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var FlagManager
     */
    private $flagManager;

    /**
     * @var AuthorizationInterface
     */
    private $authorization;

    /**
     * @var UrlInterface
     */
    private $urlBuilder;

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @var array|null
     */
    private $state;

    /**
     * @param Config $config
     * @param FlagManager $flagManager
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        Config $config,
        FlagManager $flagManager,
        AuthorizationInterface $authorization,
        UrlInterface $urlBuilder,
        Escaper $escaper
    ) {
        $this->config = $config;
        $this->flagManager = $flagManager;
        $this->authorization = $authorization;
        $this->urlBuilder = $urlBuilder;
        $this->escaper = $escaper;
    }

    /**
     * @return string
     */
    public function getIdentity()
    {
        if (!$this->config->isEnabled() || !$this->config->isNoticeEnabled()) {
            // md5() here is not for cryptographic use.
            // phpcs:ignore Magento2.Security.InsecureFunction
            return md5('mconnect_cron_watchdog');
        }
        $state = $this->getState();
        // md5() here is not for cryptographic use.
        // phpcs:ignore Magento2.Security.InsecureFunction
        return md5('mconnect_cron_watchdog' . (string)($state['since'] ?? ''));
    }

    /**
     * @return bool
     */
    public function isDisplayed()
    {
        if (!$this->config->isEnabled() || !$this->config->isNoticeEnabled()) {
            return false;
        }
        if (!$this->authorization->isAllowed('Mconnect_CronWatchdog::config')) {
            return false;
        }
        $state = $this->getState();
        return array_key_exists('healthy', $state) && !$state['healthy'];
    }

    /**
     * @return string
     */
    public function getText()
    {
        $state = $this->getState();
        $reasons = isset($state['reasons']) && is_array($state['reasons']) ? $state['reasons'] : [];
        $lastRun = isset($state['last_run_at']) ? (string)$state['last_run_at'] : '';

        if (isset($reasons[Status::REASON_NEVER_RAN])) {
            $text = (string)__('Magento cron has no recorded runs. Cron jobs such as order emails, indexers and sitemaps are not running.');
        } elseif ($lastRun !== '' && isset($reasons[Status::REASON_LAST_RUN_LATE])) {
            $text = (string)__('Magento cron has not run since %1 UTC.', $lastRun);
        } else {
            $text = (string)__('Magento cron needs attention.');
        }
        $details = [];
        foreach ($reasons as $code => $reason) {
            if ($code !== Status::REASON_NEVER_RAN && $code !== Status::REASON_LAST_RUN_LATE) {
                $details[] = (string)$reason;
            }
        }
        if ($details) {
            $text .= ' ' . implode(' ', $details);
        }
        $text .= ' ' . (string)__('Last checked %1 UTC.', (string)($state['last_check_at'] ?? ''));

        $url = $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_cron_watchdog']);
        return $this->escaper->escapeHtml($text)
            . ' <a href="' . $this->escaper->escapeUrl($url) . '">'
            . $this->escaper->escapeHtml((string)__('Cron Watchdog settings'))
            . '</a>';
    }

    /**
     * @return int
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }

    private function getState(): array
    {
        if ($this->state === null) {
            $data = $this->flagManager->getFlagData(Watchdog::FLAG_STATE);
            $this->state = is_array($data) ? $data : [];
        }
        return $this->state;
    }
}
