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

namespace WSC\SuluSchaufenster\Form;

use WSC\SuluSchaufenster\Service\GeneralSettings;

/**
 * Time check against spam bots: the form carries a signed time stamp from the moment it was built, and a
 * submission that comes in sooner than a human could fill it in, or without a valid stamp, is refused.
 *
 * Limit: a page that is served from the HTTP cache carries the stamp of the moment the cache was filled, so it
 * looks old. The check then only catches bots that post without loading the page, which is still the common case.
 */
class FormTimeCheck
{
    public function __construct(
        private readonly string $secret,
        private readonly GeneralSettings $settings,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->settings->formMinSeconds() > 0;
    }

    public function token(int $now): string
    {
        return $now . '.' . $this->signature($now);
    }

    public function isAcceptable(mixed $token, int $now): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }
        if (!\is_string($token) || 1 !== \preg_match('/^(\d{1,12})\.([a-f0-9]{64})$/', $token, $match)) {
            return false;
        }

        $issued = (int) $match[1];

        return \hash_equals($this->signature($issued), $match[2]) && $now - $issued >= $this->settings->formMinSeconds();
    }

    private function signature(int $issued): string
    {
        return \hash_hmac('sha256', 'wsc-schaufenster-form-time|' . $issued, $this->secret);
    }
}
