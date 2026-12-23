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
use WSC\SuluClickLocal\Dto\SlidePayload;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Entity\Slide;
use WSC\SuluClickLocal\Entity\SlideMonitor;
use WSC\SuluClickLocal\Entity\SlideStatus;

/**
 * The slides of one member ("Meine Slides"). Everything is bound to the member the caller passes in, which the
 * controller takes from the logged-in user: a request can name a slide id, a monitor id and a media id, but never
 * another member. Slides of other members are "not found", pictures of other folders are refused.
 *
 * Status on saving: a new slide is approved at once unless a review is required (then "zur Prüfung"); a draft stays
 * a draft. A rejected or blocked slide always goes back to the review, so that a member cannot undo an admin's
 * decision by saving again. An approved slide falls back to the review when the picture or the title changes and
 * a review is required.
 */
class MemberSlides
{
    private const STATUS_LABELS = [
        'entwurf' => 'Entwurf',
        'zur_pruefung' => 'In Prüfung',
        'freigegeben' => 'Freigegeben',
        'abgelehnt' => 'Abgelehnt',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GeneralSettings $settings,
        private readonly SlideQuota $quota,
        private readonly SlideCounter $counter,
        private readonly SlideImageCheck $imageCheck,
        private readonly SlideMediaReader $media,
        private readonly string $termsUrl = '',
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(Mitglied $mitglied, int $page, int $limit): array
    {
        $limit = \max(1, \min(100, $limit));

        /** @var list<Slide> $slides */
        $slides = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Slide::class, 's')
            ->where('s.mitglied = :mitglied')
            ->setParameter('mitglied', $mitglied)
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setFirstResult((\max(1, $page) - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return ['items' => \array_map($this->toListItem(...), $slides), 'total' => $this->counter->uploads($mitglied)];
    }

    public function find(Mitglied $mitglied, int $id): ?Slide
    {
        $slide = $this->entityManager->find(Slide::class, $id);

        return $slide instanceof Slide && $slide->getMitglied() === $mitglied ? $slide : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Mitglied $mitglied, Slide $slide): array
    {
        return [
            'id' => $slide->getId(),
            'title' => $slide->getTitle(),
            'image' => ['id' => $slide->getMediaId()],
            'monitors' => $this->monitorIds($slide),
            'active' => $slide->isActive(),
            'draft' => SlideStatus::Entwurf === $slide->getStatus(),
            'validFrom' => $slide->getValidFrom()?->format(\DATE_ATOM),
            'validTo' => $slide->getValidTo()?->format(\DATE_ATOM),
            // Shown unticked on purpose: every save, also a new picture, is a new confirmation (issue #41). The stored
            // answer and its time stay on the slide.
            'rightsConfirmed' => false,
            'peopleShown' => $slide->isPeopleShown(),
            'peopleConsent' => false,
            'termsConfirmedAt' => $slide->getTermsConfirmedAt()?->format(\DATE_ATOM),
            'status' => $slide->getStatus()->value,
            'statusLabel' => $this->statusText($slide),
            'rejectionReason' => $slide->getRejectionReason(),
            'quotaInfo' => $this->quotaInfo($mitglied),
            // Address of the page with the terms, shown above the confirmations (the admin form can show text, not a link)
            'termsUrl' => '' === $this->termsUrl ? null : $this->termsUrl,
        ];
    }

    /**
     * "12 von 100 Slides hochgeladen. Rathaus: 3 von 5 Plätzen belegt." for the member's screen.
     */
    public function quotaInfo(Mitglied $mitglied): string
    {
        $parts = [\sprintf('%d von %d Slides hochgeladen.', $this->counter->uploads($mitglied), $this->settings->maxSlides($mitglied))];

        /** @var list<Monitor> $monitors */
        $monitors = $this->entityManager->getRepository(Monitor::class)->findBy(['active' => true], ['name' => 'ASC']);
        foreach ($monitors as $monitor) {
            $parts[] = \sprintf('%s: %d von %d Plätzen belegt.', $monitor->getName(), $this->counter->onMonitor($mitglied, $monitor), $this->settings->maxSlidesPerMonitor($mitglied, $monitor));
        }

        return \implode(' ', $parts);
    }

    /**
     * @throws \InvalidArgumentException a message for the member (input wrong)
     * @throws QuotaExceededException    a message for the member (quota used up)
     */
    public function create(Mitglied $mitglied, SlidePayload $payload): Slide
    {
        $this->quota->assertCanUpload($mitglied);

        return $this->save($mitglied, new Slide($mitglied, $payload->mediaId), $payload);
    }

    /**
     * @throws \InvalidArgumentException
     * @throws QuotaExceededException
     */
    public function update(Mitglied $mitglied, Slide $slide, SlidePayload $payload): Slide
    {
        return $this->save($mitglied, $slide, $payload);
    }

    public function delete(Mitglied $mitglied, int $id): bool
    {
        $slide = $this->find($mitglied, $id);
        if (null === $slide) {
            return false;
        }

        $this->entityManager->remove($slide);
        $this->entityManager->flush();

        return true;
    }

    private function save(Mitglied $mitglied, Slide $slide, SlidePayload $payload): Slide
    {
        $monitors = $this->monitors($payload);
        $this->checkPicture($mitglied, $payload, $monitors);

        $wasNew = null === $slide->getId();
        $before = $slide->getStatus();
        $review = $this->settings->slideReviewRequired($mitglied);

        // Only a slide that takes a place counts for Y: not a draft, switched on
        $takesPlace = !$payload->draft && $payload->active;
        if ($takesPlace) {
            foreach ($monitors as $monitor) {
                $this->quota->assertCanShow($slide, $monitor);
            }
        }

        $slide->apply($payload->title, $payload->mediaId, $payload->active, $payload->validFrom, $payload->validTo, $payload->rightsConfirmed, $payload->peopleShown, $payload->peopleConsent, $review);

        $now = new \DateTimeImmutable();
        if (SlideStatus::Entwurf === $before && !$payload->draft) {
            $slide->submit();
            if (!$review) {
                $slide->approve(null, $now);
            }
        } elseif (SlideStatus::Abgelehnt === $before && !$payload->draft) {
            // Never approved automatically: an admin rejected or blocked it
            $slide->submit();
        }

        $this->entityManager->wrapInTransaction(function () use ($slide, $monitors, $wasNew): void {
            $this->entityManager->persist($slide);
            if ($wasNew) {
                $this->entityManager->flush();
            }
            $this->syncMonitors($slide, $monitors);
            $this->entityManager->flush();
        });

        return $slide;
    }

    /**
     * @return list<Monitor>
     */
    private function monitors(SlidePayload $payload): array
    {
        if ([] === $payload->monitorIds) {
            if (!$payload->draft) {
                throw new \InvalidArgumentException('Bitte mindestens einen Monitor wählen, auf dem die Slide laufen soll.');
            }

            return [];
        }

        $monitors = [];
        foreach ($payload->monitorIds as $id) {
            $monitor = $this->entityManager->find(Monitor::class, $id);
            if (!$monitor instanceof Monitor || !$monitor->isActive()) {
                throw new \InvalidArgumentException('Einer der gewählten Monitore gibt es nicht (mehr).');
            }
            $monitors[] = $monitor;
        }

        return $monitors;
    }

    /**
     * @param list<Monitor> $monitors
     */
    private function checkPicture(Mitglied $mitglied, SlidePayload $payload, array $monitors): void
    {
        $info = $this->media->describe($payload->mediaId);
        if (null === $info) {
            throw new \InvalidArgumentException('Das gewählte Bild gibt es nicht (mehr). Bitte ein anderes wählen.');
        }
        $own = null === $mitglied->getId() ? null : $this->media->memberCollectionId($mitglied->getId());
        if (null === $own || ($info['collection'] !== $own && !$this->media->isInTree($info['collection'], $own))) {
            throw new \InvalidArgumentException('Bitte ein Bild aus Ihrem eigenen Medien-Ordner wählen.');
        }

        $problems = $this->imageCheck->check($info['mime'], $info['bytes'], $info['width'], $info['height'], $monitors);
        if ([] !== $problems) {
            throw new \InvalidArgumentException(\implode(' ', $problems));
        }
    }

    /**
     * @param list<Monitor> $monitors
     */
    private function syncMonitors(Slide $slide, array $monitors): void
    {
        $wanted = [];
        foreach ($monitors as $monitor) {
            $wanted[(int) $monitor->getId()] = $monitor;
        }

        /** @var list<SlideMonitor> $links */
        $links = $this->entityManager->getRepository(SlideMonitor::class)->findBy(['slide' => $slide]);
        foreach ($links as $link) {
            $id = (int) $link->getMonitor()->getId();
            if (isset($wanted[$id])) {
                unset($wanted[$id]);
            } else {
                $this->entityManager->remove($link);
            }
        }

        foreach ($wanted as $monitor) {
            $this->entityManager->persist(new SlideMonitor($slide, $monitor, $this->counter->nextPosition($monitor)));
        }
    }

    /**
     * @return list<int>
     */
    private function monitorIds(Slide $slide): array
    {
        /** @var list<SlideMonitor> $links */
        $links = $this->entityManager->getRepository(SlideMonitor::class)->findBy(['slide' => $slide]);

        return \array_map(static fn (SlideMonitor $link): int => (int) $link->getMonitor()->getId(), $links);
    }

    /**
     * @return array<string, mixed>
     */
    private function toListItem(Slide $slide): array
    {
        /** @var list<SlideMonitor> $links */
        $links = $this->entityManager->getRepository(SlideMonitor::class)->findBy(['slide' => $slide]);
        $names = \array_map(static fn (SlideMonitor $link): string => $link->getMonitor()->getName(), $links);
        \sort($names);

        return [
            'id' => $slide->getId(),
            'title' => $slide->getTitle(),
            'statusLabel' => $this->statusText($slide),
            'active' => $slide->isActive(),
            'monitorNames' => \implode(', ', $names),
            'validFrom' => $slide->getValidFrom()?->format(\DATE_ATOM),
            'validTo' => $slide->getValidTo()?->format(\DATE_ATOM),
            'created' => $slide->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * The status for the member. An approved slide says when it is not running because of its time frame.
     */
    private function statusText(Slide $slide): string
    {
        $label = self::STATUS_LABELS[$slide->getStatus()->value];
        if (SlideStatus::Freigegeben !== $slide->getStatus()) {
            return $label;
        }

        $now = new \DateTimeImmutable();
        if ($slide->isExpired($now)) {
            return $label . ', abgelaufen';
        }
        if ($slide->isPlanned($now)) {
            return $label . ', startet am ' . $slide->getValidFrom()?->format('d.m.Y H:i');
        }

        return $label;
    }
}
