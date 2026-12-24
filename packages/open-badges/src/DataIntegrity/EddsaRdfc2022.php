<?php

declare(strict_types=1);

namespace Phil\OpenBadges\DataIntegrity;

use DateTimeImmutable;
use DateTimeZone;
use Jose\Component\Core\JWK;
use Phil\OpenBadges\Context;
use Phil\OpenBadges\Contract\ContextLoader;
use Phil\OpenBadges\Contract\VerificationMethods;
use Phil\OpenBadges\Encoding\Base58Btc;
use Phil\OpenBadges\Exception\InvalidBadge;
use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\JsonLd\BundledContexts;
use Phil\OpenBadges\JsonLd\ReceivedKeys;
use Phil\OpenBadges\JsonLd\ToRdf;
use Phil\OpenBadges\Jwt\Algorithms;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Rdf\Canonicalizer;
use Phil\OpenBadges\Rdf\NQuads;
use Throwable;

/**
 * The `eddsa-rdfc-2022` cryptosuite of Data Integrity: a proof embedded in the document, signed with an Ed25519 key
 * over the SHA-256 of the canonical form (RDFC-1.0) of the proof's options and of the document's. The Ed25519 signature
 * is made and checked by the `Ed25519` algorithm of `web-token/jwt-library`, over those bytes.
 *
 * The documents are read as JSON-LD through the contexts the loader gives — by default only the bundled ones —, in
 * safe mode: a property that no context defines is refused, since it would be left out of the signature. A document
 * verified names its contexts by URL, Verifiable Credentials 2.0 first, and writes what they define with their terms:
 * whoever reads its keys reads what was signed.
 */
final readonly class EddsaRdfc2022
{
    public const string CRYPTOSUITE = 'eddsa-rdfc-2022';

    /**
     * The length of an Ed25519 signature, in bytes.
     */
    public const int SIGNATURE_BYTES = 64;

    private const string CREDENTIALS_VOCABULARY = 'https://www.w3.org/2018/credentials#';

    private ToRdf $rdf;

    public function __construct(ContextLoader $contexts = new BundledContexts())
    {
        $this->rdf = new ToRdf($contexts);
    }

    /**
     * The document with its proof, asserted by the verification method at the moment given.
     *
     * @param array<string, mixed> $document an unsecured document, with its `@context`
     *
     * @return array<string, mixed>
     */
    public function sign(array $document, Ed25519Signer $signer, string $verificationMethod, DateTimeImmutable $created): array
    {
        if (\array_key_exists('proof', $document) || !\array_key_exists('@context', $document)) {
            throw InvalidBadge::because('A document given a Data Integrity proof has its "@context" and no proof yet.');
        }

        $options = [
            'type' => 'DataIntegrityProof',
            'cryptosuite' => self::CRYPTOSUITE,
            'created' => $created->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'verificationMethod' => $verificationMethod,
            'proofPurpose' => 'assertionMethod',
        ];

        return [...$document, 'proof' => [...$options, 'proofValue' => 'z'.Base58Btc::encode($signer->signatureAlgorithm()->sign($signer->jwk(), $this->hashData($this->rdf->quads($document), $this->rdf->quads(['@context' => $document['@context'], ...$options]))))]];
    }

    /**
     * The document without its proof, once the proof verifies.
     *
     * @param array<array-key, mixed> $document a secured document
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidCredential
     */
    public function verify(array $document, VerificationMethods $methods): array
    {
        $proof = $document['proof'] ?? null;

        if (!\is_array($proof) || array_is_list($proof)) {
            throw InvalidCredential::because('A document secured with Data Integrity has one proof, an object.');
        }

        if ('DataIntegrityProof' !== ($proof['type'] ?? null) || self::CRYPTOSUITE !== ($proof['cryptosuite'] ?? null)) {
            throw InvalidCredential::because(\sprintf('The proof is not a DataIntegrityProof of the cryptosuite %s.', self::CRYPTOSUITE));
        }

        if ('assertionMethod' !== ($proof['proofPurpose'] ?? null) || !\is_string($proof['verificationMethod'] ?? null) || !\is_string($proof['proofValue'] ?? null) || !str_starts_with($proof['proofValue'], 'z')) {
            throw InvalidCredential::because('The proof asserts with a verification method and holds its value in base 58.');
        }

        $key = $methods->key($proof['verificationMethod']);
        $signature = Base58Btc::decode(substr($proof['proofValue'], 1));
        unset($document['proof'], $proof['proofValue']);

        if (!Algorithms::matches(Algorithms::ED25519, $key->algorithm()) || self::SIGNATURE_BYTES !== \strlen($signature)) {
            throw InvalidCredential::because('The signature of the credential does not verify.');
        }

        $context = $document['@context'] ?? null;

        if (Context::CREDENTIALS_V2 !== (\is_array($context) ? $context[0] ?? null : $context)) {
            throw InvalidCredential::because(\sprintf('The first JSON-LD context of a secured credential is "%s".', Context::CREDENTIALS_V2));
        }

        if (\array_key_exists('@context', $proof)) {
            ReceivedKeys::checkContexts($proof['@context']);
        }

        [$root, $quads] = $this->rdf->received($document);
        $data = $this->hashData($quads, $this->rdf->received([...$proof, '@context' => $context])[1]);
        // The library refuses a key whose `alg` is `EdDSA`, the former name of Ed25519.
        $members = $key->jwk()->all();
        unset($members['alg']);

        try {
            $verified = Algorithms::of(Algorithms::ED25519)->verify(new JWK($members), $data, $signature);
        } catch (Throwable) {
            $verified = false;
        }

        if (!$verified) {
            throw InvalidCredential::because('The signature of the credential does not verify.');
        }

        $this->checkSignedPeriod($document, $root, $quads);

        return $document;
    }

    /**
     * The canonical form of a document, as sorted N-Quads.
     *
     * @param array<array-key, mixed> $document
     */
    public function canonicalize(array $document): string
    {
        return Canonicalizer::canonicalize($this->rdf->quads($document));
    }

    /**
     * The verifier reads the period of validity from the compact `validFrom` and `validUntil` strings, while the
     * signature covers the dataset: the period the dataset states of the document's node, however it is written — an
     * absolute IRI, an alias, a value object —, must be those strings and nothing else.
     *
     * @param array<array-key, mixed>                     $document
     * @param list<array{string, string, string, string}> $quads
     */
    private function checkSignedPeriod(array $document, string $root, array $quads): void
    {
        foreach (['validFrom', 'validUntil'] as $field) {
            $predicate = NQuads::iri(self::CREDENTIALS_VOCABULARY.$field);
            $signed = array_values(array_map(
                static fn (array $quad): string => $quad[2],
                array_filter($quads, static fn (array $quad): bool => $root === $quad[0] && $predicate === $quad[1]),
            ));
            $compact = $document[$field] ?? null;

            // A period that is not a string is refused by the credential verifier, with its own message.
            if (null !== $compact && !\is_string($compact)) {
                continue;
            }

            if ($signed !== (null === $compact ? [] : [NQuads::literal($compact, NQuads::XSD.'dateTime')])) {
                throw InvalidCredential::because(\sprintf('The signed "%s" of the credential is not its "%1$s" string.', $field));
            }
        }
    }

    /**
     * @param list<array{string, string, string, string}> $documentQuads
     * @param list<array{string, string, string, string}> $optionsQuads
     */
    private function hashData(array $documentQuads, array $optionsQuads): string
    {
        return hash('sha256', Canonicalizer::canonicalize($optionsQuads), true).hash('sha256', Canonicalizer::canonicalize($documentQuads), true);
    }
}
