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
use WSC\SuluClickLocal\Admin\MeineMedienAdmin;
use WSC\SuluClickLocal\Entity\Mitglied;

/**
 * Gives the roles of existing members the rights for the media menu (new members get them from the provisioner).
 * It adds only the missing rights of MeineMedienAdmin::MEMBER_RIGHTS and leaves the rest of the role as it is.
 */
#[AsCommand(name: 'clicklocal:rollen:medien-ergaenzen', description: 'Gives the roles of existing members the rights for the media menu (shows the number unless --apply is given)')]
final class RollenMedienErgaenzenCommand extends Command
{
    /**
     * @param array<string, int> $permissions the bit values of Sulu's permission types
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly array $permissions,
    ) {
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

        foreach ($this->entityManager->getRepository(Mitglied::class)->findAll() as $mitglied) {
            $roleId = $mitglied->getRoleId();
            $role = null === $roleId ? null : $this->entityManager->find(Role::class, $roleId);
            if (!$role instanceof Role) {
                continue;
            }

            $changed = false;
            foreach (MeineMedienAdmin::MEMBER_RIGHTS as $context => $types) {
                if ($this->hasRight($role, $context)) {
                    continue;
                }
                $changed = true;
                if ($apply) {
                    $permission = new Permission();
                    $permission->setContext($context);
                    $permission->setPermissions($this->bits($types));
                    $permission->setRole($role);
                    $role->addPermission($permission);
                    $this->entityManager->persist($permission);
                }
            }
            if ($changed) {
                ++$missing;
            }
        }

        if ($apply) {
            $this->entityManager->flush();
            $io->success(\sprintf('%d Rolle(n) haben die Rechte für „Meine Medien“ bekommen.', $missing));
        } else {
            $io->note(\sprintf('%d Rolle(n) würden die Rechte für „Meine Medien“ bekommen. Es wurde nichts geändert, zum Ändern --apply angeben.', $missing));
        }

        return Command::SUCCESS;
    }

    private function hasRight(Role $role, string $context): bool
    {
        foreach ($role->getPermissions() as $permission) {
            if ($context === $permission->getContext()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $types
     */
    private function bits(array $types): int
    {
        return \array_sum(\array_map(fn (string $type): int => $this->permissions[$type], $types));
    }
}
