<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Rules\Limits;
use Phil\RulesBundle\Application\RuleBook;
use Phil\RulesBundle\Application\ScopeFacts;
use Phil\RulesBundle\Domain\Model\NamedRule;
use Phil\RulesBundle\Infrastructure\Security\RuleVoter;
use Phil\RulesBundle\Tests\Fixtures\InMemoryNamedRules;
use Phil\RulesBundle\Tests\Fixtures\RecordingFacts;
use Phil\RulesBundle\Tests\Fixtures\Rules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(RuleVoter::class)]
final class RuleVoterTest extends TestCase
{
    private InMemoryNamedRules $store;

    private RecordingFacts $facts;

    protected function setUp(): void
    {
        $this->store = new InMemoryNamedRules();
        $this->facts = new RecordingFacts();
    }

    public function testTheAttributeOfARule(): void
    {
        $voter = $this->voter();

        self::assertSame('rule:intro', RuleVoter::attribute('intro'));
        self::assertTrue($voter->supportsAttribute('rule:intro'));
        self::assertTrue($voter->supportsAttribute('rule:x'));
        self::assertFalse($voter->supportsAttribute('rule:'));
        self::assertFalse($voter->supportsAttribute('ROLE_ADMIN'));
        self::assertFalse($voter->supportsAttribute('my-rule:intro'));
        self::assertTrue($voter->supportsType(stdClass::class));
        self::assertTrue($voter->supportsType('null'));
    }

    public function testOtherAttributesAreLeftToOtherVoters(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($this->token(), null, ['ROLE_ADMIN']));
    }

    public function testARuleThatHoldsGrants(): void
    {
        $course = new stdClass();
        $voter = $this->voter(['completed_lessons' => ['intro'], 'role' => 'student']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token(), $course, ['rule:intro']));
        self::assertSame([['course.access', $course, 'ada']], $this->facts->asked);
    }

    public function testARuleThatFailsRefusesWithTheReasonCodes(): void
    {
        $vote = new Vote();
        $voter = $this->voter(['completed_lessons' => [], 'role' => 'guest']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token(), null, ['rule:intro'], $vote));
        self::assertSame(['Rule "intro": failed (lesson.not-completed).'], $vote->reasons);
    }

    public function testEveryDecisiveLeafIsNamedOnce(): void
    {
        $this->store->put(NamedRule::define('either', 'course.access', null, '{"version":1,"condition":{"any":[{"type":"lesson.completed","operands":{"lesson":"a"}},{"type":"lesson.completed","operands":{"lesson":"b"}},{"type":"fact.equals","operands":{"fact":"role","value":"teacher"}}]}}', 'x', new DateTimeImmutable()));
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter(['role' => 'guest'])->vote($this->token(), null, ['rule:either'], $vote));
        self::assertSame(['Rule "either": failed (lesson.not-completed, fact.different).'], $vote->reasons);
    }

    public function testNobodySignedInIsAskedAsNull(): void
    {
        $this->voter(['role' => 'guest'])->vote(new NullToken(), null, ['rule:intro']);

        self::assertNull($this->facts->asked[0][2]);
    }

    public function testAnUnknownRuleRefuses(): void
    {
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($this->token(), null, ['rule:missing'], $vote));
        self::assertSame(['Rule "missing": not evaluated (UnknownRule).'], $vote->reasons);
    }

    public function testAnUnknownRuleRefusesWithoutAVoteToCarryTheReason(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($this->token(), null, ['rule:missing']));
    }

    public function testABoundPassedRefuses(): void
    {
        $book = new RuleBook($this->store, Rules::scopes(new Limits(maxEvaluations: 1)), new MockClock());
        $book->define('intro', 'course.access', Rules::PREREQUISITES);

        $vote = new Vote();
        $voter = new RuleVoter($book, new ScopeFacts([new RecordingFacts(['completed_lessons' => ['intro'], 'role' => 'student'])]));

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token(), null, ['rule:intro'], $vote));
        self::assertSame(['Rule "intro": not evaluated (LimitExceeded).'], $vote->reasons);
    }

    /**
     * @param array<string, mixed> $facts
     */
    private function voter(array $facts = []): RuleVoter
    {
        $book = new RuleBook($this->store, Rules::scopes(), new MockClock());

        if (!$this->store->get('intro') instanceof NamedRule) {
            $book->define('intro', 'course.access', Rules::PREREQUISITES);
        }

        $this->facts = new RecordingFacts($facts);

        return new RuleVoter($book, new ScopeFacts([$this->facts]));
    }

    private function token(): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new InMemoryUser('ada', null, ['ROLE_USER']), 'main', ['ROLE_USER']);
    }
}
