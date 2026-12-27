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
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Service\BranchenTree;
use WSC\SuluClickLocal\Service\MemberPageTitleSync;

/**
 * Makes the industries on the member pages the same as those of the organisations (issue #135). The organisation is
 * the single source, the page is filled from it. Industries that are only a group (not the lowest level) are shown but
 * never changed: the member has to choose a lowest-level industry in "Meine Organisation".
 */
#[AsCommand(name: 'clicklocal:branchen:abgleichen', description: 'Makes the industries of the member pages equal to those of the organisations (shows the differences unless --apply is given)')]
final class BranchenAbgleichenCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberPageTitleSync $titleSync,
        private readonly BranchenTree $branchen,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Really change the pages. Without it only the differences are shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $different = 0;
        $failed = 0;

        foreach ($this->entityManager->getRepository(Mitglied::class)->findAll() as $mitglied) {
            $name = $mitglied->getAccount()->getName();
            $wanted = \array_values($mitglied->getAccount()->getCategories()->map(static fn ($category): int => (int) $category->getId())->toArray());
            $groups = \array_values(\array_diff($wanted, $this->branchen->leafIdsAmong($wanted)));
            if ([] !== $groups) {
                $io->warning(\sprintf('%s: In der Organisation ist eine Gruppe als Branche gewählt (Kategorie-Id %s). Bitte eine Branche der untersten Ebene wählen. Nichts geändert.', $name, \implode(', ', $groups)));
                continue;
            }

            try {
                $onPage = $this->titleSync->pageIndustryIds($mitglied);
                if (null === $onPage) {
                    continue;
                }
                \sort($onPage);
                $sorted = $wanted;
                \sort($sorted);
                if ($onPage === $sorted) {
                    continue;
                }

                ++$different;
                $io->text(\sprintf('%s: Seite %s, Organisation %s', $name, [] === $onPage ? '-' : \implode(',', $onPage), [] === $sorted ? '-' : \implode(',', $sorted)));
                if ($apply) {
                    $this->titleSync->sync($mitglied);
                }
            } catch (\Throwable $exception) {
                ++$failed;
                $io->error(\sprintf('%s: %s', $name, $exception->getMessage()));
            }
        }

        if ($apply) {
            $io->success(\sprintf('%d Seite(n) wurden angeglichen, %d Fehler.', $different - $failed, $failed));
        } else {
            $io->note(\sprintf('%d Seite(n) weichen ab und würden angeglichen. Es wurde nichts geändert, zum Ändern --apply angeben.', $different));
        }

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }
}
