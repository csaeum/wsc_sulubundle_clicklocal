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

namespace WSC\SuluSchaufenster\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SuluSchaufenster\Service\MemberCsvReader;

final class MemberCsvReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @\unlink($file);
        }
    }

    public function testReadsSemicolonFileWithBomAndQuotes(): void
    {
        $records = (new MemberCsvReader())->read($this->file("\xEF\xBB\xBFName;E-Mail;Vorname;Nachname;Branche\r\n\"Müller; Söhne\";info@mueller.de;Anna;Müller;Bäckerei|Café\r\n"));

        self::assertCount(1, $records);
        self::assertSame(2, $records[0]->line);
        self::assertSame('Müller; Söhne', $records[0]->get('name'));
        self::assertSame('info@mueller.de', $records[0]->get('email'));
        self::assertSame('Bäckerei|Café', $records[0]->get('branche'));
    }

    public function testFirmennameMakesNameTheLastName(): void
    {
        $records = (new MemberCsvReader())->read($this->file("Firmenname;Name;Vorname;E-Mail\nBlumen Berta;Blume;Berta;berta@example.com\n"));

        self::assertSame('Blumen Berta', $records[0]->get('name'));
        self::assertSame('Blume', $records[0]->get('nachname'));
        self::assertSame('Berta', $records[0]->get('vorname'));
        self::assertSame('berta@example.com', $records[0]->get('email'));
    }

    public function testDetectsComma(): void
    {
        $records = (new MemberCsvReader())->read($this->file("name,email,vorname,nachname\nBlumen,b@example.com,Berta,Blume\n"));

        self::assertSame('Blumen', $records[0]->get('name'));
        self::assertSame('', $records[0]->get('branche'));
    }

    public function testBlankLinesAreSkippedButLineNumbersStayTrue(): void
    {
        $records = (new MemberCsvReader())->read($this->file("name;email;vorname;nachname\n\nA;a@example.com;A;A\n\nB;b@example.com;B;B\n"));

        self::assertSame([3, 5], [$records[0]->line, $records[1]->line]);
    }

    public function testExtraCellsAreMarked(): void
    {
        $records = (new MemberCsvReader())->read($this->file("name;email;vorname;nachname\nA;a@example.com;A;A;zuviel\n"));

        self::assertArrayHasKey('_extra', $records[0]->fields);
    }

    public function testMissingCellsAreEmpty(): void
    {
        $records = (new MemberCsvReader())->read($this->file("name;email;vorname;nachname\nA;a@example.com\n"));

        self::assertSame('', $records[0]->get('nachname'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenFiles(): iterable
    {
        yield 'empty' => ['', 'leer'];
        yield 'missing columns' => ["name;email\nA;a@example.com\n", 'fehlen die Spalten: vorname, nachname'];
        yield 'duplicate column' => ["name;email;vorname;nachname;name\n", 'doppelt'];
        yield 'not utf-8' => ["name;email;vorname;nachname\nM\xFCller;a@example.com;A;A\n", 'UTF-8'];
    }

    #[DataProvider('brokenFiles')]
    public function testBrokenFilesAreRejectedWithAMessage(string $content, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new MemberCsvReader())->read($this->file($content));
    }

    public function testMissingFileIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new MemberCsvReader())->read('/nicht/da.csv');
    }

    public function testTooManyRowsAreRejected(): void
    {
        $content = "name;email;vorname;nachname\n".\str_repeat("A;a@example.com;A;A\n", MemberCsvReader::MAX_ROWS + 1);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Zu viele Zeilen');

        (new MemberCsvReader())->read($this->file($content));
    }

    private function file(string $content): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'csv');
        \file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }
}
