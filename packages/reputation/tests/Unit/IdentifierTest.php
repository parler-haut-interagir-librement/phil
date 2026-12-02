<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use Phil\Reputation\Exception\InvalidReputation;
use Phil\Reputation\Exception\InvalidReputationRules;
use Phil\Reputation\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidReputation::class)]
#[CoversClass(InvalidReputationRules::class)]
final class IdentifierTest extends TestCase
{
    public function testTheValidIdentifiersComeBackUnchanged(): void
    {
        self::assertSame('member 7 ✓', Identifier::member('member 7 ✓'));
        self::assertSame(str_repeat('m', 191), Identifier::member(str_repeat('m', 191)));
        self::assertSame('a', Identifier::kind('a'));
        self::assertSame('edit_approved_2', Identifier::kind('edit_approved_2'));
        self::assertSame('a'.str_repeat('b', 63), Identifier::kind('a'.str_repeat('b', 63)));
        self::assertSame('answer:42', Identifier::subject('answer:42'));
        self::assertSame('7', Identifier::subject('7'));
        self::assertSame('course/intro-php/review_2.0', Identifier::subject('course/intro-php/review_2.0'));
        self::assertSame(str_repeat('s', 191), Identifier::subject(str_repeat('s', 191)));
        self::assertSame('Spam', Identifier::reason('Spam'));
        self::assertSame(str_repeat('é', 500), Identifier::reason(str_repeat('é', 500)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield '192 bytes' => [str_repeat('m', 192)];
        yield 'email address' => ['ada@example.org'];
        yield 'control character' => ["member\n"];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedMembers')]
    public function testAMemberMustBeAPrintableIdentifier(string $member): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedKinds(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Helpful'];
        yield 'starting with a digit' => ['1helpful'];
        yield 'dash' => ['edit-approved'];
        yield 'trailing newline' => ["helpful\n"];
        yield '65 characters' => ['a'.str_repeat('b', 64)];
    }

    #[DataProvider('refusedKinds')]
    public function testAKindIsALowercaseName(string $kind): void
    {
        $this->expectException(InvalidReputationRules::class);
        $this->expectExceptionMessageIsOrContains('a kind is 1 to 64 lowercase letters, digits or "_", starting with a letter.');

        Identifier::kind($kind);
    }

    public function testARefusedKindIsQuotedShortened(): void
    {
        $this->expectExceptionMessageIsOrContains('The kind "'.str_repeat('X', 79).'…" is refused');

        Identifier::kind(str_repeat('X', 100));
    }

    public function testARefusedKindIsQuotedAsValidUtf8(): void
    {
        $this->expectExceptionMessageIsOrContains('The kind "?" is refused');

        Identifier::kind("\xFF");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSubjects(): iterable
    {
        yield 'empty' => [''];
        yield 'starting with a dash' => ['-answer'];
        yield 'space' => ['answer 42'];
        yield 'trailing newline' => ["answer:42\n"];
        yield '192 characters' => [str_repeat('s', 192)];
    }

    #[DataProvider('refusedSubjects')]
    public function testASubjectIsAReference(string $subject): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A subject is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.');

        Identifier::subject($subject);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedReasons(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ["  \n"];
        yield '501 characters' => [str_repeat('é', 501)];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedReasons')]
    public function testAReasonIsShortText(string $reason): void
    {
        $this->expectException(InvalidReputation::class);
        $this->expectExceptionMessageIsOrContains('A reason is 1 to 500 characters of UTF-8, not only spaces.');

        Identifier::reason($reason);
    }
}
