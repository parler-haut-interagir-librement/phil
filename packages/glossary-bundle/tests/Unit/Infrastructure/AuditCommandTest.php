<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Infrastructure;

use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Infrastructure\Console\AuditCommand;
use Phil\GlossaryBundle\Tests\Unit\Fixture\CountingSource;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use Phil\GlossaryBundle\Tests\Unit\Fixture\FixedUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(AuditCommand::class)]
final class AuditCommandTest extends TestCase
{
    private function tester(): CommandTester
    {
        $urls = new FixedUrls();
        $source = new CountingSource([
            'default.fr' => Entries::library(),
            'rules.fr' => [GlossaryEntry::create('a', 'Same', 'A.'), GlossaryEntry::create('b', 'same', 'B.')],
        ]);

        return new CommandTester(new Command(AuditCommand::NAME)->setCode(new AuditCommand(new Glossary($source, $urls, new GlossaryLinker($urls), new SpellingCheck()))));
    }

    public function testAGlossaryWithoutConflict(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['locale' => 'fr']));
        self::assertStringContainsString('The 4 terms of "default.fr" get in no one\'s way.', $tester->getDisplay());
    }

    public function testAGlossaryWithAConflict(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['locale' => 'fr', '--glossary' => 'rules']));
        self::assertMatchesRegularExpression('/Spelling\s+Conflict\s+Terms/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/same\s+shared_spelling\s+a, b/', $tester->getDisplay());
        self::assertStringContainsString('1 spellings of "rules.fr" are in conflict.', $tester->getDisplay());
    }

    public function testAnInvalidLocale(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['locale' => 'not a locale']));
        self::assertStringContainsString('A locale is a language tag', $tester->getDisplay());
    }
}
