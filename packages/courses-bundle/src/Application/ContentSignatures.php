<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application;

use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\Identifiers;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * The signed prefix of the addresses of a course's files on the content origin: the moment it expires, an HMAC-SHA256
 * and the launch it was given for — a SCORM attempt, a cmi5 or xAPI session, or the enrollment —, as one path segment
 * placed before the course's directory, so that every relative address of the package inherits it. The HMAC covers
 * the course, the launch and the expiry, under a key derived from the secret given for this usage alone; nothing is
 * kept in the database. The content origin serves a file only under a prefix that is signed for its course and has not
 * expired.
 */
final readonly class ContentSignatures
{
    /** How many seconds a prefix holds by default. */
    public const int TTL = 7_200;

    /** The usage label the key is derived under, by HKDF-SHA256, from the secret given. */
    public const string USAGE = 'phil_courses.content_url';

    /** The shape of a prefix, 93 bytes at most: the expiry, the signature, the launch. */
    public const string PATTERN = '[0-9]{1,12}\.[A-Za-z0-9_-]{43}\.[A-Za-z0-9][A-Za-z0-9._:-]{0,35}';

    private SigningKeys $keys;

    /**
     * @param int          $ttl             how many seconds a prefix holds after the launch
     * @param list<string> $previousSecrets the secrets replaced, whose prefixes still hold
     *
     * @throws InvalidCourse when the duration is not positive
     */
    public function __construct(
        private ClockInterface $clock,
        #[SensitiveParameter]
        string $secret,
        private int $ttl = self::TTL,
        #[SensitiveParameter]
        array $previousSecrets = [],
    ) {
        if ($ttl < 1) {
            throw InvalidCourse::because('The signed addresses of the content hold at least one second.');
        }

        $this->keys = new SigningKeys($secret, $previousSecrets, self::USAGE);
    }

    /**
     * The prefix of the course's files for one launch, expiring `ttl` seconds from now.
     *
     * @param string $launch the identifier of the attempt, the session or the enrollment the files are launched for
     *
     * @throws InvalidCourse when the launch is not an identifier
     */
    public function prefix(CourseId $course, string $launch): string
    {
        Identifiers::check('A launch', $launch, 36);
        $expiry = (string) ($this->clock->now()->getTimestamp() + $this->ttl);

        return $expiry.'.'.$this->encode($this->keys->sign($this->payload($course->value, $launch, $expiry))).'.'.$launch;
    }

    /**
     * Whether the prefix was signed by this site for this course, and has not expired; a forged, altered or expired
     * prefix and one of another course are refused alike.
     */
    public function allows(string $prefix, string $course): bool
    {
        if (1 !== preg_match('/^'.self::PATTERN.'$/D', $prefix)) {
            return false;
        }

        [$expiry, $signature, $launch] = explode('.', $prefix, 3);

        if (!$this->keys->accepts($this->payload($course, $launch, $expiry), $signature, $this->encode(...))) {
            return false;
        }

        return (int) $expiry >= $this->clock->now()->getTimestamp();
    }

    private function payload(string $course, string $launch, string $expiry): string
    {
        return 'phil_courses.content|'.$course.'|'.$launch.'|'.$expiry;
    }

    private function encode(string $signature): string
    {
        return sodium_bin2base64($signature, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
