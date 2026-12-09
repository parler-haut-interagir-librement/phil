<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Identifier;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Step;
use Phil\ContentTransfer\Strategy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Identifier::class)]
#[CoversClass(ItemRef::class)]
#[CoversClass(MediaFile::class)]
#[CoversClass(Item::class)]
#[CoversClass(Origin::class)]
#[CoversClass(Rules::class)]
#[CoversClass(Action::class)]
#[CoversClass(Step::class)]
#[CoversClass(Incoming::class)]
#[CoversClass(InMemoryIdentityMap::class)]
#[CoversClass(InvalidTransfer::class)]
final class ValuesTest extends TestCase
{
    public function testAnItemRefHasAKindAndAnIdentifier(): void
    {
        $ref = new ItemRef('page-v2', 'Page élémentaire 1');

        self::assertSame('page-v2', $ref->kind);
        self::assertSame('Page élémentaire 1', $ref->id);
        self::assertSame('page-v2:Page élémentaire 1', $ref->key());
        self::assertEquals($ref, ItemRef::fromKey('page-v2:Page élémentaire 1'));
        self::assertTrue($ref->equals(new ItemRef('page-v2', 'Page élémentaire 1')));
        self::assertFalse($ref->equals(new ItemRef('page', 'Page élémentaire 1')));
        self::assertEquals(new ItemRef('page', 'a:b'), ItemRef::fromKey('page:a:b'));
        self::assertSame(str_repeat('a', 32), Identifier::kind(str_repeat('a', 32)));
        self::assertSame(str_repeat('é', 95).'a', Identifier::id(str_repeat('é', 95).'a'));
    }

    public function testAnItemRefChecksItsParts(): void
    {
        foreach ([['Page', '1'], ['page', '']] as [$kind, $id]) {
            try {
                new ItemRef($kind, $id);
                self::fail('The reference is refused.');
            } catch (InvalidTransfer $invalidTransfer) {
                self::assertMatchesRegularExpression('/^(A kind|The identifier of an item) /', $invalidTransfer->getMessage());
            }
        }
    }

    public function testAKeyWithoutAColonIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The key of an item is its kind and its identifier, joined by ":".');

        ItemRef::fromKey('page');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKinds(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Page'];
        yield 'starting with a digit' => ['1page'];
        yield 'with a colon' => ['page:x'];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'with a line break at the end' => ["page\n"];
    }

    #[DataProvider('badKinds')]
    public function testABadKindIsRefused(string $kind): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('A kind is 1 to 32 lowercase letters');

        Identifier::kind($kind);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIds(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'a control character' => ["a\tb"];
        yield 'a line break at the end' => ["ab\n"];
        yield 'not UTF-8' => ["a\xFF"];
    }

    #[DataProvider('badIds')]
    public function testABadIdentifierIsRefused(string $id): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The identifier of an item is 1 to 191 bytes of printable UTF-8.');

        Identifier::id($id);
    }

    public function testSitesAndFields(): void
    {
        self::assertSame('a', Identifier::site('a'));
        self::assertSame('site-a.example', Identifier::site('site-a.example'));
        self::assertSame(str_repeat('a', 100), Identifier::site(str_repeat('a', 100)));
        self::assertSame('_body.fr-ca', Identifier::field('_body.fr-ca'));
        self::assertSame('B'.str_repeat('a', 99), Identifier::field('B'.str_repeat('a', 99)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSites(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Site'];
        yield 'ending with a dot' => ['site.'];
        yield 'starting with a dash' => ['-site'];
        yield 'too long' => [str_repeat('a', 101)];
        yield 'with a line break at the end' => ["site\n"];
    }

    #[DataProvider('badSites')]
    public function testABadSiteIsRefused(string $site): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The identifier of a site is 1 to 100 lowercase letters');

        Identifier::site($site);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badFields(): iterable
    {
        yield 'empty' => [''];
        yield 'starting with a digit' => ['1title'];
        yield 'with a space' => ['a title'];
        yield 'too long' => ['a'.str_repeat('b', 100)];
        yield 'with a line break at the end' => ["title\n"];
    }

    #[DataProvider('badFields')]
    public function testABadFieldNameIsRefused(string $field): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The name of a field is 1 to 100 letters');

        Identifier::field($field);
    }

    public function testAMediaFileIsComputedFromItsBytes(): void
    {
        $file = MediaFile::of('Plan du donjon.webp', 'image/webp', 'bytes');

        self::assertSame('Plan du donjon.webp', $file->name);
        self::assertSame('image/webp', $file->mediaType);
        self::assertSame(5, $file->size);
        self::assertSame(hash('sha256', 'bytes'), $file->sha256);
        self::assertTrue($file->matches('bytes'));
        self::assertFalse($file->matches('bytez'));
        self::assertFalse(new MediaFile('a', 'image/webp', 6, hash('sha256', 'bytes'))->matches('bytes'));
        self::assertSame(0, MediaFile::of(str_repeat('é', 127).'a', 'application/vnd.oasis.opendocument+zip', '')->size);
        self::assertSame('ā.png', MediaFile::of('ā.png', 'image/png', '')->name);
    }

    /**
     * @return iterable<string, array{string, string, int, string, string}>
     */
    public static function badFiles(): iterable
    {
        $sha = hash('sha256', '');

        yield 'empty name' => ['', 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a path' => ['a/b.png', 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a Windows path' => ['a\b.png', 'image/png', 0, $sha, 'The name of a media file'];
        yield 'dot' => ['.', 'image/png', 0, $sha, 'The name of a media file'];
        yield 'dot dot' => ['..', 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a control character' => ["a\nb.png", 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a line break at the end' => ["a.png\n", 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a name that is no UTF-8' => ["a\xFF.png", 'image/png', 0, $sha, 'The name of a media file'];
        yield 'a name too long' => [str_repeat('a', 256), 'image/png', 0, $sha, 'The name of a media file'];
        yield 'uppercase type' => ['a.png', 'Image/PNG', 0, $sha, 'A media type'];
        yield 'no subtype' => ['a.png', 'image', 0, $sha, 'A media type'];
        yield 'a type with a line break' => ['a.png', "image/png\n", 0, $sha, 'A media type'];
        yield 'a negative size' => ['a.png', 'image/png', -1, $sha, 'The size of a media file'];
        yield 'an uppercase hash' => ['a.png', 'image/png', 0, strtoupper($sha), 'The SHA-256'];
        yield 'a prefixed hash' => ['a.png', 'image/png', 0, 'x'.$sha, 'The SHA-256'];
        yield 'a short hash' => ['a.png', 'image/png', 0, substr($sha, 1), 'The SHA-256'];
        yield 'a hash with a line break' => ['a.png', 'image/png', 0, $sha."\n", 'The SHA-256'];
    }

    #[DataProvider('badFiles')]
    public function testABadMediaFileIsRefused(string $name, string $type, int $size, string $sha256, string $message): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains($message);

        new MediaFile($name, $type, $size, $sha256);
    }

    public function testAnItemKeepsItsFieldsAndItsReferencesOnce(): void
    {
        $author = new ItemRef('author', 'ana');
        $media = new ItemRef('media', '7');
        $item = new Item(new ItemRef('page', '1'), ['title' => 'Salut', 'tags' => ['a', ['b' => 1.5]], 'draft' => false, 'note' => null], [$author, $media, $author], 'https://site.example/p/1');

        self::assertSame(['title' => 'Salut', 'tags' => ['a', ['b' => 1.5]], 'draft' => false, 'note' => null], $item->fields);
        self::assertSame([$author, $media], $item->references);
        self::assertSame('https://site.example/p/1', $item->url);
        self::assertNull($item->file);
        self::assertSame([], new Item($author)->fields);
        self::assertCount(1000, new Item($author, [], array_map(static fn (int $i): ItemRef => new ItemRef('page', (string) $i), range(1, 1000)))->references);
    }

    public function testAFieldNestsSixteenDeep(): void
    {
        $value = 'deep';

        for ($i = 0; $i < 16; ++$i) {
            $value = [$value];
        }

        self::assertSame(['body' => $value], new Item(new ItemRef('page', '1'), ['body' => $value])->fields);

        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The value of a field nests 16 lists or maps at most.');

        new Item(new ItemRef('page', '1'), ['body' => [$value]]);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function badFieldValues(): iterable
    {
        yield 'a numbered field' => [['a'], 'The name of a field'];
        yield 'a badly named field' => [['a b' => 1], 'The name of a field'];
        yield 'a string that is no UTF-8' => [['title' => "\xFF"], 'A string in a field is UTF-8.'];
        yield 'a nested string that is no UTF-8' => [['tags' => ["\xFF"]], 'A string in a field is UTF-8.'];
        yield 'an infinite number' => [['n' => \INF], 'A number in a field is finite.'];
        yield 'not a number' => [['n' => \NAN], 'A number in a field is finite.'];
        yield 'an object' => [['o' => new stdClass()], 'A field holds null'];
        yield 'a nested object' => [['o' => [new stdClass()]], 'A field holds null'];
    }

    /**
     * @param array<array-key, mixed> $fields
     */
    #[DataProvider('badFieldValues')]
    public function testABadFieldIsRefused(array $fields, string $message): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Item(new ItemRef('page', '1'), $fields);
    }

    public function testAnItemPointsToAThousandItemsAtMost(): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('An item points to 1000 other items at most.');

        new Item(new ItemRef('page', '0'), [], array_map(static fn (int $i): ItemRef => new ItemRef('page', (string) $i), range(1, 1001)));
    }

    public function testAnOriginKeepsItsBasesNormalisedTheLongestFirst(): void
    {
        $origin = new Origin('site.example', ['HTTPS://Site.Example/', 'https://media.site.example/uploads/', 'https://site.example']);

        self::assertSame('site.example', $origin->id);
        self::assertSame(['https://media.site.example/uploads', 'https://site.example'], $origin->bases);
        self::assertFalse($origin->allowLocalhost);
        self::assertSame('https://site.example/p/1', $origin->keyOf('https://SITE.example/p/1/'));
        self::assertSame('https://site.example', $origin->keyOf('https://site.example/?q=1#top'));
        self::assertSame('https://media.site.example/uploads/a.png', $origin->keyOf('https://media.site.example/uploads/a.png?v=2'));
        self::assertNull($origin->keyOf('https://media.site.example/other/a.png'));
        self::assertNull($origin->keyOf('https://site.example.org/p/1'));
        self::assertNull($origin->keyOf('not an address'));
        self::assertNull($origin->keyOf('http://localhost/p/1'));
        self::assertSame('http://localhost:8000/p/1', new Origin('dev', ['http://localhost:8000'], true)->keyOf('http://localhost:8000/p/1'));
        self::assertNull(new Origin('dev', ['https://site.example/blog'])->keyOf('https://site.example/blogroll'));
        self::assertCount(8, new Origin('a', array_map(static fn (int $i): string => 'https://s'.$i.'.example', range(1, 8)))->bases);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function badBases(): iterable
    {
        yield 'none' => [[]];
        yield 'nine' => [array_map(static fn (int $i): string => 'https://s'.$i.'.example', range(1, 9))];
        yield 'not an address' => [['site.example']];
        yield 'with a query' => [['https://site.example/?a=1']];
        yield 'with a fragment' => [['https://site.example/#top']];
        yield 'on localhost' => [['http://localhost']];
    }

    /**
     * @param list<string> $bases
     */
    #[DataProvider('badBases')]
    public function testBadBasesAreRefused(array $bases): void
    {
        $this->expectException(InvalidTransfer::class);

        new Origin('site', $bases);
    }

    public function testABadOriginIdentifierIsRefused(): void
    {
        $this->expectException(InvalidTransfer::class);
        $this->expectExceptionMessageIsOrContains('The identifier of a site');

        new Origin('Site', ['https://site.example']);
    }

    public function testRulesChooseByItemThenKindThenDefault(): void
    {
        $page = new ItemRef('page', '1');
        $ana = new ItemRef('author', 'ana');
        $rules = Rules::defaults()->withKind('author', Strategy::Attach)->withItem($ana, Strategy::Skip)->withKind('author', Strategy::AttachOrCopy);

        self::assertSame(Strategy::Copy, $rules->default);
        self::assertSame(Strategy::Copy, $rules->strategyFor($page));
        self::assertSame(Strategy::AttachOrCopy, $rules->strategyFor(new ItemRef('author', 'bob')));
        self::assertSame(Strategy::Skip, $rules->strategyFor($ana));
        self::assertSame(Strategy::Skip, $rules->withItem($ana, Strategy::Skip)->withKind('term', Strategy::Copy)->strategyFor($ana));
        self::assertFalse($rules->keepExisting);
        self::assertTrue($rules->keepingExisting()->keepExisting);
        self::assertFalse($rules->keepingExisting()->keepingExisting(false)->keepExisting);
        self::assertSame(Strategy::Skip, $rules->keepingExisting()->strategyFor($ana));
        self::assertSame(Strategy::AttachOrCopy, $rules->keepingExisting()->withItem($page, Strategy::Attach)->strategyFor(new ItemRef('author', 'bob')));
        self::assertSame(Strategy::Attach, $rules->withItem($page, Strategy::Attach)->keepingExisting()->strategyFor($page));
        self::assertSame(Strategy::Skip, Rules::defaults(Strategy::Skip)->strategyFor($page));
        self::assertTrue(Rules::defaults()->keepingExisting()->withKind('a', Strategy::Copy)->withItem($page, Strategy::Copy)->keepExisting);
    }

    public function testRulesRefuseABadKind(): void
    {
        $this->expectException(InvalidTransfer::class);

        Rules::defaults()->withKind('Author', Strategy::Attach);
    }

    public function testActionsSayWhetherTheItemArrivesAndIsWritten(): void
    {
        $arrive = array_values(array_filter(Action::cases(), static fn (Action $action): bool => $action->arrives()));
        $write = array_values(array_filter(Action::cases(), static fn (Action $action): bool => $action->writes()));

        self::assertSame([Action::Create, Action::Update, Action::Keep, Action::Link], $arrive);
        self::assertSame([Action::Create, Action::Update], $write);
    }

    public function testAStepAndAnIncomingRecord(): void
    {
        $ref = new ItemRef('page', '1');
        $step = new Step($ref, Action::Create);

        self::assertNull($step->targetId);
        self::assertSame('t1', $step->withTarget('t1')->targetId);
        self::assertSame(Action::Create, $step->withTarget('t1')->action);
        self::assertSame($ref, $step->withTarget('t1')->ref);

        $incoming = new Incoming(new Item($ref), ['title' => 'a'], ['media:7' => 't7', 'author:ana' => null], 'bytes');
        self::assertSame('t7', $incoming->targetOf(new ItemRef('media', '7')));
        self::assertNull($incoming->targetOf(new ItemRef('author', 'ana')));
        self::assertNull($incoming->targetOf(new ItemRef('term', 'x')));
        self::assertSame('bytes', $incoming->bytes);
    }

    public function testTheInMemoryIdentityMap(): void
    {
        $map = new InMemoryIdentityMap();
        $ref = new ItemRef('page', '1');

        self::assertNull($map->targetOf('site-a', $ref));
        $map->remember('site-a', $ref, 't1');
        $map->remember('site-a', new ItemRef('page', '2'), 't2');
        self::assertSame('t1', $map->targetOf('site-a', $ref));
        self::assertNull($map->targetOf('site-b', $ref));
        $map->remember('site-a', $ref, 't9');
        self::assertSame('t9', $map->targetOf('site-a', $ref));
        $map->forget('site-a', $ref);
        self::assertNull($map->targetOf('site-a', $ref));
        self::assertSame('t2', $map->targetOf('site-a', new ItemRef('page', '2')));
        $map->forget('site-b', $ref);
    }

    public function testTheIdentityMapChecksWhatItKeeps(): void
    {
        $map = new InMemoryIdentityMap();

        try {
            $map->remember('Site', new ItemRef('page', '1'), 't1');
            self::fail('A bad site is refused.');
        } catch (InvalidTransfer) {
        }

        $this->expectException(InvalidTransfer::class);

        $map->remember('site', new ItemRef('page', '1'), '');
    }
}
