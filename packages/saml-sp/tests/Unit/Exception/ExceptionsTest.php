<?php

declare(strict_types=1);

namespace Phil\SamlSp\Tests\Unit\Exception;

use LogicException;
use Phil\SamlSp\Exception\DecryptionFailed;
use Phil\SamlSp\Exception\IdentityProviderRefused;
use Phil\SamlSp\Exception\InvalidKey;
use Phil\SamlSp\Exception\InvalidMessage;
use Phil\SamlSp\Exception\InvalidMetadata;
use Phil\SamlSp\Exception\InvalidSignature;
use Phil\SamlSp\Exception\InvalidXml;
use Phil\SamlSp\Exception\MetadataUnavailable;
use Phil\SamlSp\Exception\ReplayedAssertion;
use Phil\SamlSp\Exception\ReplayedLogoutRequest;
use Phil\SamlSp\Exception\SamlException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(DecryptionFailed::class)]
#[CoversClass(IdentityProviderRefused::class)]
#[CoversClass(InvalidKey::class)]
#[CoversClass(InvalidMessage::class)]
#[CoversClass(InvalidMetadata::class)]
#[CoversClass(InvalidSignature::class)]
#[CoversClass(InvalidXml::class)]
#[CoversClass(MetadataUnavailable::class)]
#[CoversClass(ReplayedAssertion::class)]
#[CoversClass(ReplayedLogoutRequest::class)]
final class ExceptionsTest extends TestCase
{
    public function testEachCarriesItsReasonAndItsCause(): void
    {
        $cause = new LogicException('cause');

        foreach ([DecryptionFailed::class, InvalidKey::class, InvalidMessage::class, InvalidMetadata::class, InvalidSignature::class, InvalidXml::class, MetadataUnavailable::class, ReplayedAssertion::class, ReplayedLogoutRequest::class] as $class) {
            $exception = $class::because('reason', $cause);

            self::assertInstanceOf(SamlException::class, $exception);
            self::assertSame('reason', $exception->getMessage());
            self::assertSame(0, $exception->getCode());
            self::assertSame($cause, $exception->getPrevious());
            self::assertNull($class::because('alone')->getPrevious());
        }
    }

    public function testARefusalNamesTheStatusesOfSaml(): void
    {
        $names = ['Success', 'Requester', 'Responder', 'VersionMismatch', 'AuthnFailed', 'InvalidAttrNameOrValue', 'InvalidNameIDPolicy', 'NoAuthnContext', 'NoAvailableIDP', 'NoPassive', 'NoSupportedIDP', 'PartialLogout', 'ProxyCountExceeded', 'RequestDenied', 'RequestUnsupported', 'RequestVersionDeprecated', 'RequestVersionTooHigh', 'RequestVersionTooLow', 'ResourceNotRecognized', 'TooManyResponses', 'UnknownAttrProfile', 'UnknownPrincipal', 'UnsupportedBinding'];

        foreach ($names as $name) {
            $code = 'urn:oasis:names:tc:SAML:2.0:status:'.$name;

            self::assertSame(\sprintf('The identity provider answered the status "%1$s" (%1$s).', $code), IdentityProviderRefused::withStatus($code, $code)->getMessage());
        }
    }

    #[TestWith(["x\nada@example.org"])]
    #[TestWith(["urn:oasis:names:tc:SAML:2.0:status:Responder\nada@example.org"])]
    #[TestWith(['Responder'])]
    #[TestWith(['urn:oasis:names:tc:SAML:9.9:status:Responder'])]
    #[TestWith([''])]
    public function testARefusalNeverRepeatsAnotherStatus(string $code): void
    {
        $refused = IdentityProviderRefused::withStatus($code, $code);

        self::assertSame('The identity provider answered an unknown status (an unknown status).', $refused->getMessage());
        self::assertSame($code, $refused->status);
        self::assertSame($code, $refused->subStatus);
        self::assertSame('The identity provider answered an unknown status.', IdentityProviderRefused::withStatus($code, null)->getMessage());
    }
}
