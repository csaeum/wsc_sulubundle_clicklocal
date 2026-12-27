<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluClickLocal\Command;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\SecurityBundle\Entity\Permission;
use Sulu\Bundle\SecurityBundle\Entity\Role;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluClickLocal\Admin\EinstellungenAdmin;

/**
 * Gives the roles that may open the ClickLocal settings the right for the mail texts, with the same permissions they
 * have for the settings. New rights are not passed on to existing roles by Sulu, so without this command only a new
 * role would see the tab "Mails". Roles of members have no settings right and stay as they are.
 */
#[AsCommand(name: 'clicklocal:rollen:mail-texte-ergaenzen', description: 'Gives the roles with the settings right the right for the mail texts (shows the number unless --apply is given)')]
final class RollenMailTexteErgaenzenCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Really change the roles. Without it only the number is shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $missing = 0;

        /** @var list<Role> $roles */
        $roles = $this->entityManager->getRepository(Role::class)->findAll();
        foreach ($roles as $role) {
            $settings = $this->permissionOf($role, EinstellungenAdmin::SECURITY_CONTEXT);
            if (null === $settings || null !== $this->permissionOf($role, EinstellungenAdmin::MAIL_SECURITY_CONTEXT)) {
                continue;
            }
            ++$missing;
            if ($apply) {
                $permission = new Permission();
                $permission->setContext(EinstellungenAdmin::MAIL_SECURITY_CONTEXT);
                $permission->setPermissions($settings->getPermissions());
                $permission->setRole($role);
                $role->addPermission($permission);
                $this->entityManager->persist($permission);
            }
        }

        if ($apply) {
            $this->entityManager->flush();
            $io->success(\sprintf('%d Rolle(n) haben das Recht für die Mail-Texte bekommen.', $missing));
        } else {
            $io->note(\sprintf('%d Rolle(n) würden das Recht für die Mail-Texte bekommen. Es wurde nichts geändert, zum Ändern --apply angeben.', $missing));
        }

        return Command::SUCCESS;
    }

    private function permissionOf(Role $role, string $context): ?Permission
    {
        foreach ($role->getPermissions() as $permission) {
            if ($context === $permission->getContext()) {
                return $permission;
            }
        }

        return null;
    }
}
