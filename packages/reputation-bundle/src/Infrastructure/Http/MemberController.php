<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Infrastructure\Http;

use Phil\Reputation\Exception\ReputationExceptionInterface;
use Phil\Reputation\Identifier;
use Phil\Reputation\ReputationRules;
use Phil\ReputationBundle\Application\Contract\CurrentMemberInterface;
use Phil\ReputationBundle\Application\Histories;
use Phil\ReputationBundle\Application\Recognitions;
use Phil\ReputationBundle\Application\Standings;
use Phil\ReputationBundle\Infrastructure\Security\ReputationVoter;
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
 * A member's reputation for the moderators, with the form that corrects it: points up or down, and the reason the member
 * will read. The "not helpful" signals stay with the member and are not shown here.
 *
 * The form is checked against the CSRF token `phil_reputation` and refused when the browser says it came from another
 * site; the page answers with a redirection to itself (303), or again with the errors (422).
 */
final readonly class MemberController
{
    public const string ROUTE = 'phil_reputation_member';

    public const string TOKEN_ID = 'phil_reputation';

    public function __construct(
        private Recognitions $recognitions,
        private Standings $standings,
        private Histories $histories,
        private CurrentMemberInterface $current,
        private AuthorizationCheckerInterface $access,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
        private int $lines,
    ) {
    }

    public function __invoke(Request $request, string $member): Response
    {
        $reader = $this->current->current();

        if (null === $reader || !$this->access->isGranted(ReputationVoter::REVIEW)) {
            throw new AccessDeniedException('Only a moderator of the reputation reads that of a member.');
        }

        try {
            Identifier::member($member);
        } catch (ReputationExceptionInterface) {
            throw new NotFoundHttpException('No such member.');
        }

        $mayCorrect = $this->access->isGranted(ReputationVoter::CORRECT, $member);
        $errors = [];

        if ($request->isMethod('POST')) {
            if (!$mayCorrect) {
                throw new AccessDeniedException('You may not correct this reputation.');
            }

            if ('cross-site' === $request->headers->get('Sec-Fetch-Site') || !$this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString('_token')))) {
                throw new BadRequestHttpException('The form expired: load the page again.');
            }

            $points = $this->points($request->request->getString('points'));
            $reason = $this->reason($request->request->getString('reason'));

            if (null !== $points && null !== $reason) {
                $this->recognitions->correct($member, $points, $reader, $reason);

                return new RedirectResponse($this->urls->generate(self::ROUTE, ['member' => $member]), Response::HTTP_SEE_OTHER);
            }

            $errors = array_keys(array_filter(['points' => null === $points, 'reason' => null === $reason]));
        }

        return new Response($this->twig->render('@PhilReputation/member.html.twig', [
            'layout' => $this->layout,
            'member' => $member,
            'standing' => $this->standings->of($member),
            'history' => $this->histories->of($member, $reader, $this->lines),
            'may_correct' => $mayCorrect,
            'token' => $mayCorrect ? $this->tokens->getToken(self::TOKEN_ID)->getValue() : null,
            'errors' => $errors,
            'points' => $request->request->getString('points'),
            'reason' => $request->request->getString('reason'),
            'max_points' => ReputationRules::MAX_CORRECTION,
            'max_reason' => Identifier::MAX_REASON_LENGTH,
        ]), [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'no-store']);
    }

    /**
     * The points typed, a minus sign being also the one a word processor writes; null when they are refused.
     */
    private function points(string $typed): ?int
    {
        $typed = str_replace("\u{2212}", '-', trim($typed));

        if (1 !== preg_match('/^[+-]?\d{1,6}$/D', $typed)) {
            return null;
        }

        $points = (int) $typed;

        return 0 === $points || abs($points) > ReputationRules::MAX_CORRECTION ? null : $points;
    }

    private function reason(string $typed): ?string
    {
        // A browser counts a line break as one character and sends two.
        $typed = trim(str_replace("\r\n", "\n", $typed));

        // PostgreSQL stores no NUL byte, and no keyboard types the other control characters.
        if (1 === preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $typed)) {
            return null;
        }

        try {
            return Identifier::reason($typed);
        } catch (ReputationExceptionInterface) {
            return null;
        }
    }
}
