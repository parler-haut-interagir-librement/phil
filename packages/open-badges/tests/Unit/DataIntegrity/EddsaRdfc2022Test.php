<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit\DataIntegrity;

use DateTimeImmutable;
use Jose\Component\Core\JWK;
use Phil\OpenBadges\Achievement;
use Phil\OpenBadges\Context;
use Phil\OpenBadges\Contract\VerificationKey;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadges\DataIntegrity\DidKeyMethods;
use Phil\OpenBadges\DataIntegrity\EddsaRdfc2022;
use Phil\OpenBadges\Encoding\Base58Btc;
use Phil\OpenBadges\Encoding\Multibase;
use Phil\OpenBadges\Exception\InvalidBadge;
use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\Issuer;
use Phil\OpenBadges\JsonLd\BundledContexts;
use Phil\OpenBadges\Key\Ed25519Key;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Key\RsaSigner;
use Phil\OpenBadges\Recipient;
use Phil\OpenBadges\Status\StatusListEntry;
use Phil\OpenBadges\Tests\Unit\Key\Ed25519KeyTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `eddsa-rdfc-2022` cryptosuite against the test vector its specification publishes, and on the credentials the
 * library builds.
 */
#[CoversClass(EddsaRdfc2022::class)]
#[CoversClass(DidKeyMethods::class)]
final class EddsaRdfc2022Test extends TestCase
{
    private const string METHOD = 'did:key:z6MkrJVnaZkeFzdQyMZu1cgjg7k1pZZ6pvBQ7XJPt4swbTQ2#z6MkrJVnaZkeFzdQyMZu1cgjg7k1pZZ6pvBQ7XJPt4swbTQ2';

    private const string ALIASES = 'https://example.org/aliases';

    private const string PROOF_VALUE = 'z2YwC8z3ap7yx1nZYCg4L3j3ApHsF8kgPdSb5xoS1VR7vPG3F561B52hYnQF9iseabecm3ijx4K1FBTQsCZahKZme';

    public function testTheSpecificationsVector(): void
    {
        $suite = $this->suite();
        $document = $this->alumni();

        self::assertSame(
            "<did:example:abcdefgh> <https://www.w3.org/ns/credentials/examples#alumniOf> \"The School of Examples\" .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <http://www.w3.org/1999/02/22-rdf-syntax-ns#type> <https://www.w3.org/2018/credentials#VerifiableCredential> .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <http://www.w3.org/1999/02/22-rdf-syntax-ns#type> <https://www.w3.org/ns/credentials/examples#AlumniCredential> .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <https://schema.org/description> \"A minimum viable example of an Alumni Credential.\" .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <https://schema.org/name> \"Alumni Credential\" .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <https://www.w3.org/2018/credentials#credentialSubject> <did:example:abcdefgh> .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <https://www.w3.org/2018/credentials#issuer> <https://vc.example/issuers/5678> .\n"
            ."<urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33> <https://www.w3.org/2018/credentials#validFrom> \"2023-01-01T00:00:00Z\"^^<http://www.w3.org/2001/XMLSchema#dateTime> .\n",
            $suite->canonicalize($document),
        );

        $secured = $suite->sign($document, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24 18:36:38 America/Toronto'));

        self::assertSame([
            'type' => 'DataIntegrityProof',
            'cryptosuite' => 'eddsa-rdfc-2022',
            'created' => '2023-02-24T23:36:38Z',
            'verificationMethod' => self::METHOD,
            'proofPurpose' => 'assertionMethod',
            'proofValue' => self::PROOF_VALUE,
        ], $secured['proof'] ?? null);
        self::assertSame($document, $suite->verify($secured, new DidKeyMethods()));
    }

    public function testACredentialOfTheLibraryIsSignedAndVerified(): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $method = 'https://example.org/issuer#key-1';
        $credential = new CredentialIssuer(new Issuer('https://example.org/issuer', 'Example', 'https://example.org'), $signer)
            ->credential(new Achievement('https://example.org/badges/gold', 'Gold', 'Fifty comments.', 'Comment on fifty items.', 'https://example.org/gold.png'), Recipient::email('ada@example.org', 'saltsalt'), 'urn:uuid:3f6f2c1e-8a4b-4c1d-9e2f-5a6b7c8d9e0f', new DateTimeImmutable('2026-11-07 10:00:00 UTC'));
        $suite = new EddsaRdfc2022();
        $secured = $suite->sign($credential, $signer, $method, new DateTimeImmutable('2026-11-07 10:00:00 UTC'));

        self::assertSame($credential, $suite->verify($secured, new DidKeyMethods([$method => $signer->verificationKey()])));
        self::assertStringContainsString('<https://purl.imsglobal.org/spec/vc/ob/vocab.html#hashed> "true"^^<https://www.w3.org/2001/XMLSchema#boolean>', $suite->canonicalize($credential));

        $reordered = array_reverse($secured, true);
        self::assertSame($reordered['proof'], $secured['proof']);
        self::assertSame(array_reverse($credential, true), $suite->verify($reordered, new DidKeyMethods([$method => $signer->verificationKey()])));
    }

    /**
     * @return iterable<string, array{callable(array<string, mixed>): array<array-key, mixed>}>
     */
    public static function altered(): iterable
    {
        yield 'a changed value' => [static fn (array $secured): array => ['name' => 'Alumnus Credential'] + $secured];
        yield 'a removed property' => [static function (array $secured): array {
            unset($secured['description']);

            return $secured;
        }];
        yield 'a changed creation' => [static fn (array $secured): array => array_replace_recursive($secured, ['proof' => ['created' => '2023-02-24T23:36:39Z']])];
        yield 'a truncated signature' => [static fn (array $secured): array => array_replace_recursive($secured, ['proof' => ['proofValue' => substr(self::PROOF_VALUE, 0, -1)]])];
        yield 'another context' => [static fn (array $secured): array => ['@context' => ['https://www.w3.org/ns/credentials/v2', 'https://www.w3.org/ns/credentials/examples/v2', 'https://example.org/other']] + $secured];
    }

    /**
     * @param callable(array<string, mixed>): array<array-key, mixed> $alter
     */
    #[DataProvider('altered')]
    public function testAnAlteredDocumentDoesNotVerify(callable $alter): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));

        $this->expectExceptionObject(InvalidCredential::because('The signature of the credential does not verify.'));
        $suite->verify($alter($secured), new DidKeyMethods());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function periodsOutsideTheirFields(): iterable
    {
        $vocabulary = 'https://www.w3.org/2018/credentials#';

        $aliases = static fn (string $alias, mixed $moment): array => ['@context' => ['https://www.w3.org/ns/credentials/v2', 'https://www.w3.org/ns/credentials/examples/v2', self::ALIASES], $alias => $moment];

        yield 'an expiry under an alias' => [$aliases('expires', '2023-06-01T00:00:00Z'), 'validUntil'];
        yield 'a second expiry' => [['validUntil' => '2033-01-01T00:00:00Z', ...$aliases('expires', '2023-06-01T00:00:00Z')], 'validUntil'];
        yield 'an expiry under an alias after a start that is no string' => [['validFrom' => 3, ...$aliases('expires', '2023-06-01T00:00:00Z')], 'validUntil'];
        yield 'a start under an alias' => [$aliases('starts', '2033-01-01T00:00:00Z'), 'validFrom'];
        yield 'a start in a value object' => [['validFrom' => null, ...$aliases('starts', ['@value' => '2033-01-01T00:00:00Z', '@type' => 'http://www.w3.org/2001/XMLSchema#dateTime'])], 'validFrom'];
        yield 'an expiry in another node of the same identifier' => [['credentialSubject' => ['id' => 'urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33', $vocabulary.'validUntil' => '2023-06-01T00:00:00Z']], 'validUntil'];
    }

    /**
     * @param array<string, mixed> $period
     */
    #[DataProvider('periodsOutsideTheirFields')]
    public function testASignedPeriodOutsideItsFieldsIsRefused(array $period, string $field): void
    {
        $suite = $this->suite();
        $secured = $suite->sign([...$this->alumni(), ...$period], $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));

        $this->expectExceptionObject(InvalidCredential::because(\sprintf('The signed "%s" of the credential is not its "%1$s" string.', $field)));
        $suite->verify($secured, new DidKeyMethods());
    }

    public function testASignedPeriodInItsFieldsVerifies(): void
    {
        $suite = $this->suite();
        $credential = ['validUntil' => '2033-01-01T00:00:00Z', 'validFrom' => null] + $this->alumni();
        $verified = $suite->verify($suite->sign($credential, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z')), new DidKeyMethods());

        self::assertSame($credential, $verified);
        self::assertSame($this->alumni(), $suite->verify($suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z')), new DidKeyMethods()));

        // A period that is not a string is left to the credential verifier, which refuses it with its own message.
        $numbered = ['validUntil' => 3] + $this->alumni();
        self::assertSame($numbered, $suite->verify($suite->sign($numbered, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z')), new DidKeyMethods()));
    }

    public function testANestedPeriodIsNotTheDocumentsOwn(): void
    {
        $suite = $this->suite();
        $credential = $this->alumni();
        $credential['credentialSubject'] = ['id' => 'did:example:abcdefgh', 'alumniOf' => ['name' => 'The School of Examples', 'https://www.w3.org/2018/credentials#validUntil' => '2023-06-01T00:00:00Z']];

        self::assertSame($credential, $suite->verify($suite->sign($credential, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z')), new DidKeyMethods()));
    }

    public function testAnotherKeyDoesNotVerify(): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $other = Ed25519Signer::fromSeed(str_repeat("\2", 32))->verificationKey();

        $this->expectExceptionObject(InvalidCredential::because('The signature of the credential does not verify.'));
        $suite->verify($secured, new DidKeyMethods([self::METHOD => $other]));
    }

    public function testASignatureOfAnotherLengthDoesNotVerify(): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $proof = $secured['proof'];
        self::assertIsArray($proof);
        self::assertIsString($proof['proofValue']);
        $secured['proof'] = ['proofValue' => 'z'.Base58Btc::encode(substr(Base58Btc::decode(substr($proof['proofValue'], 1)), 1))] + $proof;

        $this->expectExceptionObject(InvalidCredential::because('The signature of the credential does not verify.'));
        $suite->verify($secured, new DidKeyMethods());
    }

    public function testAKeyOfItsOwnStillNamedEdDsaVerifies(): void
    {
        $suite = $this->suite();
        $document = $this->alumni();
        $secured = $suite->sign($document, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $public = $this->signer()->publicJwk();
        $key = new readonly class($public) implements VerificationKey {
            /**
             * @param array<string, string> $public
             */
            public function __construct(private array $public)
            {
            }

            public function algorithm(): string
            {
                return 'EdDSA';
            }

            public function jwk(): JWK
            {
                return new JWK(['alg' => 'EdDSA'] + $this->public);
            }
        };

        self::assertSame($document, $suite->verify($secured, new DidKeyMethods([self::METHOD => $key])));
    }

    public function testAKeyTheLibraryRefusesDoesNotVerify(): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $key = new class implements VerificationKey {
            public function algorithm(): string
            {
                return 'EdDSA';
            }

            public function jwk(): JWK
            {
                return new JWK(['kty' => 'RSA']);
            }
        };

        $this->expectExceptionObject(InvalidCredential::because('The signature of the credential does not verify.'));
        $suite->verify($secured, new DidKeyMethods([self::METHOD => $key]));
    }

    public function testAKeyOrASignatureThatCannotVerifyIsRefusedBeforeTheDocumentIsRead(): void
    {
        $secured = $this->suite()->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $proof = $secured['proof'];
        self::assertIsArray($proof);
        self::assertIsString($proof['proofValue']);
        $short = $secured;
        $short['proof'] = ['proofValue' => 'z'.Base58Btc::encode(substr(Base58Btc::decode(substr($proof['proofValue'], 1)), 1))] + $proof;
        $rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($rsa);
        openssl_pkey_export($rsa, $pem);
        self::assertIsString($pem);

        // A suite that does not know the context of the document would refuse it with another reason, were it read.
        $blind = new EddsaRdfc2022();
        $cases = [
            [$secured, RsaSigner::fromPem($pem)->verificationKey()],
            [$short, $this->signer()->verificationKey()],
        ];

        foreach ($cases as [$document, $key]) {
            try {
                $blind->verify($document, new DidKeyMethods([self::METHOD => $key]));
                self::fail('A proof that cannot verify was accepted.');
            } catch (InvalidCredential $refused) {
                self::assertSame('The signature of the credential does not verify.', $refused->getMessage());
            }
        }
    }

    public function testAKeyOfAnotherAlgorithmDoesNotVerify(): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        self::assertIsString($pem);

        $this->expectExceptionObject(InvalidCredential::because('The signature of the credential does not verify.'));
        $suite->verify($secured, new DidKeyMethods([self::METHOD => RsaSigner::fromPem($pem)->verificationKey()]));
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, string}>
     */
    public static function malformedProofs(): iterable
    {
        $proof = ['type' => 'DataIntegrityProof', 'cryptosuite' => 'eddsa-rdfc-2022', 'verificationMethod' => self::METHOD, 'proofPurpose' => 'assertionMethod', 'proofValue' => self::PROOF_VALUE];
        $kind = 'The proof is not a DataIntegrityProof of the cryptosuite eddsa-rdfc-2022.';
        $shape = 'The proof asserts with a verification method and holds its value in base 58.';

        yield 'no proof' => [[], 'A document secured with Data Integrity has one proof, an object.'];
        yield 'two proofs' => [['proof' => [$proof, $proof]], 'A document secured with Data Integrity has one proof, an object.'];
        yield 'a proof of another kind' => [['proof' => 'x'], 'A document secured with Data Integrity has one proof, an object.'];
        yield 'another type' => [['proof' => ['type' => 'Ed25519Signature2020'] + $proof], $kind];
        yield 'another cryptosuite' => [['proof' => ['cryptosuite' => 'eddsa-jcs-2022'] + $proof], $kind];
        yield 'another purpose' => [['proof' => ['proofPurpose' => 'authentication'] + $proof], $shape];
        yield 'no method' => [['proof' => ['verificationMethod' => null] + $proof], $shape];
        yield 'no value' => [['proof' => ['proofValue' => 3] + $proof], $shape];
        yield 'a value in base 64' => [['proof' => ['proofValue' => 'u'.substr(self::PROOF_VALUE, 1)] + $proof], $shape];
        yield 'an unknown method' => [['proof' => ['verificationMethod' => 'https://example.org/key'] + $proof], 'The verification method "https://example.org/key" is not one the verifier knows.'];
    }

    /**
     * @param array<array-key, mixed> $document
     */
    #[DataProvider('malformedProofs')]
    public function testAMalformedProofIsRefused(array $document, string $reason): void
    {
        $this->expectExceptionObject(InvalidCredential::because($reason));
        $this->suite()->verify($this->alumni() + $document, new DidKeyMethods());
    }

    public function testADocumentIsSignedOnce(): void
    {
        $this->expectExceptionObject(InvalidBadge::because('A document given a Data Integrity proof has its "@context" and no proof yet.'));
        $this->suite()->sign(['proof' => null] + $this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable());
    }

    public function testADocumentSignedHasItsContext(): void
    {
        $document = $this->alumni();
        unset($document['@context']);

        $this->expectExceptionObject(InvalidBadge::because('A document given a Data Integrity proof has its "@context" and no proof yet.'));
        $this->suite()->sign($document, $this->signer(), self::METHOD, new DateTimeImmutable());
    }

    public function testDidKeys(): void
    {
        $methods = new DidKeyMethods();
        $key = $this->signer()->verificationKey()->publicKey;

        foreach (['did:key:'.Ed25519KeyTest::PUBLIC, self::METHOD] as $method) {
            $found = $methods->key($method);
            self::assertInstanceOf(Ed25519Key::class, $found);
            self::assertSame($key, $found->publicKey);
        }

        $known = Ed25519Signer::fromSeed(str_repeat("\2", 32))->verificationKey();
        self::assertSame($known, new DidKeyMethods([self::METHOD => $known])->key(self::METHOD));

        $other = Ed25519Signer::fromSeed(str_repeat("\2", 32))->verificationKey()->toMultibase();

        foreach (['did:key:'.Ed25519KeyTest::PUBLIC.'#'.$other, 'did:key:z6LSbysY2xFMRpGMhb7tFTLMpeuPRaqaWM1yECx2AtzE3KCc', 'x did:key:'.Ed25519KeyTest::PUBLIC, 'did:key:'.Ed25519KeyTest::PUBLIC.'#', 'did:key:'.Ed25519KeyTest::PUBLIC."\n", 'did:web:example.org'] as $unknown) {
            try {
                $methods->key($unknown);
                self::fail(\sprintf('"%s" was expected to be refused.', $unknown));
            } catch (InvalidCredential $refused) {
                self::assertSame(\sprintf('The verification method "%s" is not one the verifier knows.', $unknown), $refused->getMessage());
            }
        }
    }

    /**
     * What a holder writes over the signed credential, the quads left as they were signed.
     *
     * @return iterable<string, array{callable(array<array-key, mixed>): array<array-key, mixed>, string}>
     */
    public static function rewritten(): iterable
    {
        $ob = 'https://purl.imsglobal.org/spec/vc/ob/vocab.html#';
        $vc = 'https://www.w3.org/2018/credentials#';
        $official = [Context::CREDENTIALS_V2, Context::OPEN_BADGES];
        $written = 'The JSON-LD contexts of a secured credential are URLs: a context written in the document is refused.';
        $first = 'The first JSON-LD context of a secured credential is "https://www.w3.org/ns/credentials/v2".';
        $twoIdentifiers = 'A JSON-LD node has one identifier: two of its keys give one.';
        $term = static fn (string $written): string => \sprintf('A secured credential writes "%s" with the term its contexts have for it.', $written);

        yield 'a context of its own' => [static fn (array $secured): array => [...$secured, '@context' => ['name' => 'https://schema.org/name']], $first];
        yield 'no context' => [static fn (array $secured): array => array_diff_key($secured, ['@context' => true]), $first];
        yield 'an empty list of contexts' => [static fn (array $secured): array => [...$secured, '@context' => []], $first];
        yield 'another first context' => [static fn (array $secured): array => [...$secured, '@context' => array_reverse($official)], $first];
        yield 'a context written after the official ones' => [static fn (array $secured): array => [...$secured, '@context' => [...$official, ['forged' => '@type']], 'forged' => 'AchievementCredential'], $written];
        yield 'a context cleared' => [static fn (array $secured): array => [...$secured, '@context' => [...$official, null]], $written];
        yield 'a context written in a node' => [self::inside(['credentialSubject'], static fn (array $subject): array => ['@context' => ['forged' => '@type'], 'forged' => 'AchievementSubject', ...$subject]), $written];
        yield 'a context written in the proof' => [self::inside(['proof'], static fn (array $proof): array => [...$proof, '@context' => ['https://www.w3.org/ns/credentials/v2', ['forged' => '@type']]]), $written];
        yield 'a second identifier of the credential' => [static fn (array $secured): array => ['@id' => $secured['id'], ...$secured, 'id' => 'urn:uuid:forged'], $twoIdentifiers];
        yield 'an identifier beside a blank one' => [self::inside(['credentialSubject'], static fn (array $subject): array => ['@id' => '_:x', 'id' => 'did:example:thief', ...$subject]), $twoIdentifiers];
        yield 'an identifier after a blank one' => [self::inside(['credentialSubject'], static fn (array $subject): array => [...$subject, '@id' => '_:x', 'id' => 'did:example:thief']), $twoIdentifiers];
        yield 'a second identifier of the achievement' => [self::inside(['credentialSubject', 'achievement'], static fn (array $achievement): array => ['@id' => $achievement['id'], ...$achievement, 'id' => 'https://example.org/badges/forged']), $twoIdentifiers];
        yield 'an identifier under its keyword' => [self::inside(['credentialSubject', 'achievement'], static fn (array $achievement): array => self::renamed($achievement, 'id', '@id')), $term('@id')];
        yield 'a type under its keyword' => [static fn (array $secured): array => self::renamed($secured, 'type', '@type'), $term('@type')];
        yield 'a type under its IRI' => [self::inside(['credentialSubject'], static fn (array $subject): array => [...$subject, 'type' => [$ob.'AchievementSubject']]), $term($ob.'AchievementSubject')];
        yield 'a status under its IRI' => [static fn (array $secured): array => self::renamed($secured, 'credentialStatus', $vc.'credentialStatus'), $term($vc.'credentialStatus')];
        yield 'a status under its IRI beside a null one' => [static fn (array $secured): array => ['credentialStatus' => null, ...self::renamed($secured, 'credentialStatus', $vc.'credentialStatus')], $term($vc.'credentialStatus')];
        yield 'an issuer under its IRI' => [static fn (array $secured): array => self::renamed($secured, 'issuer', $vc.'issuer'), $term($vc.'issuer')];
        yield 'a hash marked under its IRI' => [self::inside(['credentialSubject', 'identifier', 0], static fn (array $identity): array => self::renamed($identity, 'hashed', $ob.'hashed')), $term($ob.'hashed')];
        yield 'a second cryptosuite under its IRI in the proof' => [self::inside(['proof'], static fn (array $proof): array => [...$proof, 'https://w3id.org/security#cryptosuite' => 'eddsa-rdfc-2022']), $term('https://w3id.org/security#cryptosuite')];
    }

    /**
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $rewrite
     */
    #[DataProvider('rewritten')]
    public function testKeysThatDoNotSayWhatWasSignedAreRefused(callable $rewrite, string $reason): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $method = 'https://example.org/issuer#key-1';
        $suite = new EddsaRdfc2022();
        $methods = new DidKeyMethods([$method => $signer->verificationKey()]);
        $secured = $suite->sign($this->badge($signer), $signer, $method, new DateTimeImmutable('2026-11-07 10:00:00 UTC'));

        self::assertArrayNotHasKey('proof', $suite->verify($secured, $methods));

        $this->expectExceptionObject(InvalidCredential::because($reason));
        $suite->verify($rewrite($secured), $methods);
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function aliasesOfTheType(): iterable
    {
        $ob = 'https://purl.imsglobal.org/spec/vc/ob/vocab.html#';

        yield 'an invented name' => ['name', 'https://schema.org/name', 'achievement', 'Doctorate', $ob.'Achievement'];
        yield 'another recipient' => ['identityHash', $ob.'identityHash', 'identifier', 'sha256$'.hash('sha256', 'thief@example.orgsaltsalt'), $ob.'IdentityObject'];
    }

    /**
     * The signed value kept under its IRI, its term made an alias of `@var`, and the invented value a name of a type
     * already signed: the quads, and the signature over them, stay the same.
     */
    #[DataProvider('aliasesOfTheType')]
    public function testAnInventedValueUnderAnAliasOfTheTypeIsRefused(string $term, string $iri, string $node, string $invented, string $type): void
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $method = 'https://example.org/issuer#key-1';
        $suite = new EddsaRdfc2022();
        $secured = $suite->sign($this->badge($signer), $signer, $method, new DateTimeImmutable('2026-11-07 10:00:00 UTC'));
        $forged = self::everywhere($secured, static fn (array $one): array => \array_key_exists($term, $one) ? self::renamed($one, $term, $iri) : $one);
        $forged = self::inside('identifier' === $node ? ['credentialSubject', $node, 0] : ['credentialSubject', $node], static fn (array $one): array => [...$one, $term => $invented])($forged);

        $contexts = [];

        foreach ([Context::CREDENTIALS_V2, Context::OPEN_BADGES] as $url) {
            $context = self::everywhere(new BundledContexts()->load($url), static fn (array $one): array => \array_key_exists($term, $one) ? [...array_diff_key($one, ['@protected' => true]), $term => '@type'] : array_diff_key($one, ['@protected' => true]))['@context'];
            self::assertIsArray($context);
            $contexts = [...$contexts, ...(array_is_list($context) ? $context : [$context])];
        }

        $forged['@context'] = [...$contexts, [$term => '@type', $invented => $type]];

        self::assertSame($suite->canonicalize(array_diff_key($secured, ['proof' => true])), $suite->canonicalize(array_diff_key($forged, ['proof' => true])));

        $this->expectException(InvalidCredential::class);
        $suite->verify($forged, new DidKeyMethods([$method => $signer->verificationKey()]));
    }

    public function testContextsNamedByUrlInANodeOrTheProofVerify(): void
    {
        $suite = $this->suite();
        $secured = $suite->sign($this->alumni(), $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z'));
        $secured = self::inside(['proof'], static fn (array $proof): array => [...$proof, '@context' => ['https://www.w3.org/ns/credentials/v2']])($secured);
        $secured = self::inside(['credentialSubject'], static fn (array $subject): array => [...$subject, '@context' => 'https://www.w3.org/ns/credentials/v2'])($secured);

        self::assertSame($secured['credentialSubject'], $suite->verify($secured, new DidKeyMethods())['credentialSubject'] ?? null);

        $single = ['@context' => 'https://www.w3.org/ns/credentials/v2', 'type' => ['VerifiableCredential'], 'issuer' => 'https://vc.example/issuers/5678', 'credentialSubject' => ['id' => 'did:example:abcdefgh']];
        self::assertSame($single, $suite->verify($suite->sign($single, $this->signer(), self::METHOD, new DateTimeImmutable('2023-02-24T23:36:38Z')), new DidKeyMethods()));
    }

    /**
     * @param list<int|string>                                           $path
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $rewrite
     *
     * @return callable(array<array-key, mixed>): array<array-key, mixed>
     */
    private static function inside(array $path, callable $rewrite): callable
    {
        return static function (array $secured) use ($path, $rewrite): array {
            $node = &$secured;

            foreach ($path as $key) {
                self::assertIsArray($node[$key]);
                $node = &$node[$key];
            }

            self::assertIsArray($node);
            $node = $rewrite($node);

            return $secured;
        };
    }

    /**
     * @param array<array-key, mixed> $node
     *
     * @return array<array-key, mixed>
     */
    private static function renamed(array $node, string $key, string $name): array
    {
        $value = $node[$key];
        unset($node[$key]);

        return [...$node, $name => $value];
    }

    /**
     * @return array<string, mixed>
     */
    private function badge(Ed25519Signer $signer): array
    {
        return new CredentialIssuer(new Issuer('https://example.org/issuer', 'Example', 'https://example.org'), $signer)
            ->credential(new Achievement('https://example.org/badges/gold', 'Gold', 'Fifty comments.', 'Comment on fifty items.'), Recipient::email('ada@example.org', 'saltsalt'), 'urn:uuid:3f6f2c1e-8a4b-4c1d-9e2f-5a6b7c8d9e0f', new DateTimeImmutable('2026-11-07 10:00:00 UTC'), status: new StatusListEntry('https://example.org/status/1', 3));
    }

    /**
     * @param array<array-key, mixed>                                    $tree
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $rewrite
     *
     * @return array<array-key, mixed>
     */
    private static function everywhere(array $tree, callable $rewrite): array
    {
        return array_map(static fn (mixed $value): mixed => \is_array($value) ? self::everywhere($value, $rewrite) : $value, $rewrite($tree));
    }

    private function suite(): EddsaRdfc2022
    {
        $moment = static fn (string $field): array => ['@id' => 'https://www.w3.org/2018/credentials#'.$field, '@type' => 'http://www.w3.org/2001/XMLSchema#dateTime'];

        return new EddsaRdfc2022(new BundledContexts([
            'https://www.w3.org/ns/credentials/examples/v2' => ['@context' => ['@vocab' => 'https://www.w3.org/ns/credentials/examples#']],
            'https://example.org/other' => ['@context' => ['alumniOf' => 'https://example.org/other#alumniOf']],
            self::ALIASES => ['@context' => ['expires' => $moment('validUntil'), 'starts' => $moment('validFrom')]],
        ]));
    }

    private function signer(): Ed25519Signer
    {
        return Ed25519Signer::fromSeed(substr(Multibase::decode(Ed25519KeyTest::SECRET), 2));
    }

    /**
     * @return array<string, mixed>
     */
    private function alumni(): array
    {
        return [
            '@context' => ['https://www.w3.org/ns/credentials/v2', 'https://www.w3.org/ns/credentials/examples/v2'],
            'id' => 'urn:uuid:58172aac-d8ba-11ed-83dd-0b3aef56cc33',
            'type' => ['VerifiableCredential', 'AlumniCredential'],
            'name' => 'Alumni Credential',
            'description' => 'A minimum viable example of an Alumni Credential.',
            'issuer' => 'https://vc.example/issuers/5678',
            'validFrom' => '2023-01-01T00:00:00Z',
            'credentialSubject' => ['id' => 'did:example:abcdefgh', 'alumniOf' => 'The School of Examples'],
        ];
    }
}
