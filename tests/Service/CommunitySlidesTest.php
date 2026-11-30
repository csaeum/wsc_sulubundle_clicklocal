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
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ContactBundle\Entity\Account;
use WSC\SuluSchaufenster\Entity\Ausrichtung;
use WSC\SuluSchaufenster\Entity\Einstellungen;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideStatus;
use WSC\SuluSchaufenster\Service\CommunitySlides;
use WSC\SuluSchaufenster\Service\GeneralSettings;
use WSC\SuluSchaufenster\Service\SlideCounter;
use WSC\SuluSchaufenster\Service\SlideImageCheck;
use WSC\SuluSchaufenster\Service\SlideMediaReader;
use WSC\SuluSchaufenster\Service\SlideQuota;

final class CommunitySlidesTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $media = ['collection' => 99, 'mime' => 'image/jpeg', 'bytes' => 500_000, 'width' => 1920, 'height' => 1080];

    private ?Slide $existing = null;

    public function testCommunitySlideIsApprovedAtOnceAndBelongsToNoMember(): void
    {
        $slide = $this->service()->create($this->data());

        self::assertTrue($slide->isCommunity());
        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
        self::assertNull($slide->getTermsConfirmedAt(), 'a community slide has nothing to confirm');
    }

    public function testPictureMayComeFromAnyFolder(): void
    {
        $slide = $this->service()->create($this->data());

        self::assertSame(7, $slide->getMediaId());
    }

    public function testDraftFlagIsIgnored(): void
    {
        $slide = $this->service()->create($this->data(['draft' => true]));

        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
    }

    public function testNeedsAMonitor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('mindestens einen Monitor');
        $this->service()->create($this->data(['monitors' => []]));
    }

    public function testPictureTooSmallForTheMonitorIsRefused(): void
    {
        $this->media['width'] = 400;
        $this->media['height'] = 300;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Mindestens 960 × 540');
        $this->service()->create($this->data());
    }

    public function testMissingPictureIsReported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('gibt es nicht');
        $this->service(media: null)->create($this->data());
    }

    public function testUpdateKeepsTheSlideApproved(): void
    {
        $service = $this->service();
        $slide = $service->create($this->data());

        $service->update($slide, $this->data(['title' => 'Neu']));

        self::assertSame('Neu', $slide->getTitle());
        self::assertSame(SlideStatus::Freigegeben, $slide->getStatus());
    }

    public function testSlideOfAMemberIsNotFound(): void
    {
        $this->existing = new Slide(new Mitglied(new Account()), 7);

        self::assertNull($this->service()->find(1), 'the admin view never reaches a member slide');
    }

    public function testCommunitySlideIsFound(): void
    {
        $this->existing = new Slide(null, 7);

        self::assertSame($this->existing, $this->service()->find(1));
    }

    public function testNoQuotaAppliesToACommunitySlide(): void
    {
        $settings = new GeneralSettings($this->settingsEntityManager(), 0, 3);
        $counter = $this->createStub(SlideCounter::class);
        $counter->method('onMonitor')->willReturn(999);
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);

        (new SlideQuota($settings, $counter))->assertCanShow(new Slide(null, 7), $monitor);

        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function data(array $override = []): array
    {
        return $override + ['title' => 'Weihnachtsmarkt', 'image' => ['id' => 7], 'monitors' => [2], 'active' => true];
    }

    /**
     * @param array<string, mixed>|null $media
     */
    private function service(?array $media = []): CommunitySlides
    {
        $monitor = (new Monitor())->apply('Rathaus', 'rathaus', 5, Ausrichtung::Quer, 1920, 1080, null, true);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturnCallback(fn (string $class, mixed $id): ?object => match (true) {
            Monitor::class === $class && 2 === $id => $monitor,
            Slide::class === $class && 1 === $id => $this->existing,
            default => null,
        });
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $callback): mixed => $callback());
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $entityManager->method('getRepository')->willReturn($repository);

        $counter = $this->createStub(SlideCounter::class);
        $counter->method('nextPosition')->willReturn(0);

        $reader = $this->createStub(SlideMediaReader::class);
        $reader->method('describe')->willReturnCallback(fn (): ?array => null === $media ? null : $this->media);

        return new CommunitySlides($entityManager, $counter, new SlideImageCheck(5), $reader);
    }

    private function settingsEntityManager(): EntityManagerInterface
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn(new Einstellungen());

        return $entityManager;
    }
}
