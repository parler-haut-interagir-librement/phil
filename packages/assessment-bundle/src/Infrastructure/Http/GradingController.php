<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Http;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Exception\AttemptRefused;
use Phil\Assessment\Interaction\EssayInteraction;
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
 * The markers' pages: the ended attempts of an assessment with their results and the statistics of its questions, and
 * an attempt whose essays a marker gives their marks and comments, with the guidance the person who answered never sees.
 */
final readonly class GradingController
{
    public const string INDEX = 'phil_assessment_grading';

    public const string ATTEMPT = 'phil_assessment_grading_attempt';

    public const string MARK = 'phil_assessment_grading_mark';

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

    public function index(string $assessment): Response
    {
        $found = $this->assessments->find($assessment) ?? throw new NotFoundHttpException('No assessment has this identifier.');
        $this->access->deny(AssessmentVoter::GRADE, $found);
        $ended = $this->marking->ended($found);

        return $this->pages->render('@PhilAssessment/grading/index.html.twig', [
            'assessment' => $found,
            'ended' => $ended,
            'statistics' => $this->marking->statistics($ended),
        ]);
    }

    public function attempt(string $id): Response
    {
        return $this->page($this->find($id), null, Response::HTTP_OK);
    }

    public function mark(Request $request, string $id): Response
    {
        $attempt = $this->find($id);

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $this->marking->mark($attempt->id, $request->request->getInt('position', -1), $request->request->getString('mark'), $request->request->getString('comment'), $this->access->person());
        } catch (AttemptRefused|AssessmentRefused $refused) {
            return $this->page($attempt, $refused->reason, AssessmentRefused::UNTRUSTED_REQUEST === $refused->reason ? Response::HTTP_FORBIDDEN : Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate(self::ATTEMPT, ['id' => $attempt->id]), Response::HTTP_SEE_OTHER);
    }

    private function page(Attempt $attempt, ?string $refused, int $status): Response
    {
        $title = $this->assessments->find($attempt->assessment)->title ?? $attempt->assessment;
        $guidance = [];

        foreach (array_keys($attempt->items) as $position) {
            $interaction = $this->attempts->question($attempt, $position)->interaction;

            if ($interaction instanceof EssayInteraction) {
                $guidance[$position] = $interaction->guidance;
            }
        }

        return $this->pages->render('@PhilAssessment/grading/attempt.html.twig', [
            'view' => $this->presenter->present($attempt, $title, [], $this->marking->grade($attempt)),
            'guidance' => $guidance,
            'refused' => $refused,
            'token' => $this->guard->token(),
        ], $status);
    }

    private function find(string $id): Attempt
    {
        $attempt = $this->attempts->find($id) ?? throw new NotFoundHttpException('No attempt has this identifier.');
        $this->access->deny(AssessmentVoter::GRADE, $this->assessments->find($attempt->assessment));

        return $attempt;
    }
}
