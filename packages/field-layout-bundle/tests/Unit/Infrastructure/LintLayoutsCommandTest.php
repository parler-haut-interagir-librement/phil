<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Infrastructure;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Contract\LayoutSourceInterface;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Console\LintLayoutsCommand;
use Phil\FieldLayoutBundle\Tests\Fixtures\CountingSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(LintLayoutsCommand::class)]
final class LintLayoutsCommandTest extends TestCase
{
    public function testEveryLayoutOfEverySource(): void
    {
        $tester = $this->tester([new CountingSource(['session' => $this->layout(), 'course' => $this->layout()])]);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString("OK course\nOK session\n", $tester->getDisplay());
        self::assertStringContainsString('2 layouts checked.', $tester->getDisplay());
    }

    public function testTheLayoutsNamed(): void
    {
        $tester = $this->tester([new CountingSource(['course' => $this->layout(), 'session' => $this->layout()])]);

        self::assertSame(Command::SUCCESS, $tester->execute(['names' => ['session']]));
        self::assertStringNotContainsString('course', $tester->getDisplay());
        self::assertStringContainsString('1 layouts checked.', $tester->getDisplay());
    }

    public function testAFieldNamedAsTheHelpOrAnErrorOfAnotherIsReported(): void
    {
        $tester = $this->tester([new CountingSource(['course' => $this->layout('title', 'title_help', 'title_error12', 'title_error', 'title_error1x', 'room_help')])]);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('OK course', $display);
        self::assertStringContainsString(' * The field "title_help" has the id of the help or of an error of the field "title".', $display);
        self::assertStringContainsString(' * The field "title_error12" has the id of the help or of an error of the field "title".', $display);
        self::assertSame(2, substr_count($display, 'has the id'));
        self::assertStringContainsString('1 layouts checked.', $display);
    }

    public function testARefusedLayoutAndAnUnknownOne(): void
    {
        $tester = $this->tester([new CountingSource(['course' => $this->layout(), 'broken' => 'A tab places at least one field.'], ['course', 'broken', 'gone'])]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('KO broken', $display);
        self::assertStringContainsString('The layout "broken" cannot be read: A tab places at least one field.', $display);
        self::assertStringContainsString('KO gone', $display);
        self::assertStringContainsString('No source gives the layout "gone".', $display);
        self::assertStringContainsString('OK course', $display);
        self::assertStringContainsString('2 of 3 layouts are refused.', $display);
        self::assertStringNotContainsString('checked', $display);
    }

    public function testNamesListedTwice(): void
    {
        $tester = $this->tester([new CountingSource([], ['course']), new CountingSource([], ['course'])]);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Two sources give the layout "course"', $tester->getDisplay());
        self::assertStringNotContainsString('OK', $tester->getDisplay());
    }

    /**
     * @param list<LayoutSourceInterface> $sources
     */
    private function tester(array $sources): CommandTester
    {
        $application = new Application();
        $application->addCommand(new LintLayoutsCommand(new Layouts($sources)));

        return new CommandTester($application->find('phil:field-layout:lint'));
    }

    private function layout(string ...$fields): FieldLayout
    {
        return new ArrayLayoutReader()->read(['tabs' => [['name' => 'one', 'label' => 'One', 'fields' => array_map(static fn (string $field): array => ['field' => $field], [] === $fields ? ['title'] : array_values($fields))]]]);
    }
}
