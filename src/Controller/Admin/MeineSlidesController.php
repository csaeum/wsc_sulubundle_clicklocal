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

namespace WSC\SuluSchaufenster\Controller\Admin;

use FOS\RestBundle\View\ViewHandlerInterface;
use Psr\Log\LoggerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\MeineSlidesAdmin;
use WSC\SuluSchaufenster\Dto\SlidePayload;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideStatus;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;
use WSC\SuluSchaufenster\Service\MemberSlides;
use WSC\SuluSchaufenster\Service\QuotaExceededException;
use WSC\SuluSchaufenster\Service\ReviewNotifier;

/**
 * Admin API of "Meine Slides". The member is always the one of the logged-in user, a request never names one.
 * A slide of another member is answered like one that does not exist.
 */
final class MeineSlidesController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly Security $security,
        private readonly MemberAccountResolver $memberResolver,
        private readonly MemberSlides $slides,
        private readonly ReviewNotifier $notifier,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        $page = \max(1, $request->query->getInt('page', 1));
        $limit = \max(1, $request->query->getInt('limit', 10));
        $result = $this->slides->list($mitglied, $page, $limit);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $result['items'],
            MeineSlidesAdmin::RESOURCE_KEY,
            $page,
            \min(100, $limit),
            $result['total'],
        )));
    }

    public function getAction(int $id): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }
        $slide = $this->slides->find($mitglied, $id);

        return null === $slide ? $this->notFound() : $this->handleView($this->view($this->slides->detail($mitglied, $slide)));
    }

    public function postAction(Request $request): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        try {
            $slide = $this->slides->create($mitglied, SlidePayload::fromArray($request->getPayload()->all()));
        } catch (\InvalidArgumentException|QuotaExceededException $e) {
            return $this->error($e->getMessage());
        }
        $this->tellAdmins($mitglied, $slide);

        return $this->handleView($this->view($this->slides->detail($mitglied, $slide)));
    }

    public function putAction(Request $request, int $id): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }
        $slide = $this->slides->find($mitglied, $id);
        if (null === $slide) {
            return $this->notFound();
        }

        try {
            $slide = $this->slides->update($mitglied, $slide, SlidePayload::fromArray($request->getPayload()->all()));
        } catch (\InvalidArgumentException|QuotaExceededException $e) {
            return $this->error($e->getMessage());
        }
        $this->tellAdmins($mitglied, $slide);

        return $this->handleView($this->view($this->slides->detail($mitglied, $slide)));
    }

    public function deleteAction(int $id): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        return $this->slides->delete($mitglied, $id) ? new Response('', Response::HTTP_NO_CONTENT) : $this->notFound();
    }

    public function getSecurityContext(): string
    {
        return MeineSlidesAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * A slide that waits for a review tells the admins. A mail that cannot be sent never fails the save.
     */
    private function tellAdmins(Mitglied $mitglied, Slide $slide): void
    {
        if (SlideStatus::ZurPruefung !== $slide->getStatus()) {
            return;
        }

        try {
            $this->notifier->notifySlides($mitglied);
        } catch (\Throwable $e) {
            $this->logger->error('Review notification for a slide failed: ' . $e->getMessage(), ['member' => $mitglied->getId()]);
        }
    }

    private function ownMitglied(): ?Mitglied
    {
        $user = $this->security->getUser();
        $mitglied = $this->memberResolver->findMitglied($user instanceof UserInterface ? $user : null);

        return null !== $mitglied && $mitglied->isActive() ? $mitglied : null;
    }

    private function noMember(): Response
    {
        return $this->handleView($this->view(['code' => 403, 'message' => 'Zu diesem Benutzer gehört keine aktive Organisation.'], 403));
    }

    private function notFound(): Response
    {
        return $this->handleView($this->view(['code' => 404, 'message' => 'Slide nicht gefunden.'], 404));
    }

    private function error(string $message): Response
    {
        return $this->handleView($this->view(['code' => 400, 'message' => $message], 400));
    }
}
