<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Google;

use Closure;
use DateTimeImmutable;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\WalletPasses\Barcode;
use Phil\WalletPasses\BarcodeFormat;
use Phil\WalletPasses\Color;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Exception\ServiceRefused;
use Phil\WalletPasses\Exception\Unreachable;
use Phil\WalletPasses\Google\EventTicketClass;
use Phil\WalletPasses\Google\EventTicketObject;
use Phil\WalletPasses\Google\GenericClass;
use Phil\WalletPasses\Google\GenericObject;
use Phil\WalletPasses\Google\Holders;
use Phil\WalletPasses\Google\ObjectState;
use Phil\WalletPasses\Google\RemoteImage;
use Phil\WalletPasses\Google\ServiceAccount;
use Phil\WalletPasses\Google\TextModule;
use Phil\WalletPasses\Google\WalletApi;
use Phil\WalletPasses\Internal\GoogleAccessTokens;
use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\Tests\Unit\Fixture\Authority;
use Phil\WalletPasses\Tests\Unit\Fixture\Passes;
use Phil\WalletPasses\Tests\Unit\Fixture\Recorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(WalletApi::class)]
#[CoversClass(GoogleAccessTokens::class)]
#[CoversClass(GoogleValues::class)]
#[CoversClass(EventTicketClass::class)]
#[CoversClass(EventTicketObject::class)]
#[CoversClass(GenericClass::class)]
#[CoversClass(GenericObject::class)]
#[CoversClass(RemoteImage::class)]
#[CoversClass(TextModule::class)]
#[CoversClass(ServiceRefused::class)]
#[CoversClass(Unreachable::class)]
final class WalletApiTest extends TestCase
{
    private const array TOKEN = [200, '{"access_token":"token-1","expires_in":3600}'];

    private const string BASE = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    private static string $account;

    private MockClock $clock;

    public static function setUpBeforeClass(): void
    {
        self::$account = Authority::serviceAccount()[0];
    }

    protected function setUp(): void
    {
        $this->clock = new MockClock('2027-01-02T03:04:05Z');
    }

    public function testAnExistingClassIsReplaced(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}']]);
        $this->api($recorder)->putClass($this->event());

        self::assertSame(['POST https://oauth2.googleapis.com/token', 'PUT '.self::BASE.'eventTicketClass/3388.event-1'], $this->calls($recorder));
        self::assertStringContainsString('Authorization: Bearer token-1', $recorder->requests[1]['headers']);
        self::assertSame([
            'id' => '3388.event-1',
            'issuerName' => 'Example Hall',
            'reviewStatus' => 'UNDER_REVIEW',
            'eventName' => ['defaultValue' => ['language' => 'en', 'value' => 'Big Night'], 'translatedValues' => [['language' => 'fr', 'value' => 'Grande nuit']]],
            'venue' => ['name' => ['defaultValue' => ['language' => 'en', 'value' => 'Hall'], 'translatedValues' => [['language' => 'fr', 'value' => 'Salle']]], 'address' => ['defaultValue' => ['language' => 'en', 'value' => '1 Main St'], 'translatedValues' => [['language' => 'fr', 'value' => '1, rue Main']]]],
            // The night the clocks go back: the offset is the one given.
            'dateTime' => ['doorsOpen' => '2027-11-07T00:30:00-04:00', 'start' => '2027-11-07T01:30:00-04:00', 'end' => '2027-11-07T01:30:00-05:00'],
            'hexBackgroundColor' => '#102030',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        ], json_decode($recorder->requests[1]['body'], true));
    }

    public function testAMissingObjectIsCreatedAndTheNameStaysHereByDefault(): void
    {
        $recorder = new Recorder([self::TOKEN, [404, '{}'], [200, '{}']]);
        $this->api($recorder)->putObject(Passes::ticket(), notify: true);

        self::assertSame('POST '.self::BASE.'eventTicketObject', $this->calls($recorder)[2]);
        self::assertStringContainsString('"notifyPreference":"NOTIFY_ON_UPDATE"', $recorder->requests[1]['body']);
        self::assertStringNotContainsString('notifyPreference', $recorder->requests[2]['body']);
        self::assertStringNotContainsString('ticketHolderName', $recorder->requests[2]['body']);
    }

    public function testTheNameIsSentWhenTheApplicationGivesIt(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}']]);
        $this->api($recorder)->putObject(Passes::ticket('Ada Example'));

        self::assertStringContainsString('"ticketHolderName":"Ada Example"', $recorder->requests[1]['body']);
        self::assertStringNotContainsString('notifyPreference', $recorder->requests[1]['body']);
    }

    public function testAnObjectCreatedTwiceAtOnceIsReplaced(): void
    {
        $recorder = new Recorder([self::TOKEN, [404, '{}'], [409, '{}'], [200, '{}']]);
        $this->api($recorder)->putObject(Passes::ticket());

        self::assertSame('PUT '.self::BASE.'eventTicketObject/3388000000012345678.ticket-1', $this->calls($recorder)[3]);
    }

    public function testTheStateAloneIsChanged(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}']]);
        $this->api($recorder)->setState(Passes::ticket(), ObjectState::Inactive);

        self::assertSame('PATCH '.self::BASE.'eventTicketObject/3388000000012345678.ticket-1', $this->calls($recorder)[1]);
        self::assertSame('{"state":"INACTIVE"}', $recorder->requests[1]['body']);
    }

    public function testARefusedTokenIsReplacedOnce(): void
    {
        $recorder = new Recorder([self::TOKEN, [401, '{}'], [200, '{"access_token":"token-2","expires_in":3600}'], [401, '{"error":{"status":"UNAUTHENTICATED"}}']]);

        try {
            $this->api($recorder)->putClass(new GenericClass('3388.club'));
            self::fail('The second refusal is final.');
        } catch (ServiceRefused $serviceRefused) {
            self::assertSame(401, $serviceRefused->status);
            self::assertSame('UNAUTHENTICATED', $serviceRefused->reason);
            self::assertSame('Google refused the request: status 401, UNAUTHENTICATED.', $serviceRefused->getMessage());
            self::assertStringContainsString('Bearer token-2', $recorder->requests[3]['headers']);
        }
    }

    public function testTheTokenIsKeptUntilAMinuteBeforeItExpires(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}'], [200, '{}'], self::TOKEN, [200, '{}']]);
        $api = $this->api($recorder);
        $api->putClass(new GenericClass('3388.club'));

        $this->clock->sleep(3539);
        $api->putClass(new GenericClass('3388.club'));
        $this->clock->sleep(1);
        $api->putClass(new GenericClass('3388.club'));

        self::assertSame('POST https://oauth2.googleapis.com/token', $this->calls($recorder)[3]);
    }

    public function testABusyOrSilentGoogleIsToBeAskedAgain(): void
    {
        foreach ([[429, '{}'], [500, '{}'], [503, 'oops'], null] as $answer) {
            try {
                $this->api(new Recorder([self::TOKEN, $answer]))->putObject(Passes::ticket());
                self::fail('Google did not take the object.');
            } catch (Unreachable $unreachable) {
                self::assertStringNotContainsString('token-1', $unreachable->getMessage());
                self::assertSame(0, $unreachable->getCode());
                self::assertSame(null === $answer, $unreachable->getPrevious() instanceof SafeHttpException);
            }
        }
    }

    public function testAGenericPassIsWritten(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}']]);
        $this->api($recorder)->putObject(new GenericObject(
            '3388.card-1',
            '3388.club',
            Passes::text('Club', 'Club'),
            Passes::text('Member', 'Membre'),
            barcode: new Barcode(BarcodeFormat::Code128, '42', '42'),
            validUntil: new DateTimeImmutable('2028-01-01T00:00:00-05:00'),
            logo: new RemoteImage('https://example.org/logo.png', Passes::text('Logo', 'Logo')),
            background: Color::fromHex('#102030'),
            texts: [new TextModule('level', Passes::text('Level', 'Palier'), Passes::text('Gold', 'Or'))],
        ));

        self::assertStringContainsString('"https://example.org/logo.png"', $recorder->requests[1]['body']);
        self::assertSame([
            'id' => '3388.card-1',
            'classId' => '3388.club',
            'state' => 'ACTIVE',
            'cardTitle' => $this->written('Club', 'Club'),
            'header' => $this->written('Member', 'Membre'),
            'barcode' => ['type' => 'CODE_128', 'value' => '42', 'alternateText' => '42'],
            'validTimeInterval' => ['end' => ['date' => '2028-01-01T00:00:00-05:00']],
            'logo' => ['sourceUri' => ['uri' => 'https://example.org/logo.png'], 'contentDescription' => $this->written('Logo', 'Logo')],
            'hexBackgroundColor' => '#102030',
            'textModulesData' => [['id' => 'level', 'localizedHeader' => $this->written('Level', 'Palier'), 'localizedBody' => $this->written('Gold', 'Or')]],
        ], json_decode($recorder->requests[1]['body'], true));
    }

    public function testWhatIsNotGivenIsNotWritten(): void
    {
        $text = Passes::text('Night', 'Nuit');

        self::assertSame(['id' => '1.a', 'multipleDevicesAndHoldersAllowedStatus' => 'MULTIPLE_HOLDERS'], new GenericClass('1.a', Holders::SeveralPeople)->toArray());
        self::assertSame(['id', 'classId', 'state', 'cardTitle', 'header'], array_keys(new GenericObject('1.b', '1.a', $text, $text)->toArray()));
        self::assertSame(['id' => '1.b', 'classId' => '1.a', 'state' => 'ACTIVE', 'barcode' => ['type' => 'QR_CODE', 'value' => 'ADMIT-42'], 'ticketNumber' => '42'], new EventTicketObject('1.b', '1.a', Passes::qr(), ticketNumber: '42')->toArray());

        // The doors may open as the event starts.
        $starts = new DateTimeImmutable('2027-01-01T10:00:00Z');
        $class = new EventTicketClass('1.a', 'Example Hall', $text, $text, $text, $starts, doorsOpenAt: $starts)->toArray();
        self::assertSame(['doorsOpen' => '2027-01-01T10:00:00+00:00', 'start' => '2027-01-01T10:00:00+00:00'], $class['dateTime'] ?? null);
        $class = new EventTicketClass('1.a', 'Example Hall', $text, $text, $text, $starts)->toArray();
        self::assertSame(['start' => '2027-01-01T10:00:00+00:00'], $class['dateTime'] ?? null);
        self::assertArrayNotHasKey('hexBackgroundColor', $class);
    }

    public function testEachBarcodeHasItsNameAtGoogle(): void
    {
        $names = array_map(static fn (BarcodeFormat $format): string => GoogleValues::barcode(new Barcode($format, '1'))['type'] ?? '', BarcodeFormat::cases());

        self::assertSame(['QR_CODE', 'PDF_417', 'AZTEC', 'CODE_128'], $names);
    }

    /**
     * @param Closure(): mixed $make
     */
    #[DataProvider('refusedValues')]
    public function testAValueIsRefused(Closure $make): void
    {
        $this->expectException(PassRefused::class);

        $make();
    }

    /**
     * @return iterable<string, array{Closure(): mixed}>
     */
    public static function refusedValues(): iterable
    {
        $text = Passes::text('Night', 'Nuit');
        $day = new DateTimeImmutable('2027-01-01T10:00:00Z');

        yield 'no number of issuer' => [static fn (): string => GoogleValues::id('x1.a')];
        yield 'a space in an identifier' => [static fn (): string => GoogleValues::id('1.a b')];
        yield 'an identifier ended by a line' => [static fn (): string => GoogleValues::id("1.a\n")];
        yield 'the identifier of a generic class' => [static fn (): GenericClass => new GenericClass('club')];
        yield 'the identifier of an event' => [static fn (): EventTicketClass => new EventTicketClass('event', 'Example Hall', $text, $text, $text, $day)];
        yield 'the name of an issuer on two lines' => [static fn (): EventTicketClass => new EventTicketClass('1.a', "Example\nHall", $text, $text, $text, $day)];
        yield 'the name of a holder on two lines' => [static fn (): EventTicketObject => Passes::ticket("Ada\nExample")];
        yield 'a number of ticket on two lines' => [static fn (): EventTicketObject => new EventTicketObject('1.b', '1.a', Passes::qr(), ticketNumber: "4\n2")];
        yield 'a card of another issuer' => [static fn (): GenericObject => new GenericObject('2.b', '1.a', $text, $text)];
        yield 'a card that ends as it starts' => [static fn (): GenericObject => new GenericObject('1.b', '1.a', $text, $text, validFrom: $day, validUntil: $day)];
        yield 'two texts of one identifier' => [static fn (): GenericObject => new GenericObject('1.b', '1.a', $text, $text, texts: [new TextModule('a', $text, $text), new TextModule('a', $text, $text)])];
        yield 'a space before the identifier of a text' => [static fn (): TextModule => new TextModule(' a', $text, $text)];
        yield 'a space after the identifier of a text' => [static fn (): TextModule => new TextModule('a ', $text, $text)];
        yield 'the identifier of a text ended by a line' => [static fn (): TextModule => new TextModule("a\n", $text, $text)];
    }

    public function testTheTokenIsAskedForAsGoogleSays(): void
    {
        $recorder = new Recorder([self::TOKEN, [200, '{}']]);
        $this->api($recorder)->putClass(new GenericClass('3388.club'));

        self::assertStringContainsStringIgnoringCase('Content-Type: application/x-www-form-urlencoded', $recorder->requests[0]['headers']);
        parse_str($recorder->requests[0]['body'], $form);
        self::assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type'] ?? null);
        self::assertIsString($form['assertion'] ?? null);
        self::assertSame([
            'iss' => 'wallet@example.iam.gserviceaccount.com',
            'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => 1798859045,
            'exp' => 1798862645,
        ], json_decode((string) base64_decode(strtr(explode('.', $form['assertion'])[1] ?? '', '-_', '+/'), true), true));
    }

    public function testATokenThatWouldAddAHeaderIsNotUsed(): void
    {
        $this->expectExceptionObject(Unreachable::because('Google answered the request for an access token without one.'));

        $this->api(new Recorder([[200, '{"access_token":"a\\n"}']]))->putClass(new GenericClass('3388.club'));
    }

    public function testARedirectionIsNotFollowed(): void
    {
        self::assertSame(0, WalletApi::limits()->maxRedirects);
    }

    public function testATokenIsNotKeptLongerThanGoogleSays(): void
    {
        $recorder = new Recorder([[200, '{"access_token":"token-1","expires_in":120}'], [200, '{}'], self::TOKEN, [200, '{}']]);
        $api = $this->api($recorder);
        $api->putClass(new GenericClass('3388.club'));

        $this->clock->sleep(60);
        $api->putClass(new GenericClass('3388.club'));

        self::assertCount(4, $recorder->requests);
    }

    /**
     * @param array{int, string}|null                       $answer
     * @param class-string<ServiceRefused|Unreachable>|null $thrown
     */
    #[DataProvider('tokenAnswers')]
    public function testEachAnswerToTheRequestForATokenHasItsOutcome(?array $answer, ?string $thrown, ?string $reason = null): void
    {
        $recorder = new Recorder([$answer, [200, '{}']]);

        try {
            $this->api($recorder)->putClass(new GenericClass('3388.club'));
            self::assertNull($thrown);
            self::assertCount(2, $recorder->requests);
        } catch (ServiceRefused|Unreachable $exception) {
            self::assertSame($thrown, $exception::class);
            self::assertCount(1, $recorder->requests);
            self::assertSame($reason, $exception instanceof ServiceRefused ? $exception->reason : null);
        }
    }

    /**
     * @return iterable<string, array{0: array{int, string}|null, 1: class-string<ServiceRefused|Unreachable>|null, 2?: string}>
     */
    public static function tokenAnswers(): iterable
    {
        yield 'no lifetime' => [[200, '{"access_token":"a"}'], null];
        yield 'values it adds' => [[200, '{"access_token":"a","more":[[[[[[]]]]]]}'], null];
        yield 'values too deep' => [[200, '{"access_token":"a","more":[[[[[[[]]]]]]]}'], Unreachable::class];
        yield 'too many requests' => [[429, '{}'], Unreachable::class];
        yield 'server error' => [[500, '{}'], Unreachable::class];
        yield 'refused account' => [[400, '{"error":"invalid_grant"}'], ServiceRefused::class, 'invalid_grant'];
        yield 'no answer' => [null, Unreachable::class];
        yield 'status before 429' => [[428, '{}'], ServiceRefused::class];
        yield 'status after 429' => [[430, '{}'], ServiceRefused::class];
        yield 'no token' => [[200, '{}'], Unreachable::class];
        yield 'a token with a space before it' => [[200, '{"access_token":" a"}'], Unreachable::class];
        yield 'a token with a space after it' => [[200, '{"access_token":"a "}'], Unreachable::class];
        yield 'a token ended by a line' => [[200, '{"access_token":"a\\n"}'], Unreachable::class];
        yield 'a lifetime that is no number' => [[200, '{"access_token":"a","expires_in":"3600"}'], Unreachable::class];
    }

    public function testAnObjectAndItsClassHaveTheSameIssuer(): void
    {
        $this->expectException(PassRefused::class);

        new EventTicketObject('1.a', '2.b', Passes::qr());
    }

    public function testAWindowThatLastsLessThanASecondIsRefused(): void
    {
        $from = new DateTimeImmutable('2027-01-01T10:00:00.100-05:00');
        self::assertSame(['start' => ['date' => '2027-01-01T10:00:00-05:00'], 'end' => ['date' => '2027-01-01T10:00:01-05:00']], GoogleValues::interval($from, $from->modify('+900 milliseconds')));

        $this->expectException(PassRefused::class);
        new EventTicketObject('1.a', '1.b', Passes::qr(), validFrom: $from, validUntil: $from->modify('+800 milliseconds'));
    }

    /**
     * @param array{endsAt?: string, doorsOpenAt?: string} $dates
     */
    #[DataProvider('refusedDates')]
    public function testAnEventInTheWrongOrderIsRefused(array $dates): void
    {
        $this->expectException(PassRefused::class);
        $text = Passes::text('Night', 'Nuit');

        new EventTicketClass('1.a', 'Example Hall', $text, $text, $text, new DateTimeImmutable('2027-01-01T10:00:00Z'), ...array_map(static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date), $dates));
    }

    /**
     * @return iterable<string, array{array{endsAt?: string, doorsOpenAt?: string}}>
     */
    public static function refusedDates(): iterable
    {
        yield 'ends as it starts' => [['endsAt' => '2027-01-01T10:00:00.900Z']];
        yield 'ends before' => [['endsAt' => '2027-01-01T09:00:00Z']];
        yield 'opens after' => [['doorsOpenAt' => '2027-01-01T10:00:01Z']];
    }

    private function api(Recorder $recorder): WalletApi
    {
        return new WalletApi($recorder->client(), ServiceAccount::fromJson(self::$account), $this->clock);
    }

    private function event(): EventTicketClass
    {
        return new EventTicketClass('3388.event-1', 'Example Hall', Passes::text('Big Night', 'Grande nuit'), Passes::text('Hall', 'Salle'), Passes::text('1 Main St', '1, rue Main'), new DateTimeImmutable('2027-11-07T01:30:00-04:00'), new DateTimeImmutable('2027-11-07T01:30:00-05:00'), new DateTimeImmutable('2027-11-07T00:30:00-04:00'), background: Color::fromHex('#102030'));
    }

    /**
     * @return list<string>
     */
    private function calls(Recorder $recorder): array
    {
        return array_map(static fn (array $request): string => $request['method'].' '.$request['url'], $recorder->requests);
    }

    /**
     * @return array<string, mixed>
     */
    private function written(string $english, string $french): array
    {
        return ['defaultValue' => ['language' => 'en', 'value' => $english], 'translatedValues' => [['language' => 'fr', 'value' => $french]]];
    }
}
