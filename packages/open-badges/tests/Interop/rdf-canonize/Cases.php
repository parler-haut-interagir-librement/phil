<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Interop\RdfCanonize;

use DateTimeImmutable;
use Phil\OpenBadges\Achievement;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadges\DataIntegrity\EddsaRdfc2022;
use Phil\OpenBadges\EndorsementIssuer;
use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\Issuer;
use Phil\OpenBadges\JsonLd\BundledContexts;
use Phil\OpenBadges\JsonLd\ToRdf;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Rdf\Canonicalizer;
use Phil\OpenBadges\Rdf\NQuads;
use Phil\OpenBadges\Recipient;
use Phil\OpenBadges\Status\StatusListEntry;
use Phil\OpenBadges\Tests\Unit\Support\NQuadsReader;
use Random\Engine\Mt19937;
use Random\Randomizer;

/*
 * Writes the cases that compare.sh gives to both canonicalizers, each as `<name>.nq`, with the library's canonical form
 * beside it as `<name>.php.nq`, or the reason it refused as `<name>.php.refused`:
 *
 * - the input of each SHA-256 test of the W3C RDFC-1.0 suite (tests/Fixtures/rdfc10);
 * - the datasets of the credentials the library issues and of their proof options, as `EddsaRdfc2022` reads them;
 * - random datasets dense in blank nodes, drawn from a seed: shared nodes, a node twice in one quad, named graphs, which
 *   a hand-written suite misses (the W3C suite missed a node hashed twice for filling two places of a quad).
 *
 * Usage: php Cases.php <directory> [count of random datasets, 500] [seed, 1]
 */

require \dirname(__DIR__, 5).'/vendor/autoload.php';

final readonly class Cases
{
    private const array PREDICATES = ['<http://example.org/p>', '<http://example.org/q>', '<http://example.org/r>'];

    private function __construct(private string $directory)
    {
    }

    /**
     * @param list<string> $arguments
     */
    public static function main(array $arguments): int
    {
        $directory = $arguments[1] ?? '';

        if ('' === $directory || (!is_dir($directory) && !mkdir($directory, recursive: true))) {
            fwrite(\STDERR, "Usage: php Cases.php <directory> [count] [seed]\n");

            return 2;
        }

        $cases = new self($directory);
        $written = $cases->suite() + $cases->credentials() + $cases->random((int) ($arguments[2] ?? 500), (int) ($arguments[3] ?? 1));
        printf("%d cases written in %s\n", $written, $directory);

        return 0;
    }

    private function suite(): int
    {
        $suite = \dirname(__DIR__, 2).'/Fixtures/rdfc10/';
        /** @var array{entries: list<array{action: string, hashAlgorithm?: string}>} $manifest */
        $manifest = json_decode((string) file_get_contents($suite.'manifest.jsonld'), true, flags: \JSON_THROW_ON_ERROR);
        $inputs = [];

        foreach ($manifest['entries'] as $entry) {
            if ('SHA256' === ($entry['hashAlgorithm'] ?? 'SHA256')) {
                $inputs[basename($entry['action'], '.nq')] = true;
            }
        }

        foreach (array_keys($inputs) as $input) {
            $this->write('w3c-'.$input, NQuadsReader::read((string) file_get_contents($suite.$input.'.nq')));
        }

        return \count($inputs);
    }

    private function credentials(): int
    {
        $signer = Ed25519Signer::fromSeed(str_repeat("\1", 32));
        $at = new DateTimeImmutable('2026-12-11 10:00:00 UTC');
        $achievement = new Achievement('https://example.org/badges/gold', 'Gold', 'Fifty comments.', 'Comment on fifty items.');
        $issuer = new CredentialIssuer(new Issuer('https://example.org/issuer', 'Example', 'https://example.org', 'badges@example.org'), $signer);
        $endorsement = new EddsaRdfc2022()->sign(new EndorsementIssuer(new Issuer('https://partner.example/', 'Partner'))
            ->credential('https://example.org/badges/gold', 'Endorsement of Gold', 'Well run.', 'urn:uuid:7c1a8e2b-4d3f-4a5b-9c6d-0e1f2a3b4c5d', $at), $signer, 'https://partner.example/#key-1', $at);
        $id = 'urn:uuid:3f6f2c1e-8a4b-4c1d-9e2f-5a6b7c8d9e0f';
        $credentials = [
            'did' => $issuer->credential($achievement, Recipient::did('did:example:ada'), $id, $at),
            'email' => $issuer->credential($achievement, Recipient::email('ada@example.org', 'saltsalt'), $id, $at, $at->modify('+1 year'), new StatusListEntry('https://example.org/status/1', 7), [$endorsement]),
        ];
        $rdf = new ToRdf(new BundledContexts());

        foreach ($credentials as $name => $credential) {
            $this->write('credential-'.$name, $rdf->quads($credential));
            $proof = new EddsaRdfc2022()->sign($credential, $signer, 'https://example.org/issuer#key-1', $at)['proof'] ?? null;

            if (\is_array($proof)) {
                unset($proof['proofValue']);
                $this->write('credential-'.$name.'-proof-options', $rdf->quads(['@context' => $credential['@context'], ...$proof]));
            }
        }

        return 2 * \count($credentials);
    }

    private function random(int $count, int $seed): int
    {
        $randomizer = new Randomizer(new Mt19937($seed));

        for ($case = 1; $case <= $count; ++$case) {
            $nodes = array_map(static fn (int $node): string => '_:n'.$node, range(1, $randomizer->getInt(1, 8)));
            $pick = static fn (array $terms): string => $terms[$randomizer->getInt(0, \count($terms) - 1)];
            $quads = [];

            for ($left = $randomizer->getInt(1, 14); $left > 0; --$left) {
                $object = match ($randomizer->getInt(0, 4)) {
                    0 => NQuads::literal((string) $randomizer->getInt(0, 2)),
                    1 => NQuads::iri('http://example.org/o'.$randomizer->getInt(0, 2)),
                    default => $pick($nodes),
                };
                $graph = match ($randomizer->getInt(0, 5)) {
                    0 => $pick($nodes),
                    1 => NQuads::iri('http://example.org/g'),
                    default => '',
                };
                $quad = [$pick($nodes), $pick(self::PREDICATES), $object, $graph];
                // A dataset holds a quad once, as rdf-canonize reads it.
                $quads[NQuads::line($quad)] = $quad;
            }

            $this->write(\sprintf('random-%d-%04d', $seed, $case), array_values($quads));
        }

        return $count;
    }

    /**
     * @param list<array{string, string, string, string}> $quads
     */
    private function write(string $name, array $quads): void
    {
        file_put_contents($this->directory.'/'.$name.'.nq', implode('', array_map(NQuads::line(...), $quads)));

        try {
            file_put_contents($this->directory.'/'.$name.'.php.nq', Canonicalizer::canonicalize($quads));
        } catch (InvalidCredential $invalidCredential) {
            file_put_contents($this->directory.'/'.$name.'.php.refused', $invalidCredential->getMessage()."\n");
        }
    }
}

/** @var list<string> $argv */
exit(Cases::main($argv)); // @phpstan-ignore phil.processState (a console script exits with its status)
