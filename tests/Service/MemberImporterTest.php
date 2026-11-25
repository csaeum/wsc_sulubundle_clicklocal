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

namespace WSC\SuluSchaufenster\Tests\Service;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Bundle\SecurityBundle\UserManager\UserManager;
use WSC\SuluSchaufenster\Dto\CsvRecord;
use WSC\SuluSchaufenster\Service\MemberImporter;
use WSC\SuluSchaufenster\Service\MemberInvitation;
use WSC\SuluSchaufenster\Service\MitgliedProvisioner;
use WSC\SuluSchaufenster\Service\OrganisationProfile;

final class MemberImporterTest extends TestCase
{
    /** @var list<string> names of organisations that exist already */
    private array $existingAccounts = [];

    /** @var list<string> e-mail addresses that are users already */
    private array $existingUsers = [];

    /** @var list<array{id: int, translation: string}> */
    private array $branches = [['id' => 10, 'translation' => 'Bäckerei'], ['id' => 11, 'translation' => 'Café']];

    public function testCorrectLinesBecomeRows(): void
    {
        $plan = $this->plan([$this->record(2, 'Blumen Berta', 'berta@example.com', 'Bäckerei|café')]);

        self::assertTrue($plan->isClean());
        self::assertCount(1, $plan->rows);
        self::assertSame('Blumen Berta', $plan->rows[0]->name);
        self::assertSame('berta@example.com', $plan->rows[0]->person->email);
        self::assertSame([10, 11], $plan->rows[0]->categoryIds);
    }

    public function testBranchIsOptional(): void
    {
        $plan = $this->plan([$this->record(2, 'Blumen Berta', 'berta@example.com', '')]);

        self::assertTrue($plan->isClean());
        self::assertSame([], $plan->rows[0]->categoryIds);
    }

    public function testFaultyLinesAreReportedWithTheirLineNumber(): void
    {
        $plan = $this->plan([
            $this->record(2, '', 'a@example.com'),
            $this->record(3, 'B', 'keine-mail'),
            $this->record(4, 'C', 'c@example.com', 'Unbekannt'),
            $this->record(5, 'D', 'd@example.com', '', ['vorname' => '']),
            $this->record(6, 'E', 'e@example.com', '', ['_extra' => 'x']),
        ]);

        self::assertSame([2, 3, 4, 5, 6], \array_keys($plan->errors));
        self::assertStringContainsString('Name fehlt', $plan->errors[2][0]);
        self::assertStringContainsString('gültige E-Mail', $plan->errors[3][0]);
        self::assertStringContainsString('„Unbekannt“ gibt es nicht', $plan->errors[4][0]);
        self::assertStringContainsString('Bäckerei, Café', $plan->errors[4][0]);
        self::assertStringContainsString('Vor- und Nachnamen', $plan->errors[5][0]);
        self::assertStringContainsString('mehr Zellen', $plan->errors[6][0]);
        self::assertSame([], $plan->rows);
    }

    public function testDuplicatesInTheFileAreFoundInTheSecondLine(): void
    {
        $plan = $this->plan([
            $this->record(2, 'Blumen', 'a@example.com'),
            $this->record(3, 'BLUMEN', 'b@example.com'),
            $this->record(4, 'Kiosk', 'A@Example.com'),
        ]);

        self::assertCount(1, $plan->rows);
        self::assertStringContainsString('Zeile 2', $plan->errors[3][0]);
        self::assertStringContainsString('Zeile 2', $plan->errors[4][0]);
    }

    public function testExistingOrganisationAndUserAreFound(): void
    {
        $this->existingAccounts = ['Blumen'];
        $this->existingUsers = ['b@example.com'];

        $plan = $this->plan([$this->record(2, 'Blumen', 'a@example.com'), $this->record(3, 'Kiosk', 'b@example.com')]);

        self::assertStringContainsString('Organisation mit diesem Namen', $plan->errors[2][0]);
        self::assertStringContainsString('schon einen Benutzer', $plan->errors[3][0]);
    }

    public function testAmbiguousIndustryIsNotGuessed(): void
    {
        $this->branches[] = ['id' => 12, 'translation' => 'Bäckerei'];

        $plan = $this->plan([$this->record(2, 'Blumen', 'a@example.com', 'Bäckerei')]);

        self::assertStringContainsString('mehrfach', $plan->errors[2][0]);
    }

    public function testApplyWithInvitationsNeedsASender(): void
    {
        $invitation = $this->createStub(MemberInvitation::class);
        $invitation->method('senderAddress')->willReturn('');
        $importer = $this->importer($invitation);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Absenderadresse');
        $importer->apply($importer->plan([$this->record(2, 'Blumen', 'a@example.com')]), true);
    }

    /**
     * @param list<CsvRecord> $records
     */
    private function plan(array $records): \WSC\SuluSchaufenster\Dto\ImportPlan
    {
        return $this->importer($this->createStub(MemberInvitation::class))->plan($records);
    }

    private function importer(MemberInvitation $invitation): MemberImporter
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturnCallback(fn (array $criteria): ?Account => \in_array($criteria['name'], $this->existingAccounts, true) ? new Account() : null);

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(fn (): array => $this->branches);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('getConnection')->willReturn($connection);

        $userManager = $this->createStub(UserManager::class);
        $userManager->method('isUsernameUnique')->willReturnCallback(fn (string $name): bool => !\in_array($name, $this->existingUsers, true));

        return new MemberImporter(
            $entityManager,
            $this->createStub(OrganisationProfile::class),
            $this->createStub(MitgliedProvisioner::class),
            $invitation,
            $userManager,
            'branchen',
            'de',
        );
    }

    /**
     * @param array<string, string> $extra
     */
    private function record(int $line, string $name, string $email, string $branch = '', array $extra = []): CsvRecord
    {
        return new CsvRecord($line, $extra + ['name' => $name, 'email' => $email, 'vorname' => 'Berta', 'nachname' => 'Blume', 'branche' => $branch]);
    }
}
