<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit;

use DateTimeImmutable;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use Phil\OpenBadges\Achievement;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadges\DataIntegrity\EddsaRdfc2022;
use Phil\OpenBadges\Encoding\Base64Url;
use Phil\OpenBadges\EndorsementIssuer;
use Phil\OpenBadges\Issuer;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Key\RsaSigner;
use Phil\OpenBadges\Recipient;
use Phil\OpenBadges\Status\StatusListEntry;
use Phil\OpenBadges\Tests\Unit\Support\TestKeys;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The JSON Schemas of Open Badges 3.0 that the JsonSchemasProbe of the 1EdTech validator applies, held offline against
 * what the library issues: copied unchanged in `tests/Fixtures/ob30-schema` (see NOTICE), read under their `$id`, so
 * that nothing is fetched.
 */
#[CoversNothing]
final class JsonSchemaConformanceTest extends TestCase
{
    private const string ISSUER = 'https://example.org/issuer';

    private const string SCHEMAS = 'https://purl.imsglobal.org/spec/ob/v3p0/schema/json/';

    public function testAnUnsecuredCredentialMatchesTheAchievementCredentialSchema(): void
    {
        foreach ([Recipient::did('did:example:ada'), Recipient::email('ada@example.org', 'saltsalt')] as $recipient) {
            $this->assertMatches('achievementcredential', $this->issuer(Ed25519Signer::fromSeed(str_repeat("\1", 32)))->credential(...$this->fields($recipient)));
        }
    }

    public function testACredentialWithAllItsOptionalPartsMatchesTheSchema(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $endorsement = new EndorsementIssuer(new Issuer('https://partner.example/', 'Partner'))
            ->credential('https://example.org/badges/gold', 'Endorsement of Gold', 'Well run.', 'urn:uuid:7c1a8e2b-4d3f-4a5b-9c6d-0e1f2a3b4c5d', new DateTimeImmutable('2026-12-01 UTC'));
        $endorsed = new EddsaRdfc2022()->sign($endorsement, $signer, 'https://partner.example/#key-1', new DateTimeImmutable('2026-12-01 UTC'));
        $issuer = new CredentialIssuer(new Issuer(self::ISSUER, 'Example', 'https://example.org', 'badges@example.org', 'https://example.org/logo.png'), $signer);

        $credential = $issuer->credential(
            ...$this->fields(Recipient::did('did:example:ada')),
            validUntil: new DateTimeImmutable('2027-12-11 10:00:00 UTC'),
            status: new StatusListEntry('https://example.org/status/1', 7),
            endorsements: [$endorsed],
        );

        $this->assertMatches('achievementcredential', $credential);
    }

    public function testACredentialSecuredWithAProofMatchesTheSchema(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $secured = new EddsaRdfc2022()->sign($this->issuer($signer)->credential(...$this->fields(Recipient::did('did:example:ada'))), $signer, self::ISSUER.'#'.$signer->verificationKey()->toMultibase(), new DateTimeImmutable('2026-12-11 10:00:00 UTC'));

        $this->assertMatches('achievementcredential', $secured);
    }

    public function testTheClaimsOfATokenMatchTheSchema(): void
    {
        $token = $this->issuer(RsaSigner::fromPem(TestKeys::rsa(2048)[0]))->issue(...$this->fields(Recipient::did('did:example:ada')));
        /** @var array<string, mixed> $claims */
        $claims = json_decode(Base64Url::decode(explode('.', $token)[1]), true, flags: \JSON_THROW_ON_ERROR);

        $this->assertMatches('achievementcredential', $claims);
    }

    public function testAnEndorsementMatchesTheEndorsementCredentialSchema(): void
    {
        $this->assertMatches('endorsementcredential', new EndorsementIssuer(new Issuer('https://partner.example/', 'Partner'))
            ->credential('https://example.org/badges/gold', 'Endorsement of Gold', 'Well run.', 'urn:uuid:7c1a8e2b-4d3f-4a5b-9c6d-0e1f2a3b4c5d', new DateTimeImmutable('2026-12-01 UTC'), new DateTimeImmutable('2027-12-01 UTC')));
    }

    public function testTheProfileDocumentMatchesTheProfileSchema(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));

        $this->assertMatches('profile', new Issuer(self::ISSUER, 'Example', 'https://example.org', 'badges@example.org')
            ->profileDocument([self::ISSUER.'#key-1' => $signer->verificationKey(), self::ISSUER.'#'.$signer->verificationKey()->toMultibase() => $signer->verificationKey()]));
    }

    public function testTheSchemaRefusesACredentialItDoesNotDescribe(): void
    {
        $credential = $this->issuer(Ed25519Signer::fromSeed(str_repeat("\1", 32)))->credential(...$this->fields(Recipient::did('did:example:ada')));
        unset($credential['credentialSubject']);

        self::assertFalse($this->validator()->validate($this->json($credential), self::SCHEMAS.'ob_v3p0_achievementcredential_schema.json')->isValid());
    }

    /**
     * @param array<string, mixed> $document
     */
    private function assertMatches(string $schema, array $document): void
    {
        $result = $this->validator()->validate($this->json($document), self::SCHEMAS.'ob_v3p0_'.$schema.'_schema.json');
        $error = $result->error();

        self::assertTrue($result->isValid(), $error instanceof ValidationError ? json_encode(new ErrorFormatter()->format($error), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) : '');
    }

    private function validator(): Validator
    {
        $validator = new Validator();
        $validator->resolver()?->registerPrefix(self::SCHEMAS, \dirname(__DIR__).'/Fixtures/ob30-schema/');

        return $validator;
    }

    /**
     * The document as the validator reads it: JSON objects as objects.
     *
     * @param array<string, mixed> $document
     */
    private function json(array $document): mixed
    {
        return json_decode(json_encode($document, \JSON_THROW_ON_ERROR), flags: \JSON_THROW_ON_ERROR);
    }

    private function issuer(Ed25519Signer|RsaSigner $signer): CredentialIssuer
    {
        return new CredentialIssuer(new Issuer(self::ISSUER, 'Example', 'https://example.org'), $signer);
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
