<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Http;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Definition\Assessment;
use Phil\AssessmentBundle\Application\Attempts;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Application\Marking;
use Phil\AssessmentBundle\Application\View\AttemptPresenter;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Infrastructure\Security\AssessmentVoter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The pages of a person's attempts, plain forms that work without JavaScript: the assessment and the attempts left,
 * the attempt with its questions and the time left by the server's clock, and the result once it ended. Each answer is
 * sent with the CSRF token; the expected answers reach the page only once an answer is final.
 */
final readonly class AttemptController
{
    public const string SHOW = 'phil_assessment_show';

    public const string START = 'phil_assessment_start';

    public const string ATTEMPT = 'phil_assessment_attempt';

    public const string ANSWER = 'phil_assessment_answer';

    public const string RESULT = 'phil_assessment_result';

    public function __construct(
        private AssessmentRepository $assessments,
        private Attempts $attempts,
        private Marking $marking,
        private AttemptPresenter $presenter,
        private Access $access,
        private AssessmentGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function show(string $assessment): Response
    {
        return $this->landing($this->assessment($assessment), null, Response::HTTP_OK);
    }

    public function start(Request $request, string $assessment): Response
    {
        $found = $this->assessment($assessment);
        $this->access->deny(AssessmentVoter::TAKE, $found);

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $attempt = $this->attempts->start($found, $this->access->person());
        } catch (AssessmentRefused $assessmentRefused) {
            return $this->landing($found, $assessmentRefused->reason, AssessmentRefused::UNTRUSTED_REQUEST === $assessmentRefused->reason ? Response::HTTP_FORBIDDEN : Response::HTTP_CONFLICT);
        }

        return new RedirectResponse($this->urls->generate(self::ATTEMPT, ['id' => $attempt->id]), Response::HTTP_SEE_OTHER);
    }

    public function attempt(string $id): Response
    {
        $attempt = $this->find($id);
        $this->access->deny(AssessmentVoter::ANSWER, $attempt);

        if ($attempt->isEnded()) {
            return new RedirectResponse($this->urls->generate(self::RESULT, ['id' => $attempt->id]), Response::HTTP_SEE_OTHER);
        }

        return $this->page($attempt, [], Response::HTTP_OK);
    }

    public function answer(Request $request, string $id): Response
    {
        $attempt = $this->find($id);
        $this->access->deny(AssessmentVoter::ANSWER, $attempt);
        $action = $request->request->getString('action');
        $check = 1 === preg_match('/^check:(\d{1,3})$/D', $action, $match) ? (int) $match[1] : null;

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $outcome = $this->attempts->answer($attempt->id, $this->answers($request), $request->request->all('certainty'), $check, 'submit' === $action);
        } catch (AssessmentRefused $assessmentRefused) {
            return $this->page($attempt, [-1 => $assessmentRefused->reason], AssessmentRefused::UNTRUSTED_REQUEST === $assessmentRefused->reason ? Response::HTTP_FORBIDDEN : Response::HTTP_CONFLICT);
        }

        if ($outcome->attempt->isEnded()) {
            return new RedirectResponse($this->urls->generate(self::RESULT, ['id' => $attempt->id]), Response::HTTP_SEE_OTHER);
        }

        if ([] !== $outcome->refused) {
            return $this->page($outcome->attempt, $outcome->refused, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate(self::ATTEMPT, ['id' => $attempt->id]).(null === $check ? '' : '#phil-assessment-q'.$check), Response::HTTP_SEE_OTHER);
    }

    /**
     * The answers by position. A browser sends nothing for a group of checkboxes left unchecked: a question the page
     * named in `shown` and sent no answer for was left empty.
     *
     * @return array<array-key, mixed>
     */
    private function answers(Request $request): array
    {
        $answers = $request->request->all('answers');

        foreach ($request->request->all('shown') as $position) {
            if (\is_string($position) && ctype_digit($position)) {
                $answers[(int) $position] ??= '';
            }
        }

        return $answers;
    }

    public function result(string $id): Response
    {
        $attempt = $this->find($id);
        $this->access->deny(AssessmentVoter::VIEW_RESULTS, $attempt);

        if (!$attempt->isEnded()) {
            return new RedirectResponse($this->urls->generate(self::ATTEMPT, ['id' => $attempt->id]), Response::HTTP_SEE_OTHER);
        }

        $view = $this->presenter->present($attempt, $this->title($attempt), [], $this->marking->grade($attempt));

        return $this->pages->render('@PhilAssessment/result.html.twig', ['view' => $view]);
    }

    private function landing(Assessment $assessment, ?string $refused, int $status): Response
    {
        $this->access->deny(AssessmentVoter::TAKE, $assessment);
        $person = $this->access->person();

        return $this->pages->render('@PhilAssessment/assessment.html.twig', [
            'assessment' => $assessment,
            'attempts' => $this->attempts->of($assessment, $person),
            'attempts_left' => $this->attempts->attemptsLeft($assessment, $person),
            'refused' => $refused,
            'token' => $this->guard->token(),
        ], $status);
    }

    /**
     * @param array<int, string> $refused
     */
    private function page(Attempt $attempt, array $refused, int $status): Response
    {
        return $this->pages->render('@PhilAssessment/attempt.html.twig', [
            'view' => $this->presenter->present($attempt, $this->title($attempt), $refused),
            'refused' => $refused[-1] ?? null,
            'token' => $this->guard->token(),
        ], $status);
    }

    private function assessment(string $id): Assessment
    {
        return $this->assessments->find($id) ?? throw new NotFoundHttpException('No assessment has this identifier.');
    }

    private function find(string $id): Attempt
    {
        return $this->attempts->find($id) ?? throw new NotFoundHttpException('No attempt has this identifier.');
    }

    private function title(Attempt $attempt): string
    {
        return $this->assessments->find($attempt->assessment)->title ?? $attempt->assessment;
    }
}
