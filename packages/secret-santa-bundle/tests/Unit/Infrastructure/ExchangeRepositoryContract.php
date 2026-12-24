<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Domain\Exchange\Question;
use PHPUnit\Framework\TestCase;

/**
 * What every store of exchanges keeps and returns, run against each one.
 */
abstract class ExchangeRepositoryContract extends TestCase
{
    abstract protected function repository(): ExchangeRepository;

    public function testAnExchangeComesBackAsItWasAdded(): void
    {
        $repository = $this->repository();
        $exchange = new Exchange('noel', 'olivia', ['chloe', 'ana', 'ben'], Delivery::ByPost, new DateTimeImmutable('2026-12-10 05:00:00 UTC'));

        self::assertTrue($repository->add($exchange));
        self::assertFalse($repository->add(new Exchange('noel', 'other', ['x', 'y'], Delivery::InPerson)));
        self::assertEquals($exchange, $repository->find('noel'));
        self::assertNull($repository->find('fete'));
        self::assertTrue($repository->add(new Exchange('fete', 'olivia', ['x', 'y'], Delivery::InPerson)));
        self::assertEquals(new Exchange('fete', 'olivia', ['x', 'y'], Delivery::InPerson), $repository->find('fete'));
    }

    public function testADrawIsRecordedOnce(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        self::assertTrue($repository->recordDraw('noel', 'v1.first'));
        self::assertFalse($repository->recordDraw('noel', 'v1.second'));
        self::assertFalse($repository->recordDraw('fete', 'v1.first'));
        self::assertSame('v1.first', $repository->find('noel')?->sealedDraw);
    }

    public function testAddressesAreKeptByParticipant(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['chloe', 'ana', 'ben', '10'], Delivery::ByPost));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::ByPost));

        self::assertSame([], $repository->participantsWithAddress('noel'));

        $repository->saveAddress('noel', 'chloe', 'v1.c');
        $repository->saveAddress('noel', 'ana', 'v1.a');
        $repository->saveAddress('noel', 'ana', 'v1.a2');
        $repository->saveAddress('noel', '10', 'v1.10');

        $withAddress = $repository->participantsWithAddress('noel');
        sort($withAddress, \SORT_STRING);

        self::assertSame('v1.a2', $repository->address('noel', 'ana'));
        self::assertSame('v1.c', $repository->address('noel', 'chloe'));
        self::assertNull($repository->address('noel', 'ben'));
        self::assertNull($repository->address('fete', 'ana'));
        self::assertSame(['10', 'ana', 'chloe'], $withAddress);
        self::assertSame([], $repository->participantsWithAddress('fete'));
    }

    public function testQuestionsComeBackInTheirOrderWithTheirAnswer(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        $at = new DateTimeImmutable('2026-12-01 12:00:00 UTC');
        $second = new Question('b0', 'noel', 'ana', 2, 'v1.q2', $at);
        $first = new Question('ff', 'noel', 'ana', 1, 'v1.q1', $at);
        $repository->addQuestion($second);
        $repository->addQuestion($first);
        $repository->addQuestion(new Question('cc', 'noel', 'ben', 1, 'v1.qb', $at));
        $repository->addQuestion(new Question('dd', 'fete', 'ana', 1, 'v1.qf', $at));

        self::assertEquals([$first, $second], $repository->questionsFrom('noel', 'ana'));
        self::assertEquals($second, $repository->question('noel', 'b0'));
        self::assertNull($repository->question('fete', 'b0'));
        self::assertSame([], $repository->questionsFrom('noel', 'chloe'));

        self::assertTrue($repository->recordAnswer('noel', 'ff', 'v1.a'));
        self::assertFalse($repository->recordAnswer('noel', 'ff', 'v1.b'));
        self::assertFalse($repository->recordAnswer('noel', 'nope', 'v1.b'));
        self::assertFalse($repository->recordAnswer('fete', 'ff', 'v1.b'));
        self::assertEquals(new Question('ff', 'noel', 'ana', 1, 'v1.q1', $at, 'v1.a'), $repository->question('noel', 'ff'));
    }

    public function testARemovedExchangeTakesEverythingWithIt(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::ByPost));

        foreach (['noel', 'fete'] as $exchange) {
            $repository->recordDraw($exchange, 'v1.d');
            $repository->saveAddress($exchange, 'ana', 'v1.a');
            $repository->addQuestion(new Question('q', $exchange, 'ana', 1, 'v1.q', new DateTimeImmutable('2026-12-01 12:00:00 UTC')));
        }

        $repository->remove('noel');

        self::assertNull($repository->find('noel'));
        self::assertNull($repository->address('noel', 'ana'));
        self::assertNull($repository->question('noel', 'q'));
        self::assertNotNull($repository->find('fete'));
        self::assertSame('v1.a', $repository->address('fete', 'ana'));
        self::assertNotNull($repository->question('fete', 'q'));
        self::assertTrue($repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost)));
    }

    public function testAGiversQuestionNumberIsTakenOnce(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        $at = new DateTimeImmutable('2026-12-01 12:00:00 UTC');
        $first = new Question('aa', 'noel', 'ana', 1, 'v1.q1', $at);

        self::assertTrue($repository->addQuestion($first));
        self::assertFalse($repository->addQuestion(new Question('bb', 'noel', 'ana', 1, 'v1.q2', $at)));
        self::assertEquals([$first], $repository->questionsFrom('noel', 'ana'));
        self::assertTrue($repository->addQuestion(new Question('cc', 'noel', 'ana', 2, 'v1.q3', $at)));
        self::assertTrue($repository->addQuestion(new Question('dd', 'noel', 'ben', 1, 'v1.q4', $at)));
        self::assertTrue($repository->addQuestion(new Question('ee', 'fete', 'ana', 1, 'v1.q5', $at)));
    }

    public function testTheExchangesOfAPersonComeBackByIdentifier(): void
    {
        $repository = $this->repository();
        $organized = new Exchange('b', 'ana', ['ben', 'chloe'], Delivery::InPerson);
        $joined = new Exchange('a', 'olivia', ['ana', 'ben'], Delivery::ByPost);
        $both = new Exchange('10', 'ana', ['ana', 'ben'], Delivery::InPerson);
        $repository->add($organized);
        $repository->add($joined);
        $repository->add($both);
        $repository->add(new Exchange('c', 'olivia', ['ben', 'chloe'], Delivery::InPerson));

        self::assertEquals([$both, $joined, $organized], $repository->involving('ana'));
        self::assertSame([], $repository->involving('zoe'));
    }

    public function testAnAddressIsRemovedAlone(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::ByPost));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::ByPost));
        $repository->saveAddress('noel', 'ana', 'v1.a');
        $repository->saveAddress('noel', 'ben', 'v1.b');
        $repository->saveAddress('fete', 'ana', 'v1.f');

        $repository->removeAddress('noel', 'ana');
        $repository->removeAddress('noel', 'ana');

        self::assertNull($repository->address('noel', 'ana'));
        self::assertSame(['ben'], $repository->participantsWithAddress('noel'));
        self::assertSame('v1.f', $repository->address('fete', 'ana'));
        self::assertTrue($repository->find('noel')?->takesPart('ana'));
    }

    public function testTheQuestionsOrTheAnswersOfAGiverAreRemovedAlone(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));
        $repository->add(new Exchange('fete', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        $at = new DateTimeImmutable('2026-12-01 12:00:00 UTC');
        $ana = new Question('aa', 'noel', 'ana', 1, 'v1.q', $at, 'v1.a');
        $ben = new Question('bb', 'noel', 'ben', 1, 'v1.q', $at, 'v1.a');
        $fete = new Question('cc', 'fete', 'ana', 1, 'v1.q', $at, 'v1.a');
        $repository->addQuestion($ana);
        $repository->addQuestion($ben);
        $repository->addQuestion($fete);

        $answered = new Question('dd', 'fete', 'ben', 1, 'v1.q', $at, 'v1.a');
        $repository->addQuestion($answered);

        $repository->removeAnswersTo('noel', 'ben');

        self::assertEquals([new Question('bb', 'noel', 'ben', 1, 'v1.q', $at)], $repository->questionsFrom('noel', 'ben'));
        self::assertEquals([$ana], $repository->questionsFrom('noel', 'ana'));
        self::assertEquals([$answered], $repository->questionsFrom('fete', 'ben'));

        $repository->removeQuestionsFrom('noel', 'ana');

        self::assertSame([], $repository->questionsFrom('noel', 'ana'));
        self::assertCount(1, $repository->questionsFrom('noel', 'ben'));
        self::assertEquals([$fete], $repository->questionsFrom('fete', 'ana'));
    }
}
