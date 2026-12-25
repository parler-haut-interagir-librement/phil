<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Application;

use JsonException;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\OpenBadges\Baking\Baked;
use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\Jwt\JwtVerifier;

/**
 * What the credential of a certificate says of its subject, as it was signed. The credential is the one the bundle
 * signed and stored: it is read without its proof being verified again.
 */
final class SignedCredential
{
    private function __construct()
    {
    }

    /**
     * The subject of the credential; empty when the credential cannot be read.
     *
     * @return array<array-key, mixed>
     */
    public static function subject(Certificate $certificate): array
    {
        try {
            $credential = Baked::isJwt($certificate->credential) ? JwtVerifier::peek($certificate->credential)[1] : json_decode($certificate->credential, true, 64, \JSON_THROW_ON_ERROR);
        } catch (InvalidCredential|JsonException) {
            return [];
        }

        $subject = \is_array($credential) ? $credential['credentialSubject'] ?? null : null;

        return \is_array($subject) ? $subject : [];
    }

    /**
     * The name the course had when the certificate was awarded, which a revision of the course does not change; the
     * name of the course now when the credential does not say it.
     */
    public static function courseName(Certificate $certificate): string
    {
        $achievement = self::subject($certificate)['achievement'] ?? null;
        $name = \is_array($achievement) ? $achievement['name'] ?? null : null;

        return \is_string($name) && '' !== $name ? $name : $certificate->course->name;
    }
}
