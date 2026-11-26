<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Schaufenster Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluSchaufenster\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Service\EntryRetention;
use WSC\SuluSchaufenster\Service\GeneralSettings;

#[AsCommand(name: 'schaufenster:anfragen:aufraeumen', description: 'Deletes entries of the member contact forms after the retention period (shows the number unless --apply is given)')]
final class AnfragenAufraeumenCommand extends Command
{
    public function __construct(
        private readonly EntryRetention $retention,
        private readonly GeneralSettings $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('tage', null, InputOption::VALUE_REQUIRED, 'Retention period in days, default is the retention period of the general settings (else the parameter wsc_sulu_schaufenster.entry_retention_days)')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Really delete. Without it only the number is shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $option = $input->getOption('tage');
        $days = null === $option ? $this->settings->entryRetentionDays() : (int) $option;
        if ($days < 1) {
            $io->note('Es ist keine Löschfrist eingestellt (Einstellungen → Schaufenster, Parameter wsc_sulu_schaufenster.entry_retention_days oder --tage). Nichts zu tun.');

            return Command::SUCCESS;
        }

        $now = new \DateTimeImmutable();
        if (!$input->getOption('apply')) {
            $io->note(\sprintf('%d Einträge sind älter als %d Tage. Es wurde nichts gelöscht, zum Löschen --apply angeben.', $this->retention->count($days, $now), $days));

            return Command::SUCCESS;
        }

        $io->success(\sprintf('%d Einträge, die älter als %d Tage sind, wurden gelöscht.', $this->retention->purge($days, $now), $days));

        return Command::SUCCESS;
    }
}
