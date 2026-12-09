<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Tests\Unit;

use DateTimeImmutable;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\RelMeReader;
use Phil\VerificationMarks\SubjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelMeReader::class)]
#[CoversClass(DomainProof::class)]
#[CoversClass(DomainChallenge::class)]
#[CoversClass(InvalidMark::class)]
final class ProofsTest extends TestCase
{
    private const string TOKEN = '0123456789abcdef0123456789abcdef';

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function pages(): iterable
    {
        yield 'a link' => ['<p><a rel="me" href="https://social.example/@ana">Ana</a></p>', true];
        yield 'a link in the head' => ['<html><head><link rel="me" href="https://social.example/@ana/"></head></html>', true];
        yield 'among other tokens, in capitals' => ['<a rel="author ME  nofollow" href="https://social.example/@ana">Ana</a>', true];
        yield 'tokens split by a tab and a line break' => ["<a rel=\"author\tme\nnext\" href=\"https://social.example/@ana\">Ana</a>", true];
        yield 'with a fragment' => ['<a rel="me" href="https://social.example/@ana#about">Ana</a>', true];
        yield 'after a link of another rel' => ['<a rel="author" href="https://other.example/">x</a><a rel="me" href="https://social.example/@ana">Ana</a>', true];
        yield 'after other links' => ['<a rel="me" href="https://other.example/@ana">x</a><a href="https://social.example/@ana">y</a><a rel="me" href="https://social.example/@ana">z</a>', true];
        yield 'without rel' => ['<a href="https://social.example/@ana">Ana</a>', false];
        yield 'rel without me' => ['<a rel="author" href="https://social.example/@ana">Ana</a>', false];
        yield 'a token that holds me' => ['<a rel="mean" href="https://social.example/@ana">Ana</a>', false];
        yield 'another profile' => ['<a rel="me" href="https://social.example/@anna">Anna</a>', false];
        yield 'another host' => ['<a rel="me" href="https://evil.example/@ana">Ana</a>', false];
        yield 'not a link element' => ['<span rel="me" href="https://social.example/@ana">Ana</span>', false];
        yield 'without href' => ['<a rel="me">Ana</a>', false];
        yield 'only in a comment' => ['<!-- <a rel="me" href="https://social.example/@ana">Ana</a> -->', false];
        yield 'empty' => ['', false];
        yield 'not HTML' => ["\x00\xff\xfe", false];
    }

    #[DataProvider('pages')]
    public function testTheReaderFindsALinkBack(string $html, bool $expected): void
    {
        self::assertSame($expected, new RelMeReader()->linksBack($html, 'https://ana.example/', 'https://social.example/@ana'));
    }

    public function testARelativeLinkIsResolvedAgainstThePage(): void
    {
        $reader = new RelMeReader();

        self::assertTrue($reader->linksBack('<a rel="me" href="/@ana">Ana</a>', 'https://social.example/about', 'https://social.example/@ana'));
        self::assertFalse($reader->linksBack('<a rel="me" href="/@ana">Ana</a>', 'https://ana.example/', 'https://social.example/@ana'));
    }

    public function testAnInvalidSiteOrProfileFindsNothing(): void
    {
        $reader = new RelMeReader();
        $html = '<a rel="me" href="https://social.example/@ana">Ana</a>';

        self::assertFalse($reader->linksBack($html, 'not an address', 'https://social.example/@ana'));
        self::assertFalse($reader->linksBack($html, 'https://ana.example/', 'mailto:ana@social.example'));
    }

    public function testOnlyTheFirstMegabyteIsRead(): void
    {
        $reader = new RelMeReader();
        // A tag cut by the end of what is read is no tag at all: the parser drops it.
        $link = '<a rel="me" href="https://social.example/@ana">';
        $fits = '<p>'.str_repeat('a', RelMeReader::MAX_HTML_BYTES - \strlen($link) - 3);

        self::assertTrue($reader->linksBack($fits.$link.'Ana</a>', 'https://ana.example/', 'https://social.example/@ana'));
        self::assertFalse($reader->linksBack($fits.'a'.$link.'Ana</a>', 'https://ana.example/', 'https://social.example/@ana'));
    }

    public function testOnlyTheFirstHundredLinksMarkedMeAreRead(): void
    {
        $reader = new RelMeReader();
        $others = str_repeat('<a rel="me" href="https://other.example/">x</a>', RelMeReader::MAX_LINKS - 1);
        $plain = str_repeat('<a href="https://other.example/">x</a>', 10);
        $link = '<a rel="me" href="https://social.example/@ana">Ana</a>';

        self::assertTrue($reader->linksBack($others.$plain.$link, 'https://ana.example/', 'https://social.example/@ana'));
        self::assertFalse($reader->linksBack($others.'<a rel="me" href="https://other.example/">x</a>'.$link, 'https://ana.example/', 'https://social.example/@ana'));
    }

    public function testAProofNamesItsRecordItsFileAndItsValue(): void
    {
        $proof = new DomainProof('verification-mark', 'example.org', self::TOKEN);

        self::assertSame('_verification-mark.example.org', $proof->recordName());
        self::assertSame('verification-mark='.self::TOKEN, $proof->value());
        self::assertSame('https://example.org/.well-known/verification-mark.txt', $proof->wellKnownUrl());
        self::assertSame('a', DomainProof::name('a'));
        self::assertSame('a'.str_repeat('0', 39), DomainProof::name('a'.str_repeat('0', 39)));
    }

    /**
     * @return iterable<string, array{list<string>, ?string, bool}>
     */
    public static function proofs(): iterable
    {
        $value = 'verification-mark='.self::TOKEN;

        yield 'a record' => [['v=spf1 -all', $value], null, true];
        yield 'a record with spaces' => [[' '.$value.' '], null, true];
        yield 'the file' => [[], $value, true];
        yield 'a line of the file' => [[], "other=1\r\n".$value."\r\nlast", true];
        yield 'another token' => [['verification-mark=ffffffffffffffffffffffffffffffff'], 'verification-mark=ffffffffffffffffffffffffffffffff', false];
        yield 'the value inside a longer record' => [['x'.$value], 'x'.$value, false];
        yield 'nothing' => [[], null, false];
        yield 'an empty file' => [[], '', false];
    }

    /**
     * @param list<string> $records
     */
    #[DataProvider('proofs')]
    public function testAProofIsFoundInARecordOrALineOfTheFile(array $records, ?string $body, bool $expected): void
    {
        self::assertSame($expected, new DomainProof('verification-mark', 'example.org', self::TOKEN)->isFoundIn($records, $body));
    }

    public function testOnlyTheFirstHundredRecordsAreRead(): void
    {
        $proof = new DomainProof('verification-mark', 'example.org', self::TOKEN);
        $others = array_fill(0, DomainProof::MAX_RECORDS - 1, 'other');

        self::assertTrue($proof->isFoundIn([...$others, $proof->value()]));
        self::assertFalse($proof->isFoundIn([...$others, 'other', $proof->value()]));
    }

    public function testOnlyTheFirstBytesOfTheFileAreRead(): void
    {
        $proof = new DomainProof('verification-mark', 'example.org', self::TOKEN);
        $padding = str_repeat('a', DomainProof::MAX_BODY_BYTES - \strlen($proof->value()) - 1)."\n";

        self::assertTrue($proof->isFoundIn([], $padding.$proof->value()."\nmore"));
        self::assertFalse($proof->isFoundIn([], 'a'.$padding.$proof->value()));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidProofs(): iterable
    {
        yield 'empty name' => ['', 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'name starting with a digit' => ['1a', 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'name too long' => ['a'.str_repeat('0', 40), 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'name with a dot' => ['a.b', 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'name with a line break' => ["a\n", 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'name with a leading space' => [' a', 'example.org', self::TOKEN, 'The name of a domain proof is 1 to 40 lowercase letters, digits or "-", starting with a letter.'];
        yield 'domain not normalized' => ['verification-mark', 'Example.org', self::TOKEN, 'The domain of a proof is in its ASCII form, as DomainName gives it.'];
        yield 'token too short' => ['verification-mark', 'example.org', substr(self::TOKEN, 1), 'The token of a proof is 32 lowercase hexadecimal characters.'];
        yield 'token in capitals' => ['verification-mark', 'example.org', strtoupper(self::TOKEN), 'The token of a proof is 32 lowercase hexadecimal characters.'];
        yield 'token with a line break' => ['verification-mark', 'example.org', self::TOKEN."\n", 'The token of a proof is 32 lowercase hexadecimal characters.'];
        yield 'token with a leading character' => ['verification-mark', 'example.org', 'a'.self::TOKEN, 'The token of a proof is 32 lowercase hexadecimal characters.'];
    }

    #[DataProvider('invalidProofs')]
    public function testAnInvalidProofIsRefused(string $name, string $domain, string $token, string $message): void
    {
        $this->expectExceptionObject(InvalidMark::because($message));

        new DomainProof($name, $domain, $token);
    }

    public function testAChallengeExpiresAtItsTime(): void
    {
        $challenge = new DomainChallenge(
            new SubjectRef('member', 'ana'),
            new DomainProof('verification-mark', 'example.org', self::TOKEN),
            new DateTimeImmutable('2026-12-01 10:00:00'),
            new DateTimeImmutable('2026-12-08 10:00:00'),
        );

        self::assertFalse($challenge->isExpiredAt(new DateTimeImmutable('2026-12-08 09:59:59')));
        self::assertTrue($challenge->isExpiredAt(new DateTimeImmutable('2026-12-08 10:00:00')));
    }
}
