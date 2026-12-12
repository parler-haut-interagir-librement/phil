<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use DateTimeZone;
use Phil\PressAccreditation\AccreditationPolicy;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Format\PressDeskJson;
use Phil\PressAccreditation\Internal\Reader;
use Phil\PressAccreditation\Medium;
use Phil\PressAccreditation\PressDesk;
use Phil\PressAccreditation\Reason;
use Phil\PressAccreditation\Role;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(PressDeskJson::class)]
#[CoversClass(Reader::class)]
final class PressDeskJsonTest extends TestCase
{
    private const string EMPTY = '{"event":"fest","endsOn":"2027-06-13","policy":{"roles":["reporter","photographer","videographer","audio","creator"],"minProofs":1,"capacity":{}},"badgesIssued":0,"requests":[],"coverage":[]}';

    public function testADeskIsWrittenAndReadBack(): void
    {
        $desk = PressDesk::of('fest', Moments::at('2027-06-13'), new AccreditationPolicy([Role::Reporter, Role::Photographer], 1, Moments::at('2027-05-31'), ['photographer' => 2]))
            ->submit('u-1', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online], ['https://www.ledevoir.com/1'], Moments::at('2027-05-01 10:00'))
            ->submit('u-2', 'Bo', 'Le Blogue', Role::Reporter, [Medium::Online, Medium::Podcast], ['https://bo.example/1'], Moments::at('2027-05-01 11:00'))
            ->approve('u-1', 'r-1', Moments::at('2027-05-02 09:30'))
            ->refuse('u-2', 'r-1', Reason::OutsideScope, Moments::at('2027-05-02 09:31'))
            ->appeal('u-2', ['https://bo.example/2', 'https://bo.example/3'], Moments::at('2027-05-03'))
            ->withCoverage('u-1', 'https://www.ledevoir.com/fest', Medium::Print);
        $json = PressDeskJson::encode($desk);

        self::assertSame(
            '{"event":"fest","endsOn":"2027-06-13","policy":{"roles":["reporter","photographer"],"minProofs":1,"closesOn":"2027-05-31","capacity":{"photographer":2}},"badgesIssued":1,'
            .'"requests":[{"applicant":"u-1","badgeName":"Ana Silva","outlet":"Le Devoir","role":"photographer","media":["online"],"proofs":[],"badge":1,"steps":[{"status":"pending","at":"2027-05-01T10:00:00-04:00"},{"status":"approved","at":"2027-05-02T09:30:00-04:00","by":"r-1"}]},'
            .'{"applicant":"u-2","badgeName":"Bo","outlet":"Le Blogue","role":"reporter","media":["online","podcast"],"proofs":["https://bo.example/2","https://bo.example/3"],"steps":[{"status":"pending","at":"2027-05-01T11:00:00-04:00"},{"status":"refused","at":"2027-05-02T09:31:00-04:00","by":"r-1","reason":"outside-scope"},{"status":"pending","at":"2027-05-03T00:00:00-04:00"}]}],'
            .'"coverage":[{"outlet":"Le Devoir","url":"https://www.ledevoir.com/fest","medium":"print"}]}',
            $json,
        );
        self::assertSame($json, PressDeskJson::encode(PressDeskJson::decode($json)));
        self::assertEquals($desk->badges(), PressDeskJson::decode($json)->badges());
    }

    public function testADeskIsWrittenAsAnArrayOfPlainValues(): void
    {
        $desk = PressDesk::of('fest', Moments::at('2027-06-13'), new AccreditationPolicy([Role::Audio], 0))
            ->submit('u-1', 'Ana', 'CIBL', Role::Audio, [Medium::Radio, Medium::Podcast], [], Moments::at('2027-05-01'))
            ->approve('u-1', 'r-1', Moments::at('2027-05-02'))
            ->withCoverage('u-1', 'https://cibl.example/fest', Medium::Radio);
        self::assertEquals([
            'event' => 'fest',
            'endsOn' => '2027-06-13',
            'policy' => ['roles' => ['audio'], 'minProofs' => 0, 'capacity' => new stdClass()],
            'badgesIssued' => 1,
            'requests' => [[
                'applicant' => 'u-1',
                'badgeName' => 'Ana',
                'outlet' => 'CIBL',
                'role' => 'audio',
                'media' => ['radio', 'podcast'],
                'proofs' => [],
                'badge' => 1,
                'steps' => [
                    ['status' => 'pending', 'at' => '2027-05-01T00:00:00-04:00'],
                    ['status' => 'approved', 'at' => '2027-05-02T00:00:00-04:00', 'by' => 'r-1'],
                ],
            ]],
            'coverage' => [['outlet' => 'CIBL', 'url' => 'https://cibl.example/fest', 'medium' => 'radio']],
        ], PressDeskJson::toArray($desk));
        self::assertSame(PressDeskJson::encode($desk), PressDeskJson::encode(PressDeskJson::fromArray(json_decode(PressDeskJson::encode($desk), true))));
    }

    public function testAnEmptyDeskWritesItsCapacityAsAnObject(): void
    {
        self::assertSame(self::EMPTY, PressDeskJson::encode(PressDesk::of('fest', Moments::at('2027-06-13'))));
        self::assertSame(self::EMPTY, PressDeskJson::encode(PressDeskJson::decode(self::EMPTY)));
        self::assertSame(self::EMPTY, PressDeskJson::encode(PressDeskJson::decode(str_replace('"capacity":{}', '"capacity":[]', self::EMPTY))));
    }

    public function testTextIsWrittenAsItIs(): void
    {
        $desk = PressDesk::of('fest', Moments::at('2027-06-13'), new AccreditationPolicy(minProofs: 0))
            ->submit('u-1', 'Chloé', 'Télé/Québec', Role::Reporter, [Medium::Television], [], Moments::at('2027-05-01'));

        self::assertStringContainsString('"badgeName":"Chloé","outlet":"Télé/Québec"', PressDeskJson::encode($desk));
    }

    public function testTheMomentsAreReadWithTheirOffset(): void
    {
        $desk = PressDeskJson::decode(str_replace('"requests":[]', '"requests":[{"applicant":"u-1","badgeName":"Ana","outlet":"O","role":"reporter","media":["online"],"proofs":[],"steps":[{"status":"pending","at":"2027-05-01T10:00:00+05:45"}]}]', self::EMPTY));

        self::assertSame('2027-05-01T04:15:00.000000+00:00', $desk->requests[0]->submittedAt()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s.uP'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenDesks(): iterable
    {
        $request = '{"applicant":"u-1","badgeName":"Ana","outlet":"O","role":"reporter","media":["online"],"proofs":[],"steps":[{"status":"pending","at":"2027-05-01T10:00:00-04:00"}]}';
        $with = static fn (string $search, string $replace): string => str_replace($search, $replace, self::EMPTY);
        $withRequest = static fn (string $search, string $replace): string => str_replace('"requests":[]', '"requests":['.str_replace($search, $replace, $request).']', self::EMPTY);

        yield 'not JSON' => ['{', 'The accreditation is invalid: the stored desk is not JSON: Syntax error.'];
        yield 'too deep' => [$withRequest('"at":"2027-05-01T10:00:00-04:00"', '"at":["2027-05-01T10:00:00-04:00"]'), 'The accreditation is invalid: the stored desk is not JSON: Maximum stack depth exceeded.'];
        yield 'a list' => ['[1]', 'The accreditation is invalid: not an object.'];
        yield 'an empty list' => ['[]', 'The accreditation is invalid: no "event".'];
        yield 'a missing key' => [$with('"badgesIssued":0,', ''), 'The accreditation is invalid: no "badgesIssued".'];
        yield 'an unknown key' => [$with('"coverage":[]', '"coverage":[],"notes":"x"'), 'The accreditation is invalid: an unknown key "notes".'];
        yield 'a desk that breaks a rule' => [$with('"badgesIssued":0', '"badgesIssued":-1'), 'The accreditation is invalid at badgesIssued: it is 0 or more.'];
        yield 'an event that breaks a rule' => [$with('"event":"fest"', '"event":"a fest"'), 'The accreditation is invalid: the id of an event, "a fest", is not 1 to 64 letters, digits, "-" or "_".'];
        yield 'an impossible day' => [$with('2027-06-13', '2027-02-30'), 'The accreditation is invalid at endsOn: "2027-02-30" is not a day written YYYY-MM-DD.'];
        yield 'a day with a time' => [$with('"2027-06-13"', '"2027-06-13T10:00"'), 'The accreditation is invalid at endsOn: "2027-06-13T10:00" is not a day written YYYY-MM-DD.'];
        yield 'a number as a string' => [$with('"badgesIssued":0', '"badgesIssued":"0"'), 'The accreditation is invalid at badgesIssued: not an integer.'];
        yield 'a number as the event' => [$with('"event":"fest"', '"event":7'), 'The accreditation is invalid at event: not a string.'];
        yield 'an object as a list' => [$with('"requests":[]', '"requests":{"a":1}'), 'The accreditation is invalid at requests: not a list.'];
        yield 'an unknown role' => [$with('"roles":["reporter"', '"roles":["pilot"'), 'The accreditation is invalid at policy.roles[0]: "pilot" is not a known value.'];
        yield 'a policy that breaks a rule' => [$with('"minProofs":1', '"minProofs":9'), 'The accreditation is invalid at policy: an applicant shows 0 to 5 proofs.'];
        yield 'an unknown capacity' => [$with('"capacity":{}', '"capacity":{"pilot":1}'), 'The accreditation is invalid at policy.capacity: an unknown key "pilot".'];
        yield 'a capacity as text' => [$with('"capacity":{}', '"capacity":{"audio":"1"}'), 'The accreditation is invalid at policy.capacity.audio: not an integer.'];
        yield 'a capacity as a list' => [$with('"capacity":{}', '"capacity":[1]'), 'The accreditation is invalid at policy.capacity: not an object.'];
        yield 'a closing day that is not a day' => [$with('"minProofs":1', '"minProofs":1,"closesOn":"soon"'), 'The accreditation is invalid at policy.closesOn: "soon" is not a day written YYYY-MM-DD.'];
        yield 'a request that is not an object' => [$with('"requests":[]', '"requests":[1]'), 'The accreditation is invalid at requests[0]: not an object.'];
        yield 'a request without steps' => [$withRequest(',"steps":[{"status":"pending","at":"2027-05-01T10:00:00-04:00"}]', ''), 'The accreditation is invalid at requests[0]: no "steps".'];
        yield 'a request that breaks a rule' => [$withRequest('"media":["online"]', '"media":[]'), 'The accreditation is invalid at requests[0]: a request names at least one medium.'];
        yield 'a trail that breaks a rule' => [$withRequest('"status":"pending"', '"status":"approved"'), 'The accreditation is invalid at steps[0]: "approved" does not follow "nothing".'];
        yield 'an unknown medium' => [$withRequest('"online"', '"telegraph"'), 'The accreditation is invalid at requests[0].media[0]: "telegraph" is not a known value.'];
        yield 'a proof that is not text' => [$withRequest('"proofs":[]', '"proofs":[1]'), 'The accreditation is invalid at requests[0].proofs[0]: not a string.'];
        yield 'a badge as text' => [$withRequest('"proofs":[]', '"proofs":[],"badge":"1"'), 'The accreditation is invalid at requests[0].badge: not an integer.'];
        yield 'a moment without its offset' => [$withRequest('2027-05-01T10:00:00-04:00', '2027-05-01T10:00:00'), 'The accreditation is invalid at requests[0].steps[0].at: "2027-05-01T10:00:00" is not a moment written YYYY-MM-DDTHH:MM:SS+HH:MM.'];
        yield 'an impossible moment' => [$withRequest('2027-05-01T10:00:00', '2027-05-01T25:00:00'), 'The accreditation is invalid at requests[0].steps[0].at: "2027-05-01T25:00:00-04:00" is not a moment written YYYY-MM-DDTHH:MM:SS+HH:MM.'];
        yield 'a step with an unknown key' => [$withRequest('"status":"pending"', '"status":"pending","note":"x"'), 'The accreditation is invalid at requests[0].steps[0]: an unknown key "note".'];
        yield 'a reviewer as a number' => [$withRequest('"status":"pending"', '"status":"pending","by":7'), 'The accreditation is invalid at requests[0].steps[0].by: not a string.'];
        yield 'a reviewer that breaks a rule' => [$withRequest('"status":"pending"', '"status":"pending","by":"a b"'), 'The accreditation is invalid at requests[0].steps[0]: the id of a reviewer, "a b", is not 1 to 64 letters, digits, "-" or "_".'];
        yield 'an unknown reason' => [$withRequest('"status":"pending"', '"status":"pending","reason":"mood"'), 'The accreditation is invalid at requests[0].steps[0].reason: "mood" is not a known value.'];
        yield 'an unknown status' => [$withRequest('"status":"pending"', '"status":"lost"'), 'The accreditation is invalid at requests[0].steps[0].status: "lost" is not a known value.'];
        yield 'a step that is not an object' => [$withRequest('"steps":[{"status":"pending","at":"2027-05-01T10:00:00-04:00"}]', '"steps":["pending"]'), 'The accreditation is invalid at requests[0].steps[0]: not an object.'];
        yield 'a coverage without its medium' => [$with('"coverage":[]', '"coverage":[{"outlet":"O","url":"https://example.com/"}]'), 'The accreditation is invalid at coverage[0]: no "medium".'];
        yield 'a coverage that breaks a rule' => [$with('"coverage":[]', '"coverage":[{"outlet":" ","url":"https://example.com/","medium":"radio"}]'), 'The accreditation is invalid at coverage[0]: an outlet is empty.'];
        yield 'a coverage link as a number' => [$with('"coverage":[]', '"coverage":[{"outlet":"O","url":1,"medium":"radio"}]'), 'The accreditation is invalid at coverage[0].url: not a string.'];
        yield 'a coverage outlet as a number' => [$with('"coverage":[]', '"coverage":[{"outlet":1,"url":"https://example.com/","medium":"radio"}]'), 'The accreditation is invalid at coverage[0].outlet: not a string.'];
        yield 'an unknown coverage medium' => [$with('"coverage":[]', '"coverage":[{"outlet":"O","url":"https://example.com/","medium":"fax"}]'), 'The accreditation is invalid at coverage[0].medium: "fax" is not a known value.'];
        yield 'an applicant as a number' => [$withRequest('"applicant":"u-1"', '"applicant":1'), 'The accreditation is invalid at requests[0].applicant: not a string.'];
        yield 'a badge name as a number' => [$withRequest('"badgeName":"Ana"', '"badgeName":1'), 'The accreditation is invalid at requests[0].badgeName: not a string.'];
        yield 'an outlet as a number' => [$withRequest('"outlet":"O"', '"outlet":1'), 'The accreditation is invalid at requests[0].outlet: not a string.'];
        yield 'an unknown request role' => [$withRequest('"role":"reporter"', '"role":"pilot"'), 'The accreditation is invalid at requests[0].role: "pilot" is not a known value.'];
        yield 'the days as numbers' => [$with('"endsOn":"2027-06-13"', '"endsOn":20270613'), 'The accreditation is invalid at endsOn: not a string.'];
        yield 'the policy as a list' => [$with('"policy":{"roles":["reporter","photographer","videographer","audio","creator"],"minProofs":1,"capacity":{}}', '"policy":[]'), 'The accreditation is invalid at policy: no "roles".'];
        yield 'the minimum of proofs as text' => [$with('"minProofs":1', '"minProofs":"1"'), 'The accreditation is invalid at policy.minProofs: not an integer.'];
        yield 'the coverage as an object' => [$with('"coverage":[]', '"coverage":{"a":1}'), 'The accreditation is invalid at coverage: not a list.'];
        yield 'the steps as an object' => [$withRequest('"steps":[{"status":"pending","at":"2027-05-01T10:00:00-04:00"}]', '"steps":{"a":1}'), 'The accreditation is invalid at requests[0].steps: not a list.'];
    }

    #[DataProvider('brokenDesks')]
    public function testABrokenDeskIsRefusedWithItsPlace(string $json, string $message): void
    {
        try {
            PressDeskJson::decode($json);
            self::fail('A broken desk was read.');
        } catch (InvalidAccreditation $invalidAccreditation) {
            self::assertSame($message, $invalidAccreditation->getMessage());
        }
    }

    public function testAStoredDeskTooLargeIsRefusedBeforeItIsRead(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the stored desk is larger than 33554432 bytes'));

        PressDeskJson::decode(str_repeat(' ', Reader::MAX_BYTES + 1));
    }

    public function testAStoredDeskAtTheLimitIsRead(): void
    {
        $this->expectExceptionObject(InvalidAccreditation::because('the stored desk is not JSON: Syntax error'));

        PressDeskJson::decode(str_repeat(' ', Reader::MAX_BYTES));
    }
}
