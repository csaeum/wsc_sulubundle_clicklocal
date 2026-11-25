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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\InvitationResender;

#[AsCommand(name: 'schaufenster:mitglieder:einladungen-senden', description: 'Sends the invitation to every user who never logged in (dry run unless --apply is given)')]
final class EinladungenSendenCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvitationResender $resender,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Really send the mails. Without it only the list is shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<Mitglied> $members */
        $members = $this->entityManager->getRepository(Mitglied::class)->findBy([], ['id' => 'ASC']);

        $rows = [];
        foreach ($members as $mitglied) {
            foreach ($this->resender->pendingUsers($mitglied) as $user) {
                $rows[] = [$mitglied->getId(), $mitglied->getAccount()->getName(), $user->getEmail()];
            }
        }

        if ([] === $rows) {
            $io->success('Niemand wartet auf eine Einladung: alle haben sich schon angemeldet.');

            return Command::SUCCESS;
        }

        $io->table(['Mitglied', 'Name', 'E-Mail'], $rows);
        if (!$input->getOption('apply')) {
            $io->note('Trockenlauf: es wurde nichts gesendet. Zum Senden --apply angeben. Jede Person bekommt einen neuen Link, ein früher gesendeter wird ungültig.');

            return Command::SUCCESS;
        }

        $sent = 0;
        foreach ($members as $mitglied) {
            if ([] === $this->resender->pendingUsers($mitglied)) {
                continue;
            }

            try {
                $sent += $this->resender->resend($mitglied);
            } catch (\InvalidArgumentException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            } catch (\Throwable $e) {
                $io->error(\sprintf('Gestoppt bei Mitglied %d (%s): %s. %d Einladungen wurden vorher gesendet.', $mitglied->getId(), $mitglied->getAccount()->getName(), $e->getMessage(), $sent));

                return Command::FAILURE;
            }
        }

        $io->success(\sprintf('%d Einladungen gesendet.', $sent));

        return Command::SUCCESS;
    }
}
