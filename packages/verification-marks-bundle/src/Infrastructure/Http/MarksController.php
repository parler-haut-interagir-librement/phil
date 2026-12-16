<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Http;

use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\Exception\InvalidMark;
use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface;
use Phil\VerificationMarksBundle\Application\Exception\VerificationMarksBundleExceptionInterface;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The marks of the member signed in, plain forms that work without JavaScript: the marks they hold, a site to confirm by
 * its link back, a domain to prove by a TXT record or a file, the account to declare automated, and a mark to take off.
 * A mark of another subject answers 404, as one that does not exist.
 */
final readonly class MarksController
{
    public const string INDEX = 'phil_verification_marks_index';

    public const string LINK = 'phil_verification_marks_link';

    public const string DOMAIN = 'phil_verification_marks_domain';

    public const string DOMAIN_SHOW = 'phil_verification_marks_domain_show';

    public const string DOMAIN_CONFIRM = 'phil_verification_marks_domain_confirm';

    public const string AUTOMATED = 'phil_verification_marks_automated';

    public const string REVOKE = 'phil_verification_marks_revoke';

    /** The reason kept on a mark its own subject takes off without giving one. */
    public const string TAKEN_OFF = 'Taken off by its subject.';

    public function __construct(
        private VerificationMarks $marks,
        private ProofChecks $checks,
        private ?ProfileAddressesInterface $profiles,
        private Access $access,
        private MarksGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function index(): Response
    {
        return $this->page($this->access->subject(), null);
    }

    public function link(Request $request): Response
    {
        $subject = $this->access->subject();
        $profile = $this->profiles?->of($subject) ?? throw new NotFoundHttpException();

        return $this->post($request, $subject, fn (): Mark => $this->checks->confirmLink($subject, $profile, $request->request->getString('site')));
    }

    public function domain(Request $request): Response
    {
        $subject = $this->access->subject();

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->page($subject, Refusal::untrusted());
        }

        try {
            $challenge = $this->marks->startDomainProof($subject, $request->request->getString('domain'));
        } catch (VerificationMarksExceptionInterface $verificationMarksException) {
            return $this->page($subject, Refusal::of($verificationMarksException));
        }

        return $this->redirect(self::DOMAIN_SHOW, ['domain' => $challenge->proof->domain]);
    }

    public function showDomain(string $domain): Response
    {
        $subject = $this->access->subject();

        return $this->domainPage($this->challenge($subject, $domain), null);
    }

    public function confirmDomain(Request $request, string $domain): Response
    {
        $subject = $this->access->subject();
        $challenge = $this->challenge($subject, $domain);

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->domainPage($challenge, Refusal::untrusted());
        }

        try {
            $this->checks->confirmDomain($subject, $challenge->proof->domain);
        } catch (VerificationMarksExceptionInterface|VerificationMarksBundleExceptionInterface $exception) {
            return $this->domainPage($challenge, Refusal::of($exception));
        }

        return $this->redirect(self::INDEX);
    }

    public function automated(Request $request): Response
    {
        $subject = $this->access->subject();

        return $this->post($request, $subject, fn (): Mark => $this->marks->declareAutomated($subject));
    }

    public function revoke(Request $request, string $mark): Response
    {
        $subject = $this->access->subject();
        $found = $this->own($subject, $mark);
        $reason = trim($request->request->getString('reason'));

        return $this->post($request, $subject, fn (): Mark => $this->marks->revoke($found->id, '' === $reason ? self::TAKEN_OFF : $reason));
    }

    /**
     * @param callable(): Mark $act what the form asks of the library
     */
    private function post(Request $request, SubjectRef $subject, callable $act): Response
    {
        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->page($subject, Refusal::untrusted());
        }

        try {
            $act();
        } catch (VerificationMarksExceptionInterface|VerificationMarksBundleExceptionInterface $exception) {
            return $this->page($subject, Refusal::of($exception));
        }

        return $this->redirect(self::INDEX);
    }

    /**
     * The standing mark of the subject.
     *
     * @throws NotFoundHttpException when it is another's, revoked, or no mark at all
     */
    private function own(SubjectRef $subject, string $mark): Mark
    {
        try {
            $found = $this->marks->mark($mark);
        } catch (VerificationMarksExceptionInterface) {
            throw new NotFoundHttpException();
        }

        if (!$found->subject->equals($subject) || !$found->isStanding()) {
            throw new NotFoundHttpException();
        }

        return $found;
    }

    /**
     * The challenge of the domain waiting for the subject's proof.
     *
     * @throws NotFoundHttpException when none waits, or it expired
     */
    private function challenge(SubjectRef $subject, string $domain): DomainChallenge
    {
        try {
            $challenge = $this->checks->pendingChallenge($subject, $domain);
        } catch (InvalidMark) {
            $challenge = null;
        }

        // Only the ASCII form has a page, so that one domain has one address.
        if (!$challenge instanceof DomainChallenge || $challenge->proof->domain !== $domain) {
            throw new NotFoundHttpException();
        }

        return $challenge;
    }

    private function page(SubjectRef $subject, ?Refusal $refusal): Response
    {
        return $this->pages->render('index', [
            'marks' => $this->marks->marksOf($subject),
            'can_link' => null !== $this->profiles?->of($subject),
            'automated' => $this->marks->has($subject, Kind::Automated),
            'refusal' => $refusal,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }

    private function domainPage(DomainChallenge $challenge, ?Refusal $refusal): Response
    {
        return $this->pages->render('domain', [
            'challenge' => $challenge,
            'refusal' => $refusal,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER);
    }
}
