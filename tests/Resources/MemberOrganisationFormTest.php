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

namespace WSC\SuluClickLocal\Tests\Resources;

use PHPUnit\Framework\TestCase;

/**
 * "Meine Organisation" is the standard form of Sulu for an organisation, except for a few fields (issue #134).
 */
final class MemberOrganisationFormTest extends TestCase
{
    private const FORM = __DIR__ . '/../../src/Resources/config/forms/wsc_clicklocal_meine_organisation.xml';

    public function testStandardFieldsOfSuluAreThere(): void
    {
        $names = $this->propertyNames();

        foreach (['name', 'logo', 'contactDetails', 'addresses', 'bankAccounts', 'categories'] as $name) {
            $this->assertContains($name, $names, $name);
        }
    }

    public function testLeftOutFieldsAreNotInTheForm(): void
    {
        $names = $this->propertyNames();

        // parent company, corporation, UID, note, main contact (would list the people of other members), tags
        foreach (['parent', 'corporation', 'uid', 'note', 'notes', 'mainContact', 'tags'] as $name) {
            $this->assertNotContains($name, $names, $name);
        }
    }

    public function testFieldTypesAreTheOnesOfSulu(): void
    {
        $xml = $this->xml();

        $this->assertSame('contact_details', (string) ($xml->xpath('//t:property[@name="contactDetails"]/@type')[0] ?? ''));
        $this->assertSame('addresses', (string) ($xml->xpath('//t:property[@name="addresses"]/@type')[0] ?? ''));
        $this->assertSame('bankAccounts', (string) ($xml->xpath('//t:property[@name="bankAccounts"]/@type')[0] ?? ''));
    }

    /**
     * @return list<string>
     */
    private function propertyNames(): array
    {
        return \array_values(\array_map(static fn (\SimpleXMLElement $name): string => (string) $name, $this->xml()->xpath('//t:property/@name') ?: []));
    }

    private function xml(): \SimpleXMLElement
    {
        $xml = \simplexml_load_file(self::FORM);
        $this->assertInstanceOf(\SimpleXMLElement::class, $xml);
        $xml->registerXPathNamespace('t', 'http://schemas.sulu.io/template/template');

        return $xml;
    }
}
