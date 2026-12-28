<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryTemplateStore::class)]
final class InMemoryTemplateStoreTest extends TestCase
{
    public function testSaveGetReplaceRemove(): void
    {
        $store = new InMemoryTemplateStore();
        self::assertNull($store->get('a'));

        $first = Template::of('a', 'A', Purpose::Content, 'one');
        $store->save($first);
        self::assertSame($first, $store->get('a'));

        $second = Template::of('a', 'A', Purpose::Content, 'two');
        $store->save($second);
        self::assertSame($second, $store->get('a'));

        $store->remove('a');
        $store->remove('missing');
        self::assertNull($store->get('a'));
    }

    public function testTheTemplatesOfAPurposeInScopes(): void
    {
        $book = Scope::container('book', '1');
        $store = new InMemoryTemplateStore(
            $global = Template::of('g', 'G', Purpose::Content, ''),
            $inBook = Template::of('b', 'B', Purpose::Content, '', scope: $book),
            Template::of('o', 'O', Purpose::Content, '', scope: Scope::container('book', '2')),
            Template::of('r', 'R', Purpose::SupportReply, ''),
        );

        self::assertSame([$global, $inBook], $store->of(Purpose::Content, [$book, Scope::global()]));
        self::assertSame([$global], $store->of(Purpose::Content, [Scope::global()]));
        self::assertSame([], $store->of(Purpose::ModerationReply, [Scope::global()]));
        self::assertSame([], $store->of(Purpose::Content, []));
    }

    public function testDefaultsByScopeAndPurpose(): void
    {
        $store = new InMemoryTemplateStore();
        $book = Scope::container('book', '1');

        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault(Scope::global(), Purpose::Content, 'b');
        $store->setDefault($book, Purpose::SupportReply, 'a');

        self::assertSame('a', $store->defaultOf($book, Purpose::Content));
        self::assertSame('b', $store->defaultOf(Scope::global(), Purpose::Content));
        self::assertSame('a', $store->defaultOf($book, Purpose::SupportReply));
        self::assertNull($store->defaultOf($book, Purpose::ModerationReply));
        self::assertNull($store->defaultOf(Scope::container('book', '2'), Purpose::Content));

        $store->setDefault($book, Purpose::Content, null);
        self::assertNull($store->defaultOf($book, Purpose::Content));
        self::assertSame('a', $store->defaultOf($book, Purpose::SupportReply));
    }

    public function testATemplateMovedAwayIsNoLongerTheDefaultItWas(): void
    {
        $store = new InMemoryTemplateStore();
        $book = Scope::container('book', '1');
        $other = Scope::container('book', '2');
        $save = static function (Purpose $purpose, Scope $scope, string $id = 'a') use ($store): void {
            $store->save(Template::of($id, 'A', $purpose, 'x', scope: $scope));
        };
        $save(Purpose::Content, $book);
        $save(Purpose::Content, $book, 'b');
        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault($other, Purpose::Content, 'b');

        $save(Purpose::Content, $book);
        self::assertSame('a', $store->defaultOf($book, Purpose::Content), 'saved again where it is');

        $save(Purpose::Content, $other);
        $save(Purpose::Content, $book);
        self::assertNull($store->defaultOf($book, Purpose::Content), 'moved to another container and back');
        self::assertSame('b', $store->defaultOf($other, Purpose::Content), 'the default of another template');

        $store->setDefault($book, Purpose::Content, 'a');
        $save(Purpose::SupportReply, $book);
        $save(Purpose::Content, $book);
        self::assertNull($store->defaultOf($book, Purpose::Content), 'given another purpose and back');
    }

    public function testATemplateOfTheWholeSiteStaysTheDefaultOfTheContainersOfItsPurpose(): void
    {
        $store = new InMemoryTemplateStore();
        $book = Scope::container('book', '1');
        $save = static function (Purpose $purpose, Scope $scope, string $id = 'a') use ($store): void {
            $store->save(Template::of($id, 'A', $purpose, 'x', scope: $scope));
        };
        $save(Purpose::Content, Scope::global());
        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault(Scope::global(), Purpose::Content, 'a');
        $store->setDefault($book, Purpose::SupportReply, 'a');

        $save(Purpose::Content, Scope::global());

        self::assertSame('a', $store->defaultOf($book, Purpose::Content));
        self::assertSame('a', $store->defaultOf(Scope::global(), Purpose::Content));
        self::assertNull($store->defaultOf($book, Purpose::SupportReply));

        $save(Purpose::Content, $book);

        self::assertSame('a', $store->defaultOf($book, Purpose::Content));
        self::assertNull($store->defaultOf(Scope::global(), Purpose::Content));
    }

    public function testRemovingATemplateClearsItsDefaults(): void
    {
        $store = new InMemoryTemplateStore(Template::of('a', 'A', Purpose::Content, ''), Template::of('b', 'B', Purpose::Content, ''));
        $book = Scope::container('book', '1');
        $store->setDefault($book, Purpose::Content, 'a');
        $store->setDefault(Scope::global(), Purpose::Content, 'a');
        $store->setDefault(Scope::global(), Purpose::SupportReply, 'b');

        $store->remove('a');

        self::assertNull($store->defaultOf($book, Purpose::Content));
        self::assertNull($store->defaultOf(Scope::global(), Purpose::Content));
        self::assertSame('b', $store->defaultOf(Scope::global(), Purpose::SupportReply));
    }
}
