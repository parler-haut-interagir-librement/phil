# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Attribute\Revs`, `Attribute\Iterations`, `Attribute\Warmup` | How many times a subject is called and measured. |
| `Attribute\ParamProviders`, `Attribute\BeforeMethods`, `Attribute\AfterMethods` | The methods that provide the parameter sets, prepare and clean up. |
| `Attribute\WorkerMode` | Measures the subject as a page served by one long-lived process, for each tenant in turn. |
| `Attribute\Groups` | The groups of a subject. |
| `BenchmarkFiles` | The `*Bench.php` files below directories; `in()`. |
| `BenchmarkRunner` | Measures the files one after the other and yields each outcome; `run()`, `measure()`. |
| `RunSettings` | What a run selects, replaces in the attributes, and accepts as stable. |
| `Variant` | A subject with one of its parameter sets, and its settings; `name()`, `with()`. |
| `Result` | The steadiest series of a variant, how many it took, and whether it is stable. |
| `Failure` | A file or a variant that could not be measured, and why. |
| `Series` | The iterations of a variant; `times()`, `mode()`, `mean()`, `relativeDeviation()`, `peakMemory()`, `queries()`, `retainedMemory()`. |
| `Measurement` | One iteration: its nanoseconds, its revolutions, its peak of memory, its queries and its retained memory. |
| `Comparison`, `Verdict` | A series against its baseline: the change of the mode, the probability, the verdict; `isRegression()`, `sendsMoreQueries()`. |
| `MannWhitney` | The exact test on the ranks of two lists of times; `pValue()`, `lowestPValue()`. |
| `Statistics` | The mean, the relative deviation and the mode of a list of times. |
| `Contract\CountsQueries` | A benchmark that knows how many SQL queries it sent. |
| `Contract\Report` | Presents the outcomes of a run as they arrive. |
| `Contract\Worker` | Lists what a file measures, and measures it once. |
| `Worker\IsolatedWorker` | The worker that starts a PHP process for each call. |
| `Worker\InProcessWorker` | The worker that measures in the current process, for a debugger. |
| `PHPUnit\Budget`, `PHPUnit\BenchmarkBudgets` | What a call may cost at most, and the trait that checks it in a test case. |
| `Report\TableReport`, `Report\JsonReport`, `Report\Format` | The two reports, and the name of each. |
| `Report\BaselineStore` | The baseline of this machine; `save()`, `load()`. |
| `Report\Environment` | The machine, the PHP version and the settings of a run; `current()`. |
| `Command\RunCommand` | The command `run` of `phil-bench`. |
| `Exception\BenchExceptionInterface` | Every exception of the package. |
| `Exception\InvalidBaseline` | A baseline that is missing, unreadable, or of another environment. |
| `Exception\InvalidBenchmark` | A benchmark that cannot be measured as it is written. |
| `Exception\InvalidSetting` | A setting out of its range, or a path that does not exist. |
| `Exception\WorkerFailed` | A process that ended without an answer, or answered with an error. |
