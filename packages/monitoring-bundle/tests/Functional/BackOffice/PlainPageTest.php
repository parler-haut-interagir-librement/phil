<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Functional\BackOffice;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use stdClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Routing\RouterInterface;

/**
 * The page of the queues in the same application without EasyAdmin: the bundle's own routes, its own layout, and the
 * redirection after an action back to them.
 */
#[CoversNothing]
final class PlainPageTest extends WebTestCase
{
    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return BackOfficeKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => BackOfficeKernel::PLAIN]);
        $this->client->disableReboot();

        foreach (['async', 'failed'] as $name) {
            $transport = $this->transport($name);
            $transport->setup();

            foreach ($transport->all() as $envelope) {
                $transport->reject($envelope);
            }
        }
    }

    public function testThePageKeepsTheRoutesAndLayoutOfTheBundle(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertNull($router->getRouteCollection()->get('admin_queues_index'), 'nothing is grafted without EasyAdmin');

        $this->transport('failed')->send(new Envelope(new stdClass(), [new SentToFailureTransportStamp('async')]));
        $this->client->setServerParameters(['HTTP_X_ROLES' => 'ROLE_OPS']);

        $page = $this->client->request('GET', '/admin/queues/');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('main.phil-monitoring h1:contains("Messenger queues")'), 'the page extends the layout of the bundle');

        $this->client->submit($page->filter('form[action^="/admin/queues/failed/"][action$="/remove"]')->form());
        self::assertResponseRedirects('/admin/queues/', 303);
        self::assertSame(0, $this->transport('failed')->getMessageCount());
    }

    private function transport(string $name): DoctrineTransport
    {
        $transport = self::getContainer()->get('test.transport.'.$name);
        self::assertInstanceOf(DoctrineTransport::class, $transport);

        return $transport;
    }
}
