<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Http;

use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Import\QuestionImportProfile;
use Phil\AssessmentBundle\Application\BankAdministration;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Domain\Repository\QuestionBankRepository;
use Phil\AssessmentBundle\Infrastructure\Security\AssessmentVoter;
use Phil\ImportWizard\Exception\ImportWizardException;
use Phil\ImportWizard\Output\RejectedRowsFile;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The administration of the bank, for its managers: the latest version of each question and the assessments, every
 * version of a question, a document of the exchange format imported, a CSV file of questions previewed then imported,
 * and the accommodations of an assessment's people.
 */
final readonly class BankController
{
    public const string INDEX = 'phil_assessment_bank';

    public const string QUESTION = 'phil_assessment_bank_question';

    public const string ASSESSMENT = 'phil_assessment_bank_assessment';

    public const string IMPORT = 'phil_assessment_bank_import';

    public const string CONFIRM = 'phil_assessment_bank_confirm';

    public const string ACCOMMODATION = 'phil_assessment_bank_accommodation';

    public function __construct(
        private QuestionBankRepository $questions,
        private AssessmentRepository $assessments,
        private BankAdministration $administration,
        private Access $access,
        private AssessmentGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);
        $page = max(1, $request->query->getInt('page', 1));

        return $this->pages->render('@PhilAssessment/admin/index.html.twig', [
            'questions' => $this->questions->latestOfEach(100, ($page - 1) * 100),
            'assessments' => $this->assessments->all(),
            'page' => $page,
            'token' => $this->guard->token(),
        ]);
    }

    public function question(string $id): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);
        $versions = $this->questions->versions($id);

        if ([] === $versions) {
            throw new NotFoundHttpException('No question has this identifier.');
        }

        return $this->pages->render('@PhilAssessment/admin/question.html.twig', ['versions' => $versions]);
    }

    public function assessment(string $id, ?string $refused = null, int $status = Response::HTTP_OK): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);
        $assessment = $this->assessments->find($id) ?? throw new NotFoundHttpException('No assessment has this identifier.');

        return $this->pages->render('@PhilAssessment/admin/assessment.html.twig', [
            'assessment' => $assessment,
            'accommodations' => $this->assessments->accommodations($assessment->id),
            'refused' => $refused,
            'token' => $this->guard->token(),
        ], $status);
    }

    public function import(Request $request): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);

        // A body over PHP's post_max_size arrives without its fields and its files: refused for its size, not its token.
        if (0 === $request->request->count() && 0 === $request->files->count() && $request->server->getInt('CONTENT_LENGTH') > 0) {
            return $this->failed(AssessmentRefused::FILE_TOO_LARGE, Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $file = $request->files->get('file');
            $csv = $file instanceof UploadedFile ? $this->upload($file) : $request->request->getString('csv');

            if ('' !== trim($csv)) {
                return $this->pages->render('@PhilAssessment/admin/preview.html.twig', ['plan' => $this->administration->plan($csv), 'csv' => $csv, 'token' => $this->guard->token()]);
            }

            $report = $this->administration->importDocument($request->request->getString('document'));
        } catch (AssessmentRefused $assessmentRefused) {
            return $this->failed($assessmentRefused->reason, $this->status($assessmentRefused->reason));
        } catch (InvalidDocument|ImportWizardException $invalid) {
            return $this->failed($invalid->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->render('@PhilAssessment/admin/imported.html.twig', ['report' => $report, 'result' => null, 'rejected' => null]);
    }

    public function confirm(Request $request): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);
        $csv = $request->request->getString('csv');

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $result = $this->administration->import($csv, $request->request->getString('fingerprint'));
        } catch (AssessmentRefused $assessmentRefused) {
            return $this->failed($assessmentRefused->reason, $this->status($assessmentRefused->reason));
        } catch (ImportWizardException $importWizardException) {
            return $this->failed($importWizardException->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->render('@PhilAssessment/admin/imported.html.twig', [
            'report' => null,
            'result' => $result,
            'rejected' => [] === $result->rejections ? null : RejectedRowsFile::csv($this->administration->plan($csv), $result->rejections),
        ]);
    }

    public function accommodation(Request $request, string $id): Response
    {
        $this->access->deny(AssessmentVoter::MANAGE);
        $assessment = $this->assessments->find($id) ?? throw new NotFoundHttpException('No assessment has this identifier.');

        try {
            $this->guard->assertTrusted($request->request->getString('_token'));
            $this->assessments->saveAccommodation($assessment->id, new Accommodation(trim($request->request->getString('person')), min(max($request->request->getInt('extra_minutes'), -1), 100_000) * 60, $request->request->getInt('extra_tries')));
        } catch (AssessmentRefused $assessmentRefused) {
            return $this->assessment($assessment->id, $assessmentRefused->reason, Response::HTTP_FORBIDDEN);
        } catch (InvalidQuestion $invalidQuestion) {
            return $this->assessment($assessment->id, $invalidQuestion->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate(self::ASSESSMENT, ['id' => $assessment->id]), Response::HTTP_SEE_OTHER);
    }

    /**
     * The text of a CSV file sent, refused before it is read when it did not arrive whole or is too large.
     *
     * @throws AssessmentRefused when the file is incomplete or larger than a file of questions
     */
    private function upload(UploadedFile $file): string
    {
        return match ($file->getError()) {
            \UPLOAD_ERR_OK => $file->getSize() > QuestionImportProfile::MAX_BYTES ? throw new AssessmentRefused(AssessmentRefused::FILE_TOO_LARGE) : $this->administration->readFile($file->getPathname()),
            \UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE => throw new AssessmentRefused(AssessmentRefused::FILE_TOO_LARGE),
            default => throw new AssessmentRefused(AssessmentRefused::FILE_INCOMPLETE),
        };
    }

    private function status(string $reason): int
    {
        return match ($reason) {
            AssessmentRefused::UNTRUSTED_REQUEST => Response::HTTP_FORBIDDEN,
            AssessmentRefused::FILE_TOO_LARGE => Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
            AssessmentRefused::FILE_INCOMPLETE => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => Response::HTTP_CONFLICT,
        };
    }

    private function failed(string $error, int $status): Response
    {
        return $this->pages->render('@PhilAssessment/admin/imported.html.twig', [
            'report' => null,
            'result' => null,
            'rejected' => null,
            'error' => $error,
            'megabytes' => intdiv(QuestionImportProfile::MAX_BYTES, 1024 * 1024),
        ], $status);
    }
}
