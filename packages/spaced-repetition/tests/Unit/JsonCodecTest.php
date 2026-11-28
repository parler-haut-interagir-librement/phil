<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Tests\Unit;

use DateTimeImmutable;
use JsonException;
use Phil\SpacedRepetition\Card;
use Phil\SpacedRepetition\CardState;
use Phil\SpacedRepetition\Exception\InvalidEncoding;
use Phil\SpacedRepetition\Exception\InvalidInput;
use Phil\SpacedRepetition\JsonCodec;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\ReviewLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonCodec::class)]
#[CoversClass(InvalidEncoding::class)]
final class JsonCodecTest extends TestCase
{
    private const string CARD = '{"v":1,"algorithm":"fsrs-6","id":"card/é","state":"relearning","due":1799830800,"stability":3.0,"difficulty":7.25,"last_review":1799827200,"step":1,"reps":5,"lapses":1}';

    private const string LOG = '{"v":1,"card":"card/é","rating":2,"reviewed_at":1799827200,"state_before":"review","state_after":"relearning","elapsed_days":12,"due":1799830800,"stability":3.0,"difficulty":7.25,"duration_ms":4200}';

    public function testACardRoundTrips(): void
    {
        $codec = new JsonCodec();
        $card = new Card('card/é', CardState::Relearning, new DateTimeImmutable('@1799830800'), 3.0, 7.25, new DateTimeImmutable('@1799827200'), 1, 5, 1);

        self::assertSame(self::CARD, $codec->encodeCard($card));
        self::assertEquals($card, $codec->decodeCard(self::CARD));
    }

    public function testANewCardRoundTrips(): void
    {
        $codec = new JsonCodec();
        $card = Card::new('n', new DateTimeImmutable('@1799827200'));

        self::assertSame(
            ['v' => 1, 'algorithm' => 'fsrs-6', 'id' => 'n', 'state' => 'new', 'due' => 1799827200, 'stability' => null, 'difficulty' => null, 'last_review' => null, 'step' => null, 'reps' => 0, 'lapses' => 0],
            $codec->cardToArray($card),
        );
        self::assertEquals($card, $codec->decodeCard($codec->encodeCard($card)));
    }

    public function testIntegerFiguresAreReadAsFloats(): void
    {
        $card = new JsonCodec()->decodeCard(str_replace(['3.0', '7.25'], ['3', '7'], self::CARD));

        self::assertSame(3.0, $card->stability);
        self::assertSame(7.0, $card->difficulty);
    }

    public function testALogRoundTrips(): void
    {
        $codec = new JsonCodec();
        $log = new ReviewLog('card/é', Rating::Hard, new DateTimeImmutable('@1799827200'), CardState::Review, CardState::Relearning, 12, new DateTimeImmutable('@1799830800'), 3.0, 7.25, 4_200);

        self::assertSame(self::LOG, $codec->encodeLog($log));
        self::assertEquals($log, $codec->decodeLog(self::LOG));
        self::assertNull($codec->decodeLog(str_replace('4200', 'null', self::LOG))->durationMs);
        self::assertSame(7.0, $codec->decodeLog(str_replace('7.25', '7', self::LOG))->difficulty);
    }

    public function testTheCodecWorksOnArraysToo(): void
    {
        $codec = new JsonCodec();
        $card = new Card('card/é', CardState::Relearning, new DateTimeImmutable('@1799830800'), 3.0, 7.25, new DateTimeImmutable('@1799827200'), 1, 5, 1);
        $log = new ReviewLog('card/é', Rating::Hard, new DateTimeImmutable('@1799827200'), CardState::Review, CardState::Relearning, 12, new DateTimeImmutable('@1799830800'), 3.0, 7.25, 4_200);

        self::assertEquals($card, $codec->cardFromArray($codec->cardToArray($card)));
        self::assertEquals($log, $codec->logFromArray($codec->logToArray($log)));
        self::assertSame(1, $codec->logToArray($log)['v']);
        self::assertSame(2, $codec->logToArray($log)['rating']);
    }

    public function testTheBoundsOfAnInstantAreInclusive(): void
    {
        $codec = new JsonCodec();
        $new = static fn (int $due): string => '{"v":1,"algorithm":"fsrs-6","id":"n","state":"new","due":'.$due.',"stability":null,"difficulty":null,"last_review":null,"step":null,"reps":0,"lapses":0}';

        self::assertSame(0, $codec->decodeCard($new(0))->due->getTimestamp());
        self::assertSame(253_402_300_799, $codec->decodeCard($new(253_402_300_799))->due->getTimestamp());

        foreach ([-1, 253_402_300_800] as $due) {
            try {
                $codec->decodeCard($new($due));
                self::fail('The codec accepted the instant '.$due.'.');
            } catch (InvalidEncoding $exception) {
                self::assertSame('The field "due" is a Unix time from 0 to the end of year 9999.', $exception->getMessage());
            }
        }
    }

    public function testARefusalHasNoCode(): void
    {
        self::assertSame(0, InvalidEncoding::because('no')->getCode());
    }

    public function testTheSizeLimitIsInclusive(): void
    {
        $padded = self::CARD.str_repeat(' ', 256 - \strlen(self::CARD));

        self::assertSame('card/é', new JsonCodec(256)->decodeCard($padded)->id);

        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains('The codec reads at most 256 bytes.');

        new JsonCodec(256)->decodeCard($padded.' ');
    }

    public function testTheBoundsOfTheCodec(): void
    {
        self::assertSame('card/é', new JsonCodec(1_048_576)->decodeCard(self::CARD)->id);

        foreach ([255, 1_048_577] as $bytes) {
            try {
                new JsonCodec($bytes);
                self::fail('The codec accepted '.$bytes.' bytes.');
            } catch (InvalidInput $exception) {
                self::assertSame('A codec reads from 256 to 1,048,576 bytes.', $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidCards(): iterable
    {
        yield 'not JSON' => ['{"v":', 'The value is not a flat JSON object.'];
        yield 'a scalar' => ['42', 'The value is not a flat JSON object.'];
        yield 'nested' => [str_replace('"step":1', '"step":[1]', self::CARD), 'The value is not a flat JSON object.'];
        yield 'a list' => ['[1,2]', 'A card holds exactly the fields v, algorithm, id, state, due, stability, difficulty, last_review, step, reps, lapses.'];
        yield 'a missing field' => [str_replace(',"lapses":1', '', self::CARD), 'A card holds exactly the fields'];
        yield 'an unknown field' => [str_replace('"lapses":1', '"lapses":1,"x":1', self::CARD), 'A card holds exactly the fields'];
        yield 'another version' => [str_replace('"v":1', '"v":2', self::CARD), 'The card is of another version.'];
        yield 'a version as text' => [str_replace('"v":1', '"v":"1"', self::CARD), 'The card is of another version.'];
        yield 'another algorithm' => [str_replace('fsrs-6', 'sm-2', self::CARD), 'The card was scheduled by another algorithm.'];
        yield 'an identifier as number' => [str_replace('"card/é"', '7', self::CARD), 'The field "id" is a string.'];
        yield 'an unknown state' => [str_replace('relearning', 'paused', self::CARD), 'The field "state" is new, learning, review or relearning.'];
        yield 'a state as number' => [str_replace('"relearning"', '2', self::CARD), 'The field "state" is a string.'];
        yield 'a due as text' => [str_replace('1799830800', '"1799830800"', self::CARD), 'The field "due" is an integer.'];
        yield 'a negative due' => [str_replace('1799830800', '-1', self::CARD), 'The field "due" is a Unix time from 0 to the end of year 9999.'];
        yield 'a due after 9999' => [str_replace('1799830800', '253402300800', self::CARD), 'The field "due" is a Unix time'];
        yield 'a last review as float' => [str_replace('1799827200', '1799827200.5', self::CARD), 'The field "last_review" is an integer.'];
        yield 'a stability as text' => [str_replace('3.0', '"3"', self::CARD), 'The field "stability" is a number.'];
        yield 'a difficulty as boolean' => [str_replace('7.25', 'true', self::CARD), 'The field "difficulty" is a number.'];
        yield 'a step as float' => [str_replace('"step":1', '"step":1.0', self::CARD), 'The field "step" is an integer.'];
        yield 'reps as text' => [str_replace('"reps":5', '"reps":"5"', self::CARD), 'The field "reps" is an integer.'];
        yield 'lapses as null' => [str_replace('"lapses":1', '"lapses":null', self::CARD), 'The field "lapses" is an integer.'];
        yield 'an invalid card' => [str_replace('"lapses":1', '"lapses":9', self::CARD), 'its lapses from 0 to its reviews.'];
    }

    #[DataProvider('invalidCards')]
    public function testAnInvalidCardIsRefused(string $json, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);

        new JsonCodec()->decodeCard($json);
    }

    public function testTheCauseOfARefusalIsKept(): void
    {
        $codec = new JsonCodec();

        try {
            $codec->decodeCard(str_replace('"lapses":1', '"lapses":9', self::CARD));
            self::fail('The codec accepted more lapses than reviews.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(InvalidInput::class, $invalidEncoding->getPrevious());
        }

        try {
            $codec->decodeCard('{');
            self::fail('The codec accepted a broken JSON.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(JsonException::class, $invalidEncoding->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLogs(): iterable
    {
        yield 'a card instead' => [self::CARD, 'A review log holds exactly the fields v, card, rating, reviewed_at, state_before, state_after, elapsed_days, due, stability, difficulty, duration_ms.'];
        yield 'another version' => [str_replace('"v":1', '"v":0', self::LOG), 'The review log is of another version.'];
        yield 'a rating of five' => [str_replace('"rating":2', '"rating":5', self::LOG), 'The field "rating" is from 1 to 4.'];
        yield 'a rating as text' => [str_replace('"rating":2', '"rating":"good"', self::LOG), 'The field "rating" is an integer.'];
        yield 'a card as number' => [str_replace('"card/é"', '1', self::LOG), 'The field "card" is a string.'];
        yield 'an unknown state before' => [str_replace('"review"', '"x"', self::LOG), 'The field "state_before" is new, learning, review or relearning.'];
        yield 'an unknown state after' => [str_replace('"relearning"', '"x"', self::LOG), 'The field "state_after" is new, learning, review or relearning.'];
        yield 'elapsed days as float' => [str_replace('"elapsed_days":12', '"elapsed_days":1.5', self::LOG), 'The field "elapsed_days" is an integer.'];
        yield 'reviewed at as text' => [str_replace('1799827200', '"x"', self::LOG), 'The field "reviewed_at" is an integer.'];
        yield 'a stability as text' => [str_replace('3.0', '"3"', self::LOG), 'The field "stability" is a number.'];
        yield 'a duration as float' => [str_replace('4200', '4200.5', self::LOG), 'The field "duration_ms" is an integer.'];
        yield 'an invalid log' => [str_replace('4200', '-1', self::LOG), 'The duration of a review is from 0 to 86,400,000 milliseconds.'];
    }

    #[DataProvider('invalidLogs')]
    public function testAnInvalidLogIsRefused(string $json, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);

        new JsonCodec()->decodeLog($json);
    }
}
