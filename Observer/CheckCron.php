<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Observer;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Mconnect\CronWatchdog\Model\Config;
use Mconnect\CronWatchdog\Model\Watchdog;
use Psr\Log\LoggerInterface;

/**
 * Runs the cron check on controller_front_send_response_before, at most once per check interval.
 *
 * On most requests this is one config read and one cache read. The watchdog is injected as a
 * proxy, so its database and mail dependencies are only built when a check is due.
 * The throttle key is saved before the check runs, so parallel requests do not all run it.
 * Never throws.
 */
class CheckCron implements ObserverInterface
{
    public const CACHE_KEY = 'mconnect_cron_watchdog_last_check';

    /**
     * @var Config
     */
    private $config;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var Watchdog
     */
    private $watchdog;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param Config $config
     * @param CacheInterface $cache
     * @param Watchdog $watchdog
     * @param LoggerInterface $logger
     */
    public function __construct(
        Config $config,
        CacheInterface $cache,
        Watchdog $watchdog,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->cache = $cache;
        $this->watchdog = $watchdog;
        $this->logger = $logger;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer)
    {
        try {
            if (!$this->config->isEnabled()) {
                return;
            }
            if ($this->cache->load(self::CACHE_KEY)) {
                return;
            }
            $this->cache->save(
                (string)time(),
                self::CACHE_KEY,
                [],
                $this->config->getCheckIntervalMinutes() * 60
            );
            $this->watchdog->run(true);
        } catch (\Throwable $e) {
            try {
                $this->logger->error('Cron check failed: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
                return;
            }
        }
    }
}
