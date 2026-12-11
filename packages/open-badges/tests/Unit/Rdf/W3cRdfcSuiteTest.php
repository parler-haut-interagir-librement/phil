<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Tests\Unit\Rdf;

use Phil\OpenBadges\Exception\InvalidCredential;
use Phil\OpenBadges\Rdf\Canonicalizer;
use Phil\OpenBadges\Rdf\IdentifierIssuer;
use Phil\OpenBadges\Rdf\NQuads;
use Phil\OpenBadges\Tests\Unit\Support\NQuadsReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The W3C RDFC-1.0 test suite, copied unchanged in `tests/Fixtures/rdfc10` with its manifest: every evaluation test,
 * every map test and the negative test, read from the manifest so that none is left out unnoticed.
 *
 * The tests that ask for SHA-384 are the only ones skipped: `eddsa-rdfc-2022` hashes with SHA-256, the only hash this
 * canonicalizer offers.
 */
#[CoversClass(Canonicalizer::class)]
#[CoversClass(IdentifierIssuer::class)]
#[CoversClass(NQuads::class)]
final class W3cRdfcSuiteTest extends TestCase
{
    private const string SUITE = __DIR__.'/../../Fixtures/rdfc10/';

    /**
     * @return iterable<string, array{string, string, ?string, string}> the type, the input file, the result file and
     *                                                                  the hash, by test
     */
    public static function suite(): iterable
    {
        /** @var array{entries: list<array{id: string, type: string, action: string, result?: string, hashAlgorithm?: string}>} $manifest */
        $manifest = json_decode((string) file_get_contents(self::SUITE.'manifest.jsonld'), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($manifest['entries'] as $entry) {
            yield ltrim($entry['id'], '#') => [$entry['type'], basename($entry['action']), isset($entry['result']) ? basename($entry['result']) : null, $entry['hashAlgorithm'] ?? 'SHA256'];
        }
    }

    #[DataProvider('suite')]
    public function testTheW3cSuite(string $type, string $action, ?string $result, string $hash): void
    {
        if ('SHA256' !== $hash) {
            self::markTestSkipped($hash.' is not offered: eddsa-rdfc-2022 hashes with SHA-256.');
        }

        $quads = NQuadsReader::read((string) file_get_contents(self::SUITE.$action));

        switch ($type) {
            case 'rdfc:RDFC10EvalTest':
                self::assertSame(file_get_contents(self::SUITE.$result), Canonicalizer::canonicalize($quads));

                break;

            case 'rdfc:RDFC10MapTest':
                /** @var array<string, string> $expected */
                $expected = json_decode((string) file_get_contents(self::SUITE.$result), true, flags: \JSON_THROW_ON_ERROR);
                $labels = Canonicalizer::labels($quads);
                ksort($expected);
                ksort($labels);
                self::assertSame($expected, $labels);

                break;

            case 'rdfc:RDFC10NegativeEvalTest':
                $this->expectException(InvalidCredential::class);
                Canonicalizer::canonicalize($quads);

                break;

            default:
                self::fail('A type of test this suite did not have: '.$type);
        }
    }

    public function testEveryTestOfTheManifestIsRun(): void
    {
        self::assertCount(86, iterator_to_array(self::suite()));
    }
}
