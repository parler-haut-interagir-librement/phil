# Benchmarks

## Writing a benchmark

A benchmark is a class in a file named `*Bench.php`. Each of its public methods whose name starts with `bench` is a
subject. The class has no interface to implement; its constructor takes no required argument.

Eight attributes of `Phil\Bench\Attribute` set how a subject is measured. Each goes on the method or on the class: the
one of the method replaces the one of the class, which replaces the one of a parent class.

| Attribute | Sets | Default |
|---|---|---|
| `Revs(1000)` | The calls of one iteration; its time is divided by them | 100 |
| `Iterations(5)` | The measurements, each in a process of its own | 5 |
| `Warmup(1)` | The calls made before the clock starts, in each process | 1 |
| `ParamProviders('sizes')` | The methods that provide the parameter sets | none |
| `BeforeMethods('setUp')` | The methods called before the warm-up | none |
| `AfterMethods('tearDown')` | The methods called after the measurement | none |
| `Groups('doctrine')` | The groups `--group` selects | none |
| `WorkerMode('reset')` | One process answers many requests; see [Worker mode](#worker-mode) | none |

The attributes of methods and groups take several names: `#[Groups('ddd', 'doctrine')]`.

An annotation of PHPBench left in a docblock, such as `@Revs(1000)`, is refused: ignoring it would measure the subject
with other settings than the ones it shows. The shared Rector configuration of phil/dev-tools writes these annotations as
attributes, in the classes named `*Bench`.

### Parameter sets

A provider is a public method, static or not, that returns an array or a generator of arrays, each with a name. The
subject and its hooks receive the set as their only argument. With several providers, the subject is measured with
every combination of their sets, merged, and named `small,cached`.

Each process asks the provider again rather than receiving the set, so a set may hold a closure or a connection. A
provider therefore gives the same names every time; a random value takes a fixed seed.

### SQL queries

A benchmark that implements `Contract\CountsQueries` gives the queries it sent since it was created. The worker reads the
count before and after the measured calls: the queries of the preparation and of the warm-up are left out.

```php
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Phil\Bench\Contract\CountsQueries;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\DevTools\Testing\Query\QueryLog;

final class ProductListBench implements CountsQueries
{
    private readonly QueryLog $log;

    private readonly ProductList $products;

    public function __construct()
    {
        $this->log = new QueryLog();
        $configuration = new Configuration()->setMiddlewares([new QueryCountingMiddleware($this->log)]);
        $this->products = new ProductList(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'var/bench.db'], $configuration));
    }

    public function benchFirstPage(): void
    {
        $this->products->page(1);
    }

    public function queryCount(): int
    {
        return $this->log->count();
    }
}
```

The package brings no middleware. The example uses `QueryCountingMiddleware` and `QueryLog`, of phil/dev-tools; a logger
of the project counts as well. The counting has a cost, which is measured with the subject.

### Worker mode

Under FrankenPHP in worker mode, one PHP process answers request after request. `WorkerMode` measures a subject that way:
each call is a request, and `Revs` says how many are measured in each process.

```php
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use RuntimeException;

final class HomePageBench
{
    private readonly TestKernel $kernel;

    public function __construct()
    {
        $this->kernel = new TestKernel();
    }

    #[Revs(200)]
    #[WorkerMode(reset: 'reset', tenants: ['north', 'south'])]
    public function benchHomePage(array $parameters, string $tenant): void
    {
        $page = $this->kernel->get('/', $tenant);

        if (!str_contains($page, $tenant)) {
            throw new RuntimeException('The page of another tenant was served.');
        }
    }

    public function reset(): void
    {
        $this->kernel->resetServices();
    }
}
```

- `reset` names the method called after each request, the warm-up included; the cycles are then collected. A visitor does
  not wait for either, and neither is timed.
- With `tenants`, the requests go to each in turn, and the subject receives the tenant after its parameter set. The
  warm-up serves every tenant as many times as it says. A subject that serves the data of another tenant throws, as
  above: a benchmark that measures a wrong page proves nothing.
- The retained memory is what a request leaves in the process, on average: above zero with enough requests, something
  grows from one to the next, and the worker ends up out of memory.

No server is started: the subject is the code that answers, without the network. `phil-dev bench:worker`, of
phil/dev-tools, measures a page served by FrankenPHP itself.

## How a subject is measured

For each iteration, a new PHP process:

1. loads the bootstrap, then the file, and creates the benchmark;
2. calls the `BeforeMethods`, then the subject as many times as the warm-up says;
3. collects the garbage and resets the peak of the memory;
4. reads `hrtime()`, calls the subject as many times as `Revs` says, and reads `hrtime()` again;
5. reads the peak of the memory, then calls the `AfterMethods`.

What the benchmark prints is dropped. Xdebug is turned off in the process. An exception, a fatal error, `exit()` or a
process past its timeout fails that subject only: the run goes on, and ends with the status 1.

The time includes the loop and the call, a few nanoseconds per revolution. The clock of some machines ticks every
microsecond: give a fast subject enough revolutions for an iteration to last a millisecond or more.

In worker mode, step 4 reads the clock around each request, and adds up the times of the requests alone.

## What the numbers mean

| Number | Meaning |
|---|---|
| Mode | The time around which the iterations are the densest, estimated with Gaussian kernels as PHPBench does. One slow process moves the mean, and hardly moves the mode. |
| Relative deviation | The standard deviation of the iterations, in percent of their mean. |
| Peak memory | The highest peak of the iterations, while the subject ran: what the benchmark holds is in it, a peak reached by its preparation is not. |
| Queries | The SQL queries of one call, for a benchmark that counts them. |
| Retained | The memory one request leaves in the process, in worker mode. |

When the relative deviation is above the threshold, the whole series is measured again, up to `--retries` times, and
the steadiest one is kept. A result still above the threshold is marked unstable: close what else runs on the machine,
or raise the revolutions. Only whole series are replaced, never single iterations, which would make the machine look
calmer than it was.

## The command

```sh
vendor/bin/phil-bench run [paths...]
```

The paths are directories, searched for `*Bench.php` files outside of `vendor` and `node_modules`, or files; `tests` by
default.

| Option | Role | Default |
|---|---|---|
| `--bootstrap` | The file each process requires first | `vendor/autoload.php` |
| `--filter` | Only the subjects whose name, with its class and its set, holds this text, whatever its case | |
| `--group` | Only the subjects of this group; may be repeated | |
| `--revs`, `--iterations`, `--warmup` | Replace the attributes of every subject | |
| `--threshold` | The relative deviation, in percent, above which a series is measured again | 5 |
| `--retries` | How many more series an unstable subject may take | 2 |
| `--timeout` | The seconds a process may take | 60 |
| `--ini` | A `php.ini` setting of each process, as `name=value`; may be repeated | |
| `--baseline` | Keep the times as the baseline of this machine | |
| `--compare` | Compare the times with that baseline | |
| `--tolerance` | For `--compare`: the change of the mode, in percent, that is not one | 5 |
| `--storage` | The directory of the baselines, to leave out of the repository | `var/bench` |
| `--format` | `table`, one for each class as soon as it is measured, or `json` | `table` |

`--revs=1 --iterations=1 --warmup=0` checks quickly that every benchmark still runs. In worker mode, `--revs` is raised
to the number of tenants, since each needs a request. OPcache is off on the command line unless `php.ini` says
otherwise: `--ini=opcache.enable_cli=1` measures with it.

The status is 0 when every subject was measured, 1 when one failed or regressed, 2 when an option is invalid or the
baseline cannot be used.

## Comparing with a baseline

```sh
git switch main && vendor/bin/phil-bench run --baseline
git switch my-branch && vendor/bin/phil-bench run --compare
```

A timing belongs to the machine that measured it: the baseline is a file named after the machine. The machine is known by
a hash of its host name. A container has a new one each time it starts: name it with the variable `PHIL_BENCH_MACHINE`.

Each set of `--ini` settings has a baseline of its own: give `--compare` the same ones as `--baseline`. A run replaces the
subjects it measured, and keeps the others. After a change of PHP version, `--compare` refuses the baseline, and
`--baseline` replaces it whole: measure every subject again.

A subject is slower, or faster, when both are true:

1. the Mann-Whitney test finds less than one chance in twenty that the two series would be this far apart if nothing had
   changed. It compares the ranks of the times, exactly, and assumes nothing of their distribution;
2. the mode moved by more than the tolerance: a machine that warmed up between two runs moves every time a little.

Three iterations against three can prove nothing, whatever the times: `--baseline` and `--compare` raise the subjects
that have fewer to five. `--iterations` still wins; under four on each side, the verdict is "too few iterations". With
hundreds of subjects, one in twenty may pass the test by chance: measure a doubtful one again, with `--filter` and
`--iterations=20`.

One more SQL query is a regression whatever the times: a count has no noise. A subject the baseline does not have is
measured without a verdict.

## JSON

`--format=json` writes one document on the standard output, to keep beside a decision or to read from a script: the date,
the machine, the environment, the units, and for each subject its statistics, its times in the order they were measured
and its comparison. The failures are listed apart. The errors that prevent the run go to the standard error.

## Budgets in PHPUnit

A comparison needs a quiet machine; a budget is checked with the tests, everywhere:

```php
use Phil\Bench\PHPUnit\BenchmarkBudgets;
use Phil\Bench\PHPUnit\Budget;
use PHPUnit\Framework\TestCase;

final class ProductListBudgetTest extends TestCase
{
    use BenchmarkBudgets;

    public function testAPageStaysWithinItsBudget(): void
    {
        self::assertWithinBudget(new Budget(queries: 3, peakMemory: 16 * 1024 ** 2), ProductListBench::class, 'benchFirstPage');
    }
}
```

A `Budget` limits the SQL queries of a call, the peak of the memory in bytes, the memory a request retains in bytes, and
the time in milliseconds. Every parameter set of the subject is measured in a process of its own, one iteration, and the
message names what is over. A limit that cannot be checked fails: `queries` needs a benchmark that implements
`CountsQueries`, and `retainedMemory` a subject in [worker mode](#worker-mode).

Counts and memory hardly depend on the machine. A time does: give it several times what you measure, to catch a change
of scale and not a busy machine. `RunSettings`, as the last argument, asks for more iterations. Override
`benchmarkWorker()` for other `php.ini` settings or another bootstrap.

## From PHP

```php
use Phil\Bench\BenchmarkFiles;
use Phil\Bench\BenchmarkRunner;
use Phil\Bench\Result;
use Phil\Bench\RunSettings;
use Phil\Bench\Worker\IsolatedWorker;

$runner = new BenchmarkRunner(new IsolatedWorker('vendor/autoload.php'));

foreach ($runner->run(BenchmarkFiles::in(['tests']), new RunSettings(groups: ['doctrine'])) as $outcome) {
    if ($outcome instanceof Result) {
        echo $outcome->variant->name(), ' ', $outcome->series->mode(), " ns\n";
    }
}
```

`Series::times()` gives the time of each iteration, in the order they were measured.
