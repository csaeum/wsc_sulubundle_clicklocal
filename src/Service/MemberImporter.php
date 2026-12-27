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

namespace WSC\SuluClickLocal\Service;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\UserManager\UserManager;
use WSC\SuluClickLocal\Dto\CsvRecord;
use WSC\SuluClickLocal\Dto\ImportPlan;
use WSC\SuluClickLocal\Dto\ImportResult;
use WSC\SuluClickLocal\Dto\ImportRow;
use WSC\SuluClickLocal\Dto\NewMember;
use WSC\SuluClickLocal\Dto\OrganisationPayload;
use WSC\SuluClickLocal\Entity\Mitglied;

/**
 * Creates members from the lines of an import file, the same way as the admin form: organisation (with its
 * e-mail address and industries), member, then the provisioner (page, folder, role, login, invitation).
 *
 * The check ({@see plan()}) changes nothing. Creating ({@see apply()}) stops at the first technical error:
 * what was created before stays, nothing after it is touched.
 */
class MemberImporter
{
    private const NAME_MAX = 190;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrganisationProfile $profile,
        private readonly MitgliedProvisioner $provisioner,
        private readonly MemberInvitation $invitation,
        private readonly UserManager $userManager,
        private readonly string $categoryRootKey,
        private readonly string $locale,
    ) {
    }

    /**
     * @param list<CsvRecord> $records
     */
    public function plan(array $records): ImportPlan
    {
        $branches = $this->branches();
        $rows = [];
        $errors = [];
        $emails = [];
        $names = [];

        foreach ($records as $record) {
            $problems = [];
            $name = $record->get('name');
            $email = $record->get('email');

            if ('' === $name) {
                $problems[] = 'Der Name fehlt.';
            } elseif (\mb_strlen($name) > self::NAME_MAX) {
                $problems[] = \sprintf('Der Name ist zu lang (höchstens %d Zeichen).', self::NAME_MAX);
            }
            if (isset($record->fields['_extra'])) {
                $problems[] = 'Die Zeile hat mehr Zellen als Spalten. Steht ein Semikolon oder Komma im Text? Dann den Text in Anführungszeichen setzen.';
            }

            $person = null;
            try {
                $person = new NewMember($record->get('vorname'), $record->get('nachname'), $email, $this->locale);
            } catch (\InvalidArgumentException $e) {
                $problems[] = $e->getMessage();
            }

            if ('' !== $name) {
                $key = \mb_strtolower($name);
                if (isset($names[$key])) {
                    $problems[] = \sprintf('Der Name steht schon in Zeile %d.', $names[$key]);
                } elseif (null !== $this->entityManager->getRepository(Account::class)->findOneBy(['name' => $name])) {
                    $problems[] = 'Eine Organisation mit diesem Namen gibt es schon.';
                }
                $names[$key] ??= $record->line;
            }
            if (null !== $person) {
                $key = \mb_strtolower($email);
                if (isset($emails[$key])) {
                    $problems[] = \sprintf('Die E-Mail-Adresse steht schon in Zeile %d.', $emails[$key]);
                } elseif (!$this->userManager->isUsernameUnique($email)) {
                    $problems[] = 'Es gibt schon einen Benutzer mit dieser E-Mail-Adresse.';
                }
                $emails[$key] ??= $record->line;
            }

            [$categoryIds, $branchNames, $branchProblems] = $this->resolveBranches($record->get('branche'), $branches);
            $problems = [...$problems, ...$branchProblems];

            if ([] !== $problems || null === $person) {
                $errors[$record->line] = $problems;

                continue;
            }
            $rows[] = new ImportRow($record->line, $name, $person, $categoryIds, $branchNames);
        }

        return new ImportPlan($rows, $errors);
    }

    /**
     * @throws \InvalidArgumentException when invitations are to be sent but no sender address is set
     */
    public function apply(ImportPlan $plan, bool $sendInvitations): ImportResult
    {
        if ($sendInvitations && '' === $this->invitation->senderAddress()) {
            throw new \InvalidArgumentException('Es ist keine Absenderadresse für die Einladung eingestellt: Parameter wsc_sulu_clicklocal.mail_sender (oder sulu_security.reset_password.mail.sender) setzen, oder ohne Einladungen importieren.');
        }

        $created = [];
        foreach ($plan->rows as $row) {
            $account = new Account();
            $mitglied = null;

            try {
                $account->setName($row->name);
                $this->entityManager->persist($account);
                $this->profile->apply($account, new OrganisationPayload($row->name, null, $row->categoryIds), null);
                $this->profile->setFirstEmail($account, $row->person->email);

                $mitglied = new Mitglied($account);
                $this->entityManager->persist($mitglied);
                $this->entityManager->flush();

                $result = $this->provisioner->provision($mitglied, $row->person, $sendInvitations, $row->categoryIds);
                $created[] = ['line' => $row->line, 'name' => $row->name, 'email' => $row->person->email, 'invitationSent' => $result->invitationSent];
            } catch (\Throwable $e) {
                if (null !== $mitglied && null !== $mitglied->getPageUuid()) {
                    // Everything exists, only the mail failed: keep the member and stop here
                    $created[] = ['line' => $row->line, 'name' => $row->name, 'email' => $row->person->email, 'invitationSent' => false];
                    $message = 'Die Einladung konnte nicht gesendet werden: '.$e->getMessage();
                } else {
                    $this->discard($account, $mitglied);
                    $message = $e->getMessage();
                }

                return new ImportResult($created, ['line' => $row->line, 'message' => $message]);
            }
        }

        return new ImportResult($created, null);
    }

    /**
     * Removes what a failed line left behind. A closed entity manager (database error) cannot do that:
     * the run stops anyway and the admin is told which line.
     */
    private function discard(Account $account, ?Mitglied $mitglied): void
    {
        if (!$this->entityManager->isOpen()) {
            return;
        }

        if (null !== $mitglied && $this->entityManager->contains($mitglied)) {
            $this->entityManager->remove($mitglied);
        }
        if ($this->entityManager->contains($account)) {
            $this->entityManager->remove($account);
        }
        $this->entityManager->flush();
    }

    /**
     * @param array<string, array{label: string, ids: list<int>}> $branches lower-case name => name as stored and ids
     *
     * @return array{0: list<int>, 1: list<string>, 2: list<string>} ids, names as written, problems
     */
    private function resolveBranches(string $cell, array $branches): array
    {
        $ids = [];
        $names = [];
        $problems = [];

        foreach (\explode('|', $cell) as $part) {
            $part = \trim($part);
            if ('' === $part) {
                continue;
            }
            $names[] = $part;

            $found = $branches[\mb_strtolower($part)]['ids'] ?? [];
            if ([] === $found) {
                $problems[] = \sprintf('Die Branche „%s“ gibt es nicht. Bekannt: %s.', $part, [] === $branches ? 'keine' : \implode(', ', \array_column($branches, 'label')));
            } elseif (\count($found) > 1) {
                $problems[] = \sprintf('Die Branche „%s“ gibt es mehrfach, bitte in den Kategorien eindeutig benennen.', $part);
            } else {
                $ids[] = $found[0];
            }
        }

        return [\array_values(\array_unique($ids)), $names, $problems];
    }

    /**
     * @return array<string, array{label: string, ids: list<int>}> lower-case name of every industry => name as stored and ids
     */
    private function branches(): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT c.id, t.translation FROM ca_categories c JOIN ca_categories r ON r.category_key = ?'
            .' JOIN ca_category_translations t ON t.idCategories = c.id'
            .' WHERE c.lft > r.lft AND c.rgt < r.rgt AND c.rgt = c.lft + 1 AND t.locale = ?',
            [$this->categoryRootKey, $this->locale],
        );

        $map = [];
        foreach ($rows as $row) {
            $label = (string) $row['translation'];
            $key = \mb_strtolower($label);
            $map[$key] ??= ['label' => $label, 'ids' => []];
            $map[$key]['ids'][] = (int) $row['id'];
        }

        return $map;
    }
}
