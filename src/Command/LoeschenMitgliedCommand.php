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

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberTeardown;

#[AsCommand(name: 'schaufenster:mitglied:loeschen', description: 'Deletes a member with all data for good (shows what goes unless --apply is given)')]
final class LoeschenMitgliedCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberTeardown $teardown,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('mitglied', InputArgument::REQUIRED, 'Id of the member')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Really delete. Without it only the list is shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $mitglied = $this->entityManager->find(Mitglied::class, (int) $input->getArgument('mitglied'));
        if (!$mitglied instanceof Mitglied) {
            $io->error('Mitglied nicht gefunden.');

            return Command::FAILURE;
        }

        $io->section(\sprintf('Mitglied %d „%s“ wird mit allen Daten gelöscht:', $mitglied->getId(), $mitglied->getAccount()->getName()));
        $io->listing($this->teardown->describe($mitglied));

        if (!$input->getOption('apply')) {
            $io->note('Es wurde nichts gelöscht. Zum endgültigen Löschen --apply angeben. Das kann nicht rückgängig gemacht werden.');

            return Command::SUCCESS;
        }

        try {
            $this->teardown->remove($mitglied);
        } catch (\Throwable $e) {
            $io->error('Nicht vollständig gelöscht: '.$e->getMessage().' Das Löschen kann erneut gestartet werden.');

            return Command::FAILURE;
        }

        $io->success('Gelöscht.');

        return Command::SUCCESS;
    }
}
