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
use WSC\SuluSchaufenster\Service\MonitorOutage;

#[AsCommand(name: 'schaufenster:monitore:ausfall-melden', description: 'Mails the admins the monitors that went offline, once per outage (for the cron job at the host)')]
final class MonitoreAusfallMeldenCommand extends Command
{
    public function __construct(private readonly MonitorOutage $outage)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('trockenlauf', null, InputOption::VALUE_NONE, 'Only list the monitors, send nothing and mark nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new \DateTimeImmutable();

        if ($input->getOption('trockenlauf')) {
            $due = $this->outage->due($now);
            $io->writeln(\sprintf('%d Monitor(e) wären zu melden.', \count($due)));
            foreach ($due as $monitor) {
                $io->writeln(' - ' . $monitor->getName() . ' (zuletzt gesehen ' . $monitor->getLastSeenAt()?->format('d.m.Y H:i') . ')');
            }

            return Command::SUCCESS;
        }

        $result = $this->outage->notify($now);
        if ($result['failed']) {
            $io->error('Die Mail konnte nicht gesendet werden, der nächste Lauf versucht es erneut (siehe Log).');

            return Command::FAILURE;
        }
        $io->success(\sprintf('%d Monitor(e) gemeldet (0 = nichts zu melden, oder Absender bzw. Empfänger fehlen).', $result['monitors']));

        return Command::SUCCESS;
    }
}
