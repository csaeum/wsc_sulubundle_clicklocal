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

namespace WSC\SuluSchaufenster\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SuluSchaufenster\Entity\Mitglied;

/**
 * Lets the template of a member page show the contact form of that member, without the member (or the page)
 * choosing a form: `wsc_schaufenster_contact_form_id(resource.uuid)` returns the id for the form bundle, or null.
 */
final class MemberFormExtension extends AbstractExtension
{
    /** @var array<string, int|null> */
    private array $known = [];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('wsc_schaufenster_contact_form_id', $this->contactFormId(...))];
    }

    public function contactFormId(?string $pageUuid): ?int
    {
        if (null === $pageUuid || '' === $pageUuid) {
            return null;
        }

        if (!\array_key_exists($pageUuid, $this->known)) {
            $mitglied = $this->entityManager->getRepository(Mitglied::class)->findOneBy(['pageUuid' => $pageUuid]);
            $this->known[$pageUuid] = $mitglied instanceof Mitglied ? $mitglied->getFormId() : null;
        }

        return $this->known[$pageUuid];
    }
}
