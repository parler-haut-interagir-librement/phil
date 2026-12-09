<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Identifier;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(SubjectRef::class)]
#[CoversClass(Text::class)]
#[CoversClass(Kind::class)]
#[CoversClass(InvalidMark::class)]
final class ValuesTest extends TestCase
{
    public function testAMemberIsKeptAsGiven(): void
    {
        self::assertSame('ana-42', Identifier::member('ana-42'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        self::assertSame(' a', Identifier::member(' a'));
        self::assertSame('prix-€', Identifier::member('prix-€'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'invalid UTF-8' => ["a\xff"];
        yield 'control character' => ["a\nb"];
        yield 'email address' => ['ana@example.org'];
    }

    #[DataProvider('invalidMembers')]
    public function testAnInvalidMemberIsRefused(string $member): void
    {
        $this->expectExceptionObject(InvalidMark::because('A member or a subject is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.'));

        Identifier::member($member);
    }

    public function testAMarkIsACanonicalUlid(): void
    {
        self::assertSame('01JEXAMPKE0000000000000000', Identifier::mark('01JEXAMPKE0000000000000000'));
        self::assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', Identifier::mark('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMarks(): iterable
    {
        yield 'lowercase' => ['01jexample0000000000000000'];
        yield 'too short' => ['01JEXAMPKE000000000000000'];
        yield 'too long' => ['01JEXAMPKE00000000000000000'];
        yield 'over the range' => ['81JEXAMPKE0000000000000000'];
        yield 'letter I' => ['01JEXAMPKEI000000000000000'];
        yield 'trailing line break' => ["01JEXAMPKE0000000000000000\n"];
        yield 'leading space' => [' 01JEXAMPKE000000000000000'];
    }

    #[DataProvider('invalidMarks')]
    public function testAnInvalidMarkIsRefused(string $mark): void
    {
        $this->expectExceptionObject(InvalidMark::because('A mark is a ULID of 26 characters in uppercase base 32, as the library gives it.'));

        Identifier::mark($mark);
    }

    public function testASubjectHasATypeAndAnIdentifier(): void
    {
        $subject = new SubjectRef('organization', 'city:7');

        self::assertSame('organization', $subject->type);
        self::assertSame('city:7', $subject->id);
        self::assertSame('organization:city:7', $subject->key());
        self::assertTrue($subject->equals(SubjectRef::fromKey('organization:city:7')));
        self::assertFalse($subject->equals(new SubjectRef('organization', 'city:8')));
        self::assertSame('a', new SubjectRef('a', 'b')->type);
        self::assertSame(str_repeat('a', 32), new SubjectRef(str_repeat('a', 32), 'b')->type);
        self::assertSame('a1_-', new SubjectRef('a1_-', 'b')->type);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Member'];
        yield 'starting with a digit' => ['1member'];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'with a colon' => ['a:b'];
        yield 'trailing line break' => ["member\n"];
        yield 'leading space' => [' member'];
    }

    #[DataProvider('invalidTypes')]
    public function testAnInvalidTypeIsRefused(string $type): void
    {
        $this->expectExceptionObject(InvalidMark::because('The type of a subject is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.'));

        new SubjectRef($type, 'ana');
    }

    public function testTheIdentifierOfASubjectIsChecked(): void
    {
        $this->expectException(InvalidMark::class);

        new SubjectRef('member', 'ana@example.org');
    }

    public function testAKeyWithoutAColonIsRefused(): void
    {
        $this->expectExceptionObject(InvalidMark::because('The key of a subject is its type and its identifier, joined by ":".'));

        SubjectRef::fromKey('member');
    }

    public function testALineIsTrimmed(): void
    {
        self::assertSame('Author of the book', Text::line("  Author of the book\t", 'A statement'));
        self::assertSame(str_repeat('é', 200), Text::line(str_repeat('é', 200), 'A statement'));
        self::assertSame('a', Text::line('a', 'A statement'));
        self::assertSame('Prix de 5 €', Text::line('Prix de 5 €', 'A statement'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLines(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'too long' => [str_repeat('é', 201)];
        yield 'invalid UTF-8' => ["a\xffb"];
        yield 'two lines' => ["a\nb"];
        yield 'invalid UTF-8 at the end' => ["ab\xff"];
    }

    #[DataProvider('invalidLines')]
    public function testAnInvalidLineIsRefused(string $text): void
    {
        $this->expectExceptionObject(InvalidMark::because('A reason is one line of 1 to 200 printable characters.'));

        Text::line($text, 'A reason');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function vagueStatements(): iterable
    {
        yield 'verified' => ['Verified'];
        yield 'with a period' => ['verified.'];
        yield 'with an exclamation mark' => ['Verified!'];
        yield 'French' => ['COMPTE VÉRIFIÉ'];
        yield 'official' => ['OFFICIAL'];
    }

    #[DataProvider('vagueStatements')]
    public function testAStatementSaysWhatWasChecked(string $statement): void
    {
        $this->expectExceptionObject(InvalidMark::because('A statement says what was checked, such as "author of the book", never "verified" alone.'));

        Text::statement($statement);
    }

    public function testAStatementThatSaysWhatWasCheckedIsKept(): void
    {
        self::assertSame('Verified author of the book.', Text::statement(' Verified author of the book. '));
    }

    public function testAnInvalidStatementIsNamed(): void
    {
        $this->expectExceptionObject(InvalidMark::because('A statement is one line of 1 to 200 printable characters.'));

        Text::statement('');
    }

    public function testOnlyLinksAndDomainsAreProven(): void
    {
        self::assertTrue(Kind::Link->isProven());
        self::assertTrue(Kind::Domain->isProven());
        self::assertFalse(Kind::Granted->isProven());
        self::assertFalse(Kind::Membership->isProven());
        self::assertFalse(Kind::Automated->isProven());
    }
}
