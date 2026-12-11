<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Tests\Unit\Application;

use Override;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Application\ContactCodeSigner;
use Phil\MatchmakingBundle\Domain\ContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\UriSigner;

#[CoversClass(ContactCodeSigner::class)]
#[CoversClass(ContactCode::class)]
#[CoversClass(InvalidContactCode::class)]
final class ContactCodeSignerTest extends TestCase
{
    private const string SECRET = 'a secret of sixteen bytes or more';

    private const string URL = 'https://example.com/contact';

    private MockClock $clock;

    private ContactCodeSigner $signer;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->signer = new ContactCodeSigner(self::SECRET, self::URL, $this->clock);
    }

    public function testACodeIsTheSignedAddressOfThePageThatReadsIt(): void
    {
        $code = $this->code('ann', '+15 minutes');

        self::assertMatchesRegularExpression('~^https://example\.com/contact\?_expiration=\d{10}&_hash=[A-Za-z0-9_-]{43}&member=ann$~D', $code);
        self::assertTrue(new UriSigner(hash_hkdf('sha256', self::SECRET, 32, 'phil_matchmaking.contact_code'), clock: $this->clock)->check($code));
        self::assertFalse(new UriSigner(self::SECRET, clock: $this->clock)->check($code), "The site's secret itself signs no contact code.");
    }

    public function testASignedCodeIsVerifiedUntilItExpires(): void
    {
        $code = $this->code('ann', '+15 minutes');
        $this->clock->modify('+14 minutes 59 seconds');

        $verified = $this->signer->verify($code);

        self::assertSame('ann', $verified->member->value);
        self::assertSame(strtotime('2026-12-09T12:15:00Z'), $verified->expiresAt->getTimestamp());

        $this->clock->modify('+1 second');
        $this->expectExceptionObject(InvalidContactCode::expired());

        $this->signer->verify($code);
    }

    public function testTheSameOfferSignsTheSameCode(): void
    {
        self::assertSame($this->code('ann', '+1 minute'), $this->code('ann', '+1 minute'));
        self::assertNotSame($this->code('ann', '+1 minute'), $this->code('ann', '+2 minutes'));
    }

    public function testAMemberWithEveryAllowedCharacterRoundTrips(): void
    {
        $member = str_repeat('aZ9._:-', 9).'z';

        self::assertSame($member, $this->signer->verify($this->code($member, '+1 hour'))->member->value);
    }

    public function testAPathSignsCodesAsWellAsAnAddress(): void
    {
        $signer = new ContactCodeSigner(self::SECRET, '/contact', $this->clock);
        $code = $signer->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now()->modify('+1 hour')));

        self::assertStringStartsWith('/contact?_expiration=', $code);
        self::assertSame('ann', $signer->verify($code)->member->value);

        $this->expectExceptionObject(InvalidContactCode::malformed());

        $this->signer->verify($code);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function alteredCodes(): iterable
    {
        yield 'another member' => ['bob'];
        yield 'a later expiry' => ['expiry'];
        yield 'another secret' => ['secret'];
        yield 'a cut signature' => ['cut'];
    }

    #[DataProvider('alteredCodes')]
    public function testAnAlteredCodeIsForged(string $alteration): void
    {
        $code = $this->code('ann', '+15 minutes');
        $expiry = (string) $this->clock->now()->modify('+15 minutes')->getTimestamp();
        $code = match ($alteration) {
            'bob' => str_replace('member=ann', 'member=bob', $code),
            'expiry' => str_replace($expiry, (string) ((int) $expiry + 3600), $code),
            'secret' => new ContactCodeSigner('another secret of sixteen bytes', self::URL, $this->clock)->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now()->modify('+15 minutes'))),
            default => preg_replace('/(_hash=[^&]+)[^&]&/', '$1&', $code) ?? '',
        };

        $this->expectExceptionObject(InvalidContactCode::forged());

        $this->signer->verify($code);
    }

    public function testAnExpiredCodeOfAnotherSecretIsForgedRatherThanExpired(): void
    {
        $code = new ContactCodeSigner('another secret of sixteen bytes', self::URL, $this->clock)->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now()->modify('-1 minute')));

        $this->expectExceptionObject(InvalidContactCode::forged());

        $this->signer->verify($code);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'the old form' => ['ann~1797000000~sig'];
        yield 'another page' => ['https://example.com/other?_expiration=1797000000&_hash=sig&member=ann'];
        yield 'another host' => ['https://example.org/contact?_expiration=1797000000&_hash=sig&member=ann'];
        yield 'the page without query' => ['https://example.com/contact'];
        yield 'a longer path' => ['https://example.com/contact/more?_expiration=1797000000&_hash=sig&member=ann'];
        yield 'no member' => ['https://example.com/contact?_expiration=1797000000&_hash=sig'];
        yield 'no expiry' => ['https://example.com/contact?_hash=sig&member=ann'];
        yield 'no signature' => ['https://example.com/contact?_expiration=1797000000&member=ann'];
        yield 'one more parameter' => ['https://example.com/contact?_expiration=1797000000&_hash=sig&member=ann&more=1'];
        yield 'a member list' => ['https://example.com/contact?_expiration=1797000000&_hash=sig&member[]=ann'];
        yield 'an expiry list' => ['https://example.com/contact?_expiration[]=1797000000&_hash=sig&member=ann'];
        yield 'a word for an expiry' => ['https://example.com/contact?_expiration=soon&_hash=sig&member=ann'];
        yield 'a negative expiry' => ['https://example.com/contact?_expiration=-1&_hash=sig&member=ann'];
        yield 'an expiry past ten digits' => ['https://example.com/contact?_expiration=17970000000&_hash=sig&member=ann'];
        yield 'an expiry with a newline' => ['https://example.com/contact?_expiration=1797000000%0A&_hash=sig&member=ann'];
        yield 'an empty expiry' => ['https://example.com/contact?_expiration=&_hash=sig&member=ann'];
        yield 'too long' => ['https://example.com/contact?_expiration=1797000000&_hash=sig&member='.str_repeat('a', 460)];
    }

    #[DataProvider('malformedCodes')]
    public function testAMalformedCodeIsRefusedBeforeItsSignatureIsChecked(string $code): void
    {
        $this->expectExceptionObject(InvalidContactCode::malformed());

        $this->signer->verify($code);
    }

    public function testAnotherSpellingOfASignedCodeIsMalformed(): void
    {
        $code = $this->code('ann', '+15 minutes');
        parse_str((string) parse_url($code, \PHP_URL_QUERY), $query);
        \assert(\is_string($query['_expiration']) && \is_string($query['_hash']));

        foreach ([
            self::URL.'?member=ann&_expiration='.$query['_expiration'].'&_hash='.$query['_hash'],
            str_replace('member=ann', 'member=%61nn', $code),
            str_replace('&member=', '=&member=', $code),
        ] as $spelling) {
            try {
                $this->signer->verify($spelling);
                self::fail('Another spelling was read.');
            } catch (InvalidContactCode $invalid) {
                self::assertEquals(InvalidContactCode::malformed(), $invalid);
            }
        }
    }

    public function testACodeOfTheLongestLengthIsStillChecked(): void
    {
        $code = 'https://example.com/contact?_expiration=1797000000&member=ann&_hash=';
        $code .= str_repeat('x', ContactCodeSigner::MAX_LENGTH - \strlen($code));
        self::assertSame(512, ContactCodeSigner::MAX_LENGTH);

        $this->expectExceptionObject(InvalidContactCode::forged());

        $this->signer->verify($code);
    }

    public function testASignedCodeForAMemberNoIdentifierAllowsIsMalformed(): void
    {
        // Signed by the right key, as a leaked key could: the member still has to be one.
        $key = hash_hkdf('sha256', self::SECRET, 32, 'phil_matchmaking.contact_code');
        $code = new UriSigner($key, clock: $this->clock)->sign(self::URL.'?member=-ann', $this->clock->now()->modify('+1 hour'));

        $this->expectExceptionObject(InvalidContactCode::malformed());

        $this->signer->verify($code);
    }

    public function testASecretOfSixteenBytesSigns(): void
    {
        self::assertNotSame('', new ContactCodeSigner(str_repeat('s', 16), self::URL, $this->clock)->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now())));

        $this->expectExceptionObject(InvalidContactCode::weakSecret(16));

        new ContactCodeSigner(str_repeat('s', 15), self::URL, $this->clock);
    }

    #[TestWith(['/'])]
    #[TestWith(['/matchmaking/contact'])]
    #[TestWith(['http://localhost:8000/contact'])]
    #[TestWith(['https://example.com/'])]
    public function testAnAddressAPathOrAnHttpAddressIsAccepted(string $url): void
    {
        $signer = new ContactCodeSigner(self::SECRET, $url, $this->clock);

        self::assertStringStartsWith($url.'?', $signer->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now()->modify('+1 hour'))));
    }

    #[TestWith([''])]
    #[TestWith(['contact'])]
    #[TestWith(['//example.com/contact'])]
    #[TestWith(['https://example.com'])]
    #[TestWith(['https://example.com/contact?page=1'])]
    #[TestWith(['https://example.com/contact#scan'])]
    #[TestWith(['ftp://example.com/contact'])]
    #[TestWith(['https://user@example.com/contact'])]
    #[TestWith(['/contact with space'])]
    public function testAnAddressACodeCannotCarryIsRefused(string $url): void
    {
        $this->expectException(InvalidQuery::class);

        new ContactCodeSigner(self::SECRET, $url, $this->clock);
    }

    public function testAnAddressOfTheLongestLengthIsAccepted(): void
    {
        $url = '/'.str_repeat('a', ContactCodeSigner::MAX_URL_LENGTH - 1);
        self::assertStringStartsWith($url, new ContactCodeSigner(self::SECRET, $url, $this->clock)->sign(ContactCode::offeredBy(MemberId::of('ann'), $this->clock->now())));

        $this->expectExceptionObject(InvalidQuery::because('A contact address is an absolute path or an http(s) address of at most 255 bytes, without query nor fragment.'));

        new ContactCodeSigner(self::SECRET, $url.'a', $this->clock);
    }

    public function testTheMessagesNeverEchoTheCode(): void
    {
        self::assertSame('This is not a contact code.', InvalidContactCode::malformed()->getMessage());
        self::assertSame('This contact code was not issued by this site.', InvalidContactCode::forged()->getMessage());
        self::assertSame('This contact code has expired; ask for a new one.', InvalidContactCode::expired()->getMessage());
        self::assertSame('A contact code is signed with a secret of at least 16 bytes.', InvalidContactCode::weakSecret(16)->getMessage());
    }

    private function code(string $member, string $lifetime): string
    {
        return $this->signer->sign(ContactCode::offeredBy(MemberId::of($member), $this->clock->now()->modify($lifetime)));
    }
}
