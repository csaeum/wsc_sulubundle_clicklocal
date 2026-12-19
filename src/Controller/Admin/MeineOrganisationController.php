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

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Bundle\ContactBundle\Entity\Account;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\MeineOrganisationAdmin;
use WSC\SuluSchaufenster\Dto\OrganisationPayload;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;
use WSC\SuluSchaufenster\Service\MemberCollectionResolver;
use WSC\SuluSchaufenster\Service\MemberContactForm;
use WSC\SuluSchaufenster\Service\MemberPageTitleSync;
use WSC\SuluSchaufenster\Service\OrganisationProfile;

/**
 * Admin API of "Meine Organisation". The organisation is always the one of the logged-in user: the id in the
 * URL is a placeholder ("mein" or "mein-<user id>", see the route requirement): it is only echoed back and never
 * used to look anything up, so no request can name another account.
 */
final class MeineOrganisationController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly MemberAccountResolver $memberResolver,
        private readonly MemberCollectionResolver $collectionResolver,
        private readonly OrganisationProfile $profile,
        private readonly MemberPageTitleSync $titleSync,
        private readonly MemberContactForm $contactForm,
    ) {
        parent::__construct($viewHandler);
    }

    public function getAction(string $id = 'mein'): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        return $this->handleView($this->view($this->profile->read($this->account($mitglied), $id)));
    }

    public function putAction(Request $request, string $id = 'mein'): Response
    {
        $mitglied = $this->ownMitglied();
        if (null === $mitglied) {
            return $this->noMember();
        }

        $user = $this->security->getUser();
        try {
            $payload = OrganisationPayload::fromArray($request->getPayload()->all());
            $account = $this->account($mitglied);
            $this->profile->apply(
                $account,
                $payload,
                $user instanceof UserInterface ? $this->collectionResolver->ownCollectionId($user) : null,
            );
        } catch (\InvalidArgumentException $e) {
            return $this->handleView($this->view(['code' => 400, 'message' => $e->getMessage()], 400));
        }

        $mitglied->touch();
        $this->entityManager->flush();
        $this->titleSync->sync($mitglied);
        $this->contactForm->sync($mitglied);

        return $this->handleView($this->view($this->profile->read($account, $id)));
    }

    public function getSecurityContext(): string
    {
        return MeineOrganisationAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function ownMitglied(): ?Mitglied
    {
        $user = $this->security->getUser();
        $mitglied = $this->memberResolver->findMitglied($user instanceof UserInterface ? $user : null);

        // A paused member keeps the login blocked elsewhere, here too nothing is shown or saved
        return null !== $mitglied && $mitglied->isActive() ? $mitglied : null;
    }

    private function account(Mitglied $mitglied): Account
    {
        $account = $mitglied->getAccount();
        if (!$account instanceof Account) {
            throw new \LogicException('The member account is not a Sulu account.');
        }

        return $account;
    }

    private function noMember(): Response
    {
        return $this->handleView($this->view(['code' => 403, 'message' => 'Zu diesem Benutzer gehört keine aktive Organisation.'], 403));
    }
}
