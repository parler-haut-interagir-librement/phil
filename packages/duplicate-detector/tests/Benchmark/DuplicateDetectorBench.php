<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\DigitsOnly;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use Phil\DuplicateDetector\Record;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;
use Phil\DuplicateDetector\Similarity\Trigram;
use Phil\DuplicateDetector\Thresholds;

/**
 * The work of an import and of a form: a scan of 5 000 people blocked by postal code, 500 codes of 10 people, and by
 * e-mail address, and the candidates of one person among the 200 a search returned.
 */
#[Groups('duplicate-detector')]
final readonly class DuplicateDetectorBench
{
    private DuplicateDetector $detector;

    /** @var list<Record> */
    private array $people;

    public function __construct()
    {
        $names = [new Casefold(), new StripAccents()];
        $this->detector = new DuplicateDetector([
            new Rule('family', new JaroWinkler(), [new Level(0.95, 0.9, 0.01), new Level(0.85, 0.06, 0.05), new Level(0.0, 0.04, 0.94)], $names),
            new Rule('given', new JaroWinkler(), [new Level(0.95, 0.85, 0.02), new Level(0.85, 0.1, 0.06), new Level(0.0, 0.05, 0.92)], $names),
            Rule::agreement('email', new Exact(), 0.9, 0.0001, normalizers: [new Casefold()]),
            Rule::agreement('phone', new Exact(), 0.8, 0.0001, normalizers: [new DigitsOnly()]),
            Rule::agreement('street', new Trigram(), 0.85, 0.02, 0.7, $names),
        ], new Thresholds(10.0, 4.0), [new FieldValue('postal', [new Casefold()]), new FieldValue('email', [new Casefold()])]);

        $families = ['Tremblay', 'Gagnon', 'Roy', 'Côté', 'Bouchard', 'Gauthier', 'Morin', 'Lavoie', 'Fortin', 'Gagné'];
        $given = ['Marie', 'Jean', 'Louise', 'Pierre', 'Hélène', 'Luc', 'Sophie', 'Marc', 'Julie', 'Éric'];
        $people = [];

        for ($index = 0; $index < 5000; ++$index) {
            $people[] = new Record('p'.$index, [
                'family' => $families[$index % 10].($index % 7),
                'given' => $given[intdiv($index, 10) % 10],
                'email' => 'p'.($index % 4900).'@example.org',
                'phone' => '514555'.str_pad((string) ($index % 4950), 4, '0', \STR_PAD_LEFT),
                'street' => ($index % 300).' rue Principale',
                'postal' => 'H'.($index % 500).'A 1B1',
            ]);
        }

        $this->people = $people;
    }

    #[Revs(1)]
    #[Iterations(3)]
    public function benchScanOfFiveThousand(): void
    {
        $this->detector->scan($this->people);
    }

    #[Revs(20)]
    #[Iterations(3)]
    public function benchCandidatesAmongTwoHundred(): void
    {
        $this->detector->candidatesFor($this->people[0], \array_slice($this->people, 1, 200));
    }
}
