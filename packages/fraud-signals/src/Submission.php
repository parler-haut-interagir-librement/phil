<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidSubmission;
use SensitiveParameter;

/**
 * The facts of one order or one sign-up, as the application knows them when it is submitted. Every fact is optional: a
 * signal whose facts are missing finds nothing. The submission lives only for its assessment; the package keeps none of
 * its facts, only the keyed digests the velocity signals count.
 */
final readonly class Submission
{
    public const int MAX_EMAIL_LENGTH = 254;

    public const int MAX_ADDRESS_LENGTH = 1000;

    public const int MAX_FINGERPRINT_LENGTH = 255;

    public const int MAX_CARD_ATTEMPTS = 1000;

    /**
     * @param array<value-of<CountrySource>, string> $countries
     */
    private function __construct(
        public SubjectKind $kind,
        public ?string $email,
        public ?string $ip,
        private array $countries,
        public ?string $shippingAddress,
        public ?string $paymentFingerprint,
        public int $cardAttempts,
    ) {
    }

    /**
     * An order: who pays, where it goes and how the payment went.
     *
     * @param int $cardAttempts the card attempts made on this order, the successful one included
     *
     * @throws InvalidSubmission when a fact is malformed or too long
     */
    public static function order(
        #[SensitiveParameter]
        ?string $email = null,
        #[SensitiveParameter]
        ?string $ip = null,
        ?string $declaredCountry = null,
        ?string $billingCountry = null,
        ?string $shippingCountry = null,
        ?string $cardCountry = null,
        ?string $ipCountry = null,
        #[SensitiveParameter]
        ?string $shippingAddress = null,
        #[SensitiveParameter]
        ?string $paymentFingerprint = null,
        int $cardAttempts = 0,
    ): self {
        if ($cardAttempts < 0 || $cardAttempts > self::MAX_CARD_ATTEMPTS) {
            throw new InvalidSubmission(\sprintf('The card attempts are 0 to %d.', self::MAX_CARD_ATTEMPTS));
        }

        return new self(
            SubjectKind::Order,
            self::email($email),
            self::ip($ip),
            self::countries([
                CountrySource::Declared->value => $declaredCountry,
                CountrySource::Billing->value => $billingCountry,
                CountrySource::Shipping->value => $shippingCountry,
                CountrySource::Card->value => $cardCountry,
                CountrySource::Ip->value => $ipCountry,
            ]),
            self::text($shippingAddress, 'shipping address', self::MAX_ADDRESS_LENGTH),
            self::text($paymentFingerprint, 'payment fingerprint', self::MAX_FINGERPRINT_LENGTH),
            $cardAttempts,
        );
    }

    /**
     * A sign-up: who signs up, from where, and the country they declare.
     *
     * @throws InvalidSubmission when a fact is malformed or too long
     */
    public static function signUp(
        #[SensitiveParameter]
        ?string $email = null,
        #[SensitiveParameter]
        ?string $ip = null,
        ?string $declaredCountry = null,
        ?string $ipCountry = null,
    ): self {
        return new self(
            SubjectKind::SignUp,
            self::email($email),
            self::ip($ip),
            self::countries([
                CountrySource::Declared->value => $declaredCountry,
                CountrySource::Ip->value => $ipCountry,
            ]),
            null,
            null,
            0,
        );
    }

    /**
     * The country of that source, as an ISO 3166-1 alpha-2 code in uppercase, or null when it is not known.
     */
    public function country(CountrySource $source): ?string
    {
        return $this->countries[$source->value] ?? null;
    }

    private static function email(?string $email): ?string
    {
        $email = self::text($email, 'email address', self::MAX_EMAIL_LENGTH);

        if (null === $email) {
            return null;
        }

        $at = strrpos($email, '@');

        if (false === $at || 0 === $at || $at === \strlen($email) - 1 || 1 === preg_match('/\s/u', $email)) {
            throw new InvalidSubmission('The email address is not of the form local@domain.');
        }

        return $email;
    }

    private static function ip(?string $ip): ?string
    {
        if (null === $ip || '' === $ip) {
            return null;
        }

        if (false === filter_var($ip, \FILTER_VALIDATE_IP)) {
            throw new InvalidSubmission('The IP address is neither an IPv4 nor an IPv6 address.');
        }

        return $ip;
    }

    /**
     * @param array<value-of<CountrySource>, ?string> $countries
     *
     * @return array<value-of<CountrySource>, string>
     */
    private static function countries(array $countries): array
    {
        $known = [];

        foreach ($countries as $source => $country) {
            if (null === $country || '' === $country) {
                continue;
            }

            $code = strtoupper($country);

            if (1 !== preg_match('/^[A-Z]{2}$/D', $code)) {
                throw new InvalidSubmission(\sprintf('The %s country is not an ISO 3166-1 alpha-2 code.', $source));
            }

            $known[$source] = $code;
        }

        return $known;
    }

    private static function text(?string $value, string $fact, int $maxLength): ?string
    {
        if (null === $value) {
            return null;
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidSubmission(\sprintf('The %s is not valid UTF-8.', $fact));
        }

        $value = trim($value);

        if ('' === $value) {
            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            throw new InvalidSubmission(\sprintf('The %s is longer than %d characters.', $fact, $maxLength));
        }

        return $value;
    }
}
