# Bench

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/bench/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/bench)

**Know how fast your PHP code really is: benchmarks declared with native attributes, one process per measurement,
warm-up, peak memory, unstable runs redone.**

phil/bench is a plain PHP library, with the command `phil-bench`. It reads no annotation and requires no parser of
annotations: everything a benchmark says of itself is a PHP attribute.

## Status

| Part | State |
|---|---|
| The discovery of the `*Bench.php` files, and the attributes | Implemented |
| One PHP process per iteration, warm-up, `hrtime()`, peak memory | Implemented |
| Mode, relative deviation, a new series when the first is unstable | Implemented |
| The command `phil-bench run` | Implemented |
| A baseline per machine, compared with the Mann-Whitney test | Implemented |
| Tables, JSON | Implemented |
| SQL queries, worker mode with several tenants, budgets in PHPUnit | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Benchmarks](doc/benchmarks.md) | Writing a benchmark, its attributes, how it is measured, what the numbers mean, the baseline and the budgets. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require --dev phil/bench
```

```php
<?php

declare(strict_types=1);

namespace App\Tests\Benchmark;

use App\Slugger;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;

final class SluggerBench
{
    #[Revs(1000)]
    #[Iterations(5)]
    #[ParamProviders('titles')]
    public function benchSlug(array $parameters): void
    {
        new Slugger()->slug($parameters['title']);
    }

    public static function titles(): iterable
    {
        yield 'short' => ['title' => 'A title'];
        yield 'long' => ['title' => str_repeat('A long title ', 50)];
    }
}
```

```sh
vendor/bin/phil-bench run tests
```

```text
+-----------+-------+------+- App\Tests\Benchmark\SluggerBench ----+
| Subject   | Set   | Revs | Its | Memory    | Mode      | Deviation |
+-----------+-------+------+-----+-----------+-----------+-----------+
| benchSlug | short | 1000 | 5   | 624.6 KiB | 1.204 µs  | ±1.1 %    |
| benchSlug | long  | 1000 | 5   | 645.1 KiB | 18.350 µs | ±0.8 %    |
+-----------+-------+------+-----+-----------+-----------+-----------+
```

Each line gives the peak of the memory, the mode of the time of one call, and the relative deviation of the iterations.
`--baseline` keeps them, and `--compare` says what became slower since.

## Requirements

PHP 8.5 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
