<?php
declare(strict_types=1);

namespace Mconnect\CronWatchdog\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Console\Cli;
use Mconnect\CronWatchdog\Model\Config;
use Mconnect\CronWatchdog\Model\Status;
use Mconnect\CronWatchdog\Model\Watchdog;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento mconnect:cron:check
 * Prints the cron status. Exit code 0 when healthy, 1 when unhealthy.
 */
class CheckCommand extends Command
{
    public const NAME = 'mconnect:cron:check';
    public const OPTION_NO_RECORD = 'no-record';

    /**
     * @var Watchdog
     */
    private $watchdog;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var State
     */
    private $appState;

    /**
     * @param Watchdog $watchdog
     * @param Config $config
     * @param State $appState
     * @param string|null $name
     */
    public function __construct(
        Watchdog $watchdog,
        Config $config,
        State $appState,
        ?string $name = null
    ) {
        $this->watchdog = $watchdog;
        $this->config = $config;
        $this->appState = $appState;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName(self::NAME)
            ->setDescription('Checks that Magento cron is running. Exits with 1 when it is not.')
            ->addOption(
                self::OPTION_NO_RECORD,
                null,
                InputOption::VALUE_NONE,
                'Only print the status. Do not update the stored state or send emails.'
            );
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $record = !$input->getOption(self::OPTION_NO_RECORD);
        $watchdog = $this->watchdog;
        /** @var Status $status */
        $status = $this->appState->emulateAreaCode(
            Area::AREA_ADMINHTML,
            function () use ($watchdog, $record) {
                return $watchdog->run($record);
            }
        );

        $output->writeln('Status:          ' . ($status->isHealthy() ? 'HEALTHY' : 'UNHEALTHY'));
        $output->writeln('Checked at:      ' . $status->getCheckedAt() . ' UTC');
        $output->writeln(
            'Last cron run:   ' . ($status->getLastRunAt() !== null ? $status->getLastRunAt() . ' UTC' : 'none recorded')
        );
        $output->writeln('Rows in table:   ' . $status->getTotalRows());
        $output->writeln('Stuck jobs:      ' . $status->getStuckCount());
        $output->writeln('Pending backlog: ' . $status->getBacklogCount());
        $output->writeln('Errors (24h):    ' . $status->getErrorCount());
        foreach ($status->getReasons() as $reason) {
            $output->writeln('Problem:         ' . $reason);
        }
        if (!$this->config->isEnabled()) {
            $output->writeln('Note:            the module is disabled in settings, so no state was saved and no email was sent.');
        } elseif (!$record) {
            $output->writeln('Note:            --no-record given, so no state was saved and no email was sent.');
        }

        return $status->isHealthy() ? Cli::RETURN_SUCCESS : Cli::RETURN_FAILURE;
    }
}
