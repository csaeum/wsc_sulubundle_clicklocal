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
use WSC\SuluSchaufenster\Dto\NewMember;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MitgliedProvisioner;

#[AsCommand(name: 'schaufenster:mitglied:provision', description: 'Creates folder, role, page and login (with invitation) for a member')]
final class ProvisionMitgliedCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MitgliedProvisioner $provisioner,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('mitglied', InputArgument::REQUIRED, 'Id of the member')
            ->addArgument('email', InputArgument::REQUIRED, 'E-mail address of the person, also the user name')
            ->addArgument('first-name', InputArgument::REQUIRED)
            ->addArgument('last-name', InputArgument::REQUIRED)
            ->addOption('no-mail', null, InputOption::VALUE_NONE, 'Do not send the invitation, print the link instead');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $mitglied = $this->entityManager->find(Mitglied::class, (int) $input->getArgument('mitglied'));
        if (!$mitglied instanceof Mitglied) {
            $io->error('Member not found.');

            return Command::FAILURE;
        }

        try {
            $result = $this->provisioner->provision(
                $mitglied,
                new NewMember((string) $input->getArgument('first-name'), (string) $input->getArgument('last-name'), (string) $input->getArgument('email')),
                !$input->getOption('no-mail'),
            );
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Page %s, folder %d, role %d, user %d. Invitation %s.', $result->pageUuid, $result->collectionId, $result->roleId, $result->userId, $result->invitationSent ? 'sent' : 'not sent'));
        if (!$result->invitationSent) {
            $io->writeln($result->invitationLink);
        }

        return Command::SUCCESS;
    }
}
