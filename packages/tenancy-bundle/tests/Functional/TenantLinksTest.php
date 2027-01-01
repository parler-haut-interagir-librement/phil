<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Application\Contract\TenantHosts;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Console\TenantOption;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyBundle\Infrastructure\Routing\RouterTenantScope;
use Phil\TenancyBundle\PhilTenancyBundle;
use Phil\TenancyBundle\Tests\Functional\App\CountInvoices;
use Phil\TenancyBundle\Tests\Functional\App\CountInvoicesHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * The links made for a tenant that has a host of its own, where no request gives the host.
 */
#[CoversClass(PhilTenancyBundle::class)]
#[CoversClass(RouterTenantScope::class)]
#[CoversClass(TenantMiddleware::class)]
#[CoversClass(TenantOption::class)]
final class TenantLinksTest extends FunctionalTestCase
{
    private const string DEFAULT = 'http://localhost/current';

    public function testAMessageAWorkerHandlesLinksToTheHostOfItsTenant(): void
    {
        $context = $this->service(TenantContext::class, TenantContext::class);
        $bus = $this->service('messenger.bus.default', MessageBusInterface::class);

        foreach (['retail', 'wholesale', 'archive'] as $tenant) {
            $context->within(TenantId::fromString($tenant), static fn (): Envelope => $bus->dispatch(new CountInvoices()));
        }

        $bus->dispatch(new CountInvoices());

        self::assertSame(4, self::consumeQueuedMessages('async'));
        self::assertSame(['http://retail.example/current', 'http://shop.wholesale.example/current', self::DEFAULT, self::DEFAULT], $this->service(CountInvoicesHandler::class, CountInvoicesHandler::class)->links);
        self::assertSame(self::DEFAULT, $this->link());
    }

    public function testACommandLinksToTheHostOfItsTenantUntilItEnds(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $application->addCommand(new Command('app:link')->setCode(function (OutputInterface $output): int {
            $output->writeln($this->link());

            return Command::SUCCESS;
        }));
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'app:link', '--tenant' => 'retail']);
        self::assertSame("http://retail.example/current\n", $tester->getDisplay(true));
        self::assertSame(self::DEFAULT, $this->link());

        $tester->run(['command' => 'app:link']);
        self::assertSame(self::DEFAULT."\n", $tester->getDisplay(true));
    }

    public function testARequestOnAHostSharedByTheTenantsKeepsIt(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);
        $router = $this->service('router', RouterInterface::class);

        $request = Request::create('http://portal.example/current', server: ['HTTP_X_REACHABLE_TENANTS' => 'retail', 'HTTP_X_ACTIVE_TENANT' => 'retail']);
        $response = $kernel->handle($request);

        self::assertStringContainsString('retail', (string) $response->getContent());
        self::assertSame('portal.example', $router->getContext()->getHost());
    }

    public function testTheHostsOfTheConfigurationAreThoseOfTheLinks(): void
    {
        self::assertSame('retail.example', $this->service(TenantHosts::class, TenantHosts::class)->hostOf(TenantId::fromString('retail')));
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    protected static function configuration(): array
    {
        return [
            'hosts' => ['retail.example' => 'retail', 'www2.retail.example' => 'retail', 'wholesale.example' => 'wholesale', 'shop.wholesale.example' => 'wholesale'],
            'link_hosts' => ['wholesale' => 'shop.wholesale.example'],
        ];
    }

    private function link(): string
    {
        return $this->service('router', RouterInterface::class)->generate('current', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
