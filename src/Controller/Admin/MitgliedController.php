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
use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use WSC\SuluSchaufenster\Admin\MitgliedAdmin;
use WSC\SuluSchaufenster\Dto\MitgliedPayload;
use WSC\SuluSchaufenster\Entity\Mitglied;
use WSC\SuluSchaufenster\Entity\MitgliedStatus;
use WSC\SuluSchaufenster\Service\InvitationResender;
use WSC\SuluSchaufenster\Service\MemberPageAccess;
use WSC\SuluSchaufenster\Service\MemberPause;
use WSC\SuluSchaufenster\Service\MemberTeardown;
use WSC\SuluSchaufenster\Service\MitgliedProvisioner;
use WSC\SuluSchaufenster\Service\ReviewPending;

/**
 * Admin API for the member list and form. Only for users with the security context of MitgliedAdmin
 * (the SuluSecurityListener checks it from getSecurityContext() before every action).
 */
final class MitgliedController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly EntityManagerInterface $entityManager,
        private readonly RestHelperInterface $restHelper,
        private readonly FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private readonly DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private readonly MitgliedProvisioner $provisioner,
        private readonly InvitationResender $invitations,
        private readonly MemberTeardown $teardown,
        private readonly MemberPageAccess $pageAccess,
        private readonly MemberPause $pause,
        private readonly ReviewPending $reviewPending,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(Mitglied::RESOURCE_KEY);
        $listBuilder = $this->listBuilderFactory->create(Mitglied::class);
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors ?? []);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $this->withReviewHint($this->statusAsTranslationKey($listBuilder->execute())),
            Mitglied::RESOURCE_KEY,
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            (int) $listBuilder->count(),
        )));
    }

    public function getAction(int $id): Response
    {
        $mitglied = $this->entityManager->find(Mitglied::class, $id);

        return null === $mitglied
            ? $this->handleView($this->view(['code' => 404, 'message' => 'Mitglied nicht gefunden.'], 404))
            : $this->handleView($this->view($this->toArray($mitglied)));
    }

    public function postAction(Request $request): Response
    {
        try {
            $data = $request->getPayload()->all();
            $payload = MitgliedPayload::fromArray($data, true);
            $person = MitgliedPayload::person($data);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        $account = $this->entityManager->find(AccountInterface::class, (int) $payload->accountId);
        if (null === $account) {
            return $this->error('Organisation nicht gefunden.');
        }
        if (null !== $this->entityManager->getRepository(Mitglied::class)->findOneBy(['account' => $account])) {
            return $this->error('Diese Organisation ist bereits Mitglied.');
        }

        $mitglied = new Mitglied($account);
        $this->apply($mitglied, $payload);
        $this->entityManager->persist($mitglied);
        $this->entityManager->flush();

        // The provisioner needs the id of the member (folder key), so the record exists first
        $table = $this->entityManager->getClassMetadata(Mitglied::class)->getTableName();
        $id = (int) $mitglied->getId();

        try {
            $this->provisioner->provision($mitglied, $person);
        } catch (\InvalidArgumentException $e) {
            // Checked before anything was created: remove the record so the form can be sent again
            $this->discard($mitglied, $table, $id);

            return $this->error($e->getMessage());
        } catch (\Throwable $e) {
            if (null === $mitglied->getPageUuid()) {
                $this->discard($mitglied, $table, $id);

                return $this->error('Das Mitglied konnte nicht angelegt werden: ' . $e->getMessage());
            }

            // Everything exists, only the mail failed: keep it, the person can set a password via "forgot password"
            return $this->error('Das Mitglied wurde angelegt, aber die Einladung konnte nicht gesendet werden (' . $e->getMessage() . '). Das Mitglied findest du in der Liste.');
        }

        return $this->handleView($this->view($this->toArray($mitglied)));
    }

    public function putAction(Request $request, int $id): Response
    {
        $mitglied = $this->entityManager->find(Mitglied::class, $id);
        if (null === $mitglied) {
            return $this->handleView($this->view(['code' => 404, 'message' => 'Mitglied nicht gefunden.'], 404));
        }

        // Toolbar action "send invitation again" (a save with action=invite): sends only, changes nothing else
        if ('invite' === $request->query->getString('action')) {
            try {
                $this->invitations->resend($mitglied);
            } catch (\InvalidArgumentException $e) {
                return $this->error($e->getMessage());
            } catch (\Throwable $e) {
                return $this->error('Die Einladung konnte nicht gesendet werden: '.$e->getMessage());
            }

            return $this->handleView($this->view($this->toArray($mitglied)));
        }

        try {
            // The organisation of an existing member never changes
            $payload = MitgliedPayload::fromArray($request->getPayload()->all(), false);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        $reviewBefore = $mitglied->isReviewRequired();
        $statusBefore = $mitglied->getStatus();
        $this->apply($mitglied, $payload);
        $this->entityManager->flush();
        if ($statusBefore !== $payload->status) {
            try {
                MitgliedStatus::Pausiert === $payload->status ? $this->pause->pause($mitglied) : $this->pause->resume($mitglied);
            } catch (\Throwable $e) {
                return $this->error('Der Status konnte nicht vollständig umgestellt werden: '.$e->getMessage());
            }
        }
        if ($reviewBefore !== $mitglied->isReviewRequired()) {
            $this->pageAccess->apply($mitglied);
        }

        return $this->handleView($this->view($this->toArray($mitglied)));
    }

    public function deleteAction(Request $request, int $id): Response
    {
        $mitglied = $this->entityManager->find(Mitglied::class, $id);
        if (null === $mitglied) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        // Without "force" nothing is deleted: the answer is the list of what would go, which Sulu's admin shows in
        // its confirmation dialog (the same answer it gets for entries that others refer to) and sends again with force
        if (!$request->query->getBoolean('force')) {
            $lines = $this->teardown->describe($mitglied);

            return $this->handleView($this->view([
                'code' => 1106,
                'message' => 'Das Mitglied wird mit allen Daten gelöscht.',
                'resource' => [
                    'id' => $id,
                    'resourceKey' => Mitglied::RESOURCE_KEY,
                    'title' => 'Mitglied „'.$mitglied->getAccount()->getName().'“',
                ],
                'referencingResources' => \array_map(
                    static fn (int $index, string $line): array => ['id' => $index, 'resourceKey' => MemberTeardown::RESOURCE_KEY, 'title' => $line],
                    \array_keys($lines),
                    $lines,
                ),
                'referencingResourcesCount' => \count($lines),
            ], Response::HTTP_CONFLICT));
        }

        try {
            $this->teardown->remove($mitglied);
        } catch (\Throwable $e) {
            return $this->error('Das Löschen ist nicht vollständig gelaufen: '.$e->getMessage().' Was bis dahin gelöscht wurde, bleibt gelöscht. Das Mitglied ist noch in der Liste, das Löschen kann erneut gestartet werden.');
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    public function getSecurityContext(): string
    {
        return MitgliedAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * The list builder hydrates the status enum as an object. The admin list needs the plain
     * value, its translation column adds the prefix.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function statusAsTranslationKey(array $rows): array
    {
        foreach ($rows as &$row) {
            if (($row['status'] ?? null) instanceof MitgliedStatus) {
                $row['status'] = $row['status']->value;
            }
        }

        return $rows;
    }

    /**
     * The list column "Zu prüfen" has the review flag as its field only to be selectable; its value is set here:
     * a text for members whose draft waits for an admin, empty for all others.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function withReviewHint(array $rows): array
    {
        $pending = \array_flip($this->reviewPending->among(\array_values(\array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows))));
        foreach ($rows as &$row) {
            $row['pendingReview'] = isset($pending[(int) ($row['id'] ?? 0)]) ? 'Zu prüfen' : '';
        }

        return $rows;
    }

    private function apply(Mitglied $mitglied, MitgliedPayload $payload): void
    {
        // The status itself is set by MemberPause, together with page and logins
        $mitglied->setMaxSlides($payload->maxSlides)
            ->setMaxSlidesPerMonitor($payload->maxSlidesPerMonitor)
            ->setReviewRequired($payload->reviewRequired);
        $mitglied->touch();
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Mitglied $mitglied): array
    {
        return [
            'id' => $mitglied->getId(),
            'account' => $mitglied->getAccount()->getId(),
            'accountName' => $mitglied->getAccount()->getName(),
            'status' => $mitglied->getStatus()->value,
            'maxSlides' => $mitglied->getMaxSlides(),
            'maxSlidesPerMonitor' => $mitglied->getMaxSlidesPerMonitor(),
            'reviewRequired' => $mitglied->isReviewRequired(),
        ];
    }

    /**
     * Removes the record again after a failed provisioning. The entity manager is closed when the transaction of
     * the provisioner failed on the database, so the delete goes through the connection then.
     */
    private function discard(Mitglied $mitglied, string $table, int $id): void
    {
        if ($this->entityManager->isOpen()) {
            $this->entityManager->remove($mitglied);
            $this->entityManager->flush();

            return;
        }

        $this->entityManager->getConnection()->delete($table, ['id' => $id]);
    }

    private function error(string $message): Response
    {
        return $this->handleView($this->view(['code' => 400, 'message' => $message], 400));
    }
}
