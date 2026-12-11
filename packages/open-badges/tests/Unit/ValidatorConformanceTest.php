<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use Phil\OpenBadges\Achievement;
use Phil\OpenBadges\Baking\PngBaker;
use Phil\OpenBadges\Baking\SvgBaker;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadges\DataIntegrity\DidKeyMethods;
use Phil\OpenBadges\DataIntegrity\EddsaRdfc2022;
use Phil\OpenBadges\Encoding\Base64Url;
use Phil\OpenBadges\Issuer;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Key\RsaSigner;
use Phil\OpenBadges\Recipient;
use Phil\OpenBadges\Tests\Unit\Baking\BakingTest;
use Phil\OpenBadges\Tests\Unit\Support\TestKeys;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * What the OB 3.0 inspector of the 1EdTech validator (digital-credentials-public-validator, commit f70f568 of
 * 2026-12-04) checks without fetching anything, held against what the library issues; `doc/conformance.md` gives the
 * whole matrix, the checks that need a public issuer and the gaps.
 */
#[CoversNothing]
final class ValidatorConformanceTest extends TestCase
{
    private const string ISSUER = 'https://example.org/issuer';

    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg"/>';

    /**
     * ContextPropertyProbe, TypePropertyProbe, CredentialSubjectProbe and IssuerProbe.
     */
    public function testTheCredentialHasTheContextsTypesSubjectAndIssuerTheValidatorRequires(): void
    {
        foreach ([Recipient::did('did:example:ada'), Recipient::email('ada@example.org', 'saltsalt')] as $recipient) {
            $credential = $this->credential(Ed25519Signer::fromSeed(str_repeat("\1", 32)), $recipient);

            self::assertSame(['https://www.w3.org/ns/credentials/v2', 'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json'], $credential['@context']);
            self::assertSame(['VerifiableCredential', 'OpenBadgeCredential'], $credential['type']);
            self::assertIsArray($issuer = $credential['issuer']);
            self::assertIsArray($issuer['type']);
            self::assertContains('Profile', $issuer['type']);
            self::assertIsArray($subject = $credential['credentialSubject']);
            self::assertIsArray($subject['type']);
            self::assertContains('AchievementSubject', $subject['type']);
            self::assertTrue(isset($subject['id']) || isset($subject['identifier']));
            self::assertIsArray($identifiers = $subject['identifier'] ?? []);

            foreach ($identifiers as $identifier) {
                self::assertIsArray($identifier);
                self::assertSame('IdentityObject', $identifier['type']);
            }

            self::assertIsArray($achievement = $subject['achievement']);
            self::assertIsArray($achievement['criteria']);
            self::assertArrayHasKey('narrative', $achievement['criteria']);
        }
    }

    /**
     * EmbeddedProofProbe: a `DataIntegrityProof` of `eddsa-rdfc-2022` for `assertionMethod`, whose method the validator
     * resolves offline when its fragment is the key's Multikey, the part before it being the issuer.
     */
    public function testAMethodNamedByItsMultikeyIsOneTheValidatorResolvesOffline(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $method = self::ISSUER.'#'.$signer->verificationKey()->toMultibase();
        $suite = new EddsaRdfc2022();
        $secured = $suite->sign($this->credential($signer), $signer, $method, new DateTimeImmutable('2026-12-11 10:00:00 UTC'));

        self::assertIsArray($proof = $secured['proof']);
        self::assertSame(['DataIntegrityProof', 'eddsa-rdfc-2022', 'assertionMethod'], [$proof['type'], $proof['cryptosuite'], $proof['proofPurpose']]);
        self::assertSame(self::ISSUER, explode('#', $method)[0]);
        self::assertMatchesRegularExpression('/^z6Mk[1-9A-HJ-NP-Za-km-z]+$/', explode('#', $method)[1]);
        self::assertNotSame([], $suite->verify($secured, new DidKeyMethods([$method => $signer->verificationKey()])));

        $profile = new Issuer(self::ISSUER, 'Example')->profileDocument([$method => $signer->verificationKey()]);
        self::assertSame([$method], $profile['assertionMethod']);
    }

    /**
     * ExternalProofProbe: `RS256` or `ES256` only, and the key in the `jwk` header when no `kid` is given.
     */
    public function testATokenSignedWithRs256AndNoKeyIdentifierIsOneTheValidatorReads(): void
    {
        $token = new CredentialIssuer(new Issuer(self::ISSUER, 'Example'), RsaSigner::fromPem(TestKeys::rsa(2048)[0]))
            ->issue(...$this->fields(Recipient::did('did:example:ada')));
        $header = json_decode(Base64Url::decode(explode('.', $token)[0]), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($header);
        self::assertSame('RS256', $header['alg']);
        self::assertArrayNotHasKey('kid', $header);
        self::assertIsArray($header['jwk']);
        self::assertSame('RSA', $header['jwk']['kty']);
    }

    /**
     * CredentialParseProbe: an uncompressed `iTXt` chunk `openbadgecredential` with empty language and translated
     * keyword; a `credential` element of `https://purl.imsglobal.org/ob/v3p0`, its text the document, its `verify`
     * attribute the token.
     */
    public function testTheBakedImagesAreWhereTheValidatorLooks(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $secured = new EddsaRdfc2022()->sign($this->credential($signer), $signer, self::ISSUER.'#key-1', new DateTimeImmutable('2026-12-11 10:00:00 UTC'));
        $png = PngBaker::bake(base64_decode(BakingTest::PNG, true), $secured);
        $type = strpos($png, 'iTXt');

        self::assertIsInt($type);

        $length = unpack('N', substr($png, $type - 4, 4));
        self::assertIsArray($length);
        $data = substr($png, $type + 4, \is_int($length[1]) ? $length[1] : 0);
        $prefix = 'openbadgecredential'."\0\0\0\0\0";

        self::assertStringStartsWith($prefix, $data);
        self::assertSame($secured, json_decode(substr($data, \strlen($prefix)), true, flags: \JSON_THROW_ON_ERROR));

        $svg = new DOMDocument();
        self::assertNotSame('', $baked = SvgBaker::bake(self::SVG, $secured));
        $svg->loadXML($baked);
        $element = $svg->getElementsByTagNameNS('https://purl.imsglobal.org/ob/v3p0', 'credential')->item(0);

        self::assertNotNull($element);
        self::assertSame($secured, json_decode($element->textContent, true, flags: \JSON_THROW_ON_ERROR));

        self::assertNotSame('', $baked = SvgBaker::bake(self::SVG, 'eyJhbGciOiJSUzI1NiJ9.e30.c2ln'));
        $svg->loadXML($baked);
        $element = $svg->getElementsByTagNameNS('https://purl.imsglobal.org/ob/v3p0', 'credential')->item(0);

        self::assertInstanceOf(DOMElement::class, $element);
        self::assertSame('eyJhbGciOiJSUzI1NiJ9.e30.c2ln', $element->getAttribute('verify'));
    }

    /**
     * @return array<string, mixed>
     */
    private function credential(Ed25519Signer $signer, ?Recipient $recipient = null): array
    {
        return new CredentialIssuer(new Issuer(self::ISSUER, 'Example', 'https://example.org'), $signer)
            ->credential(...$this->fields($recipient ?? Recipient::did('did:example:ada')));
    }

    /**
     * @return array{Achievement, Recipient, string, DateTimeImmutable}
     */
    private function fields(Recipient $recipient): array
    {
        return [
            new Achievement('https://example.org/badges/gold', 'Gold', 'Fifty comments.', 'Comment on fifty items.'),
            $recipient,
            'urn:uuid:3f6f2c1e-8a4b-4c1d-9e2f-5a6b7c8d9e0f',
            new DateTimeImmutable('2026-12-11 10:00:00 UTC'),
        ];
    }
}
