<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Tests\Unit;

use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidTrustLevel::class)]
#[CoversClass(InvalidTrustLadder::class)]
final class IdentifierTest extends TestCase
{
    public function testTheValidIdentifiersComeBackUnchanged(): void
    {
        self::assertSame('member 7 ✓', Identifier::member('member 7 ✓'));
        self::assertSame(str_repeat('m', 191), Identifier::member(str_repeat('m', 191)));
        self::assertSame('a', Identifier::name('a'));
        self::assertSame('approved_contributions_90d', Identifier::name('approved_contributions_90d'));
        self::assertSame('a'.str_repeat('b', 63), Identifier::name('a'.str_repeat('b', 63)));
        self::assertSame('basic', Identifier::ladderName('basic'));
        self::assertSame('course:intro-php/2.0_a', Identifier::context('course:intro-php/2.0_a'));
        self::assertSame('7', Identifier::context('7'));
        self::assertSame(str_repeat('c', 100), Identifier::context(str_repeat('c', 100)));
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
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.');

        Identifier::member($member);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'capital' => ['Basic'];
        yield 'starts with a digit' => ['1st'];
        yield 'starts with an underscore' => ['_basic'];
        yield 'dash' => ['post-links'];
        yield '65 characters' => [str_repeat('a', 65)];
        yield 'new line at the end' => ["basic\n"];
    }

    #[DataProvider('refusedNames')]
    public function testANameIsLowercaseLettersDigitsAndUnderscores(string $name): void
    {
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('a name is 1 to 64 lowercase letters, digits or "_", starting with a letter.');

        Identifier::name($name);
    }

    public function testALadderNameIsRefusedAsAConfigurationError(): void
    {
        $this->expectException(InvalidTrustLadder::class);
        $this->expectExceptionMessageIsOrContains('The name "Basic" is refused: a name is 1 to 64 lowercase letters, digits or "_", starting with a letter.');

        Identifier::ladderName('Basic');
    }

    public function testTheMessageShortensALongName(): void
    {
        try {
            Identifier::name(str_repeat('A', 100)."\xFF");
            self::fail('A long name is refused.');
        } catch (InvalidTrustLevel $invalidTrustLevel) {
            self::assertSame(\sprintf('The name "%s…" is refused: a name is 1 to 64 lowercase letters, digits or "_", starting with a letter.', str_repeat('A', 79)), $invalidTrustLevel->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedContexts(): iterable
    {
        yield 'empty' => [''];
        yield 'starts with a dot' => ['.forum'];
        yield 'space' => ['my forum'];
        yield '101 characters' => [str_repeat('c', 101)];
        yield 'new line at the end' => ["forum\n"];
    }

    #[DataProvider('refusedContexts')]
    public function testAContextIsAShortPathOfSafeCharacters(string $context): void
    {
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('A context is 1 to 100 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.');

        Identifier::context($context);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedReasons(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['  '];
        yield '501 characters' => [str_repeat('é', 501)];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedReasons')]
    public function testAReasonIsShortUtf8Text(string $reason): void
    {
        $this->expectException(InvalidTrustLevel::class);
        $this->expectExceptionMessageIsOrContains('A reason is 1 to 500 characters of UTF-8, not only spaces.');

        Identifier::reason($reason);
    }

    public function testAnUnknownLevelIsNamed(): void
    {
        self::assertSame('The ladder has no level "elder".', InvalidTrustLevel::unknownLevel('elder')->getMessage());
    }
}
