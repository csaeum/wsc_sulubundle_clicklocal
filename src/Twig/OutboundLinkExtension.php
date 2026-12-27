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

namespace WSC\SuluClickLocal\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SuluClickLocal\Service\OutboundLinks;

/**
 * `wsc_clicklocal_outbound(url)` gives the templates of the member pages the URL with the utm parameters (issue #138).
 */
final class OutboundLinkExtension extends AbstractExtension
{
    public function __construct(private readonly OutboundLinks $links)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('wsc_clicklocal_outbound', $this->links->tag(...))];
    }
}
