<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Schema\DefinedTermSet;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DefinedTermSet::class)]
final class DefinedTermSetTest extends TestCase
{
    public function testTheGlossaryAsADefinedTermSet(): void
    {
        [$isbn, $isbn13] = Entries::library();
        $json = DefinedTermSet::jsonLd([$isbn, $isbn13], 'Glossaire', 'https://example.com/fr/glossaire', 'fr_CA', ['isbn' => '/fr/glossaire#isbn', 'isbn-13' => null]);

        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'DefinedTermSet',
            '@id' => 'https://example.com/fr/glossaire',
            'name' => 'Glossaire',
            'inLanguage' => 'fr-CA',
            'hasDefinedTerm' => [
                [
                    '@type' => 'DefinedTerm',
                    '@id' => '/fr/glossaire#isbn',
                    'name' => 'ISBN',
                    'alternateName' => ['ISBNs', 'International Standard Book Number'],
                    'description' => 'The identifier of a book.',
                    'termCode' => 'isbn',
                ],
                [
                    '@type' => 'DefinedTerm',
                    'name' => 'ISBN-13',
                    'description' => 'The thirteen-digit format of the ISBN.',
                    'termCode' => 'isbn-13',
                ],
            ],
        ], json_decode($json, true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"https://schema.org"', $json);
    }

    public function testTheJsonIsSafeInsideAScriptElement(): void
    {
        $json = DefinedTermSet::jsonLd([GlossaryEntry::create('x', 'Tag', "</script><b>'é' & \"q\"")], 'G');

        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertStringNotContainsString("'", $json);
        self::assertStringContainsString('é', $json);
        self::assertStringNotContainsString('inLanguage', $json);
        self::assertStringNotContainsString('@id', $json);
        self::assertStringNotContainsString('alternateName', $json);
    }

    public function testAnEmptyGlossary(): void
    {
        self::assertSame('{"@context":"https://schema.org","@type":"DefinedTermSet","name":"G","hasDefinedTerm":[]}', DefinedTermSet::jsonLd([], 'G'));
    }

    public function testBytesThatAreNotUtf8BecomeTheReplacementCharacter(): void
    {
        self::assertStringContainsString("\"name\":\"A\u{FFFD}B\"", DefinedTermSet::jsonLd([], "A\xFFB"));
    }
}
