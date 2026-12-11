<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Format;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Attempt\ManualMark;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Behaviour;
use Phil\Assessment\Definition\Certainty;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Format\AttemptFormat;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\Answer;
use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Tests\Fixtures\Bank;
use Phil\Assessment\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttemptFormat::class)]
#[CoversClass(Fields::class)]
final class AttemptFormatTest extends TestCase
{
    public function testAnAttemptReadsBackTheSame(): void
    {
        $now = new DateTimeImmutable('2026-11-24 10:00:00', new DateTimeZone('America/Toronto'));
        $attempt = Attempt::start('a1', Samples::assessment(Behaviour::deferred(true), ['capital', 'pairs', 'cloze', 'essay']), Bank::filled(), 'ada', new Accommodation('ada', 60), $now)
            ->record(0, Samples::single(), new Answer(['paris']), $now, Certainty::Medium)
            ->record(1, Samples::matching(), new Answer(['fr' => 'paris']), $now, Certainty::Low)
            ->record(3, Samples::essay(), new Answer('Text'), $now)
            ->end(EndReason::Submitted, $now->modify('+1 minute'));
        $attempt = $attempt->mark(3, Samples::essay(), new ManualMark(Decimal::of('1.5'), 'grace', $now->modify('+1 day'), 'Clear.'));

        $data = AttemptFormat::toArray($attempt);
        $read = AttemptFormat::fromArray(json_decode(json_encode($data, \JSON_THROW_ON_ERROR), true, 32, \JSON_THROW_ON_ERROR));

        self::assertSame($data, AttemptFormat::toArray($read));
        self::assertSame('2026-11-24T15:00:00+00:00', $data['started_at']);
        self::assertSame('2026-11-24T15:11:00+00:00', $data['deadline']);
        self::assertSame('submitted', $data['end_reason']);
        self::assertSame(Certainty::Medium, $read->items[0]->tries[0]->certainty);
        self::assertSame(['fr' => 'paris'], $read->items[1]->tries[0]->answer->value);
        self::assertSame('1.5', $read->items[3]->manual?->mark->toString());
        self::assertSame('Clear.', $read->items[3]->manual->comment);
        self::assertSame('passage', $read->items[1]->stimulus);
        self::assertSame(1, $read->items[1]->stimulusVersion);
        self::assertTrue($read->behaviour->certainty);
        self::assertSame('2', $read->passMark?->toString());
    }

    public function testAnOpenInteractiveAttemptReadsBackTheSame(): void
    {
        $now = new DateTimeImmutable('2026-11-24 10:00:00 UTC');
        $attempt = Attempt::start('a1', Samples::assessment(Behaviour::interactive(2, Decimal::of('0.5')), timeLimit: null, passMark: null), Bank::filled(), 'ada', null, $now)
            ->record(1, Samples::multiple(), new Answer(['a']), $now);
        $read = AttemptFormat::fromArray(AttemptFormat::toArray($attempt));

        self::assertEquals($attempt, $read);
        self::assertNull($read->deadline);
        self::assertNull($read->endedAt);
        self::assertSame('0.5', $read->behaviour->penalty->toString());
        self::assertSame(2, $read->behaviour->maxTries);
    }

    public function testAStoredAttemptIsChecked(): void
    {
        $now = new DateTimeImmutable('2026-11-24 10:00:00 UTC');
        $data = AttemptFormat::toArray(Attempt::start('a1', Samples::assessment(Behaviour::deferred()), Bank::filled(), 'ada', null, $now)->record(0, Samples::single(), new Answer(['paris']), $now));
        $items = $data['items'];
        self::assertIsArray($items);
        $item = $items[0];
        self::assertIsArray($item);
        $tries = $item['tries'];
        self::assertIsArray($tries);
        $try = $tries[0];
        self::assertIsArray($try);

        foreach ([
            'attempt.format: is not phil-assessment-attempt/1' => [...$data, 'format' => 'x'],
            'attempt.end_reason: is not a reason of an end' => [...$data, 'end_reason' => 'x', 'ended_at' => $data['started_at']],
            'attempt.started_at: is not an instant written as Y-m-d\TH:i:sP' => [...$data, 'started_at' => '2026-11-24'],
            'attempt.items[0].tries[0].certainty: is 1, 2 or 3' => [...$data, 'items' => [[...$item, 'tries' => [[...$try, 'certainty' => 4]]]]],
            'attempt.items[0].tries[0].answer: is missing' => [...$data, 'items' => [[...$item, 'tries' => [['at' => $try['at']]]]]],
            'attempt.items[0].tries[0].answer: must be a string, a list or an object of strings' => [...$data, 'items' => [[...$item, 'tries' => [[...$try, 'answer' => 1]]]]],
            'attempt.items[0].tries[0].answer[0]: must be a string' => [...$data, 'items' => [[...$item, 'tries' => [[...$try, 'answer' => [1]]]]]],
            'attempt: An attempt holds one question at least' => [...$data, 'items' => []],
        ] as $message => $broken) {
            try {
                AttemptFormat::fromArray($broken);
                self::fail($message);
            } catch (InvalidDocument $invalidDocument) {
                self::assertStringStartsWith($message, $invalidDocument->getMessage());
            }
        }

        self::assertSame(['k' => 'v'], AttemptFormat::fromArray([...$data, 'items' => [[...$item, 'tries' => [[...$try, 'answer' => ['k' => 'v']]]]]])->items[0]->tries[0]->answer->value);
        self::assertSame('text', AttemptFormat::fromArray([...$data, 'items' => [[...$item, 'tries' => [[...$try, 'answer' => 'text']]]]])->items[0]->tries[0]->answer->value);
    }
}
