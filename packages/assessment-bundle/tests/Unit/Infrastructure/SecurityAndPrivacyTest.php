<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Infrastructure;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Format\AttemptFormat;
use Phil\AssessmentBundle\Application\Exception\AssessmentRefused;
use Phil\AssessmentBundle\Infrastructure\Http\Access;
use Phil\AssessmentBundle\Infrastructure\Http\AssessmentGuard;
use Phil\AssessmentBundle\Infrastructure\Privacy\AssessmentPrivacy;
use Phil\AssessmentBundle\Infrastructure\Security\AssessmentVoter;
use Phil\AssessmentBundle\Infrastructure\Security\TokenCurrentPerson;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SensitiveParameter;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;
use Symfony\Component\Security\Csrf\TokenStorage\NativeSessionTokenStorage;

#[CoversClass(AssessmentVoter::class)]
#[CoversClass(TokenCurrentPerson::class)]
#[CoversClass(AssessmentPrivacy::class)]
#[CoversClass(AssessmentGuard::class)]
#[CoversClass(Access::class)]
final class SecurityAndPrivacyTest extends TestCase
{
    public function testWhoMayDoWhat(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertInstanceOf(Assessment::class, $quiz);
        $attempt = $stage->service->start($quiz, 'ada');
        $ended = $attempt->end(EndReason::Submitted, $stage->clock->now());
        $voter = $this->voter(null);
        $ada = $this->token('ada', ['ROLE_USER']);
        $bob = $this->token('bob', ['ROLE_USER']);
        $grace = $this->token('grace', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($ada, $quiz, [AssessmentVoter::TAKE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), $quiz, [AssessmentVoter::TAKE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($ada, $attempt, [AssessmentVoter::TAKE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($ada, $attempt, [AssessmentVoter::ANSWER]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($bob, $attempt, [AssessmentVoter::ANSWER]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($grace, $attempt, [AssessmentVoter::ANSWER]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($ada, $quiz, [AssessmentVoter::ANSWER]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($ada, $attempt, [AssessmentVoter::VIEW_RESULTS]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($ada, $ended, [AssessmentVoter::VIEW_RESULTS]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($bob, $ended, [AssessmentVoter::VIEW_RESULTS]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($grace, $attempt, [AssessmentVoter::VIEW_RESULTS]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($grace, $quiz, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($grace, null, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($ada, $quiz, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($grace, $attempt, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('gus', ['ROLE_ASSESSMENT_GRADER']), $quiz, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token('mo', ['ROLE_ASSESSMENT_MANAGER']), $quiz, [AssessmentVoter::GRADE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($grace, null, [AssessmentVoter::MANAGE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($ada, null, [AssessmentVoter::MANAGE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($ada, null, ['ROLE_USER']));

        $restricted = $this->voter('ROLE_LEARNER');
        self::assertSame(VoterInterface::ACCESS_DENIED, $restricted->vote($ada, $quiz, [AssessmentVoter::TAKE]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $restricted->vote($this->token('cy', ['ROLE_LEARNER']), $quiz, [AssessmentVoter::TAKE]));
    }

    public function testThePersonSignedIn(): void
    {
        $tokens = new TokenStorage();
        $person = new TokenCurrentPerson($tokens);

        self::assertNull($person->current());

        $tokens->setToken(new NullToken());
        self::assertNull($person->current());

        $tokens->setToken($this->token('ada', []));
        self::assertSame('ada', $person->current());
    }

    public function testThePagesCheckTheVoterAndThePerson(): void
    {
        $authorization = new class implements AuthorizationCheckerInterface {
            public function isGranted(mixed $attribute, mixed $subject = null, mixed $accessDecision = null): bool
            {
                return AssessmentVoter::TAKE === $attribute;
            }
        };
        $tokens = new TokenStorage();
        $access = new Access($authorization, new TokenCurrentPerson($tokens));

        self::assertTrue($access->isGranted(AssessmentVoter::TAKE));
        self::assertFalse($access->isGranted(AssessmentVoter::MANAGE));
        $access->deny(AssessmentVoter::TAKE);

        try {
            $access->deny(AssessmentVoter::MANAGE, 'subject');
            self::fail('Denied.');
        } catch (AccessDeniedException $accessDeniedException) {
            self::assertSame([AssessmentVoter::MANAGE], $accessDeniedException->getAttributes());
            self::assertSame('subject', $accessDeniedException->getSubject());
        }

        $tokens->setToken($this->token('ada', []));
        self::assertSame('ada', $access->person());

        $tokens->setToken(null);
        $this->expectException(AccessDeniedException::class);

        $access->person();
    }

    public function testTheFormsCarryTheBundlesToken(): void
    {
        $guard = new AssessmentGuard(new CsrfTokenManager(storage: new class extends NativeSessionTokenStorage {
            /** @var array<string, string> */
            private array $tokens = [];

            public function getToken(string $tokenId): string
            {
                return $this->tokens[$tokenId] ?? throw new TokenNotFoundException();
            }

            public function setToken(string $tokenId, #[SensitiveParameter] string $token): void
            {
                $this->tokens[$tokenId] = $token;
            }

            public function hasToken(string $tokenId): bool
            {
                return isset($this->tokens[$tokenId]);
            }

            public function removeToken(string $tokenId): ?string
            {
                $token = $this->tokens[$tokenId] ?? null;
                unset($this->tokens[$tokenId]);

                return $token;
            }
        }));
        $guard->assertTrusted($guard->token());

        $this->expectExceptionObject(new AssessmentRefused(AssessmentRefused::UNTRUSTED_REQUEST));

        $guard->assertTrusted('forged');
    }

    public function testAPersonsAttemptsAreExportedAndErased(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertInstanceOf(Assessment::class, $quiz);
        $stage->assessments->saveAccommodation('quiz', new Accommodation('ada', 60));
        $attempt = $stage->service->start($quiz, 'ada');
        $stage->service->answer($attempt->id, ['paris'], [], null, false);
        $stage->service->start($quiz, 'bob');

        $privacy = new AssessmentPrivacy($stage->attempts, $stage->assessments);

        self::assertSame('assessment', $privacy->module()->value);

        $export = $privacy->export(DataSubject::fromString('ada'));
        $stored = $stage->attempts->find($attempt->id);
        self::assertNotNull($stored);
        self::assertSame([AttemptFormat::toArray($stored->attempt)], $export['attempts'] ?? null);
        self::assertSame(['paris'], $stored->attempt->items[0]->lastTry()?->answer->value);
        self::assertSame([['assessment' => 'quiz', 'person' => 'ada', 'extra_seconds' => 60, 'extra_tries' => 0]], $export['accommodations'] ?? null);
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));

        $report = $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame('assessment', $report->module->value);
        self::assertSame(['phil_assessment_attempts' => ErasureEffect::Deleted, 'phil_assessment_accommodations' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertCount(1, $stage->attempts->ofPerson('bob'));
        self::assertInstanceOf(Attempt::class, $stage->attempts->ofPerson('bob')[0]);
    }

    private function voter(?string $takeRole): AssessmentVoter
    {
        $decisions = new class implements AccessDecisionManagerInterface {
            /**
             * @param array<mixed> $attributes
             */
            public function decide(TokenInterface $token, array $attributes, mixed $object = null, mixed $accessDecision = null, bool $allowMultipleAttributes = false): bool
            {
                return \in_array($attributes[0] ?? null, $token->getRoleNames(), true);
            }
        };

        return new AssessmentVoter($decisions, $takeRole, 'ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER');
    }

    /**
     * @param list<string> $roles
     */
    private function token(string $person, array $roles): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new InMemoryUser($person, null, $roles), 'main', $roles);
    }
}
