<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Application;

use DateTimeImmutable;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\UnverifiedSignedUriException;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Writes a contact code as the address of the application's page that reads it, signed by Symfony's `UriSigner`:
 * `https://example.com/contact?_expiration=1797000000&_hash=…&member=ann`. A phone's camera opens the page; the page
 * hands the whole address back to {@see ContactCards::exchange()}.
 */
final readonly class ContactCodeSigner
{
    /** The longest code a scanner may hand in, checked before any other work. */
    public const int MAX_LENGTH = 512;

    public const int MAX_URL_LENGTH = 255;

    /** Below it, a secret is guessable offline from one code. */
    public const int MIN_SECRET_BYTES = 16;

    /** An absolute path, or an http(s) address, without query nor fragment; "//" would read as a host. */
    public const string URL_PATTERN = '~^(?:https?://[^/?#\s@]+)?/(?!/)[^?#\s]*$~D';

    private const string KEY_LABEL = 'phil_matchmaking.contact_code';

    private const string MEMBER = 'member';

    private const string EXPIRATION = '_expiration';

    private const string HASH = '_hash';

    private UriSigner $signer;

    /**
     * @param string $url the address of the page that reads a scanned code
     *
     * @throws InvalidContactCode when the secret is too short to sign
     * @throws InvalidQuery       when the address is not one a code can carry
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        private string $url,
        ClockInterface $clock,
    ) {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw InvalidContactCode::weakSecret(self::MIN_SECRET_BYTES);
        }

        if (\strlen($url) > self::MAX_URL_LENGTH || 1 !== preg_match(self::URL_PATTERN, $url)) {
            throw InvalidQuery::because(\sprintf('A contact address is an absolute path or an http(s) address of at most %d bytes, without query nor fragment.', self::MAX_URL_LENGTH));
        }

        // A key of its own: the framework's `uri_signer` signs, under the site's secret, whatever address the
        // application asks it to, and must not be able to make a contact code.
        $this->signer = new UriSigner(hash_hkdf('sha256', $secret, 32, self::KEY_LABEL), self::HASH, self::EXPIRATION, $clock);
    }

    public function sign(ContactCode $code): string
    {
        return $this->signer->sign($this->url.'?'.http_build_query([self::MEMBER => $code->member->value]), $code->expiresAt);
    }

    /**
     * The code a scanner read, once its signature holds and it has not expired.
     *
     * @throws InvalidContactCode
     */
    public function verify(string $code): ContactCode
    {
        $prefix = $this->url.'?';

        if (\strlen($code) > self::MAX_LENGTH || !str_starts_with($code, $prefix)) {
            throw InvalidContactCode::malformed();
        }

        parse_str(substr($code, \strlen($prefix)), $query);
        $member = $query[self::MEMBER] ?? null;
        $expiration = $query[self::EXPIRATION] ?? null;

        // UriSigner takes an address without expiry as valid forever; one with any other parameter is none this class signs.
        if (3 !== \count($query) || !\is_string($member) || !\is_string($expiration) || 1 !== preg_match('/^\d{1,10}$/D', $expiration) || !isset($query[self::HASH])) {
            throw InvalidContactCode::malformed();
        }

        try {
            $this->signer->verify($code);
        } catch (ExpiredSignedUriException) {
            throw InvalidContactCode::expired();
        } catch (UnverifiedSignedUriException) {
            throw InvalidContactCode::forged();
        }

        try {
            $offered = ContactCode::offeredBy(MemberId::of($member), new DateTimeImmutable('@'.$expiration));
        } catch (InvalidListing) {
            throw InvalidContactCode::malformed();
        }

        // UriSigner reads the parameters in any order and any spelling; a code has only the one its offer signs.
        if ($this->sign($offered) !== $code) {
            throw InvalidContactCode::malformed();
        }

        return $offered;
    }
}
