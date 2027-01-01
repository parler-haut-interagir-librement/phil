<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use LogicException;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\Queues;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;
use Phil\MonitoringBundle\Infrastructure\Http\QueuesController;
use Phil\MonitoringBundle\Tests\Unit\Support\BrokenReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\FakeReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedCsrfTokens;
use Phil\MonitoringBundle\Tests\Unit\Support\FixedQueueWait;
use Phil\MonitoringBundle\Tests\Unit\Support\Grants;
use Phil\MonitoringBundle\Tests\Unit\Support\Pages;
use Phil\MonitoringBundle\Tests\Unit\Support\PlainReceiver;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingBus;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

#[CoversClass(QueuesController::class)]
#[UsesClass(MonitoringAdmin::class)]
final class QueuesControllerTest extends TestCase
{
    private FakeReceiver $failed;

    private RecordingBus $bus;

    protected function setUp(): void
    {
        $this->failed = new FakeReceiver([
            new Envelope(new stdClass(), [new TransportMessageIdStamp(7), new SentToFailureTransportStamp('async'), new RedeliveryStamp(2, new DateTimeImmutable('2026-11-08 09:20:00 UTC')), new RedeliveryStamp(0, new DateTimeImmutable('2026-11-08 09:30:00 UTC')), new ErrorDetailsStamp(LogicException::class, 0, 'jane@example.com')]),
            new Envelope(new stdClass(), [new TransportMessageIdStamp(8)]),
        ]);
        $this->bus = new RecordingBus();
    }

    public function testThePageListsTheQueuesAndTheFailedMessagesWithoutTheirContent(): void
    {
        $response = $this->controller(['ROLE_ADMIN'], limit: 1)->index(new Request());
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<td>async</td>', $html);
        self::assertStringContainsString('<td>not counted</td>', $html);
        self::assertStringContainsString('<td>failed (failure)</td>', $html);
        self::assertStringContainsString('<td>2</td>', $html);
        self::assertStringContainsString('Failed messages in failed', $html);
        self::assertStringContainsString('<td>stdClass</td>', $html);
        self::assertStringContainsString('<td>LogicException</td>', $html);
        self::assertStringContainsString('<td>2026-11-08T09:30:00+00:00</td>', $html);
        self::assertStringContainsString('action="/admin/queues/failed/7/retry"', $html);
        self::assertStringContainsString('action="/admin/queues/failed/7/remove"', $html);
        self::assertStringContainsString('value="phil_monitoring_queues-token"', $html);
        self::assertStringNotContainsString('/failed/8/', $html);
        self::assertStringNotContainsString('jane@example.com', $html);
        self::assertSame([1], $this->failed->limits);
    }

    public function testThePageExtendsTheConfiguredLayout(): void
    {
        $twig = new Environment(new ChainLoader([new ArrayLoader(['custom.html.twig' => '[{% block title %}{% endblock %}]']), Pages::twig()->getLoader()]));
        $twig->addExtension(new RoutingExtension(Pages::urlGenerator()));
        $twig->addExtension(Pages::translation());

        $response = $this->controller(['ROLE_ADMIN'], twig: $twig, layout: 'custom.html.twig')->index(new Request());

        self::assertSame('[Messenger queues]', $response->getContent());
    }

    public function testOnADashboardThePageRendersInItsLayoutAndStaysOnItsRoutes(): void
    {
        $routes = new RouteCollection();
        $routes->add('back_office_queues_index', new Route('/back-office/queues'));
        $routes->add('back_office_queues_retry', new Route('/back-office/queues/{transport}/{id}/retry'));
        $routes->add('back_office_queues_remove', new Route('/back-office/queues/{transport}/{id}/remove'));

        $urls = new UrlGenerator($routes, new RequestContext());
        $twig = new Environment(new ChainLoader([new ArrayLoader([MonitoringAdmin::LAYOUT => '[{% block title %}{% endblock %}]{% block content %}{% endblock %}']), Pages::twig()->getLoader()]));
        $twig->addExtension(new RoutingExtension($urls));
        $twig->addExtension(Pages::translation());

        $receivers = new ServiceLocator(['failed' => fn (): ReceiverInterface => $this->failed]);
        $controller = new QueuesController(new Queues($receivers, ['failed'], ['failed'], $this->bus), new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), $twig, $urls, 'ROLE_ADMIN', 50, 'unused.html.twig');

        $html = (string) $controller->index(MonitoringAdminTest::onDashboard('back_office'))->getContent();

        self::assertStringStartsWith('[Messenger queues]', $html);
        self::assertStringContainsString('action="/back-office/queues/failed/7/retry"', $html);
        self::assertStringContainsString('action="/back-office/queues/failed/7/remove"', $html);

        $post = MonitoringAdminTest::onDashboard('back_office');
        $post->setMethod('POST');
        $post->request->set('_token', 'phil_monitoring_queues-token');

        self::assertSame('/back-office/queues', $controller->remove($post, 'failed', '8')->getTargetUrl());
        self::assertSame('/back-office/queues', $controller->retry($post, 'failed', '7')->getTargetUrl());
    }

    public function testThePageShowsTheWaitOfTheMeasuredTransports(): void
    {
        $receivers = new ServiceLocator(['async' => static fn (): ReceiverInterface => new PlainReceiver()]);
        $readers = new ServiceLocator([
            'async' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait(3600 + 25 * 60 + 59, 61)),
            'mails' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait(59, 0)),
            'exports' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait(3599, 120)),
            'reports' => static fn (): QueueWaitReader => new FixedQueueWait(null),
        ]);
        $queues = new Queues($receivers, ['async', 'mails', 'exports', 'reports', 'sync'], [], $this->bus, $readers);
        $controller = new QueuesController($queues, new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig(), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig');
        $html = (string) $controller->index(new Request())->getContent();

        self::assertStringContainsString('<td>oldest sent 1 h 25 min 59 s ago, most overdue late by 1 min 1 s</td>', $html);
        self::assertStringContainsString('<td>oldest sent 59 s ago, most overdue late by 0 s</td>', $html);
        self::assertStringContainsString('<td>oldest sent 59 min 59 s ago, most overdue late by 2 min</td>', $html);
        self::assertStringContainsString('<td>no message due</td>', $html);
        self::assertStringContainsString('<td>not measured</td>', $html);
        self::assertStringContainsString('<td colspan="3">', (string) new QueuesController(new Queues(new ServiceLocator([]), [], [], $this->bus), new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig(), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig')->index(new Request())->getContent());
    }

    #[TestWith([0, '0 s'])]
    #[TestWith([59, '59 s'])]
    #[TestWith([60, '1 min'])]
    #[TestWith([119, '1 min 59 s'])]
    #[TestWith([120, '2 min'])]
    #[TestWith([3600, '1 h 0 min'])]
    #[TestWith([3659, '1 h 0 min 59 s'])]
    #[TestWith([7260, '2 h 1 min'])]
    public function testADurationKeepsItsSeconds(int $seconds, string $shown): void
    {
        $readers = new ServiceLocator(['async' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait($seconds, 0))]);
        $controller = new QueuesController(new Queues(new ServiceLocator([]), ['async'], [], $this->bus, $readers), new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig(), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig');

        self::assertStringContainsString('<td>oldest sent '.$shown.' ago, most overdue late by 0 s</td>', (string) $controller->index(new Request())->getContent());
    }

    public function testThePageIsTranslatedInTheMonitoringDomain(): void
    {
        $receivers = new ServiceLocator(['async' => static fn (): ReceiverInterface => new PlainReceiver(), 'failed' => fn (): ReceiverInterface => $this->failed]);
        $readers = new ServiceLocator(['async' => static fn (): QueueWaitReader => new FixedQueueWait(new QueueWait(125, 61))]);
        $queues = new Queues($receivers, ['async', 'failed', 'sync'], ['failed'], $this->bus, $readers);
        $controller = new QueuesController($queues, new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig('fr'), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig');
        $html = (string) $controller->index(new Request())->getContent();

        self::assertStringContainsString('<title>Files d’attente Messenger</title>', $html);
        self::assertStringContainsString('<th scope="col">Attente</th>', $html);
        self::assertStringContainsString('<td>failed (échecs)</td>', $html);
        self::assertStringContainsString('<td>le plus ancien envoyé il y a 2 min 5 s, le plus en retard de 1 min 1 s</td>', $html);
        self::assertStringContainsString('<td>non mesurée</td>', $html);
        self::assertStringContainsString('<h2>Messages en échec dans failed</h2>', $html);
        self::assertStringContainsString('<button type="submit">Réessayer</button>', $html);
    }

    #[TestWith(['en', 'unavailable', 'This transport could not be read; the log says why.'])]
    #[TestWith(['fr', 'indisponible', 'Ce transport n’a pas pu être lu ; le journal dit pourquoi.'])]
    public function testATransportThatCannotBeReadIsShownAsUnavailableBesideTheOthers(string $locale, string $unavailable, string $failed): void
    {
        $receivers = new ServiceLocator([
            'broken' => static fn (): ReceiverInterface => new BrokenReceiver(),
            'failed' => fn (): ReceiverInterface => $this->failed,
        ]);
        $readers = new ServiceLocator(['failed' => static fn (): QueueWaitReader => throw new RuntimeException(BrokenReceiver::ERROR)]);
        $logger = new RecordingLogger();
        $controller = new QueuesController(new Queues($receivers, ['broken', 'failed'], ['broken', 'failed'], $this->bus, $readers, $logger), new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig($locale), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig');
        $response = $controller->index(new Request());
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, substr_count($html, '<td>'.$unavailable.'</td>'), 'the count of one, the wait of the other');
        self::assertSame(1, substr_count($html, '<p>'.$failed.'</p>'));
        self::assertStringContainsString('<td>2</td>', $html);
        self::assertStringContainsString('/failed/7/retry', $html);
        self::assertStringNotContainsString('db.internal.example', $html);
        self::assertCount(3, $logger->logs);
    }

    public function testThePageWithoutTransports(): void
    {
        $controller = new QueuesController(new Queues(new ServiceLocator([]), [], [], $this->bus), new Grants(['ROLE_ADMIN']), new FixedCsrfTokens(), Pages::twig(), Pages::urlGenerator(), 'ROLE_ADMIN', 50, '@PhilMonitoring/layout.html.twig');

        self::assertStringContainsString('No transport.', (string) $controller->index(new Request())->getContent());
    }

    public function testAFailureTransportWithoutFailedMessages(): void
    {
        $this->failed->envelopes = [];

        self::assertStringContainsString('<p>None.</p>', (string) $this->controller(['ROLE_ADMIN'])->index(new Request())->getContent());
    }

    public function testThePageAndItsActionsNeedTheRole(): void
    {
        $grants = new Grants(['ROLE_USER']);
        $controller = $this->controller(grants: $grants, role: 'ROLE_OPS');

        foreach ([static fn (): Response => $controller->index(new Request()), fn (): RedirectResponse => $controller->retry($this->post('phil_monitoring_queues-token'), 'failed', '7'), fn (): RedirectResponse => $controller->remove($this->post('phil_monitoring_queues-token'), 'failed', '7')] as $action) {
            try {
                $action();
                self::fail('A user without the role was served.');
            } catch (AccessDeniedException $exception) {
                self::assertSame(['ROLE_OPS'], $exception->getAttributes());
            }
        }

        self::assertSame(['ROLE_OPS', 'ROLE_OPS', 'ROLE_OPS'], $grants->asked);
        self::assertSame([], $this->failed->rejected);
    }

    public function testARetryGoesBackToItsTransport(): void
    {
        $response = $this->controller(['ROLE_ADMIN'])->retry($this->post('phil_monitoring_queues-token'), 'failed', '7');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/admin/queues/', $response->getTargetUrl());
        self::assertCount(1, $this->bus->dispatched);
        self::assertCount(1, $this->failed->rejected);
    }

    public function testARemovalLeavesTheFailureTransport(): void
    {
        $response = $this->controller(['ROLE_ADMIN'])->remove($this->post('phil_monitoring_queues-token'), 'failed', '8');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/admin/queues/', $response->getTargetUrl());
        self::assertSame([], $this->bus->dispatched);
        self::assertCount(1, $this->failed->rejected);
    }

    public function testAnActionNeedsTheCsrfToken(): void
    {
        $controller = $this->controller(['ROLE_ADMIN']);

        foreach ([new Request(), $this->post('wrong')] as $request) {
            foreach ([$controller->retry(...), $controller->remove(...)] as $action) {
                try {
                    $action($request, 'failed', '7');
                    self::fail('An action ran without its CSRF token.');
                } catch (BadRequestHttpException $exception) {
                    self::assertSame('The CSRF token is not valid.', $exception->getMessage());
                }
            }
        }

        self::assertSame([], $this->failed->rejected);
    }

    public function testAnActionOnAnotherTransportOrMessageIsNotFound(): void
    {
        $controller = $this->controller(['ROLE_ADMIN']);

        foreach ([['async', '7', 'No such failure transport.'], ['failed', '9', 'No such failed message.']] as [$transport, $id, $message]) {
            foreach ([$controller->retry(...), $controller->remove(...)] as $action) {
                try {
                    $action($this->post('phil_monitoring_queues-token'), $transport, $id);
                    self::fail('An action ran on a message that is not there.');
                } catch (NotFoundHttpException $exception) {
                    self::assertSame($message, $exception->getMessage());
                }
            }
        }

        self::assertSame([], $this->failed->rejected);
    }

    /**
     * @param list<string> $granted
     */
    private function controller(array $granted = [], ?Grants $grants = null, string $role = 'ROLE_ADMIN', int $limit = 50, ?Environment $twig = null, string $layout = '@PhilMonitoring/layout.html.twig'): QueuesController
    {
        $receivers = new ServiceLocator([
            'async' => static fn (): ReceiverInterface => new PlainReceiver(),
            'failed' => fn (): ReceiverInterface => $this->failed,
        ]);

        return new QueuesController(new Queues($receivers, ['async', 'failed'], ['failed'], $this->bus), $grants ?? new Grants($granted), new FixedCsrfTokens(), $twig ?? Pages::twig(), Pages::urlGenerator(), $role, $limit, $layout);
    }

    private function post(string $token): Request
    {
        return Request::create('/', 'POST', ['_token' => $token]);
    }
}
