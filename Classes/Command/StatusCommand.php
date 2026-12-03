<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Command;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * typo3 cookieofficer:status [witryna]
 *
 * Stan połączenia z ID projektu i stan Google Consent Mode (jak `wp cookieofficer status`).
 * Bez argumentu przy kilku witrynach: wiersz dla każdej witryny.
 */
#[AsCommand(name: 'cookieofficer:status', description: 'Show the CookieOfficer connection of TYPO3 sites.')]
final class StatusCommand extends Command
{
    public function __construct(
        private readonly CommandSupport $support,
        private readonly SettingsRepository $settings,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::OPTIONAL, 'TYPO3 site identifier.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $identifier = (string)$input->getArgument('site');
        if ($identifier === '' && $this->siteFinder->getAllSites() === []) {
            $output->writeln($this->support->label('sites.none'));
            return Command::FAILURE;
        }
        try {
            $sites = $identifier !== '' ? [$this->support->site($identifier)] : array_values($this->siteFinder->getAllSites());
        } catch (\RuntimeException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        foreach ($sites as $site) {
            $settings = $this->settings->get($site);
            if (count($sites) > 1) {
                $output->writeln('<info>' . $site->getIdentifier() . '</info>');
            }
            $output->writeln($settings->isConnected()
                ? sprintf($this->support->label('cli.connected'), $settings->projectId)
                : $this->support->label('badge.disconnected'));
            $output->writeln($this->support->label($settings->gcm ? 'cli.gcmOn' : 'cli.gcmOff'));
        }
        return Command::SUCCESS;
    }
}
