<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use DateTimeImmutable;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Identifier;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Rule\Limits;
use Phil\EasyRead\Status;
use Phil\EasyRead\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(Identifier::class)]
#[CoversClass(ContentRef::class)]
#[CoversClass(Text::class)]
#[CoversClass(Audience::class)]
#[CoversClass(Level::class)]
#[CoversClass(Status::class)]
#[CoversClass(Review::class)]
#[CoversClass(Limits::class)]
#[CoversClass(InvalidVersion::class)]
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
        $this->expectExceptionObject(InvalidVersion::because('A member or a content identifier is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.'));

        Identifier::member($member);
    }

    public function testAVersionIsACanonicalUlid(): void
    {
        self::assertSame('01JEXAMPKE0000000000000000', Identifier::version('01JEXAMPKE0000000000000000'));
        self::assertSame('7ZZZZZZZZZZZZZZZZZZZZZZZZZ', Identifier::version('7ZZZZZZZZZZZZZZZZZZZZZZZZZ'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidVersions(): iterable
    {
        yield 'lowercase' => ['01jexample0000000000000000'];
        yield 'too short' => ['01JEXAMPKE000000000000000'];
        yield 'too long' => ['01JEXAMPKE00000000000000000'];
        yield 'over the range' => ['81JEXAMPKE0000000000000000'];
        yield 'letter I' => ['01JEXAMPKEI000000000000000'];
        yield 'trailing line break' => ["01JEXAMPKE0000000000000000\n"];
        yield 'leading space' => [' 01JEXAMPKE000000000000000'];
    }

    #[DataProvider('invalidVersions')]
    public function testAnInvalidVersionIsRefused(string $version): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A version is a ULID of 26 characters in uppercase base 32, as the library gives it.'));

        Identifier::version($version);
    }

    public function testALocaleIsABcp47TagAndGivesItsLanguage(): void
    {
        self::assertSame('fr', Identifier::locale('fr'));
        self::assertSame('fr-CA', Identifier::locale('fr-CA'));
        self::assertSame('zh-Hant-TW', Identifier::locale('zh-Hant-TW'));
        self::assertSame('sgn-ca-ab-12345678', Identifier::locale('sgn-ca-ab-12345678'));
        self::assertSame('fr', Identifier::language('fr-CA'));
        self::assertSame('en', Identifier::language('en'));
        self::assertSame('zh', Identifier::language('zh-Hant-TW'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLocales(): iterable
    {
        yield 'empty' => [''];
        yield 'one letter' => ['f'];
        yield 'four letters' => ['fren'];
        yield 'uppercase language' => ['FR'];
        yield 'underscore' => ['fr_CA'];
        yield 'short subtag' => ['fr-C'];
        yield 'long subtag' => ['fr-ABCDEFGHI'];
        yield 'four subtags' => ['fr-aa-bb-cc-dd'];
        yield 'leading space' => [' fr'];
        yield 'trailing line break' => ["fr\n"];
    }

    #[DataProvider('invalidLocales')]
    public function testAnInvalidLocaleIsRefused(string $locale): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A locale is a BCP 47 tag, such as "fr", "fr-CA" or "en".'));

        Identifier::language($locale);
    }

    public function testAFingerprintIsKeptAsGiven(): void
    {
        self::assertSame('r42', Identifier::fingerprint('r42'));
        self::assertSame('sha256:AB.c_d-1', Identifier::fingerprint('sha256:AB.c_d-1'));
        self::assertSame(str_repeat('a', 128), Identifier::fingerprint(str_repeat('a', 128)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidFingerprints(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 129)];
        yield 'space' => ['r 42'];
        yield 'slash' => ['r/42'];
        yield 'trailing line break' => ["r42\n"];
        yield 'accent' => ['ré'];
    }

    #[DataProvider('invalidFingerprints')]
    public function testAnInvalidFingerprintIsRefused(string $fingerprint): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A source fingerprint is 1 to 128 ASCII letters, digits, ".", "_", ":" or "-".'));

        Identifier::fingerprint($fingerprint);
    }

    public function testAContentItemHasATypeAndAnIdentifier(): void
    {
        $page = new ContentRef('page', '42:a');

        self::assertSame('page', $page->type);
        self::assertSame('42:a', $page->id);
        self::assertSame('page:42:a', $page->key());
        self::assertTrue($page->equals(ContentRef::fromKey('page:42:a')));
        self::assertFalse($page->equals(new ContentRef('page', '42')));
        self::assertFalse($page->equals(new ContentRef('pages', '42:a')));
        self::assertSame('a'.str_repeat('b', 31), new ContentRef('a'.str_repeat('b', 31), '1')->type);
        self::assertSame('a_1-2', new ContentRef('a_1-2', '1')->type);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Page'];
        yield 'leading digit' => ['1page'];
        yield 'too long' => ['a'.str_repeat('b', 32)];
        yield 'colon' => ['pa:ge'];
        yield 'trailing line break' => ["page\n"];
    }

    #[DataProvider('invalidTypes')]
    public function testAnInvalidTypeIsRefused(string $type): void
    {
        $this->expectExceptionObject(InvalidVersion::because('The type of a content item is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.'));

        new ContentRef($type, '1');
    }

    public function testAContentIdentifierIsAMember(): void
    {
        $this->expectException(InvalidVersion::class);

        new ContentRef('page', 'ana@example.org');
    }

    public function testAKeyWithoutAColonIsRefused(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('The key of a content item is its type and its identifier, joined by ":".'));

        ContentRef::fromKey('page');
    }

    public function testALineIsTrimmedAndBounded(): void
    {
        self::assertSame('Long sentences', Text::line('  Long sentences ', 'A barrier'));
        self::assertSame(str_repeat('é', 500), Text::line(str_repeat('é', 500), 'A barrier'));
        self::assertSame('a', Text::line('a', 'A barrier'));
        self::assertSame('10 € — fin', Text::line('10 € — fin', 'A barrier'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLines(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'too long' => [str_repeat('é', 501)];
        yield 'invalid UTF-8' => ["a\xff"];
        yield 'line break' => ["a\nb"];
    }

    #[DataProvider('invalidLines')]
    public function testAnInvalidLineIsRefused(string $line): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A barrier is one line of 1 to 500 printable characters.'));

        Text::line($line, 'A barrier');
    }

    public function testABodyHasItsLineEndsMadeUniformAndIsTrimmed(): void
    {
        self::assertSame("One.\n\nTwo.\n\tThree.", Text::body("  One.\r\n\r\nTwo.\r\tThree.\n "));
        self::assertSame(str_repeat('é', 100000), Text::body(str_repeat('é', 100000)));
        self::assertSame('a', Text::body('a'));
        self::assertSame("10 €\n— fin", Text::body("10 €\n— fin"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [" \n\t "];
        yield 'too long' => [str_repeat('é', 100001)];
        yield 'invalid UTF-8' => ["a\xff"];
        yield 'control character' => ["a\x07b"];
        yield 'null byte' => ["a\x00b"];
    }

    #[DataProvider('invalidBodies')]
    public function testAnInvalidBodyIsRefused(string $body): void
    {
        $this->expectExceptionObject(InvalidVersion::because('The text of a version is 1 to 100000 characters of UTF-8, without control characters other than line ends and tabs.'));

        Text::body($body);
    }

    public function testAnAudienceNamesItsReadersAndTheirBarriers(): void
    {
        $audience = new Audience(' Parents of a new pupil ', ['Long sentences ', 'French is not their first language']);

        self::assertSame('Parents of a new pupil', $audience->description);
        self::assertSame(['Long sentences', 'French is not their first language'], $audience->barriers);
        self::assertSame(['description' => 'Parents of a new pupil', 'barriers' => ['Long sentences', 'French is not their first language']], $audience->toArray());
        self::assertCount(20, new Audience('Readers', array_map(static fn (int $i): string => 'Barrier '.$i, range(1, 20)))->barriers);
    }

    public function testAnAudienceNamesAtLeastOneBarrier(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('An audience names 1 to 20 barriers between its readers and the source.'));

        new Audience('Readers', []);
    }

    public function testAnAudienceNamesAtMostTwentyBarriers(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('An audience names 1 to 20 barriers between its readers and the source.'));

        new Audience('Readers', array_map(static fn (int $i): string => 'Barrier '.$i, range(1, 21)));
    }

    public function testAnAudienceNamesEachBarrierOnce(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('Each barrier is named once.'));

        new Audience('Readers', ['Long sentences', ' Long sentences']);
    }

    public function testTheDescriptionOfAnAudienceIsOneLine(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('The description of an audience is one line of 1 to 500 printable characters.'));

        new Audience('', ['Long sentences']);
    }

    public function testABarrierIsOneLine(): void
    {
        $this->expectExceptionObject(InvalidVersion::because('A barrier is one line of 1 to 500 printable characters.'));

        new Audience('Readers', ["a\nb"]);
    }

    public function testOnlyEasyReadAsksForAPanel(): void
    {
        self::assertTrue(Level::EasyRead->requiresPanel());
        self::assertFalse(Level::PlainLanguage->requiresPanel());
    }

    public function testOnlySupersededAndWithdrawnAreClosed(): void
    {
        self::assertTrue(Status::Superseded->isClosed());
        self::assertTrue(Status::Withdrawn->isClosed());
        self::assertFalse(Status::Draft->isClosed());
        self::assertFalse(Status::InReview->isClosed());
        self::assertFalse(Status::Validated->isClosed());
    }

    public function testAReviewLosesItsReviewerOnly(): void
    {
        $review = new Review('ed', ReviewerRole::Editor, false, 'Shorter, please.', new DateTimeImmutable('2026-12-05T10:00:00+00:00'));
        $forgotten = $review->withoutReviewer();

        self::assertSame(['reviewer' => 'ed', 'role' => 'editor', 'approved' => false, 'comment' => 'Shorter, please.', 'at' => '2026-12-05T10:00:00+00:00'], $review->toArray());
        self::assertSame(['reviewer' => null, 'role' => 'editor', 'approved' => false, 'comment' => 'Shorter, please.', 'at' => '2026-12-05T10:00:00+00:00'], $forgotten->toArray());
    }

    public function testLimitsAreGivenByLevel(): void
    {
        $limits = new Limits(25, 15);

        self::assertSame(25, $limits->at(Level::PlainLanguage));
        self::assertSame(15, $limits->at(Level::EasyRead));
        self::assertSame(1, new Limits(1, 1)->at(Level::EasyRead));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'plain language at zero' => [0, 1];
        yield 'easy read at zero' => [1, 0];
    }

    #[DataProvider('invalidLimits')]
    public function testALimitIsPositive(int $plain, int $easy): void
    {
        $this->expectExceptionObject(new ValueError('A limit is a positive whole number.'));

        new Limits($plain, $easy);
    }
}
