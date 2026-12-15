<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\Http;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Phil\MonitoringBundle\Application\Queue\Queues;
use Phil\MonitoringBundle\Infrastructure\EasyAdmin\MonitoringAdmin;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The on-screen view of the Messenger queues, for the users granted its role only: the messages each transport holds,
 * the failed messages of each failure transport, and the forms that retry or remove one — posted, with a CSRF token.
 * A user without the role meets the firewall, as with any denied page.
 *
 * The page answers on the bundle's routes, which the application imports, and, when EasyAdminBundle is registered, on
 * the routes `#[AdminRoute]` grafts on each dashboard: there it renders in `MonitoringAdmin::LAYOUT`, and its forms and
 * the redirection after an action go to the routes of the same dashboard.
 */
#[AdminRoute(path: '/queues', name: 'queues')]
final readonly class QueuesController
{
    public const string INDEX_ROUTE = 'phil_monitoring_queues';

    public const string RETRY_ROUTE = 'phil_monitoring_queues_retry';

    public const string REMOVE_ROUTE = 'phil_monitoring_queues_remove';

    public const string CSRF_TOKEN_ID = 'phil_monitoring_queues';

    public const string TRANSPORT = '[A-Za-z0-9][A-Za-z0-9_.-]{0,99}';

    public const string MESSAGE_ID = '[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}';

    public function __construct(
        private Queues $queues,
        private AuthorizationCheckerInterface $authorizationChecker,
        private CsrfTokenManagerInterface $csrfTokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $role,
        private int $failedLimit,
        private string $layout,
    ) {
    }

    #[AdminRoute(path: '/', name: 'index', options: ['methods' => ['GET']])]
    public function index(Request $request): Response
    {
        $this->denyUnlessGranted();
        $failed = [];

        foreach ($this->queues->failureTransports() as $transport) {
            $failed[$transport] = $this->queues->failed($transport, $this->failedLimit);
        }

        return new Response($this->twig->render('@PhilMonitoring/queues.html.twig', [
            'layout' => null === MonitoringAdmin::dashboardRoute($request) ? $this->layout : MonitoringAdmin::LAYOUT,
            'routes' => MonitoringAdmin::routes($request),
            'queues' => $this->queues->overview(),
            'failed' => $failed,
            'csrf_token' => $this->csrfTokens->getToken(self::CSRF_TOKEN_ID)->getValue(),
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[AdminRoute(path: '/{transport}/{id}/retry', name: 'retry', options: ['requirements' => ['transport' => self::TRANSPORT, 'id' => self::MESSAGE_ID], 'methods' => ['POST']])]
    public function retry(Request $request, string $transport, string $id): RedirectResponse
    {
        $this->guard($request, $transport);

        return $this->done($request, $this->queues->retry($transport, $id));
    }

    #[AdminRoute(path: '/{transport}/{id}/remove', name: 'remove', options: ['requirements' => ['transport' => self::TRANSPORT, 'id' => self::MESSAGE_ID], 'methods' => ['POST']])]
    public function remove(Request $request, string $transport, string $id): RedirectResponse
    {
        $this->guard($request, $transport);

        return $this->done($request, $this->queues->remove($transport, $id));
    }

    private function guard(Request $request, string $transport): void
    {
        $this->denyUnlessGranted();

        if (!$this->csrfTokens->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, (string) $request->request->get('_token')))) {
            throw new BadRequestHttpException('The CSRF token is not valid.');
        }

        if (!$this->queues->isFailureTransport($transport)) {
            throw new NotFoundHttpException('No such failure transport.');
        }
    }

    private function done(Request $request, bool $found): RedirectResponse
    {
        if (!$found) {
            throw new NotFoundHttpException('No such failed message.');
        }

        return new RedirectResponse($this->urls->generate(MonitoringAdmin::routes($request)['index']), Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessGranted(): void
    {
        if (!$this->authorizationChecker->isGranted($this->role)) {
            $exception = new AccessDeniedException();
            $exception->setAttributes([$this->role]);

            throw $exception;
        }
    }
}
