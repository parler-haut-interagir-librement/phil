<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Integration;

use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Process\Process;

/**
 * The certificate and its key really go from memory into the TLS connection: a server on this machine, in the place of
 * Apple's, asks for them.
 */
#[CoversClass(PushSender::class)]
final class PushConnectionTest extends TestCase
{
    public function testTheConnectionCarriesTheCertificateOfThePassType(): void
    {
        $authority = Authority::make();
        [$certificate, $key] = $authority->passType();
        $identity = (string) tempnam(sys_get_temp_dir(), 'phil-wallet-test');
        file_put_contents($identity, $certificate.$key);
        $server = new Process([\PHP_BINARY, __DIR__.'/tls-server.php', $identity, $authority->path]);

        try {
            $server->start();
            $server->waitUntil(static fn (string $type, string $output): bool => str_ends_with($output, "\n"));
            $port = (int) $server->getOutput();
            self::assertGreaterThan(0, $port, $server->getErrorOutput());

            $response = PushSender::connection($authority->identity(new MockClock('+1 minute')))->request('POST', 'https://127.0.0.1:'.$port.'/', [
                'body' => '{}',
                'cafile' => $authority->path,
                // The certificate of the server names a pass type, not a host.
                'verify_host' => false,
                // PHP serves no HTTP/2.
                'http_version' => '1.1',
                'timeout' => 10,
            ]);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(Authority::TYPE, $response->getContent());
        } finally {
            $server->stop();
            unlink($identity);
            $authority->remove();
        }
    }
}
