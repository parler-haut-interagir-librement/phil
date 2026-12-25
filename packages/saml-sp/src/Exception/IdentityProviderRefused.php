<?php

declare(strict_types=1);

namespace Phil\SamlSp\Exception;

use RuntimeException;

/**
 * A response whose status is not success: the identity provider did not sign the person in. The status is read before
 * any signature is verified: the message names only the codes SAML 2.0 defines, so that it can be logged.
 */
final class IdentityProviderRefused extends RuntimeException implements SamlException
{
    private const string PREFIX = 'urn:oasis:names:tc:SAML:2.0:status:';

    /** The codes of section 3.2.2.2 of the SAML 2.0 core specification. */
    private const array CODES = [
        'Success',
        'Requester',
        'Responder',
        'VersionMismatch',
        'AuthnFailed',
        'InvalidAttrNameOrValue',
        'InvalidNameIDPolicy',
        'NoAuthnContext',
        'NoAvailableIDP',
        'NoPassive',
        'NoSupportedIDP',
        'PartialLogout',
        'ProxyCountExceeded',
        'RequestDenied',
        'RequestUnsupported',
        'RequestVersionDeprecated',
        'RequestVersionTooHigh',
        'RequestVersionTooLow',
        'ResourceNotRecognized',
        'TooManyResponses',
        'UnknownAttrProfile',
        'UnknownPrincipal',
        'UnsupportedBinding',
    ];

    /**
     * @param string      $status    the status code as received, unverified: any text a stranger may have written
     * @param string|null $subStatus the second-level code as received, unverified too
     */
    public function __construct(string $message, public readonly string $status, public readonly ?string $subStatus)
    {
        parent::__construct($message);
    }

    public static function withStatus(string $status, ?string $subStatus): self
    {
        $answer = self::isDefined($status) ? \sprintf('the status "%s"', $status) : 'an unknown status';
        $detail = match (true) {
            null === $subStatus => '',
            self::isDefined($subStatus) => \sprintf(' (%s)', $subStatus),
            default => ' (an unknown status)',
        };

        return new self(\sprintf('The identity provider answered %s%s.', $answer, $detail), $status, $subStatus);
    }

    private static function isDefined(string $code): bool
    {
        return str_starts_with($code, self::PREFIX) && \in_array(substr($code, \strlen(self::PREFIX)), self::CODES, true);
    }
}
