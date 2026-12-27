<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Closure;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\BodySource;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\Internal\ArchiveLinks;
use Phil\ContentArchive\Internal\BlockWriter;
use Phil\ContentArchive\Internal\Body;
use Phil\ContentArchive\Internal\FrontMatter;
use Phil\ContentArchive\Internal\LinkedItems;
use Phil\ContentArchive\Internal\MarkdownFiles;
use Phil\ContentArchive\Issue;
use Phil\ContentArchive\IssueCode;
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\ContentArchive\ReadArchive;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentArchive\Tests\Unit\Fixture\Zip;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Text\PlainText;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An archive whose Markdown files a person edited, zipped again.
 */
#[CoversClass(ArchiveReader::class)]
#[CoversClass(MarkdownFiles::class)]
#[CoversClass(LinkedItems::class)]
#[CoversClass(ArchiveLinks::class)]
#[CoversClass(Body::class)]
#[CoversClass(IssueCode::class)]
#[CoversClass(FrontMatter::class)]
#[CoversClass(MarkdownWriter::class)]
#[CoversClass(BlockWriter::class)]
#[CoversClass(ArchiveWriter::class)]
#[CoversClass(ReadArchive::class)]
final class EditedMarkdownTest extends TestCase
{
    public function testWhatNobodyEditedKeepsItsDocument(): void
    {
        $package = Samples::package();
        $archive = new ArchiveReader(Samples::models())->read(new ArchiveWriter(Samples::models())->write($package)->bytes, BodySource::EditedMarkdown);

        self::assertEquals($package, $archive->package);
        self::assertSame([], $archive->issues);
    }

    public function testTheFrontMatterAloneLeavesTheDocument(): void
    {
        $page = Samples::page('42', ['body' => Samples::document('<u class="cdx-underline">x</u>', "a\nb")]);

        $archive = $this->edited([$page], static fn (string $file): string => str_replace(["title: 'Les règles'", "views: 12\n"], ['title: Nouveau titre', "tags: [a, b]\n"], rtrim($file)));

        self::assertSame([IssueCode::ReadFromMarkdown], $this->codes($archive));
        self::assertSame('The item is read from its Markdown file, which was edited.', $archive->issues[0]->message);
        self::assertSame(['title' => 'Nouveau titre', 'publishedAt' => '2026-12-23T09:30:00-05:00', 'tags' => ['a', 'b'], 'body' => $page->fields['body']], $this->item($archive)->fields);
        self::assertSame('https://a.example/rules', $this->item($archive)->url);
        self::assertEquals($page->references, $this->item($archive)->references);
    }

    public function testTheTextAloneLeavesTheFields(): void
    {
        $page = Samples::page('42', ['weight' => 1.0, 'body' => Samples::document('Avant.')]);

        $archive = $this->edited([$page], static fn (string $file): string => str_replace('Avant.', "Après.\n\n---\n\nFin.", $file));
        $fields = $this->item($archive)->fields;

        self::assertSame([IssueCode::ReadFromMarkdown], $this->codes($archive));
        self::assertSame([['paragraph', ['text' => 'Après.']], ['delimiter', []], ['paragraph', ['text' => 'Fin.']]], self::blocks($fields['body']));
        self::assertSame(1.0, $fields['weight']);
        self::assertSame(12, $fields['views']);
    }

    public function testATextThatStartsWithASeparator(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('Avant.')])], static fn (string $file): string => str_replace('Avant.', "---\nb: 1\n---\n\nFin.", $file));

        self::assertSame(['delimiter', 'header', 'paragraph'], array_column(self::blocks($this->item($archive)->fields['body']), 0));
    }

    public function testBothWithTheLinesOfWindows(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('Avant.')])], static fn (string $file): string => "\u{FEFF}".str_replace(["'Les règles'", 'Avant.', "\n"], ['Titre', 'Après.', "\r\n"], $file));

        self::assertSame('Titre', $this->item($archive)->fields['title']);
        self::assertSame([['paragraph', ['text' => 'Après.']]], self::blocks($this->item($archive)->fields['body']));
    }

    public function testTheLinesOfWindowsAloneAreNoEdit(): void
    {
        $page = Samples::page('42', ['body' => Samples::document("un\u{a0}", '')]);

        self::assertEquals($page, $this->item($this->edited([$page], static fn (string $file): string => str_replace("\n", "\r\n", $file))));
    }

    public function testADocumentGivenAsJsonStaysJson(): void
    {
        $json = json_encode(Samples::document('Avant.'), \JSON_THROW_ON_ERROR);
        $archive = $this->edited([Samples::page('42', ['body' => $json])], static fn (string $file): string => str_replace('Avant.', 'Après <b>/é</b> 1.', $file));
        $body = $this->item($archive)->fields['body'];

        self::assertIsString($body);
        self::assertStringContainsString('"text":"Après &lt;b&gt;/é&lt;/b&gt; 1."', $body);
    }

    public function testAnEmptyDocumentReceivesAText(): void
    {
        foreach ([null, '', []] as $body) {
            $archive = $this->edited([Samples::page('42', ['body' => $body])], static fn (string $file): string => $file."Texte\n");
            $read = $this->item($archive)->fields['body'];

            self::assertSame([['paragraph', ['text' => 'Texte']]], self::blocks('' === $body && \is_string($read) ? json_decode($read, true, 512, \JSON_THROW_ON_ERROR) : $read));
        }
    }

    public function testRawHtmlIsText(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('Avant.')])], static fn (string $file): string => str_replace('Avant.', "<script>alert(1)</script>\n\nA <img src=x onerror=alert(1)> [x](javascript:alert(1))", $file));
        $json = json_encode($this->item($archive)->fields['body'], \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('<script', $json);
        self::assertStringNotContainsString('<img', $json);
        self::assertStringNotContainsString('href=\"javascript', $json);
        self::assertStringContainsString('&lt;script&gt;alert(1)', $json);
    }

    public function testLinksToTheFilesOfTheArchive(): void
    {
        $items = [
            Samples::page('42', ['body' => Samples::document('Avant.')]),
            Samples::combat(),
            Samples::picture(),
            new Item(Samples::ref('page:44'), ['title' => 'Sans adresse', 'body' => null]),
        ];
        $files = Zip::unpack(new ArchiveWriter(Samples::models())->write(Samples::package($items))->bytes);
        $name = static fn (string $start): string => array_first(array_filter(array_keys($files), static fn (string $name): bool => str_starts_with($name, $start) && !str_ends_with($name, '.json'))) ?? '';
        $combat = basename($name('content/page/le-combat'));
        $none = '../../'.$name('content/page/sans-adresse');
        $picture = '../../'.$name('media/');

        $archive = $this->edited($items, static fn (string $file): string => str_replace('Avant.', \sprintf(
            "[un](%s?a=1&b=2#c) [deux](../page/%s) [trois](%s) [quatre](absent.md) [cinq](https://c.example/x.md) [six](#haut) [sept](/x.md) [huit](mailto:a@b.example) [neuf](autre)\n\n![Plan](%s)\n\n```html\n<a href=\"absent2.md?a=1&b=2\">\n```\n\n- [dix](%s)",
            $combat,
            rawurlencode($combat),
            $none,
            $picture,
            '..//page/./'.$combat,
        ), $file));
        $item = $this->item($archive);
        $blocks = self::blocks($item->fields['body']);
        $text = $this->text($blocks[0][1]['text'] ?? null);

        self::assertStringContainsString('<a href="https://a.example/combat?a=1&amp;b=2#c">un</a> <a href="https://a.example/combat">deux</a>', $text);
        self::assertStringContainsString('<a href="'.$none.'">trois</a> <a href="absent.md">quatre</a> <a href="https://c.example/x.md">cinq</a>', $text);
        self::assertSame(['url' => 'https://a.example/media/plan.png'], $blocks[1][1]['file'] ?? null);
        self::assertSame('<a href="absent2.md?a=1&b=2">', $blocks[2][1]['code'] ?? null);
        self::assertStringContainsString('https://a.example/combat', json_encode($blocks[3], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
        self::assertSame(['author:ana', 'page:43', 'media:plan'], array_map(static fn (ItemRef $ref): string => $ref->key(), $item->references));
        self::assertSame([
            [IssueCode::ReadFromMarkdown, null],
            [IssueCode::UnresolvedLink, $none],
            [IssueCode::UnresolvedLink, 'absent.md'],
        ], array_map(static fn (Issue $issue): array => [$issue->code, $issue->detail], $archive->issues));
        self::assertSame('The link to "absent.md" points to no item of the archive with an address.', $archive->issues[2]->message);
        self::assertSame([], $archive->blocked());
    }

    public function testAnItemThatLinksToItselfIsNoReference(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('Avant.')])], static fn (string $file, string $name): string => str_replace('Avant.', '[moi]('.basename($name).')', $file));

        self::assertSame(['author:ana', 'page:43'], array_map(static fn (ItemRef $ref): string => $ref->key(), $this->item($archive)->references));
        self::assertStringContainsString('https://a.example/rules', $this->text(self::blocks($this->item($archive)->fields['body'])[0][1]['text'] ?? null));
    }

    public function testAnItemWithATextAndAFileIsLinkedByItsFile(): void
    {
        $document = new Item(Samples::ref('media:plan'), ['title' => 'Plan', 'body' => Samples::document('Légende')], [], 'https://a.example/plan.png', MediaFile::of('plan.png', 'image/png', Samples::PICTURE));
        $page = Samples::page('42', ['body' => ['blocks' => [['id' => 'i', 'type' => 'image', 'data' => ['file' => ['url' => 'https://a.example/plan.png'], 'caption' => '', 'withBorder' => true, 'withBackground' => false, 'stretched' => false]]]]]);
        $files = Zip::unpack(new ArchiveWriter(Samples::models())->write(Samples::package([$page, $document]))->bytes);
        $markdown = implode('', array_filter($files, static fn (string $name): bool => str_starts_with($name, 'content/page') && str_ends_with($name, '.md'), \ARRAY_FILTER_USE_KEY));

        self::assertStringContainsString('![](../../media/plan-', $markdown);

        $archive = $this->edited([$page, $document], static fn (string $file): string => str_replace("'Les règles'", 'Titre', $file));

        self::assertSame($page->fields['body'], $this->item($archive)->fields['body']);

        $archive = $this->edited([$page, $document], static fn (string $file): string => $file."\nFin.\n");

        self::assertSame(['url' => 'https://a.example/plan.png'], self::blocks($this->item($archive)->fields['body'])[0][1]['file'] ?? null);
        self::assertSame([IssueCode::ReadFromMarkdown, IssueCode::Simplified], $this->codes($archive));
        self::assertSame('image.withBorder', $archive->issues[1]->detail);
    }

    #[DataProvider('refusedEdits')]
    public function testAnEditThatCannotBeRead(string $from, string $to, IssueCode $code, string $message, ?string $detail = null): void
    {
        $page = Samples::page('42', ['body' => Samples::document('Avant.')]);

        $archive = $this->edited([$page], static fn (string $file): string => str_replace($from, $to, $file));

        self::assertEquals($page, $this->item($archive));
        self::assertCount(1, $archive->issues);
        self::assertSame($code, $archive->issues[0]->code);
        self::assertStringContainsString($message, $archive->issues[0]->message);
        self::assertSame($detail, $archive->issues[0]->detail);
        self::assertSame(['page:42' => true], $archive->blocked());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: IssueCode, 3: string, 4?: string}>
     */
    public static function refusedEdits(): iterable
    {
        yield 'no front matter' => ["---\narchive", 'archive', IssueCode::InvalidFrontMatter, 'does not start with a front matter between two lines of "---".'];
        yield 'another encoding' => ['Avant.', "Apr\xE8s.", IssueCode::InvalidFrontMatter, 'The Markdown file is not UTF-8'];
        yield 'no YAML' => ['views: 12', 'views: [12', IssueCode::InvalidFrontMatter, 'line'];
        yield 'the body as a field' => ['views: 12', 'body: x', IssueCode::InvalidFrontMatter, 'The field "body" is the text under the front matter.'];
        yield 'a field no item takes' => ['views: 12', "'un nom': 12", IssueCode::InvalidFrontMatter, 'The name of a field'];
        yield 'a text past the limits' => ['Avant.', str_repeat('*a* ', 40_000), IssueCode::InvalidBody, '32768', 'body'];
    }

    public function testADateTheModelRefusesIsNamed(): void
    {
        $archive = $this->edited([Samples::page()], static fn (string $file): string => str_replace("'2026-12-23T09:30:00-05:00'", '2026-02-31T09:30:00-05:00', $file));

        self::assertSame([IssueCode::ReadFromMarkdown, IssueCode::InvalidField], $this->codes($archive));
        self::assertSame('publishedAt', $archive->issues[1]->detail);
        self::assertStringContainsString('2026-02-31', $archive->issues[1]->message);
    }

    public function testAnEditOfAnItemWithoutDocumentIsNotIgnored(): void
    {
        $page = Samples::page();
        $bytes = new ArchiveWriter(Samples::models())->write(Samples::package([$page]))->bytes;
        $edited = Zip::altered($bytes, [Zip::name($bytes, 'content/page/', '.md') => 'x']);

        foreach ([[new ContentModel('page', body: null), null], [new ContentModel('page', body: 'texte'), 'texte'], [new ContentModel('page', body: 'title'), 'title']] as [$model, $detail]) {
            if ('title' === $detail) {
                $model = new ContentModel('page', title: 'nom', body: 'title');
            }

            $archive = new ArchiveReader(new ContentModels($model))->read($edited, BodySource::EditedMarkdown);

            self::assertSame(IssueCode::InvalidBody, $archive->issues[0]->code);
            self::assertSame('The Markdown file was edited, but the item holds no UJO document it could replace.', $archive->issues[0]->message);
            self::assertSame($detail, $archive->issues[0]->detail);
            self::assertEquals($page, $this->item($archive));
        }
    }

    public function testAFieldNamedArchiveIsTheItems(): void
    {
        $page = Samples::page('42', ['archive' => 'non', 'body' => Samples::document('Avant.')]);

        $archive = $this->edited([$page], static function (string $file): string {
            self::assertStringNotContainsString('kind: page', $file);

            return str_replace('archive: non', 'archive: oui', $file);
        });

        self::assertSame('oui', $this->item($archive)->fields['archive']);

        $archive = $this->edited([Samples::page()], static fn (string $file): string => str_replace('views: 12', 'views: 13', $file));

        self::assertArrayNotHasKey('archive', $this->item($archive)->fields);
        self::assertSame(13, $this->item($archive)->fields['views']);
    }

    public function testAnotherReaderReadsTheText(): void
    {
        $page = Samples::page('42', ['body' => Samples::document('Avant.')]);
        $bytes = new ArchiveWriter(Samples::models())->write(Samples::package([$page]))->bytes;
        $name = Zip::name($bytes, 'content/page/', '.md');
        $edited = Zip::altered($bytes, [$name => str_replace('Avant.', 'Un texte.', Zip::unpack($bytes)[$name])]);

        $archive = new ArchiveReader(Samples::models(), reader: new MarkdownReader(maxBytes: 5))->read($edited, BodySource::EditedMarkdown);

        self::assertSame([IssueCode::InvalidBody], $this->codes($archive));
    }

    public function testALinkIsReadWhateverItsAttributes(): void
    {
        $item = Samples::combat();
        $links = new LinkedItems(new ArchiveLinks(Samples::package()->origin, ['content/page/b.md' => $item]), 'content/page/a.md');
        $document = $links->rewrite(new Ujo()->decode(json_encode(Samples::document('<a class="wikilink" data-ref="b" href="b.md?x=&quot;1&quot;">b</a> <a href="B.MD">c</a> <a href="../../media/x.png">d</a> <a href="media/x">e</a> <a href="amedia/x">f</a> <a href="x?b.md">g</a>'), \JSON_THROW_ON_ERROR)));
        $text = $this->text($document->blocks[0]->data['text'] ?? null);

        self::assertStringContainsString('href="https://a.example/combat?x=&quot;1&quot;"', $text);
        self::assertSame(['B.MD', '../../media/x.png', 'media/x'], array_values($links->unresolved()));
        self::assertEquals(['page:43' => $item->ref], $links->references());
    }

    public function testTheBlocksInsideABlockAreRewritten(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('Avant.')])], static fn (string $file, string $name): string => str_replace('Avant.', "::: note Titre\n\n[moi](".basename($name).")\n\n:::", $file));

        self::assertStringContainsString('href=\"https://a.example/rules\"', json_encode($this->item($archive)->fields['body'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param list<Item>                      $items
     * @param Closure(string, string): string $edit  of the Markdown file of the first one, and its name
     */
    private function edited(array $items, Closure $edit): ReadArchive
    {
        $package = Samples::package($items);
        $bytes = new ArchiveWriter(Samples::models())->write($package)->bytes;
        $files = Zip::unpack($bytes);

        /** @var array{items: list<array{markdown: string}>} $manifest */
        $manifest = json_decode($files['manifest.json'], true, 512, \JSON_THROW_ON_ERROR);
        $name = $manifest['items'][0]['markdown'];

        return new ArchiveReader(Samples::models())->read(Zip::altered($bytes, [$name => $edit($files[$name], $name)]), BodySource::EditedMarkdown);
    }

    private function item(ReadArchive $archive): Item
    {
        return $archive->package->items()[0];
    }

    /**
     * @return list<IssueCode>
     */
    private function codes(ReadArchive $archive): array
    {
        return array_map(static fn (Issue $issue): IssueCode => $issue->code, $archive->issues);
    }

    /**
     * @return list<array{string, array<string, mixed>}> the type and the data of each block
     */
    private static function blocks(mixed $body): array
    {
        self::assertIsArray($body);

        /** @var list<array{type: string, data: array<string, mixed>}> $blocks */
        $blocks = $body['blocks'];

        return array_map(static fn (array $block): array => [$block['type'], $block['data']], $blocks);
    }

    private function text(mixed $text): string
    {
        self::assertIsString($text);

        return $text;
    }

    public function testEveryEditedFileIsRead(): void
    {
        $items = [Samples::page('1', ['body' => Samples::document('Avant.')], null), Samples::page('2', ['body' => Samples::document('Avant.')], null)];
        $bytes = new ArchiveWriter(Samples::models())->write(Samples::package($items))->bytes;
        $edited = array_map(static fn (string $file): string => str_replace('Avant.', 'Après.', $file), array_filter(Zip::unpack($bytes), static fn (string $name): bool => str_starts_with($name, 'content/') && str_ends_with($name, '.md'), \ARRAY_FILTER_USE_KEY));

        $archive = new ArchiveReader(Samples::models())->read(Zip::altered($bytes, $edited), BodySource::EditedMarkdown);

        self::assertSame([[['paragraph', ['text' => 'Après.']]], [['paragraph', ['text' => 'Après.']]]], array_map(static fn (Item $item): array => self::blocks($item->fields['body']), $archive->package->items()));
        self::assertCount(1, $archive->issuesOf(Samples::ref('page:2')));
        self::assertArrayHasKey(0, $archive->issuesOf(Samples::ref('page:2')));
    }

    public function testWhatTheFileSimplifiedIsTold(): void
    {
        $archive = $this->edited([Samples::page('42', ['body' => Samples::document('<u class="cdx-underline">Avant.</u>')])], static fn (string $file): string => str_replace('Avant.', 'Après.', $file));

        self::assertSame([IssueCode::ReadFromMarkdown, IssueCode::Simplified], $this->codes($archive));
        self::assertSame('The Markdown file simplifies: inline.u.', $archive->issues[1]->message);
    }

    /**
     * The services an application gives in place of the default ones.
     */
    public function testTheReaderOfAnApplication(): void
    {
        $loud = new MarkdownWriter(new PlainText()->with('credit', static fn (): string => "\n fort \n"));
        $body = ['blocks' => [Samples::paragraph('Avant.'), ['id' => 'c', 'type' => 'credit', 'data' => ['title' => 'Photo', 'text' => 'Ana']]]];
        $bytes = new ArchiveWriter(Samples::models(), writer: $loud)->write(Samples::package([Samples::page('42', ['body' => $body])]))->bytes;
        $name = Zip::name($bytes, 'content/page/', '.md');
        $file = Zip::unpack($bytes)[$name];

        self::assertStringEndsWith("Avant.\n\nfort\n", $file);

        // The line feed added at the end is no edit of the text for the writer that wrote it.
        $same = new ArchiveReader(Samples::models(), writer: $loud)->read(Zip::altered($bytes, [$name => $file."\n"]), BodySource::EditedMarkdown);
        self::assertSame($body, $same->package->items()[0]->fields['body']);

        $strict = new Ujo(new Normalizer(maxBlocks: 1));
        self::assertSame([IssueCode::InvalidBody], $this->codes(new ArchiveReader(Samples::models(), ujo: $strict)->read($bytes)));
        self::assertSame([IssueCode::InvalidBody], array_map(static fn (Issue $issue): IssueCode => $issue->code, new ArchiveWriter(Samples::models(), ujo: $strict)->write(Samples::package([Samples::page('42', ['body' => $body])]))->issues));
    }

    public function testWhichIssuesKeepAnItemOut(): void
    {
        self::assertSame(
            [IssueCode::InvalidField, IssueCode::InvalidBody, IssueCode::ParentCycle, IssueCode::InvalidFrontMatter],
            array_values(array_filter(IssueCode::cases(), static fn (IssueCode $code): bool => $code->blocks())),
        );
    }
}
