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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Dto\SlidePayload;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Einstellungen;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideStatus;
use WSC\SuluSchaufenster\Service\GeneralSettings;
use WSC\SuluSchaufenster\Service\MemberSlides;
use WSC\SuluSchaufenster\Service\QuotaExceededException;
use WSC\SuluSchaufenster\Service\SlideCounter;
use WSC\SuluSchaufenster\Service\SlideImageCheck;
use WSC\SuluSchaufenster\Service\SlideMediaReader;
use WSC\SuluSchaufenster\Service\SlideQuota;

final class MemberSlidesTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $media = ['collection' => 40, 'mime' => 'image/jpeg', 'bytes' => 500_000, 'width' => 1920, 'height' => 1080];

    public function testNewSlideIsApprovedAtOnceWithoutReview(): void
    {
        $slide = $this->service()->create($this->member(), $this->payload());

        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
    }

    public function testNewSlideGoesToReviewWhenTheMemberNeedsOne(): void
    {
        $slide = $this->service()->create($this->member()->setReviewRequired(true), $this->payload());

        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus());
    }

    public function testGeneralReviewSettingAppliesToEveryMember(): void
    {
        $slide = $this->service(general: (new Einstellungen())->apply(null, null, null, null, true))->create($this->member(), $this->payload());

        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus());
    }

    public function testDraftStaysADraftAndNeedsNoMonitor(): void
    {
        $slide = $this->service()->create($this->member(), $this->payload(['draft' => true, 'monitors' => []]));

        self::assertSame(SlideStatus::Entwurf, $slide->getStatus());
    }

    public function testPublishingNeedsAMonitor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('mindestens einen Monitor');
        $this->service()->create($this->member(), $this->payload(['monitors' => []]));
    }

    public function testRejectedSlideIsNeverApprovedByTheMemberAgain(): void
    {
        $member = $this->member();
        $service = $this->service();
        $slide = $service->create($member, $this->payload());
        $slide->reject('Bild unscharf', 1, new \DateTimeImmutable());

        $service->update($member, $slide, $this->payload(['title' => 'Neu']));

        self::assertSame(SlideStatus::ZurPruefung, $slide->getStatus(), 'an admin decision is not undone by saving');
    }

    public function testPictureOfAnotherFolderIsRefused(): void
    {
        $this->media['collection'] = 99;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('eigenen Medien-Ordner');
        $this->service()->create($this->member(), $this->payload());
    }

    public function testMissingPictureIsReported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('gibt es nicht');
        $this->service(media: null)->create($this->member(), $this->payload());
    }

    public function testPictureTooSmallForTheMonitorIsRefusedWithAdvice(): void
    {
        $this->media['width'] = 400;
        $this->media['height'] = 300;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Mindestens 960 × 540');
        $this->service()->create($this->member(), $this->payload());
    }

    public function testUploadQuotaStopsTheNewSlide(): void
    {
        $this->expectException(QuotaExceededException::class);
        $this->service(uploads: 100)->create($this->member(), $this->payload());
    }

    public function testMonitorQuotaStopsTheSlideButNotADraft(): void
    {
        $service = $this->service(onMonitor: 5);

        $draft = $service->create($this->member(), $this->payload(['draft' => true]));
        self::assertSame(SlideStatus::Entwurf, $draft->getStatus());

        $this->expectException(QuotaExceededException::class);
        $service->create($this->member(), $this->payload());
    }

    public function testSlideOfAnotherMemberIsNotFound(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $slide = (new Slide($owner, 7))->apply('Sommerfest', 7, true, null, null, true, false, false);
        $service = $this->service(existing: $slide);

        self::assertSame($slide, $service->find($owner, 1));
        self::assertNull($service->find($other, 1));
        self::assertFalse($service->delete($other, 1));
    }

    public function testDetailCarriesTheAddressOfTheTermsWhenSet(): void
    {
        $owner = $this->member();
        $slide = (new Slide($owner, 7))->apply('Sommerfest', 7, true, null, null, true, false, false);

        self::assertSame('https://example.org/bedingungen', $this->service(termsUrl: 'https://example.org/bedingungen')->detail($owner, $slide)['termsUrl']);
        self::assertNull($this->service()->detail($owner, $slide)['termsUrl']);
    }

    private function member(): Mitglied
    {
        $mitglied = new Mitglied(new Account());
        $reflection = new \ReflectionProperty($mitglied, 'id');
        $reflection->setValue($mitglied, 5);

        return $mitglied;
    }

    /**
     * @param array<string, mixed> $override
     */
    private function payload(array $override = []): SlidePayload
    {
        return SlidePayload::fromArray($override + ['title' => 'Sommerfest', 'image' => ['id' => 7], 'monitors' => [2], 'active' => true, 'rightsConfirmed' => true]);
    }

    /**
     * @param array<string, mixed>|null $media
     */
    private function service(?Einstellungen $general = null, int $uploads = 0, int $onMonitor = 0, ?array $media = [], ?Slide $existing = null, string $termsUrl = ''): MemberSlides
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturnCallback(static fn (string $class, mixed $id): ?object => match (true) {
            Monitor::class === $class && 2 === $id => $monitor,
            Slide::class === $class && 1 === $id => $existing,
            default => null,
        });
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $callback): mixed => $callback());
        $repository = $this->createStub(\Doctrine\ORM\EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $entityManager->method('getRepository')->willReturn($repository);

        $settings = new GeneralSettings($this->settingsEntityManager($general), 0, 3);
        $counter = $this->createStub(SlideCounter::class);
        $counter->method('uploads')->willReturn($uploads);
        $counter->method('onMonitor')->willReturn($onMonitor);
        $counter->method('nextPosition')->willReturn(0);

        $reader = $this->createStub(SlideMediaReader::class);
        $reader->method('describe')->willReturnCallback(fn (): ?array => null === $media ? null : $this->media);
        $reader->method('memberCollectionId')->willReturn(40);

        return new MemberSlides($entityManager, $settings, new SlideQuota($settings, $counter), $counter, new SlideImageCheck(5), $reader, $termsUrl);
    }

    private function settingsEntityManager(?Einstellungen $general): EntityManagerInterface
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($general);

        return $entityManager;
    }
}
