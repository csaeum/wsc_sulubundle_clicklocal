/*
 * This file is part of WSC Sulu ClickLocal Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

// Entry point of the admin UI: the toolbar button "Handbuch" that opens the matching chapter of the manual.
// Written against Sulu 3.0.13 (AbstractFormToolbarAction, AbstractListToolbarAction).
import {
    AbstractFormToolbarAction,
    AbstractListToolbarAction,
    formToolbarActionRegistry,
    listToolbarActionRegistry,
} from 'sulu-admin-bundle/views';
import {translate} from 'sulu-admin-bundle/utils';

// The address comes from PHP (HandbookLinks), only a plain http(s) address is opened
function openHandbook(options) {
    const url = options.url;
    if (typeof url !== 'string' || !/^https?:\/\//.test(url)) {
        return;
    }

    window.open(url, '_blank', 'noopener,noreferrer');
}

function buttonConfig(options) {
    return {
        type: 'button',
        icon: 'su-document',
        label: translate('wsc_clicklocal.handbook'),
        onClick: () => openHandbook(options),
    };
}

class HandbookFormToolbarAction extends AbstractFormToolbarAction {
    getToolbarItemConfig() {
        return buttonConfig(this.options);
    }
}

class HandbookListToolbarAction extends AbstractListToolbarAction {
    getToolbarItemConfig() {
        return buttonConfig(this.options);
    }
}

// Names match HandbookLinks::ACTION
formToolbarActionRegistry.add('wsc_clicklocal.handbook', HandbookFormToolbarAction);
listToolbarActionRegistry.add('wsc_clicklocal.handbook', HandbookListToolbarAction);
