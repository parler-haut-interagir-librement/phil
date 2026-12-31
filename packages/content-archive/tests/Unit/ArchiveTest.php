<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use DateTimeImmutable;
use Phil\ContentArchive\ArchiveExport;
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\ArchiveWriter;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\ContentTree;
use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\Internal\ArchiveLinks;
use Phil\ContentArchive\Internal\EntryNames;
use Phil\ContentArchive\Internal\FrontMatter;
use Phil\ContentArchive\Internal\IndexFile;
use Phil\ContentArchive\Internal\InlineWriter;
use Phil\ContentArchive\Internal\ItemChecks;
use Phil\ContentArchive\Internal\Json;
use Phil\ContentArchive\Internal\Manifest;
use Phil\ContentArchive\Internal\ManifestItem;
use Phil\ContentArchive\Internal\MarkdownFiles;
use Phil\ContentArchive\Issue;
use Phil\ContentArchive\IssueCode;
use Phil\ContentArchive\Limits;
use Phil\ContentArchive\ReadArchive;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentArchive\Tests\Unit\Fixture\Zip;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\TransferPackage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What an archive holds, and that it reads back as the package it was written from.
 */
#[CoversClass(ArchiveWriter::class)]
#[CoversClass(ArchiveReader::class)]
#[CoversClass(ArchiveExport::class)]
#[CoversClass(ReadArchive::class)]
#[CoversClass(Manifest::class)]
#[CoversClass(ManifestItem::class)]
#[CoversClass(IndexFile::class)]
#[CoversClass(ItemChecks::class)]
#[CoversClass(EntryNames::class)]
#[CoversClass(Json::class)]
#[CoversClass(Issue::class)]
#[CoversClass(IssueCode::class)]
#[CoversClass(MarkdownFiles::class)]
#[CoversClass(FrontMatter::class)]
#[CoversClass(ArchiveLinks::class)]
#[CoversClass(InlineWriter::class)]
#[CoversClass(ContentModel::class)]
#[CoversClass(ContentTree::class)]
final class ArchiveTest extends TestCase
{
    public function testAPackageReadsBackAsItWasWritten(): void
    {
        $package = Samples::package();

        $export = new ArchiveWriter(Samples::models())->write($package);
        $archive = new ArchiveReader(Samples::models())->read($export->bytes);

        self::assertSame([], $export->issues);
        self::assertSame([], $archive->issues);
        self::assertSame([], $archive->blocked());
        self::assertEquals($package, $archive->package);
        self::assertSame(1.0, $archive->package->item(Samples::ref('media:plan'))?->fields['weight']);
    }

    public function testTheFieldsTheModelDoesNotNameAreToldBeforeTheArchive(): void
    {
        $models = new ContentModels(
            new ContentModel('page', parent: 'parent', rules: [new FieldRule('publishedAt')], bookkeeping: ['views'], closed: true),
            new ContentModel('author', title: 'name', body: null),
        );
        $package = Samples::package([Samples::page(fields: ['internalNote' => 'Écrire à ana@a.example', 'reviewer' => 'Bob']), Samples::combat(), Samples::picture(), Samples::author()]);

        self::assertEquals([
            new Issue(Samples::ref('page:42'), IssueCode::UnlistedField, 'The model of "page" does not name the field "internalNote", which the archive would hold.', 'internalNote'),
            new Issue(Samples::ref('page:42'), IssueCode::UnlistedField, 'The model of "page" does not name the field "reviewer", which the archive would hold.', 'reviewer'),
            new Issue(Samples::ref('media:plan'), IssueCode::UnlistedField, 'The model of "media" does not name the field "weight", which the archive would hold.', 'weight'),
            new Issue(Samples::ref('author:ana'), IssueCode::UnlistedField, 'The model of "author" does not name the field "handle", which the archive would hold.', 'handle'),
        ], new ArchiveWriter($models)->unlistedFields($package));
        self::assertSame([], new ArchiveWriter($models)->unlistedFields(Samples::package([Samples::page()])));
        self::assertFalse(IssueCode::UnlistedField->blocks());
    }

    public function testTheSamePackageGivesTheSameBytes(): void
    {
        $writer = new ArchiveWriter(Samples::models());

        self::assertSame($writer->write(Samples::package())->bytes, $writer->write(Samples::package())->bytes);
    }

    public function testTheFilesOfAnArchive(): void
    {
        $files = Zip::unpack(new ArchiveWriter(Samples::models())->write(Samples::package())->bytes);

        self::assertSame([
            'manifest.json',
            'content/author/ana-'.$this->hash('author:ana').'.json',
            'content/media/plan-'.$this->hash('media:plan').'.json',
            'content/page/le-combat-'.$this->hash('page:43').'.json',
            'content/page/le-combat-'.$this->hash('page:43').'.md',
            'content/page/les-regles-'.$this->hash('page:42').'.json',
            'content/page/les-regles-'.$this->hash('page:42').'.md',
            'index.md',
            'media/plan-ete-'.substr(hash('sha256', Samples::PICTURE), 0, 32).'.png',
        ], array_keys($files));
        self::assertSame("{\n    \"kind\": \"author\",\n    \"id\": \"ana\",\n    \"fields\": {\n        \"name\": \"Ana\",\n        \"handle\": \"ana\"\n    }\n}\n", $files['content/author/ana-'.$this->hash('author:ana').'.json']);
        self::assertSame(
            "# a.example — 2026-12-23\n\n- [Les règles](content/page/les-regles-".$this->hash('page:42').".md)\n  - [Le combat](content/page/le-combat-".$this->hash('page:43').".md)\n",
            $files['index.md'],
        );
        self::assertSame(
            "---\narchive:\n  kind: page\n  id: '43'\n  url: 'https://a.example/combat'\ntitle: 'Le combat'\nparent: '42'\n---\n\nVoir [le plan](../../media/plan-ete-".substr(hash('sha256', Samples::PICTURE), 0, 32).".png).\n",
            $files['content/page/le-combat-'.$this->hash('page:43').'.md'],
        );
        self::assertStringEndsWith("\n---\n\nLire [le combat](../../content/page/le-combat-".$this->hash('page:43').".md?x=1#top).\n", $files['content/page/les-regles-'.$this->hash('page:42').'.md']);
    }

    public function testTheManifestSaysWhatTheArchiveHolds(): void
    {
        $files = Zip::unpack(new ArchiveWriter(Samples::models())->write(Samples::package([Samples::combat(), Samples::picture()]))->bytes);
        $manifest = json_decode($files['manifest.json'], true, 512, \JSON_THROW_ON_ERROR);
        unset($files['manifest.json']);
        $declared = [];

        foreach ($files as $path => $bytes) {
            $declared[] = ['path' => $path, 'size' => \strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }

        $picture = hash('sha256', Samples::PICTURE);
        self::assertSame([
            'format' => 'phil-content-archive',
            'version' => 1,
            'origin' => ['id' => 'a.example', 'bases' => ['https://a.example']],
            'exportedAt' => '2026-12-23T10:00:00-05:00',
            'roots' => [['kind' => 'page', 'id' => '43']],
            'items' => [
                [
                    'kind' => 'page',
                    'id' => '43',
                    'url' => 'https://a.example/combat',
                    'references' => [['kind' => 'media', 'id' => 'plan']],
                    'data' => 'content/page/le-combat-'.$this->hash('page:43').'.json',
                    'markdown' => 'content/page/le-combat-'.$this->hash('page:43').'.md',
                ],
                [
                    'kind' => 'media',
                    'id' => 'plan',
                    'url' => 'https://a.example/media/plan.png',
                    'references' => [],
                    'data' => 'content/media/plan-'.$this->hash('media:plan').'.json',
                    'file' => ['name' => 'Plan été.PNG', 'mediaType' => 'image/png', 'size' => 12, 'sha256' => $picture, 'path' => 'media/plan-ete-'.substr($picture, 0, 32).'.png'],
                ],
            ],
            'files' => $declared,
        ], $manifest);
    }

    public function testEachItemHasItsNameWhateverItsTitle(): void
    {
        $names = new EntryNames(new ContentModels());
        $name = static fn (string $title, string $key = 'page:1'): string => $names->item(new Item(Samples::ref($key), ['title' => $title]));
        $hash = $this->hash('page:1');

        self::assertSame('content/page/'.$hash, $name(''));
        self::assertSame('content/page/'.$hash, $name('漢字'));
        self::assertSame('content/page/cafe-oeuvre-aether-strasse-n-1-'.$hash, $name("  Café, Œuvre & Æther «Straße» n° 1 !\n"));
        self::assertSame('content/page/'.str_repeat('a', 60).'-'.$hash, $name(str_repeat('a', 300)));
        self::assertSame('content/page/'.str_repeat('a', 60).'-'.$hash, $name('« '.str_repeat('a', 300)));
        self::assertSame('content/page/'.str_repeat('a', 59).'-'.$hash, $name(str_repeat('a', 59).' b'));
        self::assertSame('content/page/meme-'.$this->hash('page:2'), $name('Même', 'page:2'));
        self::assertMatchesRegularExpression(EntryNames::PATTERN, $name(str_repeat('é', 300)).'.json');
    }

    public function testTheNameOfAMediaFile(): void
    {
        $hash = substr(hash('sha256', 'x'), 0, 32);
        $name = static fn (string $name): string => EntryNames::media(MediaFile::of($name, 'image/png', 'x'));

        self::assertSame('media/ete-'.$hash.'.png', $name('été.PNG'));
        self::assertSame('media/plan-'.$hash, $name('plan'));
        self::assertSame('media/plan-'.$hash, $name('plan.trop-long-1'));
        self::assertSame('media/plan-'.$hash, $name('plan.abcdefghi'));
        self::assertSame('media/plan-'.$hash.'.abcdefgh', $name('plan.abcdefgh'));
        self::assertSame('media/'.$hash.'.htaccess', $name('.htaccess'));
        self::assertSame('media/archive-tar-'.$hash.'.gz', $name('archive.tar.gz'));
    }

    public function testTwoItemsWithTheSameTitleAndTwoMediaWithTheSameBytes(): void
    {
        $media = static fn (string $id, string $name): Item => new Item(Samples::ref('media:'.$id), [], [], null, MediaFile::of($name, 'image/png', Samples::PICTURE));
        $package = Samples::package([Samples::page('1', ['title' => 'Même'], null), Samples::page('2', ['title' => 'Même'], null), $media('a', 'a.png'), $media('b', 'b.png'), $media('c', 'a.png')]);

        $bytes = new ArchiveWriter(Samples::models())->write($package)->bytes;
        $paths = array_values(array_filter(array_keys(Zip::unpack($bytes)), static fn (string $name): bool => str_starts_with($name, 'media/')));

        self::assertCount(2, $paths);
        self::assertEquals($package, new ArchiveReader(Samples::models())->read($bytes)->package);
    }

    public function testTheIndexNamesWhatHoldsATextOnly(): void
    {
        $item = static fn (string $key, array $fields): Item => new Item(Samples::ref($key), $fields);
        $body = Samples::document('x');
        $models = new ContentModels(new ContentModel('page', parent: 'parent'), new ContentModel('folder', body: null));
        $package = Samples::package([
            $item('folder:a', ['title' => '[Dossier]']),
            $item('folder:vide', ['title' => 'Vide']),
            $item('page:1', ['parent' => 'folder:a', 'body' => $body]),
            $item('page:2', ['parent' => '1', 'title' => 'Sans texte']),
            $item('page:3', ['parent' => '1', 'title' => 'Avec', 'body' => null]),
        ]);

        self::assertSame(
            "# a.example — 2026-12-23\n\n- \\[Dossier\\]\n  - [page:1](content/page/".$this->hash('page:1').".md)\n    - [Avec](content/page/avec-".$this->hash('page:3').".md)\n",
            Zip::unpack(new ArchiveWriter($models)->write($package)->bytes)['index.md'],
        );
    }

    public function testADeepTreeStopsIndentingAtTwentyLevels(): void
    {
        $items = [];

        for ($id = 1; $id <= 23; ++$id) {
            $items[] = new Item(Samples::ref('page:'.$id), ['title' => 'T'.$id, 'parent' => (string) ($id - 1), 'body' => null]);
        }

        $lines = explode("\n", Zip::unpack(new ArchiveWriter(Samples::models())->write(Samples::package($items))->bytes)['index.md']);

        self::assertStringStartsWith(str_repeat(' ', 38).'- [T20]', $lines[21]);
        self::assertStringStartsWith(str_repeat(' ', 40).'- [T21]', $lines[22]);
        self::assertStringStartsWith(str_repeat(' ', 40).'- [T23]', $lines[24]);
    }

    public function testAnItemItsModelRefusesIsWrittenAndTold(): void
    {
        $page = Samples::page('42', ['title' => null, 'publishedAt' => 'hier', 'body' => ['blocks' => 'non']]);
        $package = Samples::package([$page]);

        $export = new ArchiveWriter(Samples::models())->write($package);
        $archive = new ArchiveReader(Samples::models())->read($export->bytes);

        self::assertSame([
            [IssueCode::InvalidField, 'title', 'The field "title" is required.'],
            [IssueCode::InvalidField, 'publishedAt', 'The field "publishedAt" is not of the type "datetime": "hier".'],
        ], array_map(static fn (Issue $issue): array => [$issue->code, $issue->detail, $issue->message], \array_slice($export->issues, 0, 2)));
        self::assertSame(IssueCode::InvalidBody, $export->issues[2]->code);
        self::assertSame('body', $export->issues[2]->detail);
        self::assertCount(3, $export->issues);
        self::assertEquals($export->issues, $archive->issues);
        self::assertSame(['page:42' => true], $archive->blocked());
        self::assertCount(3, $archive->issuesOf(Samples::ref('page:42')));
        self::assertSame([], $archive->issuesOf(Samples::ref('page:43')));
        self::assertEquals($package, $archive->package);
    }

    public function testAClosedModelRefusesAFieldItDoesNotName(): void
    {
        $models = new ContentModels(new ContentModel('page', parent: 'parent', rules: [new FieldRule('status')], bookkeeping: ['views', 'saved'], closed: true));
        $page = new Item(Samples::ref('page:1'), ['title' => 'T', 'body' => null, 'parent' => null, 'status' => 'x', 'views' => 1, 'saved' => 2, 'autre' => 1, 'encore' => 2]);

        $issues = new ArchiveWriter($models)->write(Samples::package([$page]))->issues;

        self::assertSame([
            ['autre', 'The kind "page" has no field "autre".'],
            ['encore', 'The kind "page" has no field "encore".'],
        ], array_map(static fn (Issue $issue): array => [$issue->detail, $issue->message], $issues));
    }

    public function testAnItemThatIsItsOwnAncestorIsInError(): void
    {
        $package = Samples::package([Samples::page('1', ['parent' => '2'], null), Samples::page('2', ['parent' => 'page:1'], null)]);

        $issues = new ArchiveWriter(Samples::models())->write($package)->issues;

        self::assertSame(['page:1', 'page:2'], array_map(static fn (Issue $issue): string => $issue->ref->key(), $issues));
        self::assertSame(IssueCode::ParentCycle, $issues[0]->code);
        self::assertSame('The item is its own ancestor.', $issues[0]->message);
        self::assertSame('parent', $issues[0]->detail);
    }

    public function testWhatTheMarkdownSimplifiesIsTold(): void
    {
        $page = Samples::page('42', ['body' => Samples::document('<u class="cdx-underline">souligné</u>')]);

        $issues = new ArchiveWriter(Samples::models())->write(Samples::package([$page]))->issues;

        self::assertCount(1, $issues);
        self::assertSame(IssueCode::Simplified, $issues[0]->code);
        self::assertSame('inline.u', $issues[0]->detail);
        self::assertSame('The Markdown file simplifies: inline.u.', $issues[0]->message);
        self::assertTrue($issues[0]->ref->equals(Samples::ref('page:42')));
    }

    public function testAnArchiveOverTheLimitsIsNotWritten(): void
    {
        $this->expectException(InvalidArchive::class);
        $this->expectExceptionMessageIsOrContains('The archive holds more than 8 files.');

        new ArchiveWriter(Samples::models(), new Limits(entries: 8))->write(Samples::package());
    }

    public function testASiteOnLocalhostIsReadOnlyWhenAllowed(): void
    {
        $package = new TransferPackage(new Origin('dev', ['http://localhost:8000'], true), new DateTimeImmutable('2026-12-23T10:00:00+00:00'), [Samples::ref('author:ana')], [Samples::author()]);
        $bytes = new ArchiveWriter(Samples::models())->write($package)->bytes;

        self::assertEquals($package, new ArchiveReader(Samples::models(), allowLocalhost: true)->read($bytes)->package);
        $this->expectException(InvalidArchive::class);

        new ArchiveReader(Samples::models())->read($bytes);
    }

    private function hash(string $key): string
    {
        return substr(hash('sha256', $key), 0, 32);
    }

    public function testAnItemWithoutFieldAndATextWithSigns(): void
    {
        $files = Zip::unpack(new ArchiveWriter()->write(Samples::package([new Item(Samples::ref('note:1')), new Item(Samples::ref('note:2'), ['title' => 'é/', 'body' => null])]))->bytes);

        self::assertSame("{\n    \"kind\": \"note\",\n    \"id\": \"1\",\n    \"fields\": {}\n}\n", $files['content/note/'.$this->hash('note:1').'.json']);
        self::assertStringContainsString('"title": "é/"', $files['content/note/e-'.$this->hash('note:2').'.json']);
        self::assertSame("---\narchive:\n  kind: note\n  id: '2'\ntitle: é/\n---\n\n", $files['content/note/e-'.$this->hash('note:2').'.md']);
    }

    public function testAModelIsOpenUnlessItSaysOtherwise(): void
    {
        self::assertSame([], new ArchiveWriter(new ContentModels(new ContentModel('page')))->write(Samples::package([new Item(Samples::ref('page:1'), ['autre' => 1])]))->issues);
    }
}
