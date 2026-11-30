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

namespace WSC\SuluSchaufenster\Preview;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\PreviewBundle\Preview\PreviewContext;
use Sulu\Bundle\PreviewBundle\Preview\Provider\PreviewDefaultsProviderInterface;
use Sulu\Component\Security\Authentication\UserInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use WSC\SuluSchaufenster\Admin\MeineSlidesAdmin;
use WSC\SuluSchaufenster\Controller\Website\SlidePreviewController;
use WSC\SuluSchaufenster\Entity\Slide;
use WSC\SuluSchaufenster\Entity\SlideMonitor;
use WSC\SuluSchaufenster\Service\MemberAccountResolver;

/**
 * Feeds Sulu's preview panel in the member's slide form. Sulu's preview endpoints only check that someone is logged
 * in, so this provider checks itself: the right "Meine Slides" and that the slide is the one of the logged-in member.
 * The member is taken from the login and kept in the defaults, never read from the form data.
 */
class SlidePreviewProvider implements PreviewDefaultsProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly MemberAccountResolver $accounts,
    ) {
    }

    public function getDefaults(PreviewContext $previewContext): array
    {
        $this->securityChecker->checkPermission(MeineSlidesAdmin::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $user = $this->tokenStorage->getToken()?->getUser();
        $mitglied = $user instanceof UserInterface ? $this->accounts->findMitglied($user) : null;
        if (null === $mitglied || null === $mitglied->getId()) {
            throw new AccessDeniedException('Die Vorschau gibt es nur für Mitglieder.');
        }

        $id = $previewContext->getId();
        $slide = \is_numeric($id) ? $this->entityManager->find(Slide::class, (int) $id) : null;
        if (!$slide instanceof Slide || $slide->getMitglied() !== $mitglied) {
            throw new AccessDeniedException('Diese Slide gehört nicht zu Ihrem Konto.');
        }

        $monitorIds = [];
        foreach ($this->entityManager->getRepository(SlideMonitor::class)->findBy(['slide' => $slide]) as $link) {
            $monitorIds[] = (int) $link->getMonitor()->getId();
        }

        return [
            '_controller' => SlidePreviewController::class . '::preview',
            'mitgliedId' => $mitglied->getId(),
            'title' => $slide->getTitle(),
            'mediaId' => $slide->getMediaId(),
            'monitorIds' => $monitorIds,
        ];
    }

    public function updateValues(PreviewContext $previewContext, array $defaults, array $data): array
    {
        if (\is_string($data['title'] ?? null)) {
            $defaults['title'] = \mb_substr(\trim($data['title']), 0, 150);
        }

        if (\array_key_exists('image', $data)) {
            $image = $data['image'];
            $mediaId = \is_array($image) ? ($image['id'] ?? null) : $image;
            $defaults['mediaId'] = \is_numeric($mediaId) ? (int) $mediaId : 0;
        }

        if (\is_array($data['monitors'] ?? null)) {
            $ids = [];
            foreach ($data['monitors'] as $monitor) {
                $monitor = \is_array($monitor) ? ($monitor['id'] ?? null) : $monitor;
                if (\is_numeric($monitor) && (int) $monitor > 0) {
                    $ids[(int) $monitor] = (int) $monitor;
                }
            }
            $defaults['monitorIds'] = \array_values($ids);
        }

        return $defaults;
    }

    public function updateContext(PreviewContext $previewContext, array $defaults, array $context): array
    {
        return $defaults;
    }

    public function getSecurityContext(PreviewContext $previewContext): ?string
    {
        return MeineSlidesAdmin::SECURITY_CONTEXT;
    }
}
