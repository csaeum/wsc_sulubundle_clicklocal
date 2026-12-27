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
use WSC\SuluClickLocal\Service\MemberPageTitleSync;
use WSC\SuluClickLocal\Service\OrganisationProfile;

/**
 * Makes logo, address, phone and website of the member pages come from the organisations (issue #134). What only the
 * page has is first taken over into the organisation, where the organisation is empty (nothing is overwritten), then
 * the page is filled from the organisation.
 */
#[AsCommand(name: 'clicklocal:organisation:abgleichen', description: 'Takes logo, address, phone and website of the member pages over into empty organisations and fills the pages from them (shows the differences unless --apply is given)')]
final class OrganisationAbgleichenCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberPageTitleSync $titleSync,
        private readonly OrganisationProfile $profile,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Really change organisations and pages. Without it only the differences are shown');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $different = 0;
        $failed = 0;

        foreach ($this->entityManager->getRepository(Mitglied::class)->findAll() as $mitglied) {
            $account = $mitglied->getAccount();
            $name = $account->getName();

            try {
                $page = $this->titleSync->pageValues($mitglied);
                if (null === $page) {
                    continue;
                }

                $taken = $this->profile->adoptMissing($account, $page, $apply);
                $wanted = $this->normalized($this->titleSync->pageFields($account));
                $differs = $this->normalized($page) !== $wanted;
                if ([] === $taken && !$differs) {
                    continue;
                }

                ++$different;
                $io->text(\sprintf('%s: %s%s', $name, [] === $taken ? '' : 'aus der Seite in die Organisation: ' . \implode(', ', $taken) . '; ', $differs ? 'Seite weicht ab' : 'Seite gleich'));
                if ($apply) {
                    $this->entityManager->flush();
                    $this->titleSync->sync($mitglied);
                }
            } catch (\Throwable $exception) {
                ++$failed;
                $io->error(\sprintf('%s: %s', $name, $exception->getMessage()));
            }
        }

        if ($apply) {
            $io->success(\sprintf('%d Mitglied(er) wurden angeglichen, %d Fehler.', $different - $failed, $failed));
        } else {
            $io->note(\sprintf('%d Mitglied(er) weichen ab und würden angeglichen. Es wurde nichts geändert, zum Ändern --apply angeben.', $different));
        }

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function normalized(array $values): array
    {
        $logo = $values['logo'] ?? null;
        $result = ['logo' => \is_array($logo) ? ($logo['id'] ?? null) : $logo];
        foreach (['street', 'postal_code', 'city', 'phone', 'website'] as $key) {
            $value = $values[$key] ?? null;
            $result[$key] = \is_string($value) && '' !== \trim($value) ? \trim($value) : null;
        }

        return $result;
    }
}
