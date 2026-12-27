<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use JsonException;
use Phil\VirtualQueue\Exception\InvalidEncoding;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Exception\InvalidPolicy;
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\LineCodec;
use Phil\VirtualQueue\QueuePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LineCodec::class)]
#[CoversClass(InvalidEncoding::class)]
final class LineCodecTest extends TestCase
{
    private const string JSON = '{"v":2,"policy":{"capacity":6,"maxPartySize":4,"returnWindow":60,"maxRequeues":2,"serviceSeconds":90,"throughputWindow":900,"minSamples":2,"reminderSeconds":300,"reminderPositions":2,"groupSize":3,"maxStepsBack":2},"open":false,"openGroup":2,"version":14,"tickets":['
        .'{"id":"a","number":1,"party":2,"group":1,"status":"served","joined":1000,"called":1010,"returnBy":1070,"ended":1020,"requeues":0,"reminded":true,"stepsBack":0},'
        .'{"id":"b","number":2,"party":1,"group":1,"status":"waiting","joined":1001,"called":null,"returnBy":null,"ended":null,"requeues":1,"reminded":false,"stepsBack":0},'
        .'{"id":"c","number":3,"party":4,"group":1,"status":"called","joined":1002,"called":1030,"returnBy":1090,"ended":null,"requeues":0,"reminded":false,"stepsBack":0},'
        .'{"id":"d","number":4,"party":1,"group":2,"status":"left","joined":1003,"called":null,"returnBy":null,"ended":1040,"requeues":0,"reminded":false,"stepsBack":0}]}';

    public function testALineEncodesAndDecodesWithEverything(): void
    {
        $line = new Line(new QueuePolicy(capacity: 6, maxPartySize: 4, returnWindow: 60, maxRequeues: 2, serviceSeconds: 90, throughputWindow: 900, minSamples: 2, reminderSeconds: 300, reminderPositions: 2, groupSize: 3, maxStepsBack: 2));
        $line->join('a', 2, $this->moment(1_000));
        $line->join('b', 1, $this->moment(1_001));
        $line->join('c', 4, $this->moment(1_002));
        $line->join('d', 1, $this->moment(1_003));
        $line->markReminded('a');
        $line->callNext(3, $this->moment(1_010));
        $line->serve('a', $this->moment(1_020));
        $line->expire($this->moment(1_071));
        $line->requeue('b');
        $line->call('c', $this->moment(1_030));
        $line->openNextGroup();
        $line->leave('d', $this->moment(1_040));
        $line->close();

        $codec = new LineCodec();

        self::assertSame(self::JSON, $codec->encode($line));
        self::assertSame($codec->encode($line), $codec->encode($codec->decode($codec->encode($line))));

        $decoded = $codec->decode(self::JSON);

        self::assertSame(14, $decoded->version());
        self::assertFalse($decoded->isOpen());
        self::assertSame(2, $decoded->openGroup());
        self::assertSame(3, $decoded->policy->groupSize);
        self::assertSame(1_090, $decoded->ticket('c')->returnBy?->getTimestamp());
        self::assertTrue($decoded->ticket('a')->reminded);
        self::assertSame(1, $decoded->ticket('b')->requeues);
        self::assertSame(self::JSON, $codec->encode($decoded));
    }

    public function testAnEmptyLineWithoutGroups(): void
    {
        $codec = new LineCodec();
        $json = $codec->encode(new Line());

        self::assertSame('{"v":2,"policy":{"capacity":1000,"maxPartySize":8,"returnWindow":600,"maxRequeues":1,"serviceSeconds":120,"throughputWindow":1800,"minSamples":3,"reminderSeconds":600,"reminderPositions":3,"groupSize":null,"maxStepsBack":1},"open":true,"openGroup":1,"version":0,"tickets":[]}', $json);
        self::assertNull($codec->decode($json)->policy->groupSize);
        self::assertSame([], $codec->decode($json)->tickets());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRefusals(): iterable
    {
        $replace = static fn (string $from, string $to): string => str_replace($from, $to, self::JSON);

        yield 'not JSON' => ['{', 'A stored line is JSON of at most 8 levels.'];
        yield 'too deep' => ['[[[[[[[[1]]]]]]]]', 'A stored line is JSON of at most 8 levels.'];
        yield 'not an object' => ['1', 'A stored line has the members v, policy, open, openGroup, version, tickets, in that order.'];
        yield 'a member missing' => [$replace('"version":14,', ''), 'A stored line has the members v, policy, open, openGroup, version, tickets, in that order.'];
        yield 'another order' => [$replace('"open":false,"openGroup":2', '"openGroup":2,"open":false'), 'A stored line has the members v, policy, open, openGroup, version, tickets, in that order.'];
        yield 'another version' => [$replace('{"v":2', '{"v":3'), 'The codec reads versions 1 and 2 of a stored line.'];
        yield 'a version as text' => [$replace('{"v":2', '{"v":"2"'), 'The codec reads versions 1 and 2 of a stored line.'];
        yield 'a policy member missing' => [$replace('"minSamples":2,', ''), 'A stored policy has the members capacity, maxPartySize, returnWindow, maxRequeues, serviceSeconds, throughputWindow, minSamples, reminderSeconds, reminderPositions, groupSize, maxStepsBack, in that order.'];
        yield 'a policy that is not an object' => [(string) preg_replace('/"policy":\{[^}]*\}/', '"policy":1', self::JSON), 'A stored policy has the members capacity, maxPartySize, returnWindow, maxRequeues, serviceSeconds, throughputWindow, minSamples, reminderSeconds, reminderPositions, groupSize, maxStepsBack, in that order.'];
        yield 'tickets as an object' => ['{"v":2,"policy":{"capacity":6,"maxPartySize":4,"returnWindow":60,"maxRequeues":2,"serviceSeconds":90,"throughputWindow":900,"minSamples":2,"reminderSeconds":300,"reminderPositions":2,"groupSize":3,"maxStepsBack":2},"open":false,"openGroup":2,"version":14,"tickets":{"x":1}}', 'The tickets of a stored line are a list.'];
        yield 'tickets as a number' => ['{"v":2,"policy":{"capacity":6,"maxPartySize":4,"returnWindow":60,"maxRequeues":2,"serviceSeconds":90,"throughputWindow":900,"minSamples":2,"reminderSeconds":300,"reminderPositions":2,"groupSize":3,"maxStepsBack":2},"open":false,"openGroup":2,"version":14,"tickets":1}', 'The tickets of a stored line are a list.'];
        yield 'a policy setting as text' => [$replace('"capacity":6', '"capacity":"6"'), 'The member "capacity" is an integer.'];
        yield 'a group size as a float' => [$replace('"groupSize":3', '"groupSize":3.0'), 'The member "groupSize" is an integer.'];
        yield 'a policy the library refuses' => [$replace('"returnWindow":60', '"returnWindow":5'), 'The setting "returnWindow" is from 30 to 86400, 5 given.'];
        yield 'open as an integer' => [$replace('"open":false', '"open":0'), 'The member "open" is a boolean.'];
        yield 'an open group out of range' => [$replace('"openGroup":2', '"openGroup":3'), 'The open group is from 1 to 2 and the version is not negative.'];
        yield 'a ticket member missing' => [$replace(',"reminded":true', ''), 'A stored ticket has the members id, number, party, group, status, joined, called, returnBy, ended, requeues, reminded, stepsBack, in that order.'];
        yield 'a ticket that is not an object' => [$replace('"tickets":[', '"tickets":[1,'), 'A stored ticket has the members id, number, party, group, status, joined, called, returnBy, ended, requeues, reminded, stepsBack, in that order.'];
        yield 'an identifier as a number' => [$replace('"id":"b"', '"id":2'), 'A stored ticket has a string identifier and a known status.'];
        yield 'an unknown status' => [$replace('"status":"left"', '"status":"gone"'), 'A stored ticket has a string identifier and a known status.'];
        yield 'a status as a number' => [$replace('"status":"left"', '"status":1'), 'A stored ticket has a string identifier and a known status.'];
        yield 'a time as text' => [$replace('"joined":1003', '"joined":"1003"'), 'The member "joined" is an integer.'];
        yield 'a time before 1970' => [$replace('"joined":1003', '"joined":-1'), 'A stored time is a Unix timestamp from 1970 to the year 9999.'];
        yield 'a time after 9999' => [$replace('"ended":1040', '"ended":253402300800'), 'A stored time is a Unix timestamp from 1970 to the year 9999.'];
        yield 'a call time as a float' => [$replace('"called":1030', '"called":1030.5'), 'The member "called" is an integer.'];
        yield 'reminded as text' => [$replace('"reminded":true', '"reminded":"yes"'), 'The member "reminded" is a boolean.'];
        yield 'steps back as text' => [$replace('"reminded":true,"stepsBack":0', '"reminded":true,"stepsBack":"0"'), 'The member "stepsBack" is an integer.'];
        yield 'a first version with steps back' => [$replace('{"v":2', '{"v":1'), 'A stored policy has the members capacity, maxPartySize, returnWindow, maxRequeues, serviceSeconds, throughputWindow, minSamples, reminderSeconds, reminderPositions, groupSize, in that order.'];
        yield 'requeues as text' => [$replace('"requeues":1', '"requeues":"1"'), 'The member "requeues" is an integer.'];
        yield 'a null number' => [$replace('"number":2', '"number":null'), 'The member "number" is an integer.'];
        yield 'a null party' => [$replace('"party":4', '"party":null'), 'The member "party" is an integer.'];
        yield 'a null join time' => [$replace('"joined":1003', '"joined":null'), 'The member "joined" is an integer.'];
        yield 'null requeues' => [$replace('"requeues":1', '"requeues":null'), 'The member "requeues" is an integer.'];
        yield 'a null capacity' => [$replace('"capacity":6', '"capacity":null'), 'The member "capacity" is an integer.'];
        yield 'a null open group' => [$replace('"openGroup":2', '"openGroup":null'), 'The member "openGroup" is an integer.'];
        yield 'a ticket the library refuses' => [$replace('"id":"b"', '"id":" b"'), 'A ticket identifier is an ASCII letter or digit, then letters, digits, "_", ".", ":" or "-", 64 characters at most.'];
        yield 'a ticket that does not fit' => [$replace('"party":4', '"party":5'), 'The ticket "c" has a larger party, more requeues or more steps back than the policy allows.'];
    }

    #[DataProvider('provideRefusals')]
    public function testRefusals(string $json, string $message): void
    {
        $this->expectExceptionObject(InvalidEncoding::because($message));
        new LineCodec()->decode($json);
    }

    public function testTheCauseIsKept(): void
    {
        $codec = new LineCodec();

        self::assertInstanceOf(JsonException::class, $this->refusal($codec, '{')->getPrevious());
        self::assertInstanceOf(InvalidPolicy::class, $this->refusal($codec, str_replace('"returnWindow":60', '"returnWindow":5', self::JSON))->getPrevious());
        self::assertInstanceOf(InvalidInput::class, $this->refusal($codec, str_replace('"party":4', '"party":5', self::JSON))->getPrevious());
        self::assertNull($this->refusal($codec, '1')->getPrevious());
        self::assertSame(0, $this->refusal($codec, '{')->getCode());
    }

    public function testTicketsWithoutGroupsAndTimesAtTheLimits(): void
    {
        $codec = new LineCodec();
        $line = new Line();
        $line->join('a', 1, $this->moment(0));
        $line->join('b', 2, $this->moment(1));
        $line->serve('b', new DateTimeImmutable('@253402300799'));

        $json = $codec->encode($line);

        self::assertStringContainsString('{"id":"a","number":1,"party":1,"group":null,"status":"waiting","joined":0,', $json);
        self::assertStringContainsString('"ended":253402300799,', $json);
        self::assertSame($json, $codec->encode($codec->decode($json)));
        self::assertNull($codec->decode($json)->ticket('a')->group);
        self::assertSame(253_402_300_799, $codec->decode($json)->ticket('b')->endedAt?->getTimestamp());
    }

    public function testALineStoredBeforeTheStepsBackIsRead(): void
    {
        $codec = new LineCodec();
        $first = str_replace(['{"v":2', ',"maxStepsBack":2', ',"stepsBack":0'], ['{"v":1', '', ''], self::JSON);

        $line = $codec->decode($first);

        self::assertSame(1, $line->policy->maxStepsBack);
        self::assertSame(0, $line->ticket('a')->stepsBack);
        self::assertSame(str_replace('"maxStepsBack":2', '"maxStepsBack":1', self::JSON), $codec->encode($line));

        $this->expectExceptionObject(InvalidEncoding::because('A stored ticket has the members id, number, party, group, status, joined, called, returnBy, ended, requeues, reminded, in that order.'));
        $codec->decode(str_replace('"reminded":true', '"reminded":true,"stepsBack":0', $first));
    }

    public function testTheCallingOrderIsKept(): void
    {
        $codec = new LineCodec();
        $line = new Line();
        $line->join('a', 1, $this->moment(0));
        $line->join('b', 1, $this->moment(0));
        $line->stepBack('a', 1, $this->moment(1));

        $decoded = $codec->decode($codec->encode($line));

        self::assertSame([2, 1], [$decoded->tickets()[0]->number, $decoded->tickets()[1]->number]);
        self::assertSame(1, $decoded->ticket('a')->stepsBack);
    }

    public function testTheSizeLimit(): void
    {
        $codec = new LineCodec();
        $json = $codec->encode(new Line());
        $padded = $json.str_repeat(' ', LineCodec::MAX_BYTES - \strlen($json));

        self::assertSame(LineCodec::MAX_BYTES, \strlen($padded));
        self::assertSame($json, $codec->encode($codec->decode($padded)));

        $this->expectExceptionObject(InvalidEncoding::because('A stored line is at most 8388608 bytes.'));
        $codec->decode($padded.' ');
    }

    public function testTheDepthLimit(): void
    {
        // A ticket sits at the third level, its members at the fourth: eight levels are read, a ninth is refused.
        $codec = new LineCodec();
        $deep = str_replace('"id":"b"', '"id":[[[["b"]]]]', self::JSON);

        try {
            $codec->decode($deep);
            self::fail('The identifier is refused.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertSame('A stored ticket has a string identifier and a known status.', $invalidEncoding->getMessage());
        }

        $this->expectExceptionObject(InvalidEncoding::because('A stored line is JSON of at most 8 levels.'));
        $codec->decode(str_replace('"id":"b"', '"id":[[[[["b"]]]]]', self::JSON));
    }

    private function moment(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }

    private function refusal(LineCodec $codec, string $json): InvalidEncoding
    {
        try {
            $codec->decode($json);
        } catch (InvalidEncoding $invalidEncoding) {
            return $invalidEncoding;
        }

        self::fail('The line is refused.');
    }
}
