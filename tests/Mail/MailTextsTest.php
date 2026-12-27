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

namespace WSC\SuluClickLocal\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluClickLocal\Mail\MailSettings;
use WSC\SuluClickLocal\Mail\MailTexts;

final class MailTextsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function keys(): iterable
    {
        foreach (\array_keys(MailTexts::CATALOG) as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('keys')]
    public function testEveryDefaultUsesOnlyItsOwnPlaceholders(string $key): void
    {
        $entry = MailTexts::CATALOG[$key];
        // A mail without placeholders (password_reset) has nothing to assert in the loop below
        $this->addToAssertionCount(1);

        foreach ([$entry['subject'], $entry['text']] as $text) {
            \preg_match_all('/\{([^{}]*)\}/', $text, $found);
            foreach ($found[1] as $name) {
                $this->assertContains($name, $entry['placeholders'], $key . ': ' . $name);
            }
        }
    }

    public function testWithoutSettingsTheDefaultsApplyAndPlaceholdersAreReplaced(): void
    {
        $out = (new MailTexts())->render('slide_result.abgelehnt', ['organisation' => 'Blumen Rosa', 'titel' => 'Sommer']);

        $this->assertSame('Ihre Slide wurde abgelehnt: Sommer', $out['subject']);
        $this->assertSame(['Ihre Slide „Sommer“ (Blumen Rosa) wurde nach der Prüfung abgelehnt und läuft nicht auf den Monitoren.'], $out['paragraphs']);
    }

    public function testInvitationDefaultHasThreeParagraphs(): void
    {
        $out = (new MailTexts())->render('invitation', ['organisation' => 'Blumen Rosa']);

        $this->assertSame('Ihr Zugang zu Blumen Rosa', $out['subject']);
        $this->assertCount(3, $out['paragraphs']);
    }

    public function testAdminTextReplacesTheDefaultPerPart(): void
    {
        $texts = new MailTexts($this->settings(['slide_expired' => ['subject' => 'Vorbei: {titel}']]));
        $out = $texts->render('slide_expired', ['organisation' => 'O', 'titel' => 'T', 'ablauf' => '1.1.']);

        $this->assertSame('Vorbei: T', $out['subject']);
        // Only the subject was changed, the text is still the default
        $this->assertStringContainsString('ist am 1.1. Uhr abgelaufen', $out['paragraphs'][0]);
    }

    public function testParagraphsAreSplitAtBlankLinesAndEmptyOnesDropped(): void
    {
        $texts = new MailTexts($this->settings(['review' => ['text' => "Eins\r\nzwei\r\n\r\n\r\n\r\nDrei {organisation}\n\n   \n"]]));

        $this->assertSame(["Eins\nzwei", 'Drei X'], $texts->render('review', ['organisation' => 'X'])['paragraphs']);
    }

    public function testLineBreakInTheSubjectIsRemoved(): void
    {
        $texts = new MailTexts($this->settings(['review' => ['subject' => "Hallo\r\nBcc: boese@example.org"]]));

        $this->assertSame('Hallo Bcc: boese@example.org', $texts->render('review', ['organisation' => 'X'])['subject']);
    }

    public function testValuesAreNotInterpretedAsPlaceholdersOrTemplates(): void
    {
        $texts = new MailTexts($this->settings(['review' => ['text' => '{organisation} ruft an']]));
        $out = $texts->render('review', ['organisation' => '{{ 7*7 }} {titel}']);

        $this->assertSame(['{{ 7*7 }} {titel} ruft an'], $out['paragraphs']);
    }

    public function testUnknownKeyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new MailTexts())->render('gibt-es-nicht', []);
    }

    public function testFormFieldsBecomeTextsAndEmptyOnesAreDropped(): void
    {
        $texts = MailTexts::fromForm([
            MailTexts::field('slide_result.freigegeben', 'subject') => ' Läuft: {titel} ',
            MailTexts::field('slide_result.freigegeben', 'text') => '',
            MailTexts::field('review', 'text') => "Neu von {organisation}\r\nbitte prüfen",
            MailTexts::field('invitation', 'subject') => null,
            'unbekannt' => 'wird ignoriert',
        ]);

        $this->assertSame([
            'slide_result.freigegeben' => ['subject' => 'Läuft: {titel}'],
            'review' => ['text' => "Neu von {organisation}\nbitte prüfen"],
        ], $texts);
    }

    public function testUnknownPlaceholderIsRefusedWithTheAllowedOnes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('{ablauf}');
        MailTexts::fromForm([MailTexts::field('review', 'text') => 'Am {ablauf} war etwas']);
    }

    public function testTooLongTextIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MailTexts::fromForm([MailTexts::field('review', 'subject') => \str_repeat('a', MailTexts::MAX_SUBJECT + 1)]);
    }

    public function testFieldNamesAndTemplates(): void
    {
        $this->assertSame('mail_slide_result_freigegeben_text', MailTexts::field('slide_result.freigegeben', 'text'));
        $this->assertSame('slide_result', MailTexts::template('slide_result.freigegeben'));
        $this->assertSame('review', MailTexts::template('review'));
        $this->assertSame('{organisation}, {titel}', MailTexts::placeholderList('slide_result.gesperrt'));
    }

    /**
     * @param array<string, array{subject?: string, text?: string}> $texts
     */
    private function settings(array $texts): MailSettings
    {
        return new class ($texts) implements MailSettings {
            /**
             * @param array<string, array{subject?: string, text?: string}> $texts
             */
            public function __construct(private readonly array $texts)
            {
            }

            public function texts(): array
            {
                return $this->texts;
            }

            public function brandName(): string
            {
                return '';
            }

            public function logoUrl(): string
            {
                return '';
            }

            public function color(): string
            {
                return '';
            }

            public function websiteUrl(): string
            {
                return '';
            }
        };
    }
}
