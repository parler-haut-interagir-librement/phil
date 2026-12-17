<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Http;

use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Exception\VerificationMarksBundleExceptionInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The forms of the verifiers and of the members who speak for an organization: grant a member a mark under one's own
 * name, recognize a member of the organization, revoke a mark one may revoke. The library's policy decides who may: a
 * member it does not trust is refused with 403, and the page never says who else is trusted.
 *
 * A mark granted or revoked speaks for the application, so each form needs a sign-in of the last two hours by default,
 * Symfony's `IS_AUTHENTICATED_RECENTLY` (`security.recent_authentication_lifetime`): a session left open, or a member
 * only remembered by its cookie, is asked to sign in again, by the firewall's entry point when it can, else refused.
 */
final readonly class VerifierController
{
    public const string SHOW = 'phil_verification_marks_verify';

    public const string GRANT = 'phil_verification_marks_grant';

    public const string RECOGNIZE = 'phil_verification_marks_recognize';

    public const string REVOKE = 'phil_verification_marks_verify_revoke';

    /** What a form did, as the page announces it after its redirect. */
    public const array DONE = ['granted', 'recognized', 'revoked'];

    public function __construct(
        private VerificationMarks $marks,
        private Access $access,
        private MarksGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function show(Request $request): Response
    {
        $this->access->member();
        $done = $request->query->getString('done');

        return $this->page(null, \in_array($done, self::DONE, true) ? $done : null);
    }

    public function grant(Request $request): Response
    {
        return $this->post($request, 'granted', function (string $verifier, Request $request): ?Mark {
            $subject = $this->access->named($request->request->getString('member'));

            return $subject instanceof SubjectRef ? $this->marks->grant($verifier, $subject, $request->request->getString('statement')) : null;
        });
    }

    public function recognize(Request $request): Response
    {
        return $this->post($request, 'recognized', function (string $spokesperson, Request $request): ?Mark {
            $subject = $this->access->named($request->request->getString('member'));

            return $subject instanceof SubjectRef
                ? $this->marks->recognizeMember($spokesperson, $subject, SubjectRef::fromKey($request->request->getString('organization')))
                : null;
        });
    }

    public function revoke(Request $request): Response
    {
        return $this->post($request, 'revoked', fn (string $member, Request $request): Mark => $this->marks->revoke(
            $request->request->getString('mark'),
            $request->request->getString('reason'),
            $member,
        ));
    }

    /**
     * @param callable(string, Request): ?Mark $act what the form asks of the library, as the member signed in; null when
     *                                              the member it names is unknown
     */
    private function post(Request $request, string $done, callable $act): Response
    {
        $member = $this->access->member();
        $this->signedInRecently();

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->page(Refusal::untrusted(), null);
        }

        try {
            $mark = $act($member, $request);
        } catch (VerificationMarksExceptionInterface|VerificationMarksBundleExceptionInterface $exception) {
            return $this->page(Refusal::of($exception), null);
        }

        if (!$mark instanceof Mark) {
            return $this->page(Refusal::unknownMember(), null);
        }

        return new RedirectResponse($this->urls->generate(self::SHOW, ['done' => $done]), Response::HTTP_SEE_OTHER);
    }

    /**
     * @throws AccessDeniedException when the member signed in too long ago, carrying the decision whose vote asks the
     *                               firewall for a new sign-in
     */
    private function signedInRecently(): void
    {
        $decision = new AccessDecision();

        if ($this->authorization->isGranted(AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY, null, $decision)) {
            return;
        }

        $denied = new AccessDeniedException('Granting or revoking a mark needs a recent sign-in.');
        $denied->setAttributes(AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY);
        $denied->setAccessDecision($decision);

        throw $denied;
    }

    private function page(?Refusal $refusal, ?string $done): Response
    {
        return $this->pages->render('verify', [
            'refusal' => $refusal,
            'done' => $done,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }
}
