<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

/**
 * Sends the problem and recovery emails.
 */
class Notifier
{
    /**
     * @var TransportBuilder
     */
    private $transportBuilder;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param TransportBuilder $transportBuilder
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     */
    public function __construct(
        TransportBuilder $transportBuilder,
        Config $config,
        ScopeConfigInterface $scopeConfig,
        LoggerInterface $logger
    ) {
        $this->transportBuilder = $transportBuilder;
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
        $this->logger = $logger;
    }

    /**
     * @param Status $status
     * @param string $since UTC time the incident was first seen
     * @return bool true when at least one email was sent
     */
    public function sendAlert(Status $status, string $since): bool
    {
        return $this->send($this->config->getAlertTemplate(), $status, $since);
    }

    /**
     * @param Status $status
     * @param string $since UTC time the incident was first seen
     * @return bool true when at least one email was sent
     */
    public function sendRecovery(Status $status, string $since): bool
    {
        return $this->send($this->config->getRecoveryTemplate(), $status, $since);
    }

    private function send(string $templateId, Status $status, string $since): bool
    {
        $recipients = $this->config->getRecipients();
        if (!$recipients) {
            $this->logger->warning('No email recipients configured, email not sent.');
            return false;
        }
        if ($templateId === '') {
            $this->logger->warning('No email template configured, email not sent.');
            return false;
        }

        $reasons = $status->getReasons();
        $vars = [
            'store_url' => (string)$this->scopeConfig->getValue('web/unsecure/base_url'),
            'reasons' => $reasons ? '- ' . implode("\n- ", $reasons) : '',
            'last_run' => $status->getLastRunAt() !== null ? $status->getLastRunAt() . ' UTC' : 'never',
            'since' => $since . ' UTC',
            'checked_at' => $status->getCheckedAt() . ' UTC',
            'stuck' => (string)$status->getStuckCount(),
            'backlog' => (string)$status->getBacklogCount(),
            'errors' => (string)$status->getErrorCount(),
        ];

        $sent = false;
        foreach ($recipients as $email) {
            try {
                $this->transportBuilder
                    ->setTemplateIdentifier($templateId)
                    ->setTemplateOptions([
                        'area' => Area::AREA_ADMINHTML,
                        'store' => Store::DEFAULT_STORE_ID,
                    ])
                    ->setTemplateVars($vars)
                    ->setFromByScope($this->config->getSenderIdentity(), Store::DEFAULT_STORE_ID)
                    ->addTo($email)
                    ->getTransport()
                    ->sendMessage();
                $sent = true;
                $this->logger->info(sprintf('Email "%s" sent to %s.', $templateId, $email));
            } catch (\Throwable $e) {
                $this->logger->error(sprintf('Email "%s" to %s failed: %s', $templateId, $email, $e->getMessage()));
            }
        }
        return $sent;
    }
}
