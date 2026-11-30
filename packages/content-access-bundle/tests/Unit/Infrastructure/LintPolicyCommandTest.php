<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Infrastructure;

use Phil\ContentAccess\Condition\AccessConditions;
use Phil\ContentAccess\Json\AccessPolicyReader;
use Phil\ContentAccess\Json\AccessPolicyWriter;
use Phil\ContentAccessBundle\Infrastructure\Console\LintPolicyCommand;
use Phil\Rules\Json\RuleReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(LintPolicyCommand::class)]
final class LintPolicyCommandTest extends TestCase
{
    private const string VALID = '{"version": 1, "audience": "restricted", "rule": {"version": 1, "condition": {"type": "access.feature", "operands": {"feature": "tier:gold"}}}, "preview": true}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-content-access-lint-'.bin2hex(random_bytes(6));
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

    public function testAValidPolicyPrintsItsFingerprint(): void
    {
        $file = $this->file('gold.json', self::VALID);
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['files' => [$file]]));

        $policy = $this->reader()->fromJson(self::VALID);
        self::assertSame($file.': valid, '.new AccessPolicyWriter()->fingerprint($policy), trim($tester->getDisplay()));
    }

    public function testEveryFileIsCheckedAndOneFailureFails(): void
    {
        $valid = $this->file('gold.json', self::VALID);
        $unknown = $this->file('unknown.json', '{"version": 1, "audience": "restricted", "rule": {"version": 1, "condition": {"type": "access.unknown", "operands": {}}}}');
        $missing = $this->directory.'/missing.json';
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$unknown, $missing, $valid]]));

        // The console wraps long lines: the display is compared without its spaces.
        $display = preg_replace('/\s+/', '', $tester->getDisplay()) ?? '';
        self::assertStringContainsString($unknown.':Theruleoftheaccesspolicy', $display);
        self::assertStringContainsString('"access.unknown"', $display);
        self::assertStringContainsString($missing.':thefilecannotberead.', $display);
        self::assertStringContainsString($valid.':valid,', $display);
        self::assertSame(2, substr_count($display, '[ERROR]'));
    }

    public function testADirectoryIsNotRead(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$this->directory]]));
        // The console wraps a long path: the display is compared without its spaces.
        self::assertStringContainsString($this->directory.':thefilecannotberead.', preg_replace('/\s+/', '', $tester->getDisplay()) ?? '');
    }

    public function testAFileLargerThanTheLimitIsRefusedWithoutBeingReadWhole(): void
    {
        $file = $this->file('large.json', self::VALID.str_repeat(' ', 2000));
        $tester = $this->tester(1024);

        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$file]]));
        self::assertStringContainsString('1025', $tester->getDisplay());
    }

    public function testAFileAtTheLimitIsRead(): void
    {
        $json = str_pad(self::VALID, 1024, ' ');
        $tester = $this->tester(1024);

        self::assertSame(Command::SUCCESS, $tester->execute(['files' => [$this->file('exact.json', $json)]]));
    }

    public function testTheDefaultLimitReadsOneByteMoreThanTheReaderAccepts(): void
    {
        // A reader that accepts more than the command reads: the command alone decides how much of the file is read.
        $reader = $this->reader(1048576);

        $atTheLimit = $this->file('at.json', $this->padded(65537));
        $tester = new CommandTester($this->command(new LintPolicyCommand($reader, new AccessPolicyWriter())));
        self::assertSame(Command::SUCCESS, $tester->execute(['files' => [$atTheLimit]]));

        // One byte past what the command reads, the closing brace is cut off.
        $past = $this->file('past.json', $this->padded(65538));
        self::assertSame(Command::FAILURE, $tester->execute(['files' => [$past]]));
    }

    public function testTheFileIsNotSearchedInTheIncludePath(): void
    {
        $other = $this->directory.'/other';
        mkdir($other);
        file_put_contents($other.'/policy.json', 'not a policy');
        file_put_contents($this->directory.'/policy.json', self::VALID);

        $directory = getcwd();
        $includePath = get_include_path();
        self::assertNotFalse($directory);
        self::assertIsString($includePath);

        try {
            chdir($this->directory);
            set_include_path($other);
            $tester = $this->tester();

            self::assertSame(Command::SUCCESS, $tester->execute(['files' => ['policy.json']]));
        } finally {
            set_include_path($includePath);
            chdir($directory);
            unlink($other.'/policy.json');
            rmdir($other);
        }
    }

    private function padded(int $length): string
    {
        // Whitespace between the last operand and the closing brace: the JSON is complete only when read to its end.
        return substr(self::VALID, 0, -1).str_repeat(' ', $length - \strlen(self::VALID)).'}';
    }

    private function command(LintPolicyCommand $command): Command
    {
        $application = new Application();
        $application->addCommand($command);

        return $application->find('phil:content-access:lint-policy');
    }

    private function tester(int $maxBytes = 65536): CommandTester
    {
        $application = new Application();
        $application->addCommand(new LintPolicyCommand($this->reader($maxBytes), new AccessPolicyWriter(), max(1, $maxBytes)));

        return new CommandTester($application->find('phil:content-access:lint-policy'));
    }

    private function reader(int $maxBytes = 65536): AccessPolicyReader
    {
        return new AccessPolicyReader(new RuleReader(AccessConditions::types()), $maxBytes);
    }

    private function file(string $name, string $contents): string
    {
        file_put_contents($this->directory.'/'.$name, $contents);

        return $this->directory.'/'.$name;
    }
}
