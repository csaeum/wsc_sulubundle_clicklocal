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

namespace WSC\SuluClickLocal\Controller\Admin;

use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluClickLocal\Admin\EinstellungenAdmin;
use WSC\SuluClickLocal\Dto\EinstellungenPayload;
use WSC\SuluClickLocal\Service\GeneralSettings;
use WSC\SuluClickLocal\Service\MailTestSender;

/**
 * Admin API of the general settings. The id in the URL is a fixed placeholder and never read: there is one row.
 */
final class EinstellungenController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly GeneralSettings $settings,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly Security $security,
        private readonly MailTestSender $testSender,
    ) {
        parent::__construct($viewHandler);
    }

    public function getAction(): Response
    {
        return $this->handleView($this->view($this->settings->read()));
    }

    public function putAction(Request $request): Response
    {
        // The mail texts and the brand need their own right, the rest of the form is saved either way
        $mailAllowed = $this->securityChecker->hasPermission(EinstellungenAdmin::MAIL_SECURITY_CONTEXT, PermissionTypes::EDIT);

        try {
            $payload = EinstellungenPayload::fromArray($request->getPayload()->all());
            $this->settings->save($payload, $mailAllowed);
        } catch (\InvalidArgumentException $e) {
            return $this->handleView($this->view(['code' => 400, 'message' => $e->getMessage()], 400));
        } catch (\RuntimeException $e) {
            return $this->handleView($this->view(['code' => 503, 'message' => $e->getMessage()], 503));
        }

        // Test mail to the admin who saves: after saving, so it shows the texts that are stored now
        if ($mailAllowed && '' !== $payload->testMail) {
            $user = $this->security->getUser();
            $to = $user instanceof User ? (string) $user->getEmail() : '';
            try {
                if (false === \filter_var($to, \FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Für Ihren Benutzer ist keine gültige E-Mail-Adresse hinterlegt.');
                }
                $this->testSender->send($payload->testMail, $to);
            } catch (\RuntimeException $e) {
                return $this->handleView($this->view(['code' => 400, 'message' => 'Die Einstellungen sind gespeichert. ' . $e->getMessage()], 400));
            }
        }

        return $this->handleView($this->view($this->settings->read()));
    }

    public function getSecurityContext(): string
    {
        return EinstellungenAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }
}
