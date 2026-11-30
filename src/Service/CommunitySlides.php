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

namespace WSC\SuluSchaufenster\Service;

use Doctrine\ORM\EntityManagerInterface;
use WSC\SuluSchaufenster\Dto\SlidePayload;
use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;

/**
 * The slides of the community itself ("Admin-Slides", issue #42): they belong to no member, so neither the upload
 * quota (X) nor the places per monitor (Y) apply. They need no review and run at once. Only the picture is checked
 * against the monitors, like for members, and it has to exist; it may come from any media folder.
 *
 * Members never reach these slides: every member query filters by the own member, and the playlist treats the
 * community as one more group (see Playlist). Deleting a member does not touch them.
 */
class CommunitySlides
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SlideCounter $counter,
        private readonly SlideImageCheck $imageCheck,
        private readonly SlideMediaReader $media,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(int $page, int $limit): array
    {
        $limit = \max(1, \min(100, $limit));

        /** @var list<Slide> $slides */
        $slides = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(Slide::class, 's')
            ->where('s.mitglied IS NULL')
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setFirstResult((\max(1, $page) - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $total = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from(Slide::class, 's')
            ->where('s.mitglied IS NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return ['items' => \array_map($this->toListItem(...), $slides), 'total' => $total];
    }

    public function find(int $id): ?Slide
    {
        $slide = $this->entityManager->find(Slide::class, $id);

        return $slide instanceof Slide && $slide->isCommunity() ? $slide : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Slide $slide): array
    {
        return [
            'id' => $slide->getId(),
            'title' => $slide->getTitle(),
            'image' => ['id' => $slide->getMediaId()],
            'monitors' => $this->monitorIds($slide),
            'active' => $slide->isActive(),
            'validFrom' => $slide->getValidFrom()?->format(\DATE_ATOM),
            'validTo' => $slide->getValidTo()?->format(\DATE_ATOM),
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException a message for the admin (input wrong)
     */
    public function create(array $data): Slide
    {
        $payload = $this->payload($data);

        return $this->save(new Slide(null, $payload->mediaId), $payload);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws \InvalidArgumentException
     */
    public function update(Slide $slide, array $data): Slide
    {
        return $this->save($slide, $this->payload($data));
    }

    public function delete(int $id): bool
    {
        $slide = $this->find($id);
        if (null === $slide) {
            return false;
        }

        $this->entityManager->remove($slide);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function payload(array $data): SlidePayload
    {
        // A community slide has no draft: it is saved to run
        return SlidePayload::fromArray(['draft' => false] + $data);
    }

    private function save(Slide $slide, SlidePayload $payload): Slide
    {
        $monitors = $this->monitors($payload);
        $this->checkPicture($payload, $monitors);

        $wasNew = null === $slide->getId();
        $slide->apply($payload->title, $payload->mediaId, $payload->active, $payload->validFrom, $payload->validTo, false, false, false);
        $slide->approve(null, new \DateTimeImmutable());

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
            throw new \InvalidArgumentException('Bitte mindestens einen Monitor wählen, auf dem die Slide laufen soll.');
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
    private function checkPicture(SlidePayload $payload, array $monitors): void
    {
        $info = $this->media->describe($payload->mediaId);
        if (null === $info) {
            throw new \InvalidArgumentException('Das gewählte Bild gibt es nicht (mehr). Bitte ein anderes wählen.');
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
            'active' => $slide->isActive(),
            'monitorNames' => \implode(', ', $names),
            'validFrom' => $slide->getValidFrom()?->format(\DATE_ATOM),
            'validTo' => $slide->getValidTo()?->format(\DATE_ATOM),
        ];
    }
}
