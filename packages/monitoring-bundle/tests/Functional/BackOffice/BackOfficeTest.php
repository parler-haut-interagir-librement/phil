<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Functional\BackOffice;

use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use stdClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Routing\RouterInterface;

/**
 * The page of the queues grafted on an EasyAdmin dashboard, followed as an operator uses it: the menu's link, a failed
 * message retried and another removed, every form and redirection staying on the dashboard's routes.
 */
#[CoversNothing]
final class BackOfficeTest extends WebTestCase
{
    private const array OPERATOR = ['HTTP_X_ROLES' => 'ROLE_OPS'];

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return BackOfficeKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        foreach (['async', 'failed'] as $name) {
            $transport = $this->transport($name);
            $transport->setup();

            foreach ($transport->all() as $envelope) {
                $transport->reject($envelope);
            }
        }
    }

    public function testThePageIsGraftedOnTheDashboard(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = $router->getRouteCollection();

        self::assertSame('/admin/queues', $router->generate('admin_queues_index'));
        self::assertSame('/admin/queues/failed/7/retry', $router->generate('admin_queues_retry', ['transport' => 'failed', 'id' => 7]));
        self::assertSame('/admin/queues/failed/7/remove', $router->generate('admin_queues_remove', ['transport' => 'failed', 'id' => 7]));
        $index = $routes->get('admin_queues_index');
        $retry = $routes->get('admin_queues_retry');
        $remove = $routes->get('admin_queues_remove');
        self::assertNotNull($index);
        self::assertNotNull($retry);
        self::assertNotNull($remove);
        self::assertSame(['GET'], $index->getMethods());
        self::assertSame(['POST'], $retry->getMethods());
        self::assertSame(['POST'], $remove->getMethods());

        foreach ([$retry, $remove] as $action) {
            self::assertSame('[A-Za-z0-9][A-Za-z0-9_.-]{0,99}', $action->getRequirement('transport'));
            self::assertSame('[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}', $action->getRequirement('id'));
        }

        self::assertNull($routes->get('phil_monitoring_queues'), 'the application imports the routes of the bundle only if it wants them');
    }

    public function testAnOperatorRetriesAndRemovesFailedMessagesInTheBackOffice(): void
    {
        $failed = $this->transport('failed');
        $failed->send(new Envelope(new stdClass(), [new SentToFailureTransportStamp('async'), new ErrorDetailsStamp(LogicException::class, 0, 'Failed.')]));
        $failed->send(new Envelope(new stdClass(), [new SentToFailureTransportStamp('async')]));

        $this->client->setServerParameters(self::OPERATOR);

        $page = $this->client->request('GET', '/admin/queues');
        self::assertResponseIsSuccessful();
        self::assertSame('Messenger queues', $page->filter('title')->text());
        self::assertSame('Messenger queues', $page->filter('#main h1')->text(), 'the page fills the main block of the dashboard');
        self::assertCount(0, $page->filter('.content-header'), 'the page keeps its own heading');
        self::assertCount(1, $page->filter('#main-menu a[href$="/admin/queues"]:contains("Messenger queues")'), 'the menu of the dashboard links to the page');
        self::assertCount(2, $page->filter('#main form[action^="/admin/queues/failed/"][action$="/retry"]'), 'the forms stay on the dashboard');

        $this->client->submit($page->filter('#main form[action$="/retry"]')->first()->form());
        self::assertResponseRedirects('/admin/queues', 303);
        self::assertSame(1, $this->transport('async')->getMessageCount(), 'the message goes back to the transport it failed on');

        $page = $this->client->followRedirect();
        $this->client->submit($page->filter('#main form[action$="/remove"]')->first()->form());
        self::assertResponseRedirects('/admin/queues', 303);

        $page = $this->client->followRedirect();
        self::assertSame('None.', $page->filter('#main p')->text());
    }

    public function testThePageStillNeedsTheRole(): void
    {
        $this->client->request('GET', '/admin/queues', server: ['HTTP_X_ROLES' => 'ROLE_ADMIN']);

        self::assertResponseStatusCodeSame(403);
    }

    private function transport(string $name): DoctrineTransport
    {
        $transport = self::getContainer()->get('test.transport.'.$name);
        self::assertInstanceOf(DoctrineTransport::class, $transport);

        return $transport;
    }
}
