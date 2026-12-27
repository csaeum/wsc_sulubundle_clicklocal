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

namespace WSC\SuluClickLocal\Dto;

/**
 * A bank account of the organisation, only for the member and the admins. "public" in the form data is ignored on
 * purpose: Sulu never checks that flag, so every account is stored as not public.
 */
final readonly class BankAccountData
{
    public function __construct(
        public ?int $id,
        public string $iban,
        public ?string $bic,
        public ?string $bankName,
    ) {
    }

    /**
     * @param array<mixed> $data one card of the form
     *
     * @throws \InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $iban = FieldCheck::text($data['iban'] ?? null, 'IBAN', 60);
        if (null === $iban) {
            throw new \InvalidArgumentException('IBAN: bitte eine IBAN angeben.');
        }

        $bic = FieldCheck::text($data['bic'] ?? null, 'BIC', 20);
        if (null !== $bic) {
            $bic = \strtoupper(\str_replace(' ', '', $bic));
            if (1 !== \preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
                throw new \InvalidArgumentException('BIC: bitte eine gültige BIC angeben.');
            }
        }

        return new self(
            FieldCheck::optionalId($data['id'] ?? null, 'Bankkonto'),
            Iban::normalize($iban),
            $bic,
            FieldCheck::text($data['bankName'] ?? null, 'Bank', 150),
        );
    }
}
