<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Tests\Unit\Application;

use Override;
use Phil\AccessBundle\Application\AuthZenEvaluation;
use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\AccessBundle\Domain\Status\Visibility;
use Phil\AccessBundle\Domain\ValueObject\MemberId;
use Phil\AccessBundle\Tests\Fixtures\Page;
use Phil\AccessBundle\Tests\Fixtures\Stage;
use Phil\Resource\InvalidResource;
use Phil\ResourcePermissions\Exception\InvalidRelation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthZenEvaluation::class)]
final class AuthZenEvaluationTest extends TestCase
{
    private Stage $stage;

    private AuthZenEvaluation $evaluation;

    #[Override]
    protected function setUp(): void
    {
        $this->stage = new Stage();
        $this->stage->spaces->addMember(MemberId::of('ann'));
        $this->stage->items->register(new Page('1'), MemberId::of('olga'), Visibility::Members);

        $this->evaluation = new AuthZenEvaluation($this->stage->access);
    }

    public function testTheDecisionIsTheTuplesOfTheSubjectNamed(): void
    {
        self::assertSame(['decision' => true], $this->evaluation->evaluate(self::request('ann', 'view')));
        self::assertSame(['decision' => false], $this->evaluation->evaluate(self::request('ann', 'edit')));
        self::assertSame(['decision' => true], $this->evaluation->evaluate(self::request('olga', 'manage')));
        self::assertSame(['decision' => false], $this->evaluation->evaluate(self::request('zed', 'view')));
    }

    public function testTheSubjectNamedIsNotTheRequestsOne(): void
    {
        $this->stage->member->signIn('olga');

        self::assertSame(['decision' => false], $this->evaluation->evaluate(self::request('zed', 'view')));
    }

    public function testContextAndPropertiesNeverDecide(): void
    {
        $request = self::request('zed', 'view');
        $request['subject']['properties'] = ['role' => 'admin'];
        $request['action']['properties'] = ['method' => 'GET'];
        $request['resource']['properties'] = ['visibility' => 'everyone'];
        $request['context'] = ['time' => '2026-12-15T10:00:00Z'];

        self::assertSame(['decision' => false], $this->evaluation->evaluate($request));
    }

    public function testAnUnknownActionIsRefusedAsInvalid(): void
    {
        $this->expectException(InvalidAccess::class);
        $this->expectExceptionMessageIsOrContains('"own" is not a sharing level of the site');

        $this->evaluation->evaluate(self::request('ann', 'own'));
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function malformedRequests(): iterable
    {
        $request = self::request('ann', 'view');

        foreach (['subject', 'action', 'resource'] as $key) {
            $missing = $request;
            unset($missing[$key]);

            yield 'no '.$key => [$missing, \sprintf('An evaluation request has a "%s" object.', $key)];
            yield $key.' not an object' => [[$key => 'x'] + $request, \sprintf('An evaluation request has a "%s" object.', $key)];
            yield $key.' properties not an object' => [[$key => $request[$key] + ['properties' => 'x']] + $request, \sprintf('The "properties" of the "%s" of an evaluation request is an object.', $key)];
        }

        yield 'subject type not a string' => [['subject' => ['type' => 1, 'id' => 'ann']] + $request, 'The "subject" of an evaluation request has the string "type".'];
        yield 'subject without id' => [['subject' => ['type' => 'member']] + $request, 'The "subject" of an evaluation request has the string "id".'];
        yield 'action without name' => [['action' => []] + $request, 'The "action" of an evaluation request has the string "name".'];
        yield 'resource without type' => [['resource' => ['id' => '1']] + $request, 'The "resource" of an evaluation request has the string "type".'];
        yield 'resource id not a string' => [['resource' => ['type' => 'page', 'id' => 1]] + $request, 'The "resource" of an evaluation request has the string "id".'];
        yield 'context not an object' => [['context' => 'x'] + $request, 'The "context" of an evaluation request is an object.'];
    }

    /**
     * @param array<mixed> $request
     */
    #[DataProvider('malformedRequests')]
    public function testAMalformedRequestIsRefusedAsInvalid(array $request, string $message): void
    {
        $this->expectException(InvalidAccess::class);
        $this->expectExceptionMessageIs($message);

        $this->evaluation->evaluate($request);
    }

    public function testAnInvalidReferenceIsRefusedAsInvalidWithItsCause(): void
    {
        $request = self::request('ann', 'view');
        $request['resource']['type'] = 'Page';

        try {
            $this->evaluation->evaluate($request);
            self::fail('A resource kind against the rules is refused.');
        } catch (InvalidAccess $invalidAccess) {
            self::assertInstanceOf(InvalidResource::class, $invalidAccess->getPrevious());
            self::assertSame($invalidAccess->getPrevious()->getMessage(), $invalidAccess->getMessage());
        }
    }

    public function testEverySubjectOfAKindIsNotOneSubject(): void
    {
        try {
            $this->evaluation->evaluate(self::request('*', 'view'));
            self::fail('A subject "*" is refused.');
        } catch (InvalidAccess $invalidAccess) {
            self::assertInstanceOf(InvalidRelation::class, $invalidAccess->getPrevious());
        }
    }

    /**
     * @return array{subject: array<string, mixed>, action: array<string, mixed>, resource: array<string, mixed>}
     */
    private static function request(string $member, string $action): array
    {
        return [
            'subject' => ['type' => MemberId::KIND, 'id' => $member],
            'action' => ['name' => $action],
            'resource' => ['type' => 'page', 'id' => '1'],
        ];
    }
}
