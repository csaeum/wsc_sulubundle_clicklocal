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
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;

/**
 * Pauses a member and brings them back: the page goes offline and the logins are blocked, nothing is deleted.
 * What was online before the pause is remembered, so a page that was a draft stays a draft afterwards.
 */
class MemberPause
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $messageBus,
        private readonly PageRepositoryInterface $pages,
        private readonly ContentManagerInterface $contentManager,
        private readonly MemberUsers $users,
        private readonly string $locale,
    ) {
    }

    public function pause(Mitglied $mitglied): void
    {
        // Sulu empties the live version when a page goes offline, so the comparison with the draft has to be made now:
        // a page whose draft holds changes that no admin has approved does not come back online by itself
        $wasOnline = $this->isPublished($mitglied);
        $comesBack = $wasOnline && !($mitglied->isReviewRequired() && $this->hasUnpublishedChanges($mitglied));
        $mitglied->setStatus(MitgliedStatus::Pausiert);
        $mitglied->touch();

        if ($wasOnline) {
            $this->transition($mitglied, 'unpublish');
        }
        $mitglied->setVisibleBeforePause($comesBack);
        foreach ($this->users->of($mitglied) as $user) {
            $user->setEnabled(false);
        }
        $this->entityManager->flush();
    }

    public function resume(Mitglied $mitglied): void
    {
        $mitglied->setStatus(MitgliedStatus::Aktiv);
        $mitglied->touch();

        foreach ($this->users->of($mitglied) as $user) {
            $user->setEnabled(true);
        }
        // Only what was online before comes back online (decided when pausing, see pause())
        if (true === $mitglied->getVisibleBeforePause()) {
            $this->transition($mitglied, 'publish');
        }
        $mitglied->setVisibleBeforePause(null);
        $this->entityManager->flush();
    }

    private function transition(Mitglied $mitglied, string $transition): void
    {
        if (null === $mitglied->getPageUuid()) {
            return;
        }

        $this->messageBus->dispatch(new Envelope(
            new ApplyWorkflowTransitionPageMessage(['uuid' => $mitglied->getPageUuid()], $this->locale, $transition),
            [new EnableFlushStamp()],
        ));
    }

    /**
     * True when the draft differs from the live version, or when that cannot be told (then nothing goes online).
     * Only meaningful while the page is online.
     */
    private function hasUnpublishedChanges(Mitglied $mitglied): bool
    {
        if (null === $mitglied->getPageUuid()) {
            return false;
        }

        try {
            $versions = [];
            foreach ([DimensionContentInterface::STAGE_DRAFT, DimensionContentInterface::STAGE_LIVE] as $stage) {
                $attributes = ['locale' => $this->locale, 'stage' => $stage];
                $page = $this->pages->getOneBy(['uuid' => $mitglied->getPageUuid(), 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
                $content = $this->contentManager->resolve($page, $attributes);
                $versions[] = [$content->getTitle(), $content->getTemplateKey(), $content->getTemplateData()];
            }
        } catch (\Throwable) {
            return true;
        }

        return $versions[0] != $versions[1];
    }

    private function isPublished(Mitglied $mitglied): bool
    {
        if (null === $mitglied->getPageUuid()) {
            return false;
        }

        $attributes = ['locale' => $this->locale, 'stage' => DimensionContentInterface::STAGE_LIVE];
        try {
            $page = $this->pages->getOneBy(['uuid' => $mitglied->getPageUuid(), 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
            $content = $this->contentManager->resolve($page, $attributes);
        } catch (\Throwable) {
            return false;
        }

        return null !== $content->getWorkflowPublished();
    }
}
