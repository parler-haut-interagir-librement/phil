<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Markup;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ContentBundle\Application\Publication\ConversionLoss;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\ValueObject\Body;
use Phil\ContentBundle\Infrastructure\Markup\RawHtmlRole;
use Phil\ContentBundle\Infrastructure\Markup\UjoBodyConverter;
use Phil\ContentBundle\Tests\Unit\Fixture\LevelledReaders;
use Phil\ContentBundle\Tests\Unit\Fixture\MarkingHtmlPurifier;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Exception\InvalidSource;
use Phil\Markup\HtmlPurifier;
use Phil\Markup\Level;
use Phil\Markup\MarkupFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Every format a draft is written in, converted into the UJO a published row stores, and the HTML compiled from it.
 */
#[CoversClass(UjoBodyConverter::class)]
#[CoversClass(RawHtmlRole::class)]
#[CoversClass(ConversionLoss::class)]
final class UjoBodyConverterTest extends TestCase
{
    private const string HEADING_AND_PARAGRAPH = '{"time":1793462400123,"blocks":[{"id":"b1","type":"header","data":{"text":"Ouverture","level":2},"tunes":{"anchor":{"anchor":"ouverture"}}},{"id":"b2","type":"paragraph","data":{"text":"Le site <strong>ouvre</strong>."}}]}';

    private const string HEADING_AND_PARAGRAPH_HTML = "<h2 id=\"ouverture\">Ouverture</h2>\n<p>Le site <strong>ouvre</strong>.</p>";

    #[DataProvider('formats')]
    public function testEveryFormatIsPublishedAsUjoAndItsHtml(MarkupFormat $format, string $source, string $ujo, string $html): void
    {
        $published = $this->converter()->toUjo(Body::of($source, $format, '<p>draft</p>'), $this->publishedAt());

        self::assertSame('ujo', $published->format);
        self::assertSame($ujo, $published->source);
        self::assertSame($html, $published->html);
    }

    /**
     * @return iterable<string, array{MarkupFormat, string, string, string}>
     */
    public static function formats(): iterable
    {
        yield 'Markdown' => [MarkupFormat::Markdown, "## Ouverture\n\nLe site **ouvre**.", self::HEADING_AND_PARAGRAPH, self::HEADING_AND_PARAGRAPH_HTML];
        yield 'BBCode' => [
            MarkupFormat::BBCode,
            "[h2]Ouverture[/h2]\n\nLe site [b]ouvre[/b].",
            '{"time":1793462400123,"blocks":[{"id":"b2","type":"header","data":{"text":"Ouverture","level":2},"tunes":{"anchor":{"anchor":"ouverture"}}},{"id":"b3","type":"paragraph","data":{"text":"Le site <b>ouvre</b>."}}]}',
            "<h2 id=\"ouverture\">Ouverture</h2>\n<p>Le site <b>ouvre</b>.</p>",
        ];
        yield 'MediaWiki' => [MarkupFormat::MediaWiki, "== Ouverture ==\n\nLe site '''ouvre'''.", self::HEADING_AND_PARAGRAPH, self::HEADING_AND_PARAGRAPH_HTML];
        yield 'DokuWiki' => [MarkupFormat::DokuWiki, "===== Ouverture =====\n\nLe site **ouvre**.", self::HEADING_AND_PARAGRAPH, self::HEADING_AND_PARAGRAPH_HTML];
        yield 'Creole' => [MarkupFormat::Creole, "== Ouverture\n\nLe site **ouvre**.", self::HEADING_AND_PARAGRAPH, self::HEADING_AND_PARAGRAPH_HTML];
        yield 'HTML, converted into blocks' => [
            MarkupFormat::Html,
            '<h2>Ouverture</h2><p>Le site <strong>ouvre</strong>.</p>',
            '{"time":1793462400123,"blocks":[{"id":"b1","type":"header","data":{"text":"Ouverture","level":2},"tunes":{"anchor":{"anchor":"ouverture"}}},{"id":"b2","type":"paragraph","data":{"text":"Le site <strong>ouvre</strong>."}}]}',
            "<h2 id=\"ouverture\">Ouverture</h2>\n<p>Le site <strong>ouvre</strong>.</p>",
        ];
        yield 'plain text' => [
            MarkupFormat::Text,
            "Ouverture\n\nLe site ouvre.",
            '{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"Ouverture"}},{"id":"b2","type":"paragraph","data":{"text":"Le site ouvre."}}]}',
            "<p>Ouverture</p>\n<p>Le site ouvre.</p>",
        ];
        yield 'UJO, put in canonical form and dated again' => [
            MarkupFormat::Ujo,
            "{\n  \"time\": 1762400000000,\n  \"blocks\": [{\"id\": \"a\", \"type\": \"paragraph\", \"data\": {\"text\": \"Le site <b>ouvre</b>.\"}}]\n}",
            '{"time":1793462400123,"blocks":[{"id":"a","type":"paragraph","data":{"text":"Le site <b>ouvre</b>."}}]}',
            '<p>Le site <b>ouvre</b>.</p>',
        ];
    }

    /**
     * The strong importance and the stress emphasis stay `<strong>` and `<em>` from the HTML of the draft to the UJO
     * and to its HTML, apart from `<b>` and `<i>`; the published UJO and its HTML, published again, give them back.
     */
    public function testTheEmphasisKeepsItsMeaningThereAndBack(): void
    {
        $text = '<strong>Important</strong>, <em>vraiment</em>, <b>Le Monde</b>, <i lang="la">in situ</i>';
        $paragraph = '{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"<strong>Important</strong>, <em>vraiment</em>, <b>Le Monde</b>, <span lang=\"la\"><i>in situ</i></span>"}}]}';
        $html = '<p><strong>Important</strong>, <em>vraiment</em>, <b>Le Monde</b>, <span lang="la"><i>in situ</i></span></p>';

        $published = $this->converter()->toUjo(Body::of('<p>'.$text.'</p>', MarkupFormat::Html, ''), $this->publishedAt());
        self::assertSame([$paragraph, $html], [$published->source, $published->html]);

        foreach ([MarkupFormat::Ujo->value => $published->source, MarkupFormat::Html->value => $published->html] as $format => $source) {
            $again = $this->converter()->toUjo(Body::of($source, $format, ''), $this->publishedAt());

            self::assertSame([$paragraph, $html], [$again->source, $again->html], $format);
        }
    }

    /**
     * A list of checkboxes is a checklist and a table a table: UJO has a block for each, and nothing is lost.
     */
    public function testCheckboxesAndTablesBecomeTheirBlocks(): void
    {
        $source = '<ul><li><input type="checkbox" checked> Fait</li><li><input type="checkbox"> À faire</li></ul><table><thead><tr><th>Jour</th><th>Lieu</th></tr></thead><tbody><tr><td>Samedi</td><td><strong>Salle 2</strong></td></tr></tbody></table>';

        $published = $this->converter()->toUjo(Body::of($source, MarkupFormat::Html, ''), $this->publishedAt());

        self::assertSame([], $this->converter()->of($source, MarkupFormat::Html));
        self::assertSame('{"time":1793462400123,"blocks":[{"id":"b3","type":"list","data":{"style":"checklist","meta":{},"items":[{"content":"Fait","meta":{"checked":true},"items":[]},{"content":"À faire","meta":{"checked":false},"items":[]}]}},{"id":"b8","type":"table","data":{"withHeadings":true,"stretched":false,"content":[["Jour","Lieu"],["Samedi","<strong>Salle 2</strong>"]]}}]}', $published->source);
        self::assertStringEndsWith("\n<table><thead><tr><th>Jour</th><th>Lieu</th></tr></thead><tbody><tr><td>Samedi</td><td><strong>Salle 2</strong></td></tr></tbody></table>", $published->html);
    }

    /**
     * Read at the level the draft was compiled at: raw HTML written in Markdown is text, as the draft showed it.
     */
    public function testRawHtmlInAWrittenFormatStaysText(): void
    {
        $published = $this->converter()->toUjo(Body::of("Le site **ouvre**.\n\n<script>alert(1)</script>", MarkupFormat::Markdown, ''), $this->publishedAt());

        self::assertSame('{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"Le site <strong>ouvre</strong>."}},{"id":"b2","type":"paragraph","data":{"text":"&lt;script&gt;alert(1)&lt;/script&gt;"}}]}', $published->source);
        self::assertSame("<p>Le site <strong>ouvre</strong>.</p>\n<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>", $published->html);
        self::assertSame(Level::Forum, UjoBodyConverter::LEVEL);
    }

    /**
     * A `raw` block written in UJO, at the top or nested, is a paragraph that shows its HTML, its tunes kept.
     */
    public function testARawBlockOfAUjoSourceBecomesText(): void
    {
        $source = '{"blocks":[{"id":"r","type":"raw","data":{"html":"<p>Bonjour</p>"},"tunes":{"anchor":{"anchor":"salut"}}},{"id":"n","type":"note","data":{"title":"","blocks":[{"id":"s","type":"raw","data":{"html":"<b>Ici</b>"}}]}}]}';
        $published = $this->converter()->toUjo(Body::of($source, MarkupFormat::Ujo, ''), $this->publishedAt());

        self::assertSame('{"time":1793462400123,"blocks":[{"id":"r","type":"paragraph","data":{"text":"&lt;p&gt;Bonjour&lt;/p&gt;"},"tunes":{"anchor":{"anchor":"salut"}}},{"id":"n","type":"note","data":{"title":"","blocks":[{"id":"s","type":"paragraph","data":{"text":"&lt;b&gt;Ici&lt;/b&gt;"}}]}}]}', $published->source);
        self::assertSame("<p id=\"salut\">&lt;p&gt;Bonjour&lt;/p&gt;</p>\n<aside><p>&lt;b&gt;Ici&lt;/b&gt;</p></aside>", $published->html);
    }

    /**
     * The raw HTML of an author who held the permission is published, the raw HTML of a written format and the `raw`
     * blocks of UJO kept as the `raw` profile allows, and the published body says so.
     */
    public function testTheRawHtmlOfAnAuthorWhoHeldThePermissionIsPublished(): void
    {
        $converter = $this->converter(rawHtml: true);

        $markdown = $converter->toUjo(Body::of("Le site **ouvre**.\n\n<div><p>Bonjour</p><script>alert(1)</script></div>", MarkupFormat::Markdown, '', true), $this->publishedAt());
        self::assertSame('{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"Le site <strong>ouvre</strong>."}},{"id":"b2","type":"raw","data":{"html":"<div><p>Bonjour</p></div>"}}]}', $markdown->source);
        self::assertSame("<p>Le site <strong>ouvre</strong>.</p>\n<div><div><p>Bonjour</p></div></div>", $markdown->html);
        self::assertTrue($markdown->rawHtml);

        $ujo = $converter->toUjo(Body::of('{"blocks":[{"id":"r","type":"raw","data":{"html":"<p>Bonjour</p>"}}]}', MarkupFormat::Ujo, '', true), $this->publishedAt());
        self::assertSame('{"time":1793462400123,"blocks":[{"id":"r","type":"raw","data":{"html":"<p>Bonjour</p>"}}]}', $ujo->source);
    }

    /**
     * The raw HTML of an author without the permission is published as text, whoever publishes it: the converter
     * never asks who is at work.
     */
    public function testTheRawHtmlOfAnAuthorWithoutThePermissionIsPublishedAsText(): void
    {
        $converter = $this->converter(rawHtml: true);

        $markdown = $converter->toUjo(Body::of('<div>Bonjour</div>', MarkupFormat::Markdown, ''), $this->publishedAt());
        self::assertSame('{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"&lt;div&gt;Bonjour&lt;/div&gt;"}}]}', $markdown->source);
        self::assertFalse($markdown->rawHtml);

        $ujo = $converter->toUjo(Body::of('{"blocks":[{"id":"r","type":"raw","data":{"html":"<img src=\"https://example.org/x.png\">"}}]}', MarkupFormat::Ujo, ''), $this->publishedAt());
        self::assertSame('{"time":1793462400123,"blocks":[{"id":"r","type":"paragraph","data":{"text":"&lt;img src=&quot;https://example.org/x.png&quot;&gt;"}}]}', $ujo->source);
        self::assertFalse($ujo->rawHtml);
    }

    /**
     * Once raw HTML is no longer configured, the body of an author who held the permission is published as text too.
     */
    public function testWithoutRawHtmlConfiguredNoAuthorPublishesIt(): void
    {
        $published = $this->converter()->toUjo(Body::of('<div>Bonjour</div>', MarkupFormat::Markdown, '', true), $this->publishedAt());

        self::assertSame('{"time":1793462400123,"blocks":[{"id":"b1","type":"paragraph","data":{"text":"&lt;div&gt;Bonjour&lt;/div&gt;"}}]}', $published->source);
        self::assertFalse($published->rawHtml);
    }

    public function testRawHtmlIsNotConfiguredByDefault(): void
    {
        $published = new UjoBodyConverter(new DefaultCompiler(), SanitizerPurifier::defaultPolicies())
            ->toUjo(Body::of('<div>Bonjour</div>', MarkupFormat::Markdown, '', true), $this->publishedAt());

        self::assertFalse($published->rawHtml);
    }

    /**
     * What a conversion loses is read at the level of the author of the source, as its publication reads it.
     */
    public function testTheLossesAreReadAtTheLevelOfTheAuthor(): void
    {
        $compiler = new DefaultCompiler(readers: ['levelled' => new LevelledReaders()]);
        $loss = [new ConversionLoss('raw', 'levelled', 'unknown-element')];
        $configured = new UjoBodyConverter($compiler, SanitizerPurifier::defaultPolicies(), rawHtml: true);

        self::assertEquals($loss, $configured->of('<b>x</b>', 'levelled'));
        self::assertSame([], $configured->of('<b>x</b>', 'levelled', true));
        self::assertEquals($loss, new UjoBodyConverter($compiler, SanitizerPurifier::defaultPolicies())->of('<b>x</b>', 'levelled', true));
    }

    /**
     * The trusted role is checked by Symfony's authorization checker.
     */
    public function testTheTrustedRoleIsCheckedByTheAuthorizationChecker(): void
    {
        self::assertTrue(new RawHtmlRole($this->authorization(['ROLE_EDITOR']), 'ROLE_EDITOR')->isGranted());
        self::assertFalse(new RawHtmlRole($this->authorization(['ROLE_USER']), 'ROLE_EDITOR')->isGranted());
    }

    /**
     * The `time` is the publication moment in milliseconds, whatever its time zone; the editor's version stays.
     */
    public function testTheDocumentIsDatedWithThePublicationAndKeepsItsVersion(): void
    {
        $published = $this->converter()->toUjo(
            Body::of('{"time":5,"blocks":[],"version":"2.31.0"}', MarkupFormat::Ujo, ''),
            new DateTimeImmutable('2026-10-31 12:00:00.123', new DateTimeZone('America/Montreal')),
        );

        self::assertSame('{"time":1793462400123,"blocks":[],"version":"2.31.0"}', $published->source);
    }

    public function testTheHtmlIsPurifiedOnce(): void
    {
        $published = new UjoBodyConverter(new DefaultCompiler(), new MarkingHtmlPurifier())
            ->toUjo(Body::of('Bonjour', MarkupFormat::Markdown, ''), $this->publishedAt());

        self::assertSame('<purified><p class="ujo-paragraph">Bonjour</p></purified>', $published->html);
    }

    public function testWhatTheConversionLosesIsListed(): void
    {
        $losses = $this->converter()->of('<p>a<object>x</object><a href="ftp://x">f</a></p>', MarkupFormat::Html);

        self::assertEquals([new ConversionLoss('object', 'body > p[1] > object[1]', 'unknown-element'), new ConversionLoss('a', 'body > p[1] > a[1]', 'refused-scheme')], $losses);
        self::assertSame([], $this->converter()->of('*a*', MarkupFormat::Markdown));
        self::assertSame([], $this->converter(rawHtml: true)->of('<p>a</p>', MarkupFormat::Html));
        $this->expectException(InvalidContent::class);
        $this->converter()->of('{"blocks": 1}', MarkupFormat::Ujo);
    }

    public function testAUjoSourceThatIsNotAValidDocumentIsRefused(): void
    {
        $this->expectException(InvalidContent::class);
        $this->expectExceptionMessageIsOrContains('The ujo source cannot be read: The block type "nope" at blocks[0] is not registered.');

        $this->converter()->toUjo(Body::of('{"blocks":[{"id":"a","type":"nope","data":{}}]}', MarkupFormat::Ujo, ''), $this->publishedAt());
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('refusedSources')]
    public function testASourceNoReaderTakesIsRefused(string $source, string $format, string $message): void
    {
        foreach ([
            fn (): array => $this->converter()->of($source, $format),
            fn (): Body => $this->converter()->toUjo(Body::of($source, $format, ''), $this->publishedAt()),
        ] as $read) {
            try {
                $read();
                self::fail('The source is read.');
            } catch (InvalidContent $invalidContent) {
                self::assertStringStartsWith($message, $invalidContent->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, string, non-empty-string}>
     */
    public static function refusedSources(): iterable
    {
        yield 'an unknown format' => ['x', 'nope', '"nope" is not a body format; use one of: markdown, '];
        yield 'too many cells' => ['<table>'.str_repeat('<tr><td>x</td></tr>', 16_385).'</table>', 'html', 'The tables of the input hold more than 16384 cells'];
        yield 'too long' => [str_repeat('a', 1_048_577), 'markdown', 'The input is 1048577 bytes long, above the limit of 1048576 bytes.'];
    }

    /**
     * What the source becomes has limits of its own.
     */
    #[DataProvider('refusedResults')]
    public function testAUjoOrAnHtmlTooLongIsRefused(DefaultCompiler $compiler, HtmlPurifier $purifier, string $message): void
    {
        $converter = new UjoBodyConverter($compiler, $purifier);
        $this->expectExceptionObject(InvalidContent::because($message));

        $converter->toUjo(Body::of('Le site **ouvre**.', MarkupFormat::Markdown, ''), $this->publishedAt());
    }

    /**
     * @return iterable<string, array{DefaultCompiler, HtmlPurifier, string}>
     */
    public static function refusedResults(): iterable
    {
        yield 'the UJO' => [new DefaultCompiler(ujoMaxBytes: 40), SanitizerPurifier::defaultPolicies(), 'The input is 114 bytes long, above the limit of 40 bytes.'];
        foreach (['no document' => InvalidSource::because('ujo', 'It is empty.'), 'too complex' => InputTooComplex::cells(5)] as $name => $refused) {
            $purifier = self::createStub(HtmlPurifier::class);
            $purifier->method('purify')->willThrowException($refused);
            yield $name => [new DefaultCompiler(), $purifier, $refused->getMessage()];
        }

        yield 'the HTML' => [new DefaultCompiler(), SanitizerPurifier::defaultPolicies(maxBytes: 20), 'The input is 60 bytes long, above the limit of 20 bytes.'];
    }

    private function converter(bool $rawHtml = false): UjoBodyConverter
    {
        return new UjoBodyConverter(new DefaultCompiler(), SanitizerPurifier::defaultPolicies(), rawHtml: $rawHtml);
    }

    private function publishedAt(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-10-31 16:00:00.123', new DateTimeZone('UTC'));
    }

    /**
     * @param list<string> $roles
     */
    private function authorization(array $roles): AuthorizationCheckerInterface
    {
        return new readonly class($roles) implements AuthorizationCheckerInterface {
            /**
             * @param list<string> $roles
             */
            public function __construct(
                private array $roles,
            ) {
            }

            #[Override]
            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                return \in_array($attribute, $this->roles, true);
            }
        };
    }
}
