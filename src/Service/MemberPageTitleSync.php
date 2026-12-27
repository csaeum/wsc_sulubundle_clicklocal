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

namespace WSC\SuluClickLocal\Service;

use Sulu\Bundle\ContactBundle\Entity\AccountInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Sulu\Page\Application\Message\ApplyWorkflowTransitionPageMessage;
use Sulu\Page\Application\Message\ModifyPageMessage;
use Sulu\Page\Domain\Repository\PageRepositoryInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\SuluClickLocal\Entity\Mitglied;

/**
 * The title of a member page is the name of the organisation. The member cannot edit the title on the page,
 * so a changed name is carried over here, with the address of the page. Sulu keeps the old address as a redirect.
 * The industries of the organisation are carried over too (issue #92): the member sets them in one place only,
 * "Meine Organisation", and the filter of the overview reads them from the excerpt of the page. The same goes for
 * logo, address, phone and website (issue #134, see pageFields()).
 */
class MemberPageTitleSync
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly PageRepositoryInterface $pages,
        private readonly ContentManagerInterface $contentManager,
        private readonly MemberPageUrl $pageUrl,
        private readonly BranchenTree $branchen,
        private readonly OrganisationProfile $profile,
        private readonly string $locale,
    ) {
    }

    /**
     * The industries now on the draft of the member page (for the comparison with the organisation).
     *
     * @return list<int>|null null when the member has no page
     */
    public function pageIndustryIds(Mitglied $mitglied): ?array
    {
        $uuid = $mitglied->getPageUuid();
        if (null === $uuid) {
            return null;
        }

        $attributes = ['locale' => $this->locale, 'stage' => DimensionContentInterface::STAGE_DRAFT];
        $page = $this->pages->getOneBy(['uuid' => $uuid, 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
        $normalized = $this->contentManager->normalize($this->contentManager->resolve($page, $attributes));
        $industryIds = $this->branchen->industryIds();

        return \array_values(\array_filter(BranchenMerge::idsFrom($normalized['excerptCategories'] ?? []), static fn (int $id): bool => \in_array($id, $industryIds, true)));
    }

    /**
     * The fields of the page that come from the organisation (one place to edit them, "Meine Organisation"): logo, the
     * main address, the first phone number and the first website. Empty values clear the page field.
     *
     * @return array<string, mixed>
     */
    public function pageFields(AccountInterface $account): array
    {
        $address = $this->profile->mainAddress($account);
        $logo = $account->getLogo();
        $phone = $account->getPhones()->first();
        $url = $account->getUrls()->first();
        $street = \trim(($address?->getStreet() ?? '') . ' ' . ($address?->getNumber() ?? ''));

        return [
            'logo' => null === $logo ? null : ['id' => $logo->getId()],
            'street' => '' === $street ? null : $street,
            'postal_code' => $address?->getZip(),
            'city' => $address?->getCity(),
            'phone' => false === $phone ? null : $phone->getPhone(),
            'website' => false === $url ? null : $url->getUrl(),
        ];
    }

    /**
     * The organisation fields as they are now on the draft of the member page (for the comparison with the organisation).
     *
     * @return array<string, mixed>|null null when the member has no page
     */
    public function pageValues(Mitglied $mitglied): ?array
    {
        $uuid = $mitglied->getPageUuid();
        if (null === $uuid) {
            return null;
        }

        $attributes = ['locale' => $this->locale, 'stage' => DimensionContentInterface::STAGE_DRAFT];
        $page = $this->pages->getOneBy(['uuid' => $uuid, 'loadGhost' => true] + $attributes, [PageRepositoryInterface::GROUP_SELECT_PAGE_ADMIN => true]);
        $normalized = $this->contentManager->normalize($this->contentManager->resolve($page, $attributes));

        return \array_intersect_key($normalized, \array_flip(['logo', 'street', 'postal_code', 'city', 'phone', 'website']));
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
        $normalized = $this->contentManager->normalize($this->contentManager->resolve($page, $attributes));
        $template = $normalized['template'] ?? null;
        $name = $mitglied->getAccount()->getName();
        $url = $this->pageUrl->free($name, $this->locale, \is_string($normalized['url'] ?? null) ? $normalized['url'] : null);

        $industryIds = $this->branchen->industryIds();
        $wanted = \array_values($mitglied->getAccount()->getCategories()->map(static fn ($category): int => $category->getId())->toArray());
        $categories = BranchenMerge::merge(BranchenMerge::idsFrom($normalized['excerptCategories'] ?? []), $industryIds, $wanted);

        $data = ['locale' => $this->locale, 'template' => $template, 'title' => $name, 'url' => $url, 'excerptCategories' => $categories]
            + $this->pageFields($mitglied->getAccount());
        // The pin on the member map shows the name (issue #95)
        $oldName = \is_string($normalized['title'] ?? null) ? $normalized['title'] : null;
        if (\is_array($normalized['location'] ?? null)) {
            $data['location'] = LocationTitle::apply($normalized['location'], $name, $oldName);
        }

        $this->messageBus->dispatch(new Envelope(
            new ModifyPageMessage(['uuid' => $uuid], $data),
            [new EnableFlushStamp()],
        ));
        // A paused member has the page offline and a member who needs a review has no right to publish: only the draft changes then
        if ($mitglied->isActive() && !$mitglied->isReviewRequired()) {
            $this->messageBus->dispatch(new Envelope(
                new ApplyWorkflowTransitionPageMessage(['uuid' => $uuid], $this->locale, 'publish'),
                [new EnableFlushStamp()],
            ));
        }
    }
}
