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

namespace WSC\SuluClickLocal\Admin;

use Sulu\Bundle\AdminBundle\Admin\View\ToolbarAction;

/**
 * The toolbar button "Handbuch" of the member admin (issue #136): it opens the matching chapter of the manual in a
 * new tab. The base address is a setting of the installation, empty means no button.
 */
final class HandbookLinks
{
    /** Name of the toolbar action, registered in Resources/js/index.js */
    public const ACTION = 'wsc_clicklocal.handbook';

    public const ORGANISATION = 'mitglieder/meine-organisation';

    public const PAGE = 'mitglieder/meine-seite';

    public const SLIDES = 'mitglieder/meine-slides';

    public const REQUESTS = 'mitglieder/meine-anfragen';

    /** The media have no chapter of their own: they are described in the chapter about the page */
    public const MEDIA = 'mitglieder/meine-seite#bilder';

    public function __construct(private readonly string $baseUrl)
    {
    }

    /**
     * The toolbar action for a chapter, or null when no manual is set up (or the address is not http/https).
     *
     * @param string $chapter one of the constants of this class
     */
    public function action(string $chapter): ?ToolbarAction
    {
        $base = \rtrim(\trim($this->baseUrl), '/');
        if (1 !== \preg_match('#^https?://[^\s"\'<>]+$#', $base)) {
            return null;
        }

        return new ToolbarAction(self::ACTION, ['url' => $base . '/' . $chapter]);
    }
}
