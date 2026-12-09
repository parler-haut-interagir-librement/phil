<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListDefinition::class)]
#[CoversClass(Text::class)]
#[CoversClass(InvalidCuratedList::class)]
final class ListDefinitionTest extends TestCase
{
    public function testAListIsPrivateAndUnrankedByDefault(): void
    {
        $definition = new ListDefinition('Best of 2026');

        self::assertSame('Best of 2026', $definition->title);
        self::assertSame('', $definition->description);
        self::assertSame(Access::Private, $definition->access);
        self::assertFalse($definition->ranked);
    }

    public function testTheTitleAndTheDescriptionAreTrimmedAndTheirLineBreaksMadeOne(): void
    {
        $definition = new ListDefinition("  Best of 2026 \t", "\n Our picks.\r\nIn no order. \r\n");

        self::assertSame('Best of 2026', $definition->title);
        self::assertSame("Our picks.\nIn no order.", $definition->description);
    }

    public function testTheBoundsCountCharactersNotBytes(): void
    {
        $definition = new ListDefinition(str_repeat('é', 100), str_repeat('é', 1000));

        self::assertSame(100, mb_strlen($definition->title));
        self::assertSame(1000, mb_strlen($definition->description));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidTexts(): iterable
    {
        yield 'an empty title' => ['', '', 'The title of a list is 1 to 100 characters.'];
        yield 'a blank title' => [" \n ", '', 'The title of a list is 1 to 100 characters.'];
        yield 'a title too long' => [str_repeat('a', 101), '', 'The title of a list is at most 100 characters, without a control character.'];
        yield 'a title on two lines' => ["a\nb", '', 'The title of a list is at most 100 characters, without a control character.'];
        yield 'a title with a control character' => ["a\u{200B}b", '', 'The title of a list is at most 100 characters, without a control character.'];
        yield 'a title not in UTF-8' => ["a\xffb", '', 'The title of a list is UTF-8.'];
        yield 'a description too long' => ['a', str_repeat('a', 1001), 'The description of a list is at most 1000 characters, without a control character other than a line break.'];
        yield 'a description with a tab' => ['a', "a\tb", 'The description of a list is at most 1000 characters, without a control character other than a line break.'];
        yield 'a description with a lone carriage return' => ['a', "a\rb", 'The description of a list is at most 1000 characters, without a control character other than a line break.'];
        yield 'a description not in UTF-8' => ['a', "\xff", 'The description of a list is UTF-8.'];
    }

    #[DataProvider('invalidTexts')]
    public function testATextIsRefused(string $title, string $description, string $message): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs($message);

        new ListDefinition($title, $description);
    }

    public function testAListIsReadFromAnArrayAndGivenBack(): void
    {
        $data = ['title' => 'Best of 2026', 'description' => 'Our picks.', 'access' => 'open', 'ranked' => true];
        $definition = ListDefinition::fromArray($data);

        self::assertSame(Access::Open, $definition->access);
        self::assertTrue($definition->ranked);
        self::assertSame($data, $definition->toArray());
    }

    public function testAnArrayGivesTheDefaultsOfWhatItLeavesOut(): void
    {
        self::assertSame(
            ['title' => 'Picks', 'description' => '', 'access' => 'private', 'ranked' => false],
            ListDefinition::fromArray(['title' => 'Picks'])->toArray(),
        );
    }

    public function testAClosedListIsRead(): void
    {
        self::assertSame(Access::Closed, ListDefinition::fromArray(['title' => 'Picks', 'access' => 'closed'])->access);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function invalidArrays(): iterable
    {
        yield 'an unknown key' => [['title' => 'a', 'votes' => true], 'A list takes only: title, description, access, ranked.'];
        yield 'a numeric key' => [['title' => 'a', 0 => 'b'], 'A list takes only: title, description, access, ranked.'];
        yield 'no title' => [[], 'The "title" and the "description" of a list are strings.'];
        yield 'a title of null' => [['title' => null], 'The "title" and the "description" of a list are strings.'];
        yield 'a title of a number' => [['title' => 1], 'The "title" and the "description" of a list are strings.'];
        yield 'a description of a number' => [['title' => 'a', 'description' => 1], 'The "title" and the "description" of a list are strings.'];
        yield 'a ranked of a string' => [['title' => 'a', 'ranked' => 'yes'], 'The "ranked" of a list is true or false.'];
        yield 'a ranked of a number' => [['title' => 'a', 'ranked' => 1], 'The "ranked" of a list is true or false.'];
        yield 'an unknown access' => [['title' => 'a', 'access' => 'public'], 'The "access" of a list is "private", "closed" or "open".'];
        yield 'an access of a number' => [['title' => 'a', 'access' => 1], 'The "access" of a list is "private", "closed" or "open".'];
        yield 'an access in uppercase' => [['title' => 'a', 'access' => 'OPEN'], 'The "access" of a list is "private", "closed" or "open".'];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('invalidArrays')]
    public function testAnArrayIsRefused(array $data, string $message): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs($message);

        ListDefinition::fromArray($data);
    }
}
