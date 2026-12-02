<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Identifier;
use Phil\Spaces\SpaceRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(SpaceRef::class)]
#[CoversClass(InvalidSpace::class)]
#[CoversClass(InvalidModule::class)]
final class IdentifierTest extends TestCase
{
    public function testTheValidIdentifiersComeBackUnchanged(): void
    {
        self::assertSame('a', Identifier::name('a'));
        self::assertSame('forum_2', Identifier::name('forum_2'));
        self::assertSame('a'.str_repeat('b', 63), Identifier::name('a'.str_repeat('b', 63)));
        self::assertSame('forum', Identifier::definitionName('forum'));
        self::assertSame('forum', Identifier::permission('forum.post'));
        self::assertSame('a'.str_repeat('b', 63), Identifier::permission('a'.str_repeat('b', 63).'.x'.str_repeat('y', 63)));
        self::assertSame('courses', Identifier::definitionPermission('courses.grade_2'));
        self::assertSame('group 7 ✓', Identifier::spaceId('group 7 ✓'));
        self::assertSame(str_repeat('g', 191), Identifier::spaceId(str_repeat('g', 191)));
        self::assertSame('app_space:forum-index.v2', Identifier::route('app_space:forum-index.v2'));
        self::assertSame(str_repeat('r', 191), Identifier::route(str_repeat('r', 191)));
        self::assertSame('spaces.tab.forum', Identifier::label('spaces.tab.forum'));
        self::assertSame(str_repeat('é', 200), Identifier::label(str_repeat('é', 200)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Forum'];
        yield 'starts with a digit' => ['2forum'];
        yield 'starts with an underscore' => ['_forum'];
        yield 'dash' => ['forum-2'];
        yield '65 characters' => ['a'.str_repeat('b', 64)];
        yield 'trailing new line' => ["forum\n"];
        yield 'leading text' => ["x\nforum"];
    }

    #[DataProvider('refusedNames')]
    public function testANameIsRefusedAtRunTime(string $name): void
    {
        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('The role "');
        $this->expectExceptionMessageIsOrContains('" is refused: a name is 1 to 64 lowercase letters, digits or "_", starting with a letter.');

        Identifier::name($name, 'role');
    }

    #[DataProvider('refusedNames')]
    public function testANameIsRefusedInADefinition(string $name): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('The setting "');

        Identifier::definitionName($name, 'setting');
    }

    public function testTheDefaultWordOfARefusalIsName(): void
    {
        try {
            Identifier::name('X');
            self::fail('A name was accepted.');
        } catch (InvalidSpace $invalidSpace) {
            self::assertStringStartsWith('The name "X" is refused', $invalidSpace->getMessage());
        }

        try {
            Identifier::definitionName('X');
            self::fail('A name was accepted.');
        } catch (InvalidModule $invalidModule) {
            self::assertStringStartsWith('The name "X" is refused', $invalidModule->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedPermissions(): iterable
    {
        yield 'no action' => ['forum'];
        yield 'empty action' => ['forum.'];
        yield 'two dots' => ['forum.post.reply'];
        yield 'uppercase' => ['forum.Post'];
        yield 'trailing new line' => ["forum.post\n"];
        yield 'leading text' => ["x\nforum.post"];
        yield 'long action' => ['forum.'.str_repeat('p', 65)];
    }

    #[DataProvider('refusedPermissions')]
    public function testAPermissionIsAModuleAndAnAction(string $permission): void
    {
        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('is refused: a permission is a module name and an action joined by a dot, such as "forum.post".');

        Identifier::permission($permission);
    }

    #[DataProvider('refusedPermissions')]
    public function testADeclaredPermissionIsAModuleAndAnAction(string $permission): void
    {
        $this->expectException(InvalidModule::class);

        Identifier::definitionPermission($permission);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSpaceIds(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield '192 bytes' => [str_repeat('g', 192)];
        yield 'control character' => ["group\n"];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedSpaceIds')]
    public function testASpaceIdentifierIsPrintable(string $id): void
    {
        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('A space identifier is 1 to 191 bytes of printable UTF-8, not only spaces.');

        Identifier::spaceId($id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedRoutes(): iterable
    {
        yield 'empty' => [''];
        yield 'slash' => ['space/forum'];
        yield 'space' => ['space forum'];
        yield '192 characters' => [str_repeat('r', 192)];
        yield 'trailing new line' => ["space_forum\n"];
    }

    #[DataProvider('refusedRoutes')]
    public function testARouteIsARouteName(string $route): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('A route is a route name of 1 to 191 letters, digits, "_", ".", ":" or "-".');

        Identifier::route($route);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLabels(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['  '];
        yield '201 characters' => [str_repeat('é', 201)];
        yield 'control character' => ["Forum\t"];
        yield 'not UTF-8' => ["\xC3"];
        // A format character whose bytes are all printable once read as single bytes: only the Unicode reading refuses it.
        yield 'format character' => ["Forum\u{FEFF}"];
    }

    public function testALabelWhoseBytesAreControlsWhenReadOneByOneIsAccepted(): void
    {
        self::assertSame('Ā', Identifier::label('Ā'));
    }

    #[DataProvider('refusedLabels')]
    public function testALabelIsAPrintableText(string $label): void
    {
        $this->expectException(InvalidModule::class);
        $this->expectExceptionMessageIsOrContains('A label is 1 to 200 characters of printable UTF-8, not only spaces.');

        Identifier::label($label);
    }

    public function testAnExcerptIsPrintableAndShort(): void
    {
        self::assertSame('a?b', Identifier::excerpt("a\nb"));
        self::assertSame('?', Identifier::excerpt("\xFF"));
        self::assertSame(str_repeat('x', 79).'…', Identifier::excerpt(str_repeat('x', 200)));
        self::assertSame(str_repeat('x', 80), Identifier::excerpt(str_repeat('x', 80)));
    }

    public function testASpaceIsAKindAndAnIdentifier(): void
    {
        $space = new SpaceRef('group', 'g:42');

        self::assertSame('group', $space->kind);
        self::assertSame('g:42', $space->id);
        self::assertSame('group:g:42', $space->key());
        self::assertTrue($space->equals(new SpaceRef('group', 'g:42')));
        self::assertFalse($space->equals(new SpaceRef('group', 'g:43')));
        self::assertFalse($space->equals(new SpaceRef('organization', 'g:42')));
    }

    public function testASpaceRefusesABadKind(): void
    {
        $this->expectException(InvalidSpace::class);
        $this->expectExceptionMessageIsOrContains('The kind of space "Group" is refused');

        new SpaceRef('Group', '42');
    }

    public function testASpaceRefusesABadIdentifier(): void
    {
        $this->expectException(InvalidSpace::class);

        new SpaceRef('group', '');
    }
}
