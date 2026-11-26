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
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\MeineAnfragenAdmin;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;
use WSC\SuluSchaufenster\Service\MemberRequests;

/**
 * Admin API of "Meine Anfragen". The form is always the one of the logged-in user's member: no request names
 * a form, and an entry id of another member's form deletes nothing.
 */
final class MeineAnfragenController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly Security $security,
        private readonly MemberAccountResolver $memberResolver,
        private readonly MemberRequests $requests,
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
        $result = $this->requests->list($mitglied, $page, $limit);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $result['items'],
            MeineAnfragenAdmin::RESOURCE_KEY,
            $page,
            \min(100, $limit),
            $result['total'],
        )));
    }

    public function deleteAction(int $id): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        return $this->requests->delete($mitglied, $id)
            ? $this->handleView($this->view(null, 204))
            : $this->handleView($this->view(['code' => 404, 'message' => 'Anfrage nicht gefunden.'], 404));
    }

    public function getSecurityContext(): string
    {
        return MeineAnfragenAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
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
}
