<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\FraudSignals\Submission;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListedSignal;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(ListedSignal::class)]
final class ListedSignalTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-fraud-signals-bundle-signal-'.bin2hex(random_bytes(6));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testAnIpListFindsTheAddressOfItsCurrentFile(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.0/24\n");

        $signal = new ListedSignal($files, new ListSource('ip.tor', true, $this->directory.'/ip.tor.txt', null, 10), 'tor', 15);

        self::assertSame('ip.tor', $signal->name());
        $finding = $signal->inspect(Submission::signUp(ip: '192.0.2.7'));
        self::assertNotNull($finding);
        self::assertSame(['ip.tor', 15, ['list' => 'tor']], [$finding->signal, $finding->weight, $finding->parameters]);

        $files->write($this->directory.'/ip.tor.txt', "198.51.100.0/24\n");

        self::assertNull($signal->inspect(Submission::signUp(ip: '192.0.2.7')));
        self::assertNotNull($signal->inspect(Submission::signUp(ip: '198.51.100.7')));
    }

    public function testADomainListFindsTheDomainOfItsCurrentFile(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/disposable.txt', "mailinator.com\n");

        $signal = new ListedSignal($files, new ListSource('email.disposable', false, $this->directory.'/disposable.txt', null, 10), 'disposable', 30);

        self::assertSame('email.disposable', $signal->name());
        $finding = $signal->inspect(Submission::signUp(email: 'ana@mailinator.com'));
        self::assertNotNull($finding);
        self::assertSame(['email.disposable', 30, ['list' => 'disposable']], [$finding->signal, $finding->weight, $finding->parameters]);
        self::assertNull($signal->inspect(Submission::signUp(email: 'ana@example.com')));
    }

    public function testTheBoundOfTheSourceHolds(): void
    {
        $files = new ListFiles();
        $files->write($this->directory.'/ip.tor.txt', "192.0.2.1\n198.51.100.1\n");

        $signal = new ListedSignal($files, new ListSource('ip.tor', true, $this->directory.'/ip.tor.txt', null, 1), 'tor', 15);

        $this->expectExceptionMessageIsOrContains('more than 1 ranges');
        $signal->inspect(Submission::signUp(ip: '192.0.2.1'));
    }
}
