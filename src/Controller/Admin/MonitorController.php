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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use WSC\SuluClickLocal\Admin\MonitorAdmin;
use WSC\SuluClickLocal\Dto\MonitorPayload;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Service\MonitorStatus;

/**
 * Admin API of the monitor list and form. Only for users with the security context of MonitorAdmin.
 */
final class MonitorController extends AbstractRestController implements SecuredControllerInterface
{
    public function __construct(
        ViewHandlerInterface $viewHandler,
        private readonly EntityManagerInterface $entityManager,
        private readonly RestHelperInterface $restHelper,
        private readonly FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private readonly DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private readonly MonitorStatus $status,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct($viewHandler);
    }

    public function cgetAction(Request $request): Response
    {
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(Monitor::RESOURCE_KEY);
        $listBuilder = $this->listBuilderFactory->create(Monitor::class);
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors ?? []);

        return $this->handleView($this->view(new PaginatedRepresentation(
            $this->withStatus($this->withOrientationValue($listBuilder->execute())),
            Monitor::RESOURCE_KEY,
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            (int) $listBuilder->count(),
        )));
    }

    public function getAction(int $id): Response
    {
        $monitor = $this->entityManager->find(Monitor::class, $id);

        return null === $monitor ? $this->notFound() : $this->handleView($this->view($this->toArray($monitor)));
    }

    public function postAction(Request $request): Response
    {
        return $this->save(new Monitor(), $request);
    }

    public function putAction(Request $request, int $id): Response
    {
        $monitor = $this->entityManager->find(Monitor::class, $id);

        return null === $monitor ? $this->notFound() : $this->save($monitor, $request);
    }

    public function deleteAction(int $id): Response
    {
        $monitor = $this->entityManager->find(Monitor::class, $id);
        if (null === $monitor) {
            return $this->notFound();
        }

        $this->entityManager->remove($monitor);
        $this->entityManager->flush();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    public function getSecurityContext(): string
    {
        return MonitorAdmin::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function save(Monitor $monitor, Request $request): Response
    {
        try {
            $payload = MonitorPayload::fromArray($request->getPayload()->all());
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage());
        }

        $other = $this->entityManager->getRepository(Monitor::class)->findOneBy(['identifier' => $payload->identifier]);
        if (null !== $other && $other !== $monitor) {
            return $this->error('Diese Kennung gibt es schon.');
        }

        $monitor->apply(
            $payload->name,
            $payload->identifier,
            $payload->intervalSeconds,
            $payload->orientation,
            $payload->width,
            $payload->height,
            $payload->maxSlidesPerMember,
            $payload->active,
        );
        $monitor->applyLogoPosition($payload->logoPosition);

        try {
            $this->entityManager->persist($monitor);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->error('Diese Kennung gibt es schon.');
        }

        return $this->handleView($this->view($this->toArray($monitor)));
    }

    /**
     * The list builder hydrates the orientation enum as an object, the list needs the plain value.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function withOrientationValue(array $rows): array
    {
        foreach ($rows as &$row) {
            if (($row['orientation'] ?? null) instanceof \BackedEnum) {
                $row['orientation'] = $row['orientation']->value;
            }
        }

        return $rows;
    }

    /**
     * Adds the text of the column "Status": online, offline since X, never seen or paused. It is worked out from the
     * monitors themselves, because the columns "active" and "last seen" may be hidden in the list.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function withStatus(array $rows): array
    {
        $ids = \array_values(\array_filter(\array_map(static fn (array $row): mixed => $row['id'] ?? null, $rows)));
        $monitors = [];
        foreach ($this->entityManager->getRepository(Monitor::class)->findBy(['id' => $ids]) as $monitor) {
            $monitors[$monitor->getId()] = $monitor;
        }

        $now = new \DateTimeImmutable();
        foreach ($rows as &$row) {
            $monitor = $monitors[$row['id'] ?? 0] ?? null;
            $row['status'] = null === $monitor ? '' : $this->statusText($monitor, $now);
        }

        return $rows;
    }

    private function statusText(Monitor $monitor, \DateTimeImmutable $now): string
    {
        $status = $this->status->of($monitor->getLastSeenAt(), $monitor->isActive(), $now);
        if (MonitorStatus::OFFLINE === $status['state']) {
            return $this->translator->trans('wsc_clicklocal.monitor.status_offline', ['%time%' => $this->status->duration((int) $status['offlineSeconds'])], 'admin');
        }

        return $this->translator->trans('wsc_clicklocal.monitor.status_' . $status['state'], [], 'admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Monitor $monitor): array
    {
        return [
            'id' => $monitor->getId(),
            'name' => $monitor->getName(),
            'identifier' => $monitor->getIdentifier(),
            'intervalSeconds' => $monitor->getIntervalSeconds(),
            'orientation' => $monitor->getOrientation()->value,
            'width' => $monitor->getWidth(),
            'height' => $monitor->getHeight(),
            'maxSlidesPerMember' => $monitor->getMaxSlidesPerMember(),
            'active' => $monitor->isActive(),
            'logoPosition' => $monitor->getLogoPosition()->value,
            'lastSeenAt' => $monitor->getLastSeenAt()?->format(\DATE_ATOM),
            'status' => $this->statusText($monitor, new \DateTimeImmutable()),
            'recommendedSize' => $monitor->recommendedSize(),
            'minimumSize' => $monitor->minimumSize(),
        ];
    }

    private function notFound(): Response
    {
        return $this->handleView($this->view(['code' => 404, 'message' => 'Monitor nicht gefunden.'], 404));
    }

    private function error(string $message): Response
    {
        return $this->handleView($this->view(['code' => 400, 'message' => $message], 400));
    }
}
