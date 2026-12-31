<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The files the documentation gives to copy are those the integration tests run.
 */
#[CoversNothing]
final class DocumentationTest extends TestCase
{
    #[DataProvider('examples')]
    public function testTheExampleIsTheOneTested(string $page, string $file): void
    {
        $directory = \dirname(__DIR__, 2);
        $code = str_replace("<?php\n\ndeclare(strict_types=1);\n\n", '', (string) file_get_contents($directory.'/tests/Integration/App/'.$file));
        self::assertNotSame('', $code);

        foreach (['doc', 'doc/fr'] as $folder) {
            self::assertStringContainsString("\n".$code.'```', (string) file_get_contents($directory.'/'.$folder.'/'.$page));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function examples(): iterable
    {
        yield 'services' => ['symfony.md', 'config/wallet.yaml'];
        yield 'routes' => ['symfony.md', 'src/Controller/WalletController.php'];
        yield 'current passes' => ['symfony.md', 'src/Wallet/TicketPasses.php'];
        yield 'registry' => ['registry.md', 'src/Wallet/DbalPassRegistry.php'];
        yield 'tables of MySQL' => ['registry.md', 'mysql.sql'];
        yield 'tables of PostgreSQL' => ['registry.md', 'postgresql.sql'];
    }
}
