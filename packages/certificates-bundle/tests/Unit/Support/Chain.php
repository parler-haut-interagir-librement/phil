<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\ValueObject\VerificationCode;

/**
 * Certificates of one course that renew one another, `AAAAAAAAAAA1` first, stored in memory.
 */
final class Chain
{
    private function __construct()
    {
    }

    /**
     * @return list<Certificate>
     */
    public static function of(int $length, InMemoryCertificates $certificates, bool $listed = true): array
    {
        $course = Kit::firstAid();
        $chain = [];

        for ($number = 1; $number <= $length; ++$number) {
            $certificate = Certificate::award('id-'.$number, VerificationCode::fromString('AAAAAAAAAAA'.$number), $course, 'Ada Lovelace', new DateTimeImmutable('2026-11-08 10:00:00 UTC'), $number, 'a.b.c', $listed, renews: array_last($chain));
            $certificates->save($certificate);
            $chain[] = $certificate;
        }

        return $chain;
    }

    /**
     * @param iterable<Certificate> $certificates
     *
     * @return list<string>
     */
    public static function codes(iterable $certificates): array
    {
        $codes = [];

        foreach ($certificates as $certificate) {
            $codes[] = $certificate->code->value;
        }

        return $codes;
    }
}
