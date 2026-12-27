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
 * Subject and main text of every mail. The defaults live here (one place), an admin can replace them in the settings.
 *
 * The main text stands above the fixed parts of a mail (reason, list, button with link, footer), so the link can
 * never be removed. Placeholders like {organisation} are replaced by PHP with the plain values; the template
 * escapes the result when it prints it. An admin text is never run as a template, so it cannot execute code.
 */
final class MailTexts
{
    public const MAX_SUBJECT = 200;

    public const MAX_TEXT = 3000;

    /**
     * Key = mail template, with a variant after the dot where one template has several cases.
     *
     * @var array<string, array{label: string, subject: string, text: string, placeholders: list<string>}>
     */
    public const CATALOG = [
        'invitation' => [
            'label' => 'Einladung eines neuen Mitglieds',
            'subject' => 'Ihr Zugang zu {organisation}',
            'text' => "für „{organisation}“ wurde ein Zugang zur Verwaltung Ihrer Seite angelegt.\n\nIhr Benutzername ist diese E-Mail-Adresse. Der Link ist begrenzt gültig. Ist er abgelaufen, können Sie auf der Anmeldeseite über „Passwort vergessen“ einen neuen anfordern.\n\nWenn Sie diese Nachricht nicht erwartet haben, können Sie sie ignorieren.",
            'placeholders' => ['organisation'],
        ],
        'password_reset' => [
            'label' => 'Passwort vergessen (Link zum Zurücksetzen)',
            'subject' => 'Passwort zurücksetzen',
            'text' => "Sie haben das Zurücksetzen Ihres Passworts angefordert.\n\nDer Link ist 24 Stunden gültig. Wenn Sie das nicht waren, können Sie diese Nachricht ignorieren, Ihr Passwort bleibt dann unverändert.",
            'placeholders' => [],
        ],
        'slide_result.freigegeben' => [
            'label' => 'Slide freigegeben',
            'subject' => 'Ihre Slide läuft: {titel}',
            'text' => 'Ihre Slide „{titel}“ ({organisation}) wurde geprüft und freigegeben. Sie läuft jetzt auf den gewählten Monitoren.',
            'placeholders' => ['organisation', 'titel'],
        ],
        'slide_result.abgelehnt' => [
            'label' => 'Slide abgelehnt',
            'subject' => 'Ihre Slide wurde abgelehnt: {titel}',
            'text' => 'Ihre Slide „{titel}“ ({organisation}) wurde nach der Prüfung abgelehnt und läuft nicht auf den Monitoren.',
            'placeholders' => ['organisation', 'titel'],
        ],
        'slide_result.gesperrt' => [
            'label' => 'Slide gesperrt',
            'subject' => 'Ihre Slide wurde gesperrt: {titel}',
            'text' => 'Ihre Slide „{titel}“ ({organisation}) wurde gesperrt und läuft nicht mehr auf den Monitoren.',
            'placeholders' => ['organisation', 'titel'],
        ],
        'page_result.freigegeben' => [
            'label' => 'Seite veröffentlicht',
            'subject' => 'Ihre Seite ist veröffentlicht',
            'text' => 'Die Änderungen an Ihrer Seite ({organisation}) wurden geprüft und veröffentlicht. Sie sind jetzt auf der Website zu sehen.',
            'placeholders' => ['organisation'],
        ],
        'page_result.abgelehnt' => [
            'label' => 'Seite nicht veröffentlicht',
            'subject' => 'Ihre Seite wurde nicht veröffentlicht',
            'text' => 'Die Änderungen an Ihrer Seite ({organisation}) wurden geprüft und noch nicht veröffentlicht. Auf der Website bleibt die bisherige Fassung stehen. Ihr Entwurf ist nicht verloren.',
            'placeholders' => ['organisation'],
        ],
        'slide_expired' => [
            'label' => 'Slide abgelaufen',
            'subject' => 'Ihre Slide ist abgelaufen: {titel}',
            'text' => 'Ihre Slide „{titel}“ ({organisation}) ist am {ablauf} Uhr abgelaufen und läuft nicht mehr auf den Monitoren.',
            'placeholders' => ['organisation', 'titel', 'ablauf'],
        ],
        'review' => [
            'label' => 'Prüfung nötig: Seite (an die Admins)',
            'subject' => 'Zu prüfen: Seite von {organisation}',
            'text' => '{organisation} hat die eigene Seite geändert und als Entwurf gespeichert. Das Mitglied braucht eine Freigabe, die Änderung ist noch nicht öffentlich.',
            'placeholders' => ['organisation'],
        ],
        'slide_review' => [
            'label' => 'Prüfung nötig: Slide (an die Admins)',
            'subject' => 'Zu prüfen: Slide von {organisation}',
            'text' => '{organisation} hat eine Slide eingereicht oder geändert. Das Mitglied braucht eine Freigabe, die Slide läuft noch nicht auf den Monitoren.',
            'placeholders' => ['organisation'],
        ],
        'review_summary' => [
            'label' => 'Prüfung nötig: Sammel-Mail (an die Admins)',
            'subject' => 'Zu prüfen: {was} von {anzahl} Mitgliedern',
            'text' => 'in den letzten Minuten ist Neues zur Prüfung eingegangen ({was} von diesen Mitgliedern):',
            'placeholders' => ['was', 'anzahl'],
        ],
        'monitor_outage.einzeln' => [
            'label' => 'Monitor offline: ein Monitor (an die Admins)',
            'subject' => 'Monitor offline: {name}',
            'text' => 'dieser Monitor hat sich seit mehr als 35 Minuten nicht mehr gemeldet und gilt als offline:',
            'placeholders' => ['name'],
        ],
        'monitor_outage.mehrere' => [
            'label' => 'Monitor offline: mehrere Monitore (an die Admins)',
            'subject' => 'Monitore offline: {anzahl} Monitore',
            'text' => 'diese Monitore haben sich seit mehr als 35 Minuten nicht mehr gemeldet und gelten als offline:',
            'placeholders' => ['anzahl'],
        ],
    ];

    public function __construct(private readonly ?MailSettings $settings = null)
    {
    }

    /**
     * The mail template of a key: "slide_result.freigegeben" is rendered by slide_result.html.twig.
     */
    public static function template(string $key): string
    {
        return \explode('.', $key, 2)[0];
    }

    /**
     * Name of a field of the admin form, for example mail_slide_result_freigegeben_subject.
     */
    public static function field(string $key, string $part): string
    {
        return 'mail_' . \str_replace('.', '_', $key) . '_' . $part;
    }

    /**
     * Subject and paragraphs of a mail: the admin text where there is one, else the default.
     *
     * @param array<string, scalar|null> $values the plain value of every placeholder of the key
     *
     * @return array{subject: string, paragraphs: list<string>}
     *
     * @throws \InvalidArgumentException for a key that does not exist
     */
    public function render(string $key, array $values): array
    {
        $entry = self::CATALOG[$key] ?? throw new \InvalidArgumentException(\sprintf('Unbekannte Mail "%s".', $key));
        $own = $this->settings?->texts()[$key] ?? [];
        $subject = \trim((string) ($own['subject'] ?? ''));
        $text = \trim((string) ($own['text'] ?? ''));

        $replace = [];
        foreach ($entry['placeholders'] as $name) {
            $replace['{' . $name . '}'] = (string) ($values[$name] ?? '');
        }
        $subject = \strtr('' !== $subject ? $subject : $entry['subject'], $replace);
        $text = \strtr('' !== $text ? $text : $entry['text'], $replace);

        // One line only: a line break in a subject would add a header
        $subject = (string) \preg_replace('/\s+/u', ' ', $subject);
        $paragraphs = \preg_split('/\n{2,}/', \str_replace(["\r\n", "\r"], "\n", $text)) ?: [];
        $paragraphs = \array_values(\array_filter(\array_map('trim', $paragraphs), static fn (string $p): bool => '' !== $p));

        return ['subject' => \trim($subject), 'paragraphs' => $paragraphs];
    }

    /**
     * Checks what an admin typed: the keys, the length and the placeholders. An empty entry is dropped (default).
     *
     * @param array<string, mixed> $input the flat fields of the admin form, see field()
     *
     * @return array<string, array{subject?: string, text?: string}>
     *
     * @throws \InvalidArgumentException with a message for the admin user
     */
    public static function fromForm(array $input): array
    {
        $texts = [];
        foreach (self::CATALOG as $key => $entry) {
            foreach (['subject' => self::MAX_SUBJECT, 'text' => self::MAX_TEXT] as $part => $max) {
                $value = $input[self::field($key, $part)] ?? '';
                $value = \is_string($value) ? \trim(\str_replace("\r\n", "\n", $value)) : '';
                if ('' === $value) {
                    continue;
                }
                $label = $entry['label'] . ' (' . ('subject' === $part ? 'Betreff' : 'Text') . ')';
                if (\mb_strlen($value) > $max) {
                    throw new \InvalidArgumentException(\sprintf('%s: höchstens %d Zeichen.', $label, $max));
                }
                \preg_match_all('/\{([^{}]*)\}/', $value, $found);
                foreach ($found[1] as $name) {
                    if (!\in_array($name, $entry['placeholders'], true)) {
                        throw new \InvalidArgumentException(\sprintf('%s: der Platzhalter {%s} ist hier nicht möglich. Erlaubt: %s.', $label, $name, self::placeholderList($key)));
                    }
                }
                $texts[$key][$part] = $value;
            }
        }

        return $texts;
    }

    /**
     * The placeholders of a key as shown to the admin: "{organisation}, {titel}".
     */
    public static function placeholderList(string $key): string
    {
        return \implode(', ', \array_map(static fn (string $name): string => '{' . $name . '}', self::CATALOG[$key]['placeholders'] ?? []));
    }
}
