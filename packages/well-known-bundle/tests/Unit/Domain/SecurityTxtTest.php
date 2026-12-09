<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\SecurityTxt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityTxt::class)]
#[CoversClass(InvalidValue::class)]
final class SecurityTxtTest extends TestCase
{
    public function testEveryField(): void
    {
        $file = new SecurityTxt(
            ['mailto:security@example.com', 'tel:+1-201-555-0123', 'HTTPS://example.com/report'],
            new DateTimeImmutable('2027-06-30T20:00:00-04:00'),
            ['https://example.com/key.txt', 'dns:5d2d3ceb7abe552344276d47d36a8175b7aeb250._openpgpkey.example.com?type=OPENPGPKEY', 'openpgp4fpr:5f2de5521c63a801ab59ccb603d49de44b29100f'],
            ['https://example.com/thanks'],
            ['en', 'fr-CA', 'zh-Hant-TW'],
            ['https://example.com/.well-known/security.txt'],
            ['https://example.com/policy'],
            ['https://example.com/jobs'],
            ['https://example.com/.well-known/csaf/provider-metadata.json', 'https://csaf.example.org/provider-metadata.json'],
            true,
            ['Report what you find to us first.', '', 'Merci !  '],
        );

        self::assertSame(
            "# Report what you find to us first.\n#\n# Merci !\n"
            ."Contact: mailto:security@example.com\nContact: tel:+1-201-555-0123\nContact: HTTPS://example.com/report\nExpires: 2027-07-01T00:00:00Z\n"
            ."Encryption: https://example.com/key.txt\nEncryption: dns:5d2d3ceb7abe552344276d47d36a8175b7aeb250._openpgpkey.example.com?type=OPENPGPKEY\nEncryption: openpgp4fpr:5f2de5521c63a801ab59ccb603d49de44b29100f\n"
            ."Acknowledgments: https://example.com/thanks\nPreferred-Languages: en, fr-CA, zh-Hant-TW\nCanonical: https://example.com/.well-known/security.txt\n"
            ."Policy: https://example.com/policy\nHiring: https://example.com/jobs\n"
            ."CSAF: https://example.com/.well-known/csaf/provider-metadata.json\nCSAF: https://csaf.example.org/provider-metadata.json\nBug-Bounty: True\n",
            $file->toString(),
        );
        self::assertCount(2, $file->csaf);
        self::assertTrue($file->bugBounty);
        self::assertSame(['Report what you find to us first.', '', 'Merci !  '], $file->comments);
        self::assertSame(['en', 'fr-CA', 'zh-Hant-TW'], $file->preferredLanguages);
        self::assertSame(['https://example.com/thanks'], $file->acknowledgments);
        self::assertSame(['https://example.com/.well-known/security.txt'], $file->canonical);
        self::assertSame(['https://example.com/policy'], $file->policy);
        self::assertSame(['https://example.com/jobs'], $file->hiring);
        self::assertCount(3, $file->encryption);
        self::assertCount(3, $file->contact);
    }

    public function testTheRequiredFieldsAlone(): void
    {
        $file = new SecurityTxt(['mailto:a@example.com'], new DateTimeImmutable('2027-01-01T00:00:00Z'));

        self::assertSame("Contact: mailto:a@example.com\nExpires: 2027-01-01T00:00:00Z\n", $file->toString());
        self::assertNull($file->bugBounty);
    }

    public function testNoBugBounty(): void
    {
        $file = new SecurityTxt(['mailto:a@example.com'], new DateTimeImmutable('2027-01-01T00:00:00Z'), bugBounty: false);

        self::assertSame("Contact: mailto:a@example.com\nExpires: 2027-01-01T00:00:00Z\nBug-Bounty: False\n", $file->toString());
    }

    /**
     * The fields of the IANA registry of security.txt fields, read on 2026-12-08 (last updated on 2026-03-07): a field
     * the registry adds fails this test until the bundle writes it.
     */
    public function testEveryFieldOfTheIanaRegistryIsWritten(): void
    {
        $registry = ['Acknowledgments', 'Canonical', 'Contact', 'CSAF', 'Expires', 'Encryption', 'Hiring', 'Policy', 'Preferred-Languages', 'Bug-Bounty'];
        $file = new SecurityTxt(
            ['mailto:a@example.com'],
            new DateTimeImmutable('2027-01-01T00:00:00Z'),
            ['https://example.com/key'],
            ['https://example.com/thanks'],
            ['en'],
            ['https://example.com/.well-known/security.txt'],
            ['https://example.com/policy'],
            ['https://example.com/jobs'],
            ['https://example.com/provider-metadata.json'],
            false,
        );
        $written = array_map(static fn (string $line): string => explode(':', $line, 2)[0], explode("\n", trim($file->toString())));

        self::assertSame($registry, SecurityTxt::FIELDS);
        self::assertEqualsCanonicalizing($registry, $written);
    }

    public function testACommentKeepsTheCharactersBesideThoseItRefuses(): void
    {
        $comment = "\u{A0}\u{7E}\u{2027}\u{202A}";

        self::assertSame([$comment], new SecurityTxt(['mailto:a@example.com'], new DateTimeImmutable(), comments: [$comment])->comments);
    }

    public function testTheLongestComment(): void
    {
        $comment = str_repeat('é', 1024);

        self::assertSame([$comment], new SecurityTxt(['mailto:a@example.com'], new DateTimeImmutable(), comments: [$comment])->comments);
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, string}>
     */
    public static function badFields(): iterable
    {
        yield 'no contact' => [['contact' => []], 'at least one Contact'];
        yield 'a bare address' => [['contact' => ['security@example.com']], 'Contact takes mailto:, tel:, https:// URIs without spaces, 2048 characters at most; "security@example.com" is not one.'];
        yield 'an http contact' => [['contact' => ['http://example.com']], 'Contact takes'];
        yield 'a scheme alone' => [['contact' => ['mailto:']], 'Contact takes'];
        yield 'a space' => [['contact' => ['https://example.com/a b']], 'Contact takes'];
        yield 'a new line' => [['contact' => ["https://example.com/\nExpires: 1999"]], 'Contact takes'];
        yield 'a delete' => [['contact' => ["https://example.com/\x7F"]], 'Contact takes'];
        yield 'a tab' => [['contact' => ["https://example.com/\t"]], 'Contact takes'];
        yield 'too long' => [['contact' => ['https://'.str_repeat('a', 2041)]], 'Contact takes'];
        yield 'an http key' => [['encryption' => ['http://example.com/key']], 'Encryption takes https://, dns:, openpgp4fpr: URIs'];
        yield 'a mailto acknowledgment' => [['acknowledgments' => ['mailto:a@example.com']], 'Acknowledgments takes https:// URIs'];
        yield 'an http canonical' => [['canonical' => ['http://example.com']], 'Canonical takes'];
        yield 'an http policy' => [['policy' => ['http://example.com']], 'Policy takes'];
        yield 'an http hiring' => [['hiring' => ['http://example.com']], 'Hiring takes'];
        yield 'a bad language' => [['languages' => ['en_US']], 'Preferred-Languages takes language tags such as "en" or "fr-CA"; "en_US" is not one.'];
        yield 'a language with a new line' => [['languages' => ["en\n"]], 'Preferred-Languages'];
        yield 'a language with a prefix' => [['languages' => ['1en']], 'Preferred-Languages'];
        yield 'a language with a suffix' => [['languages' => ['en-']], 'Preferred-Languages'];
        yield 'an http csaf' => [['csaf' => ['http://example.com/provider-metadata.json']], 'CSAF takes https:// URIs'];
        yield 'a csaf of another file' => [['csaf' => ['https://example.com/csaf/index.txt']], 'CSAF takes the https:// URL of a provider-metadata.json; "https://example.com/csaf/index.txt" is not one.'];
        yield 'a csaf of a file that ends like one' => [['csaf' => ['https://example.com/my-provider-metadata.json']], 'CSAF takes the https:// URL'];
        yield 'a comment with a new line' => [['comments' => ["a\nContact: mailto:b@example.com"]], 'A comment of security.txt is UTF-8 text without a control character, 2048 bytes at most.'];
        yield 'a comment with a carriage return' => [['comments' => ["a\r"]], 'A comment of security.txt'];
        yield 'a comment with a tab' => [['comments' => ["\ta"]], 'A comment of security.txt'];
        yield 'a comment with a delete' => [['comments' => ["a\x7F"]], 'A comment of security.txt'];
        yield 'a comment with a unit separator' => [['comments' => ["a\x1Fb"]], 'A comment of security.txt'];
        yield 'a comment with the first C1 control' => [['comments' => ["a\u{80}b"]], 'A comment of security.txt'];
        yield 'a comment with a next line' => [['comments' => ["a\u{85}Contact: mailto:b@example.com"]], 'A comment of security.txt'];
        yield 'a comment with the last C1 control' => [['comments' => ["a\u{9F}b"]], 'A comment of security.txt'];
        yield 'a comment with a line separator' => [['comments' => ["a\u{2028}Contact: mailto:b@example.com"]], 'A comment of security.txt'];
        yield 'a comment with a paragraph separator' => [['comments' => ["a\u{2029}b"]], 'A comment of security.txt'];
        yield 'a comment that is not UTF-8' => [['comments' => ["\xC3"]], 'A comment of security.txt'];
        yield 'a comment too long' => [['comments' => [str_repeat('a', 2049)]], 'A comment of security.txt'];
    }

    /**
     * @param array<string, list<string>> $fields
     */
    #[DataProvider('badFields')]
    public function testABadFieldIsRefused(array $fields, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        new SecurityTxt(
            $fields['contact'] ?? ['mailto:a@example.com'],
            new DateTimeImmutable('2027-01-01'),
            $fields['encryption'] ?? [],
            $fields['acknowledgments'] ?? [],
            $fields['languages'] ?? [],
            $fields['canonical'] ?? [],
            $fields['policy'] ?? [],
            $fields['hiring'] ?? [],
            $fields['csaf'] ?? [],
            null,
            $fields['comments'] ?? [],
        );
    }

    public function testTheLongestValue(): void
    {
        $contact = 'https://'.str_repeat('a', 2040);

        self::assertSame([$contact], new SecurityTxt([$contact], new DateTimeImmutable())->contact);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dates(): iterable
    {
        yield 'a day' => ['2027-06-30', '2027-06-30T00:00:00+00:00'];
        yield 'a time' => ['2027-06-30T12:30', '2027-06-30T12:30:00+00:00'];
        yield 'seconds and Z' => ['2027-06-30T12:30:15Z', '2027-06-30T12:30:15+00:00'];
        yield 'fractions' => ['2027-06-30T12:30:15.000Z', '2027-06-30T12:30:15+00:00'];
        yield 'an offset' => ['2027-06-30 23:00:00-05:00', '2027-06-30T23:00:00-05:00'];
    }

    #[DataProvider('dates')]
    public function testExpiresIsADate(string $date, string $expected): void
    {
        self::assertSame($expected, SecurityTxt::expiresAt($date)->format(\DATE_ATOM));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badDates(): iterable
    {
        yield 'relative' => ['+1 year', 'Expires takes a date such as "2027-06-30T00:00:00Z"; "+1 year" is not one.'];
        yield 'words' => ['next monday', 'Expires takes a date'];
        yield 'a trailing word' => ['2027-06-30 tomorrow', 'Expires takes a date'];
        yield 'a leading word' => ['tomorrow 2027-06-30', 'Expires takes a date'];
        yield 'a new line' => ["2027-06-30\n", 'Expires takes a date'];
        yield 'no month 13' => ['2027-13-45', 'Expires names a day the calendar does not have: "2027-13-45".'];
        yield 'no February 30' => ['2027-02-30', 'Expires names a day the calendar does not have: "2027-02-30".'];
        yield 'no hour 25' => ['2027-01-01T25:00', 'the calendar does not have'];
    }

    #[DataProvider('badDates')]
    public function testABadDateIsRefused(string $date, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        SecurityTxt::expiresAt($date);
    }
}
