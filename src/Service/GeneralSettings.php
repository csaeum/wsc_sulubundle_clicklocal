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

use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use WSC\SuluClickLocal\Dto\EinstellungenPayload;
use WSC\SuluClickLocal\Entity\Einstellungen;
use WSC\SuluClickLocal\Entity\Mitglied;
use WSC\SuluClickLocal\Entity\Monitor;
use WSC\SuluClickLocal\Mail\MailTexts;

/**
 * The effective values of the installation. Order: the member's own value, then the general setting in the admin,
 * then the fixed default. A change of the general value therefore reaches every member without an own value at
 * once, and a member's own value stays as it is.
 *
 * Without the settings table (migration not run yet) the defaults apply and nothing fails: the public forms
 * ask for the minimum time on every page view.
 */
class GeneralSettings
{
    public const DEFAULT_MAX_SLIDES = 100;

    public const DEFAULT_MAX_SLIDES_PER_MONITOR = 5;

    private ?Einstellungen $row = null;

    private bool $loaded = false;

    /**
     * @param int $defaultRetentionDays installation default (parameter) when the admin set nothing, 0 = never delete
     * @param int $defaultMinSeconds    installation default (parameter) when the admin set nothing, 0 = no time check
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly int $defaultRetentionDays,
        private readonly int $defaultMinSeconds,
    ) {
    }

    /**
     * Quota X: slides a member may upload in total.
     */
    public function maxSlides(Mitglied $mitglied): int
    {
        return $mitglied->getMaxSlides() ?? $this->row()?->getMaxSlides() ?? self::DEFAULT_MAX_SLIDES;
    }

    /**
     * Quota Y: slides a member may show on one monitor at the same time. The member's own value goes first (a
     * member who got more keeps it on every monitor), then the value of the monitor, then the general value.
     */
    public function maxSlidesPerMonitor(Mitglied $mitglied, ?Monitor $monitor = null): int
    {
        return $mitglied->getMaxSlidesPerMonitor()
            ?? $monitor?->getMaxSlidesPerMember()
            ?? $this->row()?->getMaxSlidesPerMonitor()
            ?? self::DEFAULT_MAX_SLIDES_PER_MONITOR;
    }

    /**
     * Whether a slide of this member must be approved by an admin before it runs: the general setting or the
     * member's own flag, one of them is enough.
     */
    public function slideReviewRequired(Mitglied $mitglied): bool
    {
        return $mitglied->isReviewRequired() || ($this->row()?->isSlideReviewRequired() ?? false);
    }

    public function entryRetentionDays(): int
    {
        return $this->row()?->getEntryRetentionDays() ?? $this->defaultRetentionDays;
    }

    public function formMinSeconds(): int
    {
        return $this->row()?->getFormMinSeconds() ?? $this->defaultMinSeconds;
    }

    /**
     * @return array<string, array{subject?: string, text?: string}> the mail texts the admin changed
     */
    public function mailTexts(): array
    {
        return $this->row()?->getMailTexts() ?? [];
    }

    public function mailName(): ?string
    {
        return $this->row()?->getMailName();
    }

    public function mailLogoId(): ?int
    {
        return $this->row()?->getMailLogoId();
    }

    public function mailColor(): ?string
    {
        return $this->row()?->getMailColor();
    }

    public function mailWebsite(): ?string
    {
        return $this->row()?->getMailWebsite();
    }

    /**
     * Picture of the media library shown as logo on the monitors, null = no logo.
     */
    public function siteLogoId(): ?int
    {
        return $this->row()?->getSiteLogoId();
    }

    /**
     * Values of the utm parameters on the outgoing links of the member pages (issue #138). Null = the default applies.
     *
     * @return array{source: string|null, medium: string|null, campaign: string|null}
     */
    public function utmSettings(): array
    {
        $row = $this->row();

        return [
            'source' => $row?->getUtmSource(),
            'medium' => $row?->getUtmMedium(),
            'campaign' => $row?->getUtmCampaign(),
        ];
    }

    /**
     * What the admin form shows: only what is set in the settings, an empty field means "default".
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $row = $this->row();
        $mail = [];
        foreach (\array_keys(MailTexts::CATALOG) as $key) {
            $own = $row?->getMailTexts()[$key] ?? [];
            $mail[MailTexts::field($key, 'subject')] = $own['subject'] ?? '';
            $mail[MailTexts::field($key, 'text')] = $own['text'] ?? '';
        }

        return $mail + [
            'id' => 'allgemein',
            'mailName' => $row?->getMailName(),
            'mailLogo' => null === $row?->getMailLogoId() ? null : ['id' => $row->getMailLogoId()],
            'mailColor' => $row?->getMailColor(),
            'mailWebsite' => $row?->getMailWebsite(),
            'testMail' => '',
            'siteLogo' => null === $row?->getSiteLogoId() ? null : ['id' => $row->getSiteLogoId()],
            'maxSlides' => $row?->getMaxSlides(),
            'maxSlidesPerMonitor' => $row?->getMaxSlidesPerMonitor(),
            'entryRetentionDays' => $row?->getEntryRetentionDays(),
            'formMinSeconds' => $row?->getFormMinSeconds(),
            'slideReviewRequired' => $row?->isSlideReviewRequired() ?? false,
            'utmSource' => $row?->getUtmSource(),
            'utmMedium' => $row?->getUtmMedium(),
            'utmCampaign' => $row?->getUtmCampaign(),
        ];
    }

    /**
     * @param bool $mailAllowed whether the user may change the mail texts and the brand; without the right those
     *                          fields of the payload are ignored and the saved values stay
     *
     * @throws \RuntimeException when the migration was not run yet
     */
    public function save(EinstellungenPayload $payload, bool $mailAllowed = true): void
    {
        $row = $this->row() ?? new Einstellungen();
        $row->apply($payload->maxSlides, $payload->maxSlidesPerMonitor, $payload->entryRetentionDays, $payload->formMinSeconds, $payload->slideReviewRequired);
        $row->applySiteLogo($payload->siteLogoId);
        $row->applyUtm($payload->utmSource, $payload->utmMedium, $payload->utmCampaign);
        if ($mailAllowed) {
            $row->applyMail($payload->mailTexts, $payload->mailName, $payload->mailLogoId, $payload->mailColor, $payload->mailWebsite);
        }
        try {
            $this->entityManager->persist($row);
            $this->entityManager->flush();
        } catch (TableNotFoundException|InvalidFieldNameException) {
            throw new \RuntimeException('Die Tabelle für die Einstellungen ist nicht auf dem neuesten Stand. Bitte zuerst die Migration des ClickLocal-Bundles ausführen (doctrine:migrations:migrate).');
        }
        $this->row = $row;
        $this->loaded = true;
    }

    private function row(): ?Einstellungen
    {
        if (!$this->loaded) {
            try {
                $this->row = $this->entityManager->find(Einstellungen::class, Einstellungen::ID);
            } catch (TableNotFoundException|InvalidFieldNameException) {
                // Table or a new column is missing: the migration was not run yet
                $this->row = null;

                // Not cached as loaded for good: after the migration the next request sees the table
                return null;
            }
            $this->loaded = true;
        }

        return $this->row;
    }
}
