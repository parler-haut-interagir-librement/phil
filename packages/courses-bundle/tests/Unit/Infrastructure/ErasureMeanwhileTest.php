<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Infrastructure;

use Closure;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\CoursesBundle\Application\ActivityType\Cmi5Activity;
use Phil\CoursesBundle\Application\Cmi5\Cmi5Launcher;
use Phil\CoursesBundle\Application\Cmi5\Cmi5Satisfaction;
use Phil\CoursesBundle\Application\Cmi5\Cmi5Statements;
use Phil\CoursesBundle\Application\Path\LearningPaths;
use Phil\CoursesBundle\Application\Scorm\ScormRuntime;
use Phil\CoursesBundle\Application\Xapi\XapiStatements;
use Phil\CoursesBundle\Domain\Cmi5\Cmi5Verb;
use Phil\CoursesBundle\Domain\Exception\ActivityUnavailable;
use Phil\CoursesBundle\Domain\Exception\AttemptRefused;
use Phil\CoursesBundle\Domain\Exception\CoursesException;
use Phil\CoursesBundle\Domain\Exception\StatementRefused;
use Phil\CoursesBundle\Domain\Model\Activity;
use Phil\CoursesBundle\Domain\Model\Enrollment;
use Phil\CoursesBundle\Domain\Progress\CompletionRequirement;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalLaunchSessionRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalLearningPathRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalLearningRecordStore;
use Phil\CoursesBundle\Infrastructure\Doctrine\DbalScormAttemptRepository;
use Phil\CoursesBundle\Infrastructure\Doctrine\Rows;
use Phil\CoursesBundle\Infrastructure\Http\Cmi5Controller;
use Phil\CoursesBundle\Infrastructure\Privacy\Cmi5Privacy;
use Phil\CoursesBundle\Infrastructure\Privacy\ScormPrivacy;
use Phil\CoursesBundle\Infrastructure\Xapi\HttpLearningRecordStore;
use Phil\CoursesBundle\Tests\Unit\Fixture\MeanwhileConnection;
use Phil\CoursesBundle\Tests\Unit\Fixture\Statements;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;

/**
 * A learner's records erased while one of their requests runs: nothing of them is written again.
 */
#[CoversClass(Cmi5Launcher::class)]
#[CoversClass(Cmi5Statements::class)]
#[CoversClass(Cmi5Satisfaction::class)]
#[CoversClass(XapiStatements::class)]
#[CoversClass(ScormRuntime::class)]
#[CoversClass(LearningPaths::class)]
#[CoversClass(DbalLearningRecordStore::class)]
#[CoversClass(DbalLaunchSessionRepository::class)]
#[CoversClass(DbalScormAttemptRepository::class)]
#[CoversClass(DbalLearningPathRepository::class)]
#[CoversClass(HttpLearningRecordStore::class)]
#[CoversClass(Cmi5Controller::class)]
#[CoversClass(Rows::class)]
final class ErasureMeanwhileTest extends TestCase
{
    private const string UNIT = 'https://example.org/aus/symbols';

    private const string ERASED = 'The session was erased: nothing more is kept of it.';

    private const string RELAUNCH = "The learner's records were erased while the activity opened: launch it again.";

    private MeanwhileConnection $connection;

    private Store $store;

    #[Override]
    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => MeanwhileConnection::class]);
        self::assertInstanceOf(MeanwhileConnection::class, $connection);
        Store::create($connection);
        $this->connection = $connection;
        $this->store = new Store($connection);
    }

    public function testAStatementOfAnErasedSessionIsRefused(): void
    {
        [$unit, $ada] = $this->activity(Cmi5Activity::NAME, ['au_id' => self::UNIT, 'url' => 'https://content.example.net/symbols/']);
        $this->store->learning->launch($ada, $unit->id);
        $session = $this->store->sessionStore->open($ada->id, $unit->id)[0];
        $context = $this->store->statements->context($session);
        $this->connection->meanwhile = $this->erase(...);

        self::assertSame(self::ERASED, $this->refusal(StatementRefused::class, fn (): array => $this->store->statements->receive($session, (string) json_encode(Statements::of($context, Cmi5Verb::Initialized)))));
        $this->assertNothingKept();

        $session->initialize();
        $this->store->sessionStore->save($session);
        self::assertNull($this->store->sessionStore->find($session->id), 'A session saved late stays erased.');

        $this->store->enrollments->waive($ada, $unit);
        self::assertSame(self::ERASED, $this->refusal(StatementRefused::class, fn () => $this->store->statements->satisfy($context, $ada)));
        self::assertSame([], $this->store->enrollmentStore->satisfactions($ada->id));
    }

    public function testAStatementOfAnXapiLaunchErasedMeanwhileIsRefused(): void
    {
        [$knots, $ada] = $this->activity('xapi', ['activity_id' => 'https://example.org/xapi/knots', 'url' => 'https://units.example.net/knots/']);
        $this->store->learning->launch($ada, $knots->id);
        $session = $this->store->sessionStore->open($ada->id, $knots->id)[0];
        $this->connection->meanwhile = $this->erase(...);

        self::assertSame(self::ERASED, $this->refusal(StatementRefused::class, fn (): array => $this->store->xapi->receive($session, (string) json_encode(['actor' => ['account' => ['homePage' => 'https://learn.example.org/', 'name' => 'ada']], 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'], 'object' => ['id' => 'https://example.org/xapi/knots']]))));
        $this->assertNothingKept();
    }

    public function testAStateDocumentOfAnErasedSessionIsRefused(): void
    {
        [$unit, $ada] = $this->activity(Cmi5Activity::NAME, ['au_id' => self::UNIT, 'url' => 'https://content.example.net/symbols/']);
        $remote = new HttpLearningRecordStore(new SafeHttpClient(new MockHttpClient()), 'https://lrs.example.com/', $this->store->lrs);

        foreach ([$this->store->lrs, $remote] as $records) {
            foreach (['bookmark' => null, 'suspend' => '{"page":1}'] as $stateId => $kept) {
                $this->store->learning->launch($ada, $unit->id);
                $session = $this->store->sessionStore->open($ada->id, $unit->id)[0];
                $session->fetch();
                $this->store->sessionStore->save($session);
                $activity = $this->store->statements->context($session)->activityIri;

                if (null !== $kept) {
                    $records->saveState($activity, $ada->registration, $stateId, $kept, $session->id->value);
                    self::assertSame($kept, $records->state($activity, $ada->registration, $stateId));
                }

                $request = Request::create('/cmi5/xapi/activities/state?'.http_build_query(['activityId' => $activity, 'registration' => $ada->registration, 'stateId' => $stateId, 'agent' => json_encode(['account' => ['homePage' => 'https://learn.example.org/', 'name' => 'ada']])]), 'PUT', server: ['HTTP_AUTHORIZATION' => 'Basic '.$this->store->tokens->token($session->id), 'HTTP_X_EXPERIENCE_API_VERSION' => '1.0.3'], content: '{"page":2}');
                $this->connection->meanwhile = $this->erase(...);
                $response = new Cmi5Controller($this->store->tokens, $this->store->statements, $records)->state($request);

                self::assertSame([403, json_encode(['error' => self::ERASED])], [$response->getStatusCode(), $response->getContent()], $stateId);
                $this->assertNothingKept();
            }
        }
    }

    public function testALaunchWhoseSessionIsErasedMeanwhileIsAskedForAgain(): void
    {
        [$unit, $ada] = $this->activity(Cmi5Activity::NAME, ['au_id' => self::UNIT, 'url' => 'https://content.example.net/symbols/']);

        foreach (['the session it opens' => 1, 'the session it abandons' => 0] as $session => $after) {
            $this->connection->after = $after;
            $this->connection->meanwhile = $this->erase(...);

            self::assertSame(self::RELAUNCH, $this->refusal(ActivityUnavailable::class, fn (): mixed => $this->store->learning->launch($ada, $unit->id)), $session);
            $this->assertNothingKept();

            $this->store->learning->launch($ada, $unit->id);
            self::assertCount(1, $this->store->sessionStore->open($ada->id, $unit->id), 'The learner stays enrolled.');
        }
    }

    public function testAnAttemptErasedMeanwhileIsNotWrittenAgain(): void
    {
        [$sco, $ada] = $this->activity('scorm', ['path' => 'a.html', 'scorm_version' => 'scorm12']);

        foreach ([false, true] as $finish) {
            $launch = $this->store->scorm->launch($sco, $ada);
            $this->connection->meanwhile = $this->erase(...);

            self::assertSame('The attempt was erased: nothing more is kept of it.', $this->refusal(AttemptRefused::class, fn (): mixed => $this->store->scorm->commit($launch->token, ['cmi.core.lesson_location' => '2'], $finish)));
            $this->assertNothingKept();
        }

        $launch = $this->store->scorm->launch($sco, $ada);
        $this->store->scorm->commit($launch->token, ['cmi.core.exit' => 'suspend'], true);
        $this->connection->meanwhile = $this->erase(...);

        self::assertSame(self::RELAUNCH, $this->refusal(ActivityUnavailable::class, fn (): mixed => $this->store->scorm->launch($sco, $ada)));
        $this->assertNothingKept();
        self::assertSame(1, $this->store->scorm->launch($sco, $ada)->number, 'The learner stays enrolled.');
    }

    public function testAnEnrollmentInAPathErasedMeanwhileStaysErased(): void
    {
        $path = $this->store->paths->create('Rigging');
        $enrollment = $this->store->paths->enroll($path->id, LearnerId::of('ada'));
        $eve = $this->store->paths->enroll($path->id, LearnerId::of('eve'));
        $this->store->pathStore->removeEnrollmentsOf(LearnerId::of('ada'));

        self::assertTrue($enrollment->complete($this->store->clock->now()));
        $this->store->pathStore->saveEnrollment($enrollment);

        self::assertNull($this->store->pathStore->enrollment($enrollment->id));
        self::assertNull($this->store->pathStore->enrollment($eve->id)?->completedAt);
    }

    /**
     * @param array<string, bool|float|int|string> $settings
     *
     * @return array{Activity, Enrollment}
     */
    private function activity(string $type, array $settings): array
    {
        $course = $this->store->courses->create('Navigation');
        $activity = $this->store->courses->addActivity($this->store->courses->addModule($course->id, 'M')->id, 'Symbols', $type, $settings, CompletionRequirement::Completed);

        return [$activity, $this->store->enrollments->enroll($course->id, LearnerId::of('ada'))];
    }

    private function erase(): void
    {
        $ada = DataSubject::fromString('ada');
        new Cmi5Privacy($this->store->enrollmentStore, $this->store->sessionStore, $this->store->lrs, $this->store->lrs)->erase($ada);
        new ScormPrivacy($this->store->enrollmentStore, $this->store->attemptStore)->erase($ada);
    }

    private function assertNothingKept(): void
    {
        foreach ([CourseTables::SESSION, CourseTables::STATEMENT, CourseTables::STATE, CourseTables::SCORM_ATTEMPT, CourseTables::SCORM_DATA] as $table) {
            self::assertSame(0, Store::count($this->connection, 'SELECT COUNT(*) FROM '.$table), $table);
        }
    }

    /**
     * @param class-string<CoursesException> $expected
     * @param Closure(): mixed               $request
     */
    private function refusal(string $expected, Closure $request): string
    {
        try {
            $request();
        } catch (CoursesException $coursesException) {
            self::assertInstanceOf($expected, $coursesException);

            return $coursesException->getMessage();
        }

        self::fail('The request wrote the records again.');
    }
}
