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

namespace WSC\SuluClickLocal\Mail;

/**
 * What an admin has set for the mails of one installation. An empty value means "not set here": then the default
 * of the code (texts) or the parameter of the project (brand) applies. The mail classes only know this interface,
 * so they stay free of the settings table and could move into a bundle of their own.
 */
interface MailSettings
{
    /**
     * @return array<string, array{subject?: string, text?: string}> the texts by key of MailTexts::CATALOG
     */
    public function texts(): array;

    public function brandName(): string;

    /**
     * Full http(s) address of the logo, '' when none is set or the file is no picture.
     */
    public function logoUrl(): string;

    public function color(): string;

    public function websiteUrl(): string;
}
