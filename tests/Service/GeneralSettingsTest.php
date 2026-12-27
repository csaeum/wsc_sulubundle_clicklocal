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

namespace WSC\SuluClickLocal\Tests\Service;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluClickLocal\Dto\EinstellungenPayload;
use WSC\SuluClickLocal\Entity\Ausrichtung;
use WSC\SuluClickLocal\Entity\Einstellungen;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Service\GeneralSettings;

final class GeneralSettingsTest extends TestCase
{
    public function testMemberValueBeatsGeneralValueBeatsFixedDefault(): void
    {
        $general = (new Einstellungen())->apply(50, null, null, null);
        $settings = $this->settings($general);

        $own = (new Mitglied(new Account()))->setMaxSlides(10)->setMaxSlidesPerMonitor(0);
        $none = new Mitglied(new Account());

        self::assertSame(10, $settings->maxSlides($own));
        self::assertSame(0, $settings->maxSlidesPerMonitor($own), 'an own 0 is a value, not "empty"');
        self::assertSame(50, $settings->maxSlides($none), 'the general value for a member without an own one');
        self::assertSame(5, $settings->maxSlidesPerMonitor($none), 'nothing set anywhere: the fixed default');
    }

    public function testMonitorValueSitsBetweenMemberAndGeneralValue(): void
    {
        $settings = $this->settings((new Einstellungen())->apply(null, 4, null, null));
        $small = (new Monitor())->apply('Klein', 'klein', 5, Ausrichtung::Quer, 1920, 1080, 2, true);
        $open = (new Monitor())->apply('Offen', 'offen', 5, Ausrichtung::Quer, 1920, 1080, null, true);
        $none = new Mitglied(new Account());
        $own = (new Mitglied(new Account()))->setMaxSlidesPerMonitor(10);

        self::assertSame(2, $settings->maxSlidesPerMonitor($none, $small), 'the monitor value beats the general one');
        self::assertSame(4, $settings->maxSlidesPerMonitor($none, $open), 'monitor without value: the general one');
        self::assertSame(4, $settings->maxSlidesPerMonitor($none), 'no monitor given: the general one');
        self::assertSame(10, $settings->maxSlidesPerMonitor($own, $small), 'the member own value beats the monitor');
    }

    public function testChangingTheGeneralValueReachesMembersWithoutOwnValue(): void
    {
        $general = new Einstellungen();
        $settings = $this->settings($general);
        $none = new Mitglied(new Account());

        self::assertSame(100, $settings->maxSlides($none));
        $general->apply(20, null, null, null);
        self::assertSame(20, $settings->maxSlides($none));
    }

    public function testRetentionAndMinimumTimeFallBackToTheInstallationParameters(): void
    {
        self::assertSame(90, $this->settings(null, 90, 3)->entryRetentionDays());
        self::assertSame(3, $this->settings(null, 90, 3)->formMinSeconds());
        self::assertSame(30, $this->settings((new Einstellungen())->apply(null, null, 30, 0), 90, 3)->entryRetentionDays());
        self::assertSame(0, $this->settings((new Einstellungen())->apply(null, null, 30, 0), 90, 3)->formMinSeconds(), '0 switches the check off');
    }

    public function testMissingTableFallsBackToDefaultsWithoutFailing(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willThrowException($this->createStub(TableNotFoundException::class));
        $settings = new GeneralSettings($entityManager, 0, 3);

        self::assertSame(3, $settings->formMinSeconds());
        self::assertSame(100, $settings->maxSlides(new Mitglied(new Account())));
    }

    public function testSaveStoresOneRowAndReadReturnsIt(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn(null);
        $entityManager->expects(self::once())->method('persist')->with(self::callback(static fn (Einstellungen $e): bool => Einstellungen::ID === $e->getId() && 7 === $e->getMaxSlides()));
        $entityManager->expects(self::once())->method('flush');
        $settings = new GeneralSettings($entityManager, 0, 3);

        $settings->save(EinstellungenPayload::fromArray(['maxSlides' => '7', 'maxSlidesPerMonitor' => '', 'entryRetentionDays' => null, 'formMinSeconds' => 5]));

        $read = $settings->read();
        self::assertSame(['id' => 'allgemein', 'maxSlides' => 7, 'maxSlidesPerMonitor' => null, 'entryRetentionDays' => null, 'formMinSeconds' => 5, 'slideReviewRequired' => false], \array_intersect_key($read, \array_flip(['id', 'maxSlides', 'maxSlidesPerMonitor', 'entryRetentionDays', 'formMinSeconds', 'slideReviewRequired'])));
        // Nothing set for the mails: empty fields, the defaults apply
        self::assertSame('', $read['mail_review_subject']);
        self::assertNull($read['mailLogo']);
        self::assertSame('', $read['testMail']);
    }

    public function testMailFieldsAreStoredAndReadBackAsFormFields(): void
    {
        $row = new Einstellungen();
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);
        $settings = new GeneralSettings($entityManager, 0, 3);

        $settings->save(EinstellungenPayload::fromArray([
            'mail_review_text' => 'Neu von {organisation}',
            'mailName' => ' Werbegemeinschaft Küps ',
            'mailLogo' => ['id' => 12],
            'mailColor' => '#0a7d3b',
            'mailWebsite' => 'https://example.org',
        ]));

        self::assertSame(['review' => ['text' => 'Neu von {organisation}']], $settings->mailTexts());
        self::assertSame('Werbegemeinschaft Küps', $settings->mailName());
        self::assertSame(12, $settings->mailLogoId());
        $read = $settings->read();
        self::assertSame('Neu von {organisation}', $read['mail_review_text']);
        self::assertSame(['id' => 12], $read['mailLogo']);
        self::assertSame('#0a7d3b', $read['mailColor']);
    }

    public function testSiteLogoIsStoredReadBackAndNotTiedToTheMailRight(): void
    {
        $row = new Einstellungen();
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);
        $settings = new GeneralSettings($entityManager, 0, 3);

        self::assertNull($settings->siteLogoId());
        self::assertNull($settings->read()['siteLogo']);

        // Without the mail right the logo of the slideshow can still be changed: it belongs to the general settings
        $settings->save(EinstellungenPayload::fromArray(['siteLogo' => ['id' => 21]]), false);

        self::assertSame(21, $settings->siteLogoId());
        self::assertSame(['id' => 21], $settings->read()['siteLogo']);

        $settings->save(EinstellungenPayload::fromArray(['siteLogo' => null]), false);

        self::assertNull($settings->siteLogoId());
    }

    public function testUtmValuesAreStoredReadBackAndEmptyMeansDefault(): void
    {
        $row = new Einstellungen();
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);
        $settings = new GeneralSettings($entityManager, 0, 3);

        self::assertSame(['source' => null, 'medium' => null, 'campaign' => null], $settings->utmSettings());

        // The utm values belong to the general settings, not to the mail right
        $settings->save(EinstellungenPayload::fromArray(['utmSource' => ' kueps.de ', 'utmMedium' => 'link', 'utmCampaign' => '']), false);

        self::assertSame(['source' => 'kueps.de', 'medium' => 'link', 'campaign' => null], $settings->utmSettings());
        self::assertSame('kueps.de', $settings->read()['utmSource']);
        self::assertNull($settings->read()['utmCampaign']);
    }

    public function testWithoutTheMailRightTheMailFieldsStayAsTheyWere(): void
    {
        $row = (new Einstellungen())->applyMail(['review' => ['text' => 'Alt']], 'Alt', 3, '#111111', null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);
        $settings = new GeneralSettings($entityManager, 0, 3);

        $settings->save(EinstellungenPayload::fromArray(['maxSlides' => 9, 'mail_review_text' => 'Neu', 'mailName' => 'Neu', 'mailLogo' => null]), false);

        self::assertSame(9, $row->getMaxSlides());
        self::assertSame(['review' => ['text' => 'Alt']], $row->getMailTexts());
        self::assertSame('Alt', $row->getMailName());
        self::assertSame(3, $row->getMailLogoId());
    }

    public function testMissingNewColumnsDoNotBreakTheRequest(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willThrowException($this->createStub(\Doctrine\DBAL\Exception\InvalidFieldNameException::class));
        $settings = new GeneralSettings($entityManager, 0, 3);

        self::assertSame(3, $settings->formMinSeconds());
        self::assertSame([], $settings->mailTexts());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badMailInput(): iterable
    {
        yield 'colour' => [['mailColor' => 'rot']];
        yield 'website' => [['mailWebsite' => 'javascript:alert(1)']];
        yield 'test mail' => [['testMail' => 'gibt-es-nicht']];
        yield 'placeholder' => [['mail_review_text' => 'Am {ablauf}']];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badMailInput')]
    public function testMailPayloadRejectsNonsense(array $input): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EinstellungenPayload::fromArray($input);
    }

    public function testReviewIsRequiredByTheGeneralSettingOrByTheMember(): void
    {
        $none = new Mitglied(new Account());
        $flagged = (new Mitglied(new Account()))->setReviewRequired(true);

        $off = $this->settings(null);
        self::assertFalse($off->slideReviewRequired($none));
        self::assertTrue($off->slideReviewRequired($flagged));

        $on = $this->settings((new Einstellungen())->apply(null, null, null, null, true));
        self::assertTrue($on->slideReviewRequired($none));
        self::assertTrue($on->slideReviewRequired($flagged));
    }

    public function testSaveWithoutTableSaysWhatToDo(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn(null);
        $entityManager->method('flush')->willThrowException($this->createStub(TableNotFoundException::class));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Migration');
        (new GeneralSettings($entityManager, 0, 3))->save(EinstellungenPayload::fromArray([]));
    }

    public function testPayloadRejectsNonsense(): void
    {
        foreach ([['maxSlides' => -1], ['maxSlides' => 'abc'], ['entryRetentionDays' => 4000], ['formMinSeconds' => 61], ['maxSlidesPerMonitor' => 1.5]] as $data) {
            try {
                EinstellungenPayload::fromArray($data);
                self::fail('Accepted: ' . \json_encode($data));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function settings(?Einstellungen $row, int $retention = 0, int $minSeconds = 3): GeneralSettings
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($row);

        return new GeneralSettings($entityManager, $retention, $minSeconds);
    }
}
