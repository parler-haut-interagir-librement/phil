<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListDefinition::class)]
#[CoversClass(InvalidUserList::class)]
final class ListDefinitionTest extends TestCase
{
    public function testAListIsPrivateInclusiveAndShowsRepliesWithinItByDefault(): void
    {
        $definition = new ListDefinition('Friends');

        self::assertSame('Friends', $definition->title);
        self::assertSame('', $definition->description);
        self::assertSame(Visibility::Private, $definition->visibility);
        self::assertFalse($definition->exclusive);
        self::assertSame(RepliesPolicy::List, $definition->repliesPolicy);
    }

    public function testTheTitleAndTheDescriptionAreTrimmedAndTheirLineBreaksMadeOne(): void
    {
        $definition = new ListDefinition("  Players \t", "\n Our table.\r\nBring dice. \r\n");

        self::assertSame('Players', $definition->title);
        self::assertSame("Our table.\nBring dice.", $definition->description);
    }

    public function testTheBoundsCountCharactersNotBytes(): void
    {
        $definition = new ListDefinition(str_repeat('é', 100), str_repeat('é', 500));

        self::assertSame(100, mb_strlen($definition->title));
        self::assertSame(500, mb_strlen($definition->description));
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
        yield 'a description too long' => ['a', str_repeat('a', 501), 'The description of a list is at most 500 characters, without a control character other than a line break.'];
        yield 'a description with a tab' => ['a', "a\tb", 'The description of a list is at most 500 characters, without a control character other than a line break.'];
        yield 'a description with a lone carriage return' => ['a', "a\rb", 'The description of a list is at most 500 characters, without a control character other than a line break.'];
        yield 'a description not in UTF-8' => ['a', "\xff", 'The description of a list is UTF-8.'];
    }

    #[DataProvider('invalidTexts')]
    public function testATitleOrADescriptionIsRefused(string $title, string $description, string $message): void
    {
        $this->expectException(InvalidUserList::class);
        $this->expectExceptionMessageIs($message);

        new ListDefinition($title, $description);
    }

    public function testAListReadsFromAnArrayAndBackTheSame(): void
    {
        $data = ['title' => 'Players', 'description' => "Our table.\nBring dice.", 'visibility' => 'shared', 'exclusive' => true, 'replies_policy' => 'followed'];
        $definition = ListDefinition::fromArray($data);

        self::assertSame(Visibility::Shared, $definition->visibility);
        self::assertTrue($definition->exclusive);
        self::assertSame(RepliesPolicy::Followed, $definition->repliesPolicy);
        self::assertSame($data, $definition->toArray());
    }

    public function testOnlyTheTitleIsRequired(): void
    {
        self::assertSame(
            ['title' => 'Friends', 'description' => '', 'visibility' => 'private', 'exclusive' => false, 'replies_policy' => 'list'],
            ListDefinition::fromArray(['title' => 'Friends'])->toArray(),
        );
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function invalidArrays(): iterable
    {
        yield 'an unknown key' => [['title' => 'a', 'members' => []], 'A list takes only: title, description, visibility, exclusive, replies_policy.'];
        yield 'a numeric key' => [['title' => 'a', 0 => 'b'], 'A list takes only: title, description, visibility, exclusive, replies_policy.'];
        yield 'no title' => [[], 'The "title" and the "description" of a list are strings.'];
        yield 'a title that is a number' => [['title' => 12], 'The "title" and the "description" of a list are strings.'];
        yield 'a description that is not a string' => [['title' => 'a', 'description' => false], 'The "title" and the "description" of a list are strings.'];
        yield 'exclusive as a string' => [['title' => 'a', 'exclusive' => 'yes'], 'The "exclusive" of a list is true or false.'];
        yield 'exclusive as a number' => [['title' => 'a', 'exclusive' => 1], 'The "exclusive" of a list is true or false.'];
        yield 'an unknown visibility' => [['title' => 'a', 'visibility' => 'public'], 'The "visibility" of a list is "private" or "shared".'];
        yield 'a visibility that is not a string' => [['title' => 'a', 'visibility' => true], 'The "visibility" of a list is "private" or "shared".'];
        yield 'an unknown replies policy' => [['title' => 'a', 'replies_policy' => 'all'], 'The "replies_policy" of a list is "followed", "list" or "none".'];
        yield 'a replies policy that is not a string' => [['title' => 'a', 'replies_policy' => ['list']], 'The "replies_policy" of a list is "followed", "list" or "none".'];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('invalidArrays')]
    public function testAnArrayIsReadStrictly(array $data, string $message): void
    {
        $this->expectException(InvalidUserList::class);
        $this->expectExceptionMessageIs($message);

        ListDefinition::fromArray($data);
    }
}
