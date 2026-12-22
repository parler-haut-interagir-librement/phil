<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\Worker;

use Phil\Bench\Exception\InvalidBenchmark;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Tests\Unit\Fixture\AttributesSubject;
use Phil\Bench\Tests\Unit\Fixture\CostlySubject;
use Phil\Bench\Tests\Unit\Fixture\ListProviderSubject;
use Phil\Bench\Tests\Unit\Fixture\NoSubject;
use Phil\Bench\Tests\Unit\Fixture\PlainSubject;
use Phil\Bench\Tests\Unit\Fixture\ProvidersSubject;
use Phil\Bench\Tests\Unit\Fixture\RecordingSubject;
use Phil\Bench\Variant;
use Phil\Bench\Worker\BenchmarkReader;
use Phil\Bench\Worker\InProcessWorker;
use Phil\Bench\Worker\ParameterSets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchmarkReader::class)]
#[CoversClass(InProcessWorker::class)]
#[CoversClass(ParameterSets::class)]
final class InProcessWorkerTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../Fixture/';

    public function testAnAttributeOfTheMethodReplacesTheOneOfTheClassThenOfItsParent(): void
    {
        $file = realpath(self::FIXTURES.'AttributesSubject.php');
        self::assertIsString($file);

        self::assertEquals([
            new Variant($file, AttributesSubject::class, 'benchOwn', '', 3, 2, 0, ['fast', 'own'], ['prepare', 'setUp'], ['tearDown']),
            new Variant($file, AttributesSubject::class, 'benchInherited', '', 20, 4, 1, ['parent'], ['setUp'], []),
        ], new InProcessWorker()->describe(self::FIXTURES.'AttributesSubject.php'));
    }

    public function testASubjectWithoutAttributeTakesTheDefaults(): void
    {
        $file = realpath(self::FIXTURES.'PlainSubject.php');
        self::assertIsString($file);

        self::assertEquals(
            [new Variant($file, PlainSubject::class, 'benchNothing', '', 100, 5, 1, [], [], [])],
            new InProcessWorker()->describe($file),
        );
    }

    public function testAnAbstractOrAnonymousClassIsNotABenchmark(): void
    {
        self::assertIsObject(NoSubject::anonymous());

        self::assertSame([], new InProcessWorker()->describe(self::FIXTURES.'NoSubject.php'));
        self::assertSame([], new InProcessWorker()->describe(self::FIXTURES.'ParentSubject.php'));
    }

    public function testTheSetsOfSeveralProvidersAreCombined(): void
    {
        $variants = new InProcessWorker()->describe(self::FIXTURES.'ProvidersSubject.php');

        self::assertSame(['small,0', 'small,1', 'large,0', 'large,1'], array_column($variants, 'set'));

        ProvidersSubject::$received = [];

        foreach ($variants as $variant) {
            new InProcessWorker()->measure($variant->with(revolutions: 1, warmup: 0));
        }

        self::assertSame([
            ['size' => 1, 'called' => 10],
            ['size' => 1, 'called' => 20],
            ['size' => 100, 'called' => 10],
            ['size' => 100, 'called' => 20],
        ], ProvidersSubject::$received);
    }

    public function testTheSetsOfAListAreNamedByTheirPosition(): void
    {
        $variants = new InProcessWorker()->describe(self::FIXTURES.'ListProviderSubject.php');

        self::assertSame(['0', '1'], array_column($variants, 'set'));

        ListProviderSubject::$sizes = [];
        new InProcessWorker()->measure($variants[1]->with(revolutions: 1, warmup: 0));

        self::assertSame([20], ListProviderSubject::$sizes);
    }

    public function testTheHooksSurroundTheWarmupAndTheRevolutions(): void
    {
        $variant = new InProcessWorker()->describe(self::FIXTURES.'RecordingSubject.php')[1];
        RecordingSubject::$calls = [];

        $measurement = new InProcessWorker()->measure($variant->with(revolutions: 3, warmup: 2));

        self::assertSame(3, $measurement->revolutions);
        self::assertSame(['first Grace', 'second', ...array_fill(0, 5, 'bench Grace'), 'last Grace'], RecordingSubject::$calls);
    }

    public function testOnlyTheRevolutionsAreMeasured(): void
    {
        $before = memory_get_usage();

        $measurement = new InProcessWorker()->measure(new Variant(self::FIXTURES.'CostlySubject.php', CostlySubject::class, 'benchSleep', revolutions: 3, warmup: 0, beforeMethods: ['waste'], afterMethods: ['waste']));

        self::assertGreaterThanOrEqual(6_000_000, $measurement->nanoseconds);
        self::assertLessThan(200_000_000, $measurement->nanoseconds);
        self::assertGreaterThan(0, $measurement->peakMemory);
        self::assertLessThan($before + 16 * 1024 ** 2, $measurement->peakMemory);
        self::assertTrue(CostlySubject::$collected);
    }

    #[DataProvider('invalidBenchmarks')]
    public function testABenchmarkThatCannotBeMeasuredIsRefused(string $fixture, string $message): void
    {
        $this->expectExceptionObject(new InvalidBenchmark(str_replace('~', 'Phil\Bench\Tests\Unit\Fixture\\'.$fixture, $message)));

        new InProcessWorker()->describe(self::FIXTURES.$fixture.'.php');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidBenchmarks(): iterable
    {
        yield 'missing hook' => ['MissingHookSubject', '~ has no public method absent(), which benchIt() names.'];
        yield 'private hook' => ['PrivateHookSubject', '~ has no public method hidden(), which benchIt() names.'];
        yield 'missing provider' => ['MissingProviderSubject', 'The parameter provider ~::absent() does not exist.'];
        yield 'provider of a scalar' => ['ScalarProviderSubject', '~::sets() returns the parameter sets as an array or a generator, int returned.'];
        yield 'empty provider' => ['EmptyProviderSubject', '~::sets() provides no parameter set.'];
        yield 'set that is a scalar' => ['ScalarSetSubject', 'The parameter set "one" of ~::sets() is not an array.'];
        yield 'binary name' => ['BinaryNameSubject', '~::sets() names a parameter set with something else than an integer or a UTF-8 string.'];
        yield 'name that is an object' => ['ObjectNameSubject', '~::sets() names a parameter set with something else than an integer or a UTF-8 string.'];
        yield 'name given twice' => ['TwiceSubject', '~::sets() provides the parameter set "one" twice.'];
        yield 'annotation of the class' => ['AnnotatedClassSubject', '~::benchIt() is set by annotations in a docblock: write them as attributes of Phil\Bench\Attribute.'];
        yield 'annotation of the method' => ['AnnotatedMethodSubject', '~::benchIt() is set by annotations in a docblock: write them as attributes of Phil\Bench\Attribute.'];
        yield 'missing file' => ['Absent', 'No file at "'.self::FIXTURES.'Absent.php".'];
    }

    public function testAnInvalidAttributeIsRefused(): void
    {
        $this->expectException(InvalidSetting::class);

        new InProcessWorker()->describe(self::FIXTURES.'InvalidRevsSubject.php');
    }

    public function testASubjectThatIsNotInTheFileIsRefused(): void
    {
        $file = self::FIXTURES.'PlainSubject.php';

        foreach ([['Absent', 'benchNothing'], [PlainSubject::class, 'benchAbsent']] as [$class, $method]) {
            try {
                new InProcessWorker()->measure(new Variant($file, $class, $method));
                self::fail('The subject is not in the file.');
            } catch (InvalidBenchmark $error) {
                self::assertSame($class.'::'.$method.' is not in '.$file.'.', $error->getMessage());
            }
        }
    }

    public function testAParameterSetNoLongerProvidedIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidBenchmark('The parameter set of '.RecordingSubject::class.'::benchRecord (c) is no longer provided: a provider gives the same names to every process.'));

        new InProcessWorker()->measure(new Variant(self::FIXTURES.'RecordingSubject.php', RecordingSubject::class, 'benchRecord', 'c'));
    }
}
