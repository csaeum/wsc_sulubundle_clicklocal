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

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `wsc_clicklocal_mail_brand()` gives the mail templates the brand (name, logo, colour, links). The templates call it
 * themselves, so the form bundle, which renders its own templates, gets header and footer as well.
 */
final class MailBrandExtension extends AbstractExtension
{
    public function __construct(private readonly MailBrand $brand)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('wsc_clicklocal_mail_brand', $this->brand->toArray(...))];
    }
}
