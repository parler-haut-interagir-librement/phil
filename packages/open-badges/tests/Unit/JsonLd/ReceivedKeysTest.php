<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit\JsonLd;

use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\JsonLd\ActiveContext;
use Phil\OpenBadges\JsonLd\BundledContexts;
use Phil\OpenBadges\JsonLd\Conversion;
use Phil\OpenBadges\JsonLd\ReceivedKeys;
use Phil\OpenBadges\JsonLd\TermDefinition;
use Phil\OpenBadges\JsonLd\ToRdf;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReceivedKeys::class)]
#[CoversClass(ActiveContext::class)]
#[CoversClass(Conversion::class)]
#[CoversClass(ToRdf::class)]
final class ReceivedKeysTest extends TestCase
{
    private const string CONTEXT = 'https://example.org/context';

    private const string VOCABULARY = 'https://example.org/vocabulary';

    private const string EX = 'https://example.org/vocab#';

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        $written = 'The JSON-LD contexts of a secured credential are URLs: a context written in the document is refused.';
        $term = static fn (string $key): string => \sprintf('A secured credential writes "%s" with the term its contexts have for it.', $key);

        yield 'a context written' => [['@context' => ['other' => self::EX.'other']], $written];
        yield 'a context written after a URL' => [['@context' => [self::CONTEXT, ['other' => self::EX.'other']]], $written];
        yield 'a context cleared' => [['@context' => null], $written];
        yield 'a context written in a node' => [['@context' => self::CONTEXT, 'part' => ['@context' => ['other' => self::EX.'other']]], $written];
        yield 'a property under its IRI' => [['@context' => self::CONTEXT, self::EX.'name' => 'Gold'], $term(self::EX.'name')];
        yield 'a property under a compact IRI' => [['@context' => self::CONTEXT, 'ex:name' => 'Gold'], $term('ex:name')];
        yield 'a property whose term is a number' => [['@context' => self::CONTEXT, self::EX.'one' => '1'], $term(self::EX.'one')];
        yield 'an identifier under its keyword' => [['@context' => self::CONTEXT, '@id' => 'https://example.org/node'], $term('@id')];
        yield 'a type under its IRI' => [['@context' => self::CONTEXT, 'type' => self::EX.'Badge'], $term(self::EX.'Badge')];
        yield 'a property of the vocabulary that another term names' => [['@context' => self::VOCABULARY, 'name' => 'Gold'], $term('name')];
        yield 'a property under its IRI in a node' => [['@context' => self::CONTEXT, 'part' => [self::EX.'name' => 'Gold']], $term(self::EX.'name')];
    }

    /**
     * @param array<string, mixed> $document
     */
    #[DataProvider('refused')]
    public function testAKeyThatHidesWhatWasSignedIsRefused(array $document, string $reason): void
    {
        $this->expectExceptionObject(InvalidCredential::because($reason));
        $this->rdf()->received($document);
    }

    public function testWhatHasNoTermIsWrittenInFull(): void
    {
        $document = ['@context' => [self::CONTEXT], 'id' => 'https://example.org/node', 'type' => 'https://example.org/Other', 'name' => 'Gold', '1' => '1', 'https://example.org/other' => 'x'];

        self::assertSame(
            ['<https://example.org/node>', $this->rdf()->quads($document)],
            $this->rdf()->received($document),
        );
        self::assertCount(4, $this->rdf()->quads($document));
    }

    public function testADocumentToSignIsNotHeldToIt(): void
    {
        self::assertCount(1, $this->rdf()->quads(['@context' => [self::CONTEXT, ['other' => self::EX.'other']], self::EX.'name' => 'Gold']));
    }

    public function testATermStandsForAnIri(): void
    {
        $context = new ActiveContext(['none' => null, 'name' => new TermDefinition(self::EX.'name', null, null, false, null, false, false)]);

        self::assertTrue($context->hasTermFor(self::EX.'name'));
        self::assertFalse($context->hasTermFor(self::EX.'other'));
        self::assertFalse($context->hasTermFor(null));
    }

    private function rdf(): ToRdf
    {
        return new ToRdf(new BundledContexts([self::CONTEXT => ['@context' => [
            'id' => '@id',
            'type' => '@type',
            'ex' => self::EX,
            'name' => self::EX.'name',
            'part' => self::EX.'part',
            'Badge' => self::EX.'Badge',
            '1' => self::EX.'one',
        ]], self::VOCABULARY => ['@context' => ['@vocab' => self::EX, 'title' => self::EX.'name']]]));
    }
}
