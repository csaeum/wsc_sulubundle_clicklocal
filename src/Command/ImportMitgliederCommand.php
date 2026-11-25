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
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Service\MemberCsvReader;
use WSC\SuluSchaufenster\Service\MemberImporter;

#[AsCommand(name: 'schaufenster:mitglieder:import', description: 'Creates members from a CSV file (dry run unless --apply is given)')]
final class ImportMitgliederCommand extends Command
{
    public function __construct(
        private readonly MemberCsvReader $reader,
        private readonly MemberImporter $importer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('datei', InputArgument::REQUIRED, 'CSV file (UTF-8): name, email, vorname, nachname, optional branche')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Really create the members. Without it only the report is shown')
            ->addOption('skip-errors', null, InputOption::VALUE_NONE, 'With --apply: create the correct lines although others are faulty')
            ->addOption('no-mail', null, InputOption::VALUE_NONE, 'Do not send the invitations, send them later with schaufenster:mitglieder:einladungen-senden')
            ->addOption('delimiter', null, InputOption::VALUE_REQUIRED, 'Separator of the file, default: detected (; or ,)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $delimiter = $input->getOption('delimiter');
            $plan = $this->importer->plan($this->reader->read((string) $input->getArgument('datei'), \is_string($delimiter) ? $delimiter : null));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ([] !== $plan->rows) {
            $io->section(\sprintf('%d Zeilen sind in Ordnung', \count($plan->rows)));
            $io->table(
                ['Zeile', 'Name', 'Kontaktperson', 'E-Mail', 'Branchen'],
                \array_map(static fn ($row): array => [$row->line, $row->name, $row->person->firstName.' '.$row->person->lastName, $row->person->email, \implode(', ', $row->branches)], $plan->rows),
            );
        }
        if (!$plan->isClean()) {
            $io->section(\sprintf('%d Zeilen sind fehlerhaft', \count($plan->errors)));
            foreach ($plan->errors as $line => $problems) {
                foreach ($problems as $problem) {
                    $io->writeln(\sprintf('  Zeile %d: %s', $line, $problem));
                }
            }
            $io->newLine();
        }

        if (!$input->getOption('apply')) {
            $io->note('Trockenlauf: es wurde nichts angelegt. Zum Anlegen --apply angeben.');

            return $plan->isClean() ? Command::SUCCESS : Command::FAILURE;
        }
        if (!$plan->isClean() && !$input->getOption('skip-errors')) {
            $io->error('Es wurde nichts angelegt, weil Zeilen fehlerhaft sind. Die Datei korrigieren oder mit --skip-errors nur die richtigen Zeilen anlegen.');

            return Command::FAILURE;
        }
        if ([] === $plan->rows) {
            $io->warning('Keine Zeile zum Anlegen.');

            return Command::FAILURE;
        }

        try {
            $result = $this->importer->apply($plan, !$input->getOption('no-mail'));
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $sent = \count(\array_filter($result->created, static fn (array $row): bool => $row['invitationSent']));
        $io->success(\sprintf('%d Mitglieder angelegt, %d Einladungen gesendet.', \count($result->created), $sent));
        if (null !== $result->stoppedAt) {
            $io->error(\sprintf('Gestoppt bei Zeile %d: %s. Was davor angelegt wurde, bleibt bestehen. Die Zeilen ab hier wurden nicht angelegt.', $result->stoppedAt['line'], $result->stoppedAt['message']));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
