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

namespace WSC\SuluSchaufenster\EventListener;

use Psr\Log\LoggerInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;
use WSC\SuluSchaufenster\Service\ReviewNotifier;

/**
 * After a member who needs a review has saved the page as draft, the admins get a mail. A mail that cannot be
 * sent never fails the save: it is logged only.
 */
final class ReviewNotificationListener implements EventSubscriberInterface
{
    private const SAVE_ROUTE = 'sulu_page.put_page';

    public function __construct(
        private readonly Security $security,
        private readonly MemberAccountResolver $members,
        private readonly ReviewNotifier $notifier,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (self::SAVE_ROUTE !== $request->attributes->get('_route') || Response::HTTP_OK !== $event->getResponse()->getStatusCode()) {
            return;
        }
        if (!\in_array($request->query->getString('action'), ['', 'draft'], true)) {
            return;
        }

        $user = $this->security->getUser();
        $mitglied = $user instanceof UserInterface ? $this->members->findMitglied($user) : null;
        if (null === $mitglied || !$mitglied->isReviewRequired()) {
            return;
        }

        try {
            $this->notifier->notify($mitglied);
        } catch (\Throwable $e) {
            $this->logger->error('Review notification failed: ' . $e->getMessage(), ['member' => $mitglied->getId()]);
        }
    }
}
