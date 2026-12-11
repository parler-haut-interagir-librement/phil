<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Infrastructure;

use Phil\AssessmentBundle\Infrastructure\Console\ImportDocumentCommand;
use Phil\AssessmentBundle\Tests\Fixtures\Documents;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ImportDocumentCommand::class)]
final class ImportDocumentCommandTest extends TestCase
{
    public function testItImportsADocumentAndSaysWhatItKept(): void
    {
        $stage = new Stage(false);
        $tester = new CommandTester(new ImportDocumentCommand($stage->administration));
        $file = tempnam(sys_get_temp_dir(), 'phil-assessment');
        self::assertIsString($file);
        file_put_contents($file, Documents::json());

        self::assertSame(Command::SUCCESS, $tester->execute(['file' => $file]));
        self::assertStringContainsString('Question capital: version 1', $tester->getDisplay());
        self::assertStringContainsString('Stimulus passage: version 1', $tester->getDisplay());
        self::assertStringContainsString('Assessment quiz: saved', $tester->getDisplay());
        self::assertSame('phil:assessment:import', new ImportDocumentCommand($stage->administration)->getName());

        file_put_contents($file, '{"format":"qti"}');
        self::assertSame(Command::FAILURE, $tester->execute(['file' => $file]));
        self::assertStringContainsString('document.format: is not phil-assessment/1', $tester->getDisplay());
        $tester->execute(['file' => $file], ['decorated' => true]);
        self::assertSame("\e[37;41mdocument.format: is not phil-assessment/1\e[39;49m\n", $tester->getDisplay(), 'the fault is said as an error');
        unlink($file);

        self::assertSame(1, $tester->execute(['file' => $file]));
        self::assertStringContainsString('The file cannot be read.', $tester->getDisplay());
    }
}
