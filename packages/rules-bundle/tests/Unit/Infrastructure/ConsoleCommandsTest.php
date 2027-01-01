<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\Rules\Evaluation\Verdict;
use Phil\Rules\Fact\FactSource;
use Phil\Rules\Limits;
use Phil\Rules\Operand\Operand;
use Phil\Rules\Operand\Operands;
use Phil\Rules\Operand\OperandSchema;
use Phil\Rules\Type\ConditionType;
use Phil\Rules\Type\ConditionTypes;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\RuleScopes;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Infrastructure\Console\DescribeTypesCommand;
use Phil\RulesBundle\Infrastructure\Console\LintRuleCommand;
use Phil\RulesBundle\Infrastructure\Console\ListRulesCommand;
use Phil\RulesBundle\Tests\Fixtures\InMemoryNamedRules;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(LintRuleCommand::class)]
#[CoversClass(ListRulesCommand::class)]
#[CoversClass(DescribeTypesCommand::class)]
final class ConsoleCommandsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-rules-bundle-lint-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testAValidRulePrintsItsFingerprint(): void
    {
        $file = $this->file('intro.json', Rules::PREREQUISITES);
        $tester = $this->tester(new LintRuleCommand(Rules::scopes()));

        self::assertSame(Command::SUCCESS, $tester->execute(['files' => [$file], 'scope' => 'course.access']));

        [, $fingerprint] = RuleScopes::canonical(Rules::scopes()->read('course.access', Rules::PREREQUISITES));
        self::assertSame($file.': valid, '.$fingerprint, trim($tester->getDisplay()));
    }

    public function testEveryFileIsCheckedAndOneFailureFails(): void
    {
        $valid = $this->file('students.json', Rules::STUDENTS);
        $wrongScope = $this->file('intro.json', Rules::PREREQUISITES);
        $missing = $this->directory.'/missing.json';
        $tester = $this->tester(new LintRuleCommand(Rules::scopes()));

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$wrongScope, $missing, $valid], 'scope' => 'commerce.price']));

        $this->assertDisplays('intro.json: ', $tester);
        $this->assertDisplays('lesson.completed', $tester);
        $this->assertDisplays('missing.json: the file cannot be read.', $tester);
        $this->assertDisplays('students.json: valid, ', $tester);
    }

    public function testAFileLargerThanTheLimitIsNotReadWhole(): void
    {
        $file = $this->file('large.json', Rules::STUDENTS.str_repeat(' ', 100));
        $tester = $this->tester(new LintRuleCommand(Rules::scopes(new Limits(maxBytes: \strlen(Rules::STUDENTS) + 1))));

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$file], 'scope' => 'course.access']));
        $this->assertDisplays('large.json: ', $tester);
        $this->assertDisplays(\sprintf('The rule holds %d bytes; at most %d are read.', \strlen(Rules::STUDENTS) + 2, \strlen(Rules::STUDENTS) + 1), $tester);
    }

    public function testADirectoryIsNotAFileToRead(): void
    {
        $tester = $this->tester(new LintRuleCommand(Rules::scopes()));

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$this->directory], 'scope' => 'course.access']));
        $this->assertDisplays('the file cannot be read.', $tester);
    }

    public function testAFileIsNotSearchedInTheIncludePath(): void
    {
        $other = $this->directory.'/other';
        mkdir($other);
        file_put_contents($other.'/near.json', '{');
        $this->file('near.json', Rules::STUDENTS);
        $tester = $this->tester(new LintRuleCommand(Rules::scopes()));
        $directory = getcwd();
        $includePath = set_include_path($other.\PATH_SEPARATOR.'.');
        self::assertIsString($includePath);
        chdir($this->directory);

        try {
            self::assertSame(Command::SUCCESS, $tester->execute(['files' => ['near.json'], 'scope' => 'course.access']));
        } finally {
            false === $directory ? null : chdir($directory);
            set_include_path($includePath);
            unlink($other.'/near.json');
            rmdir($other);
        }
    }

    public function testAFileAtTheLimitIsRead(): void
    {
        $file = $this->file('exact.json', Rules::STUDENTS);
        $tester = $this->tester(new LintRuleCommand(Rules::scopes(new Limits(maxBytes: \strlen(Rules::STUDENTS)))));

        self::assertSame(Command::SUCCESS, $tester->execute(['files' => [$file], 'scope' => 'course.access']));
    }

    public function testAnUnknownScopeIsInvalid(): void
    {
        $tester = $this->tester(new LintRuleCommand(Rules::scopes()));

        self::assertSame(Command::INVALID, $tester->execute(['scope' => 'course', 'files' => ['a.json']]));
        self::assertStringContainsString('The scope "course" is not declared', $tester->getDisplay());
    }

    public function testNoStoredRule(): void
    {
        $tester = $this->tester(new ListRulesCommand(new InMemoryNamedRules(), Rules::scopes()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('No rule is stored.', trim($tester->getDisplay()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--broken' => true]));
        self::assertSame('No broken rule.', trim($tester->getDisplay()));
    }

    public function testTheStoredRulesAreListedAndChecked(): void
    {
        $store = new InMemoryNamedRules();
        $book = new RuleBook($store, Rules::scopes(), new MockClock());
        $intro = $book->define('intro', 'course.access', Rules::PREREQUISITES);
        $book->define('students', 'commerce.price', Rules::STUDENTS);
        $store->put(NamedRule::define('gone', 'course.access', null, '{"version":1,"condition":{"type":"lesson.gone","operands":{}}}', str_repeat('f', 64), new DateTimeImmutable()));
        $tester = $this->tester(new ListRulesCommand($store, Rules::scopes()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/intro\s+course\.access\s+\d+\s+'.substr($intro->fingerprint(), 0, 12).'\s+valid/', $display);
        self::assertMatchesRegularExpression('/students\s+commerce\.price\s+\d+\s+\w{12}\s+valid/', $display);
        self::assertMatchesRegularExpression('/gone\s+course\.access\s+\d+\s+ffffffffffff\s+broken: /', $display);
        self::assertMatchesRegularExpression('/Name\s+Scope\s+Revision\s+Fingerprint\s+State/', $display);
        self::assertStringContainsString('lesson.gone', preg_replace('/\s+/', ' ', $display) ?? '');

        self::assertSame(Command::FAILURE, $tester->execute(['--broken' => true]));
        self::assertStringContainsString('gone', $tester->getDisplay());
        self::assertStringNotContainsString('intro', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--scope' => 'commerce.price', '--broken' => true]));
        self::assertSame('No broken rule.', trim($tester->getDisplay()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--scope' => 'commerce.price']));
        self::assertStringContainsString('students', $tester->getDisplay());
        self::assertStringNotContainsString('intro', $tester->getDisplay());
    }

    public function testEveryPageIsRead(): void
    {
        $store = new InMemoryNamedRules();

        foreach (range(1, 401) as $n) {
            $store->put(NamedRule::define(\sprintf('rule-%03d', $n), 'retired', null, Rules::STUDENTS, 'x', new DateTimeImmutable()));
        }

        $tester = $this->tester(new ListRulesCommand($store, Rules::scopes()));

        self::assertSame(Command::FAILURE, $tester->execute(['--broken' => true]));
        self::assertStringContainsString('rule-001', $tester->getDisplay());
        self::assertStringContainsString('rule-200', $tester->getDisplay());
        self::assertStringContainsString('rule-401', $tester->getDisplay());
    }

    public function testTheTypesOfEveryScope(): void
    {
        $tester = $this->tester(new DescribeTypesCommand(Rules::scopes()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/Scope\s+Type\s+Operands/', $display);
        self::assertMatchesRegularExpression('/course\.access\s+lesson\.completed\s+lesson: identifier\s/', $display);
        self::assertMatchesRegularExpression('/commerce\.price\s+cart\.total\s+at_least: integer, currency: choice\?\s/', $display);
        self::assertMatchesRegularExpression('/fact\.equals\s+fact: identifier, value: scalar/', $display);
    }

    public function testOneScopeAndOnlyRequiredOperands(): void
    {
        $tester = $this->tester(new DescribeTypesCommand(Rules::scopes()));
        $tester->execute(['--scope' => 'course.access']);

        self::assertDoesNotMatchRegularExpression('/\w\?/', $tester->getDisplay());
        self::assertStringNotContainsString('cart.total', $tester->getDisplay());
    }

    public function testTheTypesAsJson(): void
    {
        $tester = $this->tester(new DescribeTypesCommand(Rules::scopes()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--scope' => 'commerce.price', '--json' => true]));
        $decoded = json_decode($tester->getDisplay(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(['commerce.price'], array_keys($decoded));
        self::assertSame(Rules::scopes()->describe('commerce.price'), $decoded['commerce.price']);
        self::assertStringContainsString("\n    \"commerce.price\": {", $tester->getDisplay());
    }

    public function testTheJsonKeepsSlashesAndLettersAsTheyAre(): void
    {
        $type = new class implements ConditionType {
            #[Override]
            public function name(): string
            {
                return 'path.kind';
            }

            #[Override]
            public function operands(): OperandSchema
            {
                return new OperandSchema(Operand::choice('kind', ['a/b', 'été']));
            }

            #[Override]
            public function evaluate(Operands $operands, FactSource $facts): Verdict
            {
                return Verdict::pass('path.kind');
            }
        };
        $tester = $this->tester(new DescribeTypesCommand(new RuleScopes(['paths' => new ConditionTypes($type)])));

        self::assertSame(Command::SUCCESS, $tester->execute(['--json' => true]));
        self::assertStringContainsString('"a/b"', $tester->getDisplay());
        self::assertStringContainsString('"été"', $tester->getDisplay());
    }

    public function testTheTypesOfAnUnknownScope(): void
    {
        $tester = $this->tester(new DescribeTypesCommand(Rules::scopes()));

        self::assertSame(Command::INVALID, $tester->execute(['--scope' => 'course']));
        self::assertStringContainsString('The scope "course" is not declared', $tester->getDisplay());
    }

    /** The console wraps a long line, inside the path when the temporary directory is a long one. */
    private function assertDisplays(string $expected, CommandTester $tester): void
    {
        $unwrapped = static fn (string $text): string => (string) preg_replace('/\s+/', '', $text);

        self::assertStringContainsString($unwrapped($expected), $unwrapped($tester->getDisplay()));
    }

    private function tester(object $command): CommandTester
    {
        $application = new Application();
        \assert(\is_callable($command));
        $application->addCommand($command);
        $name = match ($command::class) {
            LintRuleCommand::class => 'phil:rules:lint',
            ListRulesCommand::class => 'phil:rules:list',
            default => 'phil:rules:types',
        };

        return new CommandTester($application->find($name));
    }

    private function file(string $name, string $content): string
    {
        $path = $this->directory.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }
}
