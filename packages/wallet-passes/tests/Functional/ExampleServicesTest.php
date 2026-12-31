<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Functional;

use Phil\WalletPasses\Apple\PassPackager;
use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Apple\UpdateNotifier;
use Phil\WalletPasses\Google\SaveLinks;
use Phil\WalletPasses\Google\WalletApi;
use Phil\WalletPasses\Tests\Integration\App\Environment;
use Phil\WalletPasses\Tests\Integration\App\ExampleKernel;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The configuration of `doc/symfony.md` makes every service, without a database.
 */
#[CoversNothing]
final class ExampleServicesTest extends TestCase
{
    private Environment $environment;

    private ExampleKernel $kernel;

    protected function setUp(): void
    {
        $this->environment = Environment::make();
        $this->kernel = new ExampleKernel($this->environment->directory);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->environment->remove();
    }

    public function testEachServiceIsMade(): void
    {
        foreach ([PushSender::class, UpdateNotifier::class, WalletApi::class] as $class) {
            self::assertInstanceOf($class, $this->kernel->getContainer()->get('test.'.$class));
        }

        $packager = $this->kernel->getContainer()->get('test.'.PassPackager::class);
        self::assertInstanceOf(PassPackager::class, $packager);
        self::assertSame(Authority::TYPE, $packager->passTypeIdentifier());
        self::assertStringStartsWith('PK', $packager->package(Passes::apple()));

        $links = $this->kernel->getContainer()->get('test.'.SaveLinks::class);
        self::assertInstanceOf(SaveLinks::class, $links);
        self::assertStringStartsWith('https://pay.google.com/gp/v/save/', $links->linkTo(Passes::ticket()));
    }

    public function testTheRequestsAreLimited(): void
    {
        $statuses = [];

        for ($count = 0; $count < 61; ++$count) {
            $statuses[] = $this->kernel->handle(Request::create('/wallet/v1/log', 'POST', content: '{"logs":[]}'))->getStatusCode();
        }

        self::assertSame([...array_fill(0, 60, 200), 429], $statuses);
    }
}
