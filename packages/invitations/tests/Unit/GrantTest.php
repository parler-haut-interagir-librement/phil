<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Grant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Grant::class)]
final class GrantTest extends TestCase
{
    public function testAGrantRoundTripsThroughJson(): void
    {
        $grant = new Grant('learner', ['cohort/2027', '7']);

        self::assertSame('{"role":"learner","groups":["cohort/2027","7"]}', $grant->toJson());
        self::assertEquals($grant, Grant::fromJson($grant->toJson()));
        self::assertEquals(new Grant(), Grant::fromJson('{"role":null,"groups":[]}'));
    }

    public function testSixteenGroupsAreAllowed(): void
    {
        $groups = array_map(static fn (int $i): string => 'g'.$i, range(1, 16));

        self::assertSame($groups, new Grant(null, $groups)->groups);
    }

    /**
     * @return iterable<string, array{?string, list<string>, string}>
     */
    public static function refused(): iterable
    {
        yield 'uppercase role' => ['Admin', [], 'A role is 1 to 64'];
        yield 'role starting with a digit' => ['1st', [], 'A role is 1 to 64'];
        yield 'role of 65 characters' => [str_repeat('r', 65), [], 'A role is 1 to 64'];
        yield 'empty role' => ['', [], 'A role is 1 to 64'];
        yield 'seventeen groups' => [null, array_map(static fn (int $i): string => 'g'.$i, range(1, 17)), 'joins 16 groups at the most'];
        yield 'group named twice' => [null, ['a', 'b', 'a'], 'A group is named once'];
        yield 'numeric group named twice' => [null, ['7', '7'], 'A group is named once'];
        yield 'role with a line feed' => ["learner\n", [], 'A role is 1 to 64'];
        yield 'invalid group' => [null, ['bad group'], 'A scope is 1 to 100'];
    }

    /**
     * @param list<string> $groups
     */
    #[DataProvider('refused')]
    public function testAGrantIsRefused(?string $role, array $groups, string $message): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Grant($role, $groups);
    }

    public function testASixtyFourCharacterRoleIsAllowed(): void
    {
        self::assertSame('r'.str_repeat('-', 63), new Grant('r'.str_repeat('-', 63))->role);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenJson(): iterable
    {
        yield 'not json' => ['{', 'A stored grant is not JSON.'];
        yield 'too deep' => ['{"role":null,"groups":[["x"]]}', 'A stored grant is not JSON.'];
        yield 'a list' => ['[1]', 'A stored grant is {'];
        yield 'a string' => ['"x"', 'A stored grant is {'];
        yield 'no role' => ['{"groups":[]}', 'A stored grant is {'];
        yield 'no groups' => ['{"role":null}', 'A stored grant is {'];
        yield 'role and an unknown key' => ['{"role":null,"x":1}', 'A stored grant is {'];
        yield 'groups and an unknown key' => ['{"x":1,"groups":[]}', 'A stored grant is {'];
        yield 'extra key' => ['{"role":null,"groups":[],"x":1}', 'A stored grant is {'];
        yield 'numeric role' => ['{"role":1,"groups":[]}', 'A stored grant is {'];
        yield 'groups as object' => ['{"role":null,"groups":{"a":"b"}}', 'A stored grant is {'];
        yield 'groups as string' => ['{"role":null,"groups":"a"}', 'A stored grant is {'];
        yield 'numeric group' => ['{"role":null,"groups":[1]}', 'A group of a stored grant is a string.'];
    }

    #[DataProvider('brokenJson')]
    public function testABrokenStoredGrantIsRefused(string $json, string $message): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains($message);

        Grant::fromJson($json);
    }
}
