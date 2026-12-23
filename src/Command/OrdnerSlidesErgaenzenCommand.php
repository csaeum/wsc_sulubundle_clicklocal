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

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\MediaBundle\Collection\Manager\CollectionManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\MemberCollectionResolver;
use WSC\SuluClickLocal\Service\MemberFolderAccess;

#[AsCommand(name: 'clicklocal:ordner:slides-ergaenzen', description: 'Adds the subfolder "Slides" to the media folders of existing members (shows the number unless --apply is given)')]
final class OrdnerSlidesErgaenzenCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Connection $connection,
        private readonly CollectionManagerInterface $collectionManager,
        private readonly MemberFolderAccess $folderAccess,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Really create the folders. Without it only the number is shown')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'Language of the folder title', 'de');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $locale = (string) $input->getOption('locale');
        $missing = 0;

        foreach ($this->entityManager->getRepository(Mitglied::class)->findAll() as $mitglied) {
            $roleId = $mitglied->getRoleId();
            $rootKey = MemberCollectionResolver::FOLDER_KEY_PREFIX . $mitglied->getId();
            $rootId = $this->collectionId($rootKey);
            if (null === $roleId || null === $rootId || null !== $this->collectionId($rootKey . MemberCollectionResolver::SLIDES_KEY_SUFFIX)) {
                continue;
            }

            ++$missing;
            if ($apply) {
                $slides = $this->collectionManager->save([
                    'title' => 'Slides',
                    'key' => $rootKey . MemberCollectionResolver::SLIDES_KEY_SUFFIX,
                    'parent' => $rootId,
                    'type' => ['id' => 1],
                    'locale' => $locale,
                ]);
                $this->folderAccess->grant((int) $slides->getId(), $roleId);
            }
        }

        if ($apply) {
            $io->success(\sprintf('%d Ordner „Slides“ wurden angelegt.', $missing));
        } else {
            $io->note(\sprintf('%d Ordner „Slides“ würden angelegt. Es wurde nichts geändert, zum Anlegen --apply angeben.', $missing));
        }

        return Command::SUCCESS;
    }

    private function collectionId(string $key): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM me_collections WHERE collection_key = ?', [$key]);

        return false === $id || null === $id ? null : (int) $id;
    }
}
