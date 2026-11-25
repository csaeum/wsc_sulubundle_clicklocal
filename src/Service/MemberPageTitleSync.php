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

use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Application\Message\ModifyPageMessage;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * The title of a member page is the name of the organisation. The member cannot edit the title on the page,
 * so a changed name is carried over here. The address of the page stays as it is.
 */
class MemberPageTitleSync
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PageRepositoryInterface $pages,
        private readonly ContentManagerInterface $contentManager,
        private readonly string $locale,
    ) {
    }

    public function sync(Mitglied $mitglied): void
    {
        $uuid = $mitglied->getPageUuid();
        if (null === $uuid) {
            return;
        }

        // Sulu needs the template in the data, everything else stays as it is
        $attributes = ['locale' => $this->locale, 'stage' => DimensionContentInterface::STAGE_DRAFT];
        $page = $this->pages->getOneBy(['uuid' => $uuid, 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
        $template = $this->contentManager->normalize($this->contentManager->resolve($page, $attributes))['template'] ?? null;

        $this->messageBus->dispatch(new Envelope(
            new ModifyPageMessage(['uuid' => $uuid], ['locale' => $this->locale, 'template' => $template, 'title' => $mitglied->getAccount()->getName()]),
            [new EnableFlushStamp()],
        ));
        // A paused member has the page offline: only the draft is changed then
        if ($mitglied->isActive()) {
            $this->messageBus->dispatch(new Envelope(
                new ApplyWorkflowTransitionPageMessage(['uuid' => $uuid], $this->locale, 'publish'),
                [new EnableFlushStamp()],
            ));
        }
    }
}
