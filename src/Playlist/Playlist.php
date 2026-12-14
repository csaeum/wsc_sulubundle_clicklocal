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

namespace WSC\SuluSchaufenster\Playlist;

use WSC\SuluSchaufenster\Entity\Monitor;
use WSC\SuluSchaufenster\Entity\SlideMonitor;

/**
 * The order in which a monitor shows its slides, and how long one run takes.
 *
 * Order: the slides of one member come one after the other, then the next member (the slides of the community
 * count as one more "member"). The members stand in the order of the first place they hold on the monitor, the
 * slides of a member in their own order. Only slides that run right now are in the list: approved, switched on,
 * inside their period and from a member who is not paused.
 *
 * One run takes (number of slides × interval of the monitor). The slideshow loads the page again after one run,
 * so a changed or removed slide shows up after at most one run. The pause between two loads is kept between
 * MIN_RELOAD and MAX_RELOAD seconds: very short runs would reload all the time, very long ones would show old
 * slides for too long.
 */
final class Playlist
{
    public const MIN_RELOAD_SECONDS = 60;

    public const MAX_RELOAD_SECONDS = 1800;

    /**
     * @param list<PlaylistItem> $items
     */
    private function __construct(private readonly array $items, private readonly int $intervalSeconds)
    {
    }

    /**
     * @param iterable<SlideMonitor> $links all slide places of the monitor, running or not
     */
    public static function fromLinks(iterable $links, Monitor $monitor, \DateTimeImmutable $now): self
    {
        /** @var array<string, list<SlideMonitor>> $groups */
        $groups = [];
        foreach ($links as $link) {
            $slide = $link->getSlide();
            $mitglied = $slide->getMitglied();
            if (!$slide->isRunning($now) || (null !== $mitglied && !$mitglied->isActive())) {
                continue;
            }
            $key = null === $mitglied ? 'community' : 'm' . ($mitglied->getId() ?? \spl_object_id($mitglied));
            $groups[$key][] = $link;
        }

        foreach ($groups as &$group) {
            \usort($group, static fn (SlideMonitor $a, SlideMonitor $b): int => [$a->getPosition(), $a->getSlide()->getId() ?? 0] <=> [$b->getPosition(), $b->getSlide()->getId() ?? 0]);
        }
        unset($group);

        // Groups by the place of their first slide; same place: the group that was built first (stable)
        \uasort($groups, static fn (array $a, array $b): int => $a[0]->getPosition() <=> $b[0]->getPosition());

        $items = [];
        foreach ($groups as $group) {
            foreach ($group as $link) {
                $slide = $link->getSlide();
                $items[] = new PlaylistItem($slide->getId(), $slide->getMediaId(), $slide->getTitle(), $slide->getMitglied()?->getId());
            }
        }

        return new self($items, \max(1, $monitor->getIntervalSeconds()));
    }

    /**
     * @return list<PlaylistItem>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function isEmpty(): bool
    {
        return [] === $this->items;
    }

    public function intervalSeconds(): int
    {
        return $this->intervalSeconds;
    }

    /**
     * Seconds for one run through all slides.
     */
    public function cycleSeconds(): int
    {
        return \count($this->items) * $this->intervalSeconds;
    }

    /**
     * When the slideshow loads the list again: after one run, but not more often than every MIN_RELOAD_SECONDS
     * and not rarer than every MAX_RELOAD_SECONDS. An empty list is checked again after the shortest time.
     */
    public function reloadAfterSeconds(): int
    {
        return \min(self::MAX_RELOAD_SECONDS, \max(self::MIN_RELOAD_SECONDS, $this->cycleSeconds()));
    }

    /**
     * What a run takes at most: every member uses all of his places. This is what the quotas allow, so the admin
     * sees how long a member waits between two of his slides.
     */
    public static function worstCaseCycleSeconds(int $members, int $slidesPerMember, int $intervalSeconds): int
    {
        return \max(0, $members) * \max(0, $slidesPerMember) * \max(1, $intervalSeconds);
    }
}
