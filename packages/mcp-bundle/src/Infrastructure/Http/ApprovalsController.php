<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Http;

use Phil\ApiKeysBundle\Application\Contract\CurrentMember;
use Phil\ApiKeysBundle\Infrastructure\Security\ApiTokenHandler;
use Phil\McpBundle\Application\Approvals;
use Phil\McpBundle\Application\Exception\UnknownApproval;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AccessTokenAuthenticator;
use Twig\Environment;

/**
 * The page where the owner of the tokens approves or denies the calls their agents wait on: each with its tool, its
 * arguments as the agent gave them, and when it expires. The owner is the account signed in, by the identifier the
 * `CurrentMember` of phil/api-keys-bundle gives, the one its tokens are created under; a request an access
 * token authenticated is refused, so that an agent never approves its own calls. Every decision is posted with a CSRF
 * token, from this site.
 */
final readonly class ApprovalsController
{
    public const string LIST_ROUTE = 'phil_mcp_approvals';

    public const string DECIDE_ROUTE = 'phil_mcp_approval_decide';

    public const string TOKEN_ID = 'phil_mcp_approvals';

    public const string FIELD = '_token';

    public function __construct(
        private Approvals $approvals,
        private ?TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout = '@PhilMcp/layout.html.twig',
        private ?CurrentMember $members = null,
    ) {
    }

    public function list(): Response
    {
        return new Response($this->twig->render('@PhilMcp/approvals.html.twig', [
            'approvals' => $this->approvals->pendingFor($this->owner()),
            'layout' => $this->layout,
            'token' => $this->csrf->getToken(self::TOKEN_ID)->getValue(),
        ]), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        $owner = $this->owner();

        if ('cross-site' === $request->headers->get('Sec-Fetch-Site') || !$this->csrf->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString(self::FIELD)))) {
            throw new BadRequestHttpException('The form expired: load the page again.');
        }

        try {
            match ($request->request->getString('decision')) {
                'approve' => $this->approvals->approve($id, $owner),
                'deny' => $this->approvals->deny($id, $owner),
                default => throw new BadRequestHttpException('The decision is to approve or deny.'),
            };
        } catch (UnknownApproval $unknownApproval) {
            throw new NotFoundHttpException('No such call waits for you.', $unknownApproval);
        }

        return new RedirectResponse($this->urls->generate(self::LIST_ROUTE), Response::HTTP_SEE_OTHER);
    }

    /**
     * @return string the identifier of the account signed in, who owns the tokens
     */
    private function owner(): string
    {
        $token = $this->tokens?->getToken();

        if (!$token instanceof TokenInterface || !$token->getUser() instanceof UserInterface) {
            throw new AccessDeniedException('Sign in to approve the calls of your agents.');
        }

        if ($token->hasAttribute(ApiTokenHandler::TOKEN_ID_ATTRIBUTE) || $token->hasAttribute(AccessTokenAuthenticator::SCOPE_ATTRIBUTE)) {
            throw new AccessDeniedException('An access token cannot approve the calls of an agent.');
        }

        return $this->members instanceof CurrentMember
            ? $this->members->identifier() ?? throw new AccessDeniedException('Sign in to approve the calls of your agents.') : $token->getUserIdentifier();
    }
}
