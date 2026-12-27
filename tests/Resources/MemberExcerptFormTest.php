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
use WSC\SuluClickLocal\Admin\MeineSeiteAdmin;

/**
 * The excerpt tab of members has the industries locked (issue #135). The form must not carry the tag of Sulu's
 * excerpt forms, otherwise Sulu would merge it into the excerpt tab of everyone.
 */
final class MemberExcerptFormTest extends TestCase
{
    private const FORM = __DIR__ . '/../../src/Resources/config/forms/wsc_clicklocal_meine_seite_excerpt.xml';

    public function testFormKeyMatchesTheAdminConstant(): void
    {
        $xml = $this->form();
        $xml->registerXPathNamespace('t', 'http://schemas.sulu.io/template/template');

        $this->assertSame(MeineSeiteAdmin::EXCERPT_FORM_KEY, (string) $this->first($xml, '//t:key'));
    }

    public function testIndustriesAreLockedForMembers(): void
    {
        $xml = $this->form();
        $xml->registerXPathNamespace('t', 'http://schemas.sulu.io/template/template');

        $property = $this->first($xml, '//t:property[@name="excerptCategories"]');
        $this->assertSame('_member', (string) $property['disabledCondition']);
        $this->assertSame('branchen', (string) $this->first($xml, '//t:property[@name="excerptCategories"]//t:param[@name="rootKey"]/@value'));
    }

    public function testFormIsNotMergedIntoSulusExcerptTab(): void
    {
        $xml = $this->form();
        $xml->registerXPathNamespace('t', 'http://schemas.sulu.io/template/template');

        $this->assertSame([], $xml->xpath('//t:tag[@name="sulu_content.content_excerpt_form"]'));
    }

    public function testAllOtherExcerptFieldsOfSuluAreKept(): void
    {
        $xml = $this->form();
        $xml->registerXPathNamespace('t', 'http://schemas.sulu.io/template/template');

        foreach (['excerpt/title', 'excerpt/more', 'excerpt/description', 'excerpt/icon', 'excerpt/image', 'excerptTags'] as $name) {
            $this->assertNotEmpty($xml->xpath(\sprintf('//t:property[@name="%s"]', $name)), $name);
        }
    }

    private function first(\SimpleXMLElement $xml, string $path): \SimpleXMLElement
    {
        $found = $xml->xpath($path);
        $this->assertIsArray($found);
        $this->assertNotEmpty($found, $path);

        return $found[0];
    }

    private function form(): \SimpleXMLElement
    {
        $xml = \simplexml_load_file(self::FORM);
        $this->assertInstanceOf(\SimpleXMLElement::class, $xml);

        return $xml;
    }
}
