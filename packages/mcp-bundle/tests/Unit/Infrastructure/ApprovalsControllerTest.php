<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\ApiKeysBundle\Application\Contract\CurrentMember;
use Phil\ApiKeysBundle\Infrastructure\Security\ApiTokenHandler;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Domain\Approval\ApprovalStatus;
use Phil\McpBundle\Domain\Caller;
use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Infrastructure\Http\ApprovalsController;
use Phil\McpBundle\Tests\Fixture\CountingLock;
use Phil\McpBundle\Tests\Fixture\ExampleTool;
use Phil\McpBundle\Tests\Fixture\FixedCsrfTokens;
use Phil\McpBundle\Tests\Fixture\FixedMember;
use Phil\McpBundle\Tests\Fixture\InMemoryApprovalStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[CoversClass(ApprovalsController::class)]
final class ApprovalsControllerTest extends TestCase
{
    private const string TOKEN = 'slavorppa_pcm_lihp';

    private InMemoryApprovalStore $store;

    private Approvals $approvals;

    private TokenStorage $tokens;

    private UrlGenerator $urls;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryApprovalStore();
        $this->approvals = new Approvals($this->store, new CountingLock(), new MockClock('2026-12-17 10:00:00 UTC'));
        $this->tokens = new TokenStorage();
        $this->signIn(new UsernamePasswordToken(new InMemoryUser('ana', null), 'main'));
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $routes->addPrefix('/account/agents');

        $this->urls = new UrlGenerator($routes, new RequestContext());
    }

    public function testThePageListsTheCallsWaitingForTheOwner(): void
    {
        $ana = $this->ask('ana', ['id' => 7, 'note' => '<script>alert(1)</script>']);
        $this->ask('bob', ['id' => 8]);

        $response = $this->controller()->list();
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<title>approvals.title</title>', $html);
        self::assertStringContainsString('<code>events.cancel</code>', $html);
        self::assertStringContainsString('<code>oauth:ana</code>', $html);
        self::assertStringContainsString('&quot;note&quot;: &quot;&lt;script&gt;alert(1)&lt;/script&gt;&quot;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('action="/account/agents/approvals/'.$ana.'"', $html);
        self::assertStringContainsString('value="'.self::TOKEN.'"', $html);
        self::assertStringContainsString('datetime="2026-12-17T10:15:00+00:00">2026-12-17 10:15 UTC', $html);
        self::assertSame(1, substr_count($html, '<li class="phil-mcp__approval">'));
    }

    public function testNothingWaits(): void
    {
        self::assertStringContainsString('approvals.none', (string) $this->controller()->list()->getContent());
    }

    public function testTheLayoutOfTheApplication(): void
    {
        $html = (string) $this->controller('custom.html.twig')->list()->getContent();

        self::assertStringStartsWith('<custom>approvals.title|', $html);
    }

    public function testTheOwnerApproves(): void
    {
        $id = $this->ask('ana', ['id' => 7]);
        $response = $this->controller()->decide($this->post('approve'), $id);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/account/agents/approvals', $response->getTargetUrl());
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());
    }

    public function testTheOwnerDenies(): void
    {
        $id = $this->ask('ana', ['id' => 7]);
        $this->controller()->decide($this->post('deny'), $id);

        self::assertSame(ApprovalStatus::Denied, $this->store->find($id)?->status());
    }

    public function testAnotherOwnersCallIsNotFound(): void
    {
        $id = $this->ask('bob', ['id' => 7]);

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIs('No such call waits for you.');

        try {
            $this->controller()->decide($this->post('approve'), $id);
        } finally {
            self::assertSame(ApprovalStatus::Pending, $this->store->find($id)?->status());
        }
    }

    public function testTheOwnerIsTheCurrentMember(): void
    {
        $id = $this->ask('42', ['id' => 7]);
        $this->controller(members: new FixedMember('42'))->decide($this->post('approve'), $id);
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessageIs('Sign in to approve the calls of your agents.');
        $this->controller(members: new FixedMember(null))->list();
    }

    public function testAnUnknownDecision(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIs('The decision is to approve or deny.');

        $this->controller()->decide($this->post('maybe'), $this->ask('ana', []));
    }

    public function testAFormWithoutItsTokenOrFromAnotherSite(): void
    {
        $id = $this->ask('ana', []);

        foreach ([$this->post('approve', 'forged'), $this->post('approve', site: 'cross-site')] as $request) {
            try {
                $this->controller()->decide($request, $id);
                self::fail('A forged form decided.');
            } catch (BadRequestHttpException $badRequestHttpException) {
                self::assertSame('The form expired: load the page again.', $badRequestHttpException->getMessage());
            }
        }

        $this->controller()->decide($this->post('approve', site: 'same-origin'), $id);
        self::assertSame(ApprovalStatus::Approved, $this->store->find($id)?->status());
    }

    public function testAnAgentsAccessTokenNeverApproves(): void
    {
        $id = $this->ask('ana', []);

        foreach ([AccessTokenAuthenticator::SCOPE_ATTRIBUTE => ['mcp'], ApiTokenHandler::TOKEN_ID_ATTRIBUTE => 't1'] as $attribute => $value) {
            $token = new UsernamePasswordToken(new InMemoryUser('ana', null), 'mcp');
            $token->setAttribute($attribute, $value);
            $this->signIn($token);

            foreach ([fn (): Response => $this->controller()->list(), fn (): Response => $this->controller()->decide($this->post('approve'), $id)] as $page) {
                try {
                    $page();
                    self::fail('An access token reached the page.');
                } catch (AccessDeniedException $accessDeniedException) {
                    self::assertSame('An access token cannot approve the calls of an agent.', $accessDeniedException->getMessage());
                }
            }
        }

        self::assertSame(ApprovalStatus::Pending, $this->store->find($id)?->status());
    }

    public function testNobodySignedIn(): void
    {
        foreach ([null, new NullToken()] as $token) {
            $this->signIn($token);

            try {
                $this->controller()->list();
                self::fail('The page was shown to nobody.');
            } catch (AccessDeniedException $accessDeniedException) {
                self::assertSame('Sign in to approve the calls of your agents.', $accessDeniedException->getMessage());
            }
        }

        $this->expectException(AccessDeniedException::class);

        new ApprovalsController($this->approvals, null, new FixedCsrfTokens(), $this->twig(), $this->urls)->list();
    }

    private function controller(string $layout = '@PhilMcp/layout.html.twig', ?CurrentMember $members = null): ApprovalsController
    {
        return new ApprovalsController($this->approvals, $this->tokens, new FixedCsrfTokens(), $this->twig(), $this->urls, $layout, $members);
    }

    private function twig(): Environment
    {
        $loader = new FilesystemLoader(\dirname(__DIR__, 2).'/Fixture/templates');
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PhilMcp');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $id): string => $id));
        $twig->addFunction(new TwigFunction('path', fn (string $route, array $parameters = []): string => $this->urls->generate($route, $parameters)));
        $twig->addGlobal('app', ['request' => ['locale' => 'fr']]);

        return $twig;
    }

    private function signIn(?TokenInterface $token): void
    {
        $this->tokens->setToken($token);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return string the id of the approval the call asked for
     */
    private function ask(string $owner, array $arguments): string
    {
        try {
            $this->approvals->settle(ExampleTool::writing()->definition(), $arguments, new Caller('oauth:'.$owner, ['mcp'], $owner));
        } catch (ToolCallRefused $toolCallRefused) {
            return (string) $toolCallRefused->approvalId;
        }

        self::fail('The call ran without an approval.');
    }

    private function post(string $decision, string $token = self::TOKEN, ?string $site = null): Request
    {
        $request = Request::create('/account/agents/approvals/x', 'POST', ['decision' => $decision, '_token' => $token]);

        if (null !== $site) {
            $request->headers->set('Sec-Fetch-Site', $site);
        }

        return $request;
    }
}
