<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Phil\Webauthn\Algorithm;
use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\Base64Url;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\PublicKey;
use Phil\WebauthnFixtures\Authenticator;
use Phil\WebauthnFixtures\CborWriter;
use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Exception\NoPasskey;
use Phil\WebauthnStepUp\Exception\Refused;
use Phil\WebauthnStepUp\Internal\AssertionResponse;
use Phil\WebauthnStepUp\Memory\InMemoryStore;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;
use Phil\WebauthnStepUp\StoredCredential;
use Phil\WebauthnStepUp\Tests\Support\Credentials;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(StepUp::class)]
#[CoversClass(AssertionResponse::class)]
#[CoversClass(Confirmation::class)]
#[CoversClass(Refused::class)]
#[CoversClass(NoPasskey::class)]
final class StepUpTest extends TestCase
{
    private MockClock $clock;

    private InMemoryStore $store;

    private Credentials $credentials;

    private Authenticator $authenticator;

    private StepUp $stepUp;

    private SensitiveAction $action;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00');
        $this->store = new InMemoryStore();
        $this->authenticator = new Authenticator();
        $this->credentials = new Credentials(['ada' => [
            new StoredCredential('other', PublicKey::fromCose(new Authenticator(Algorithm::EdDSA)->cose()), 0, null, null),
            new StoredCredential('credential-1', PublicKey::fromCose($this->authenticator->cose()), 0, 'user-1', null),
        ]]);
        $this->stepUp = new StepUp(new RelyingParty('example.com', ['https://example.com', 'https://www.example.com'], 120), $this->credentials, $this->store, $this->store, $this->clock);
        $this->action = new SensitiveAction('site.delete', ['site' => 42], 0);
    }

    public function testTheOptionsAskForAVerifiedPersonAndOneOfTheirPasskeys(): void
    {
        $options = $this->stepUp->options('ada', $this->action);
        $challenge = Base64Url::decode($options['challenge']);

        self::assertSame(48, \strlen($challenge));
        self::assertSame($this->action->digest(), substr($challenge, 16));
        self::assertSame('example.com', $options['rpId']);
        self::assertSame(120_000, $options['timeout']);
        self::assertSame('required', $options['userVerification']);
        self::assertSame([['type' => 'public-key', 'id' => 'b3RoZXI'], ['type' => 'public-key', 'id' => Authenticator::encode('credential-1')]], $options['allowCredentials']);
        self::assertNotSame($options['challenge'], $this->stepUp->options('ada', $this->action)['challenge']);
    }

    public function testAPersonWithoutPasskeyCannotConfirm(): void
    {
        $this->expectException(NoPasskey::class);

        $this->stepUp->options('bob', $this->action);
    }

    public function testAGoodAnswerConfirmsTheActionAndRecordsTheUse(): void
    {
        $confirmation = $this->confirm($this->stepUp->options('ada', $this->action)['challenge']);

        self::assertSame('ada', $confirmation->user);
        self::assertSame($this->action->digest(), $confirmation->actionDigest);
        self::assertSame($this->clock->now()->getTimestamp(), $confirmation->confirmedAt);
        self::assertSame('credential-1', $confirmation->credentialId);
        self::assertFalse($confirmation->backedUp);
        self::assertSame([['ada', 'credential-1', 1]], $this->credentials->uses);
        self::assertSame($confirmation, $this->store->find('ada', $this->action->digest()));
        self::assertTrue($this->stepUp->isConfirmed('ada', $this->action));
        self::assertFalse($this->stepUp->isConfirmed('bob', $this->action));
        self::assertFalse($this->stepUp->isConfirmed('ada', new SensitiveAction('site.delete', ['site' => 43])));
    }

    public function testEachAlgorithmAndKeyFormVerifies(): void
    {
        foreach (Algorithm::cases() as $algorithm) {
            $authenticator = new Authenticator($algorithm);

            foreach ([PublicKey::fromCose($authenticator->cose()), PublicKey::fromSpki($authenticator->spki())] as $key) {
                $this->credentials->credentials['ada'] = [new StoredCredential('credential-1', $key, 0, null, null)];
                $answer = $authenticator->assert($this->stepUp->options('ada', $this->action)['challenge'], flags: 0x1D);

                self::assertTrue($this->stepUp->confirm('ada', $this->action, $answer['json'])->backedUp, $algorithm->name);
            }
        }
    }

    public function testExtensionsInTheAuthenticatorDataAreSignedOver(): void
    {
        $answer = $this->authenticator->assert($this->stepUp->options('ada', $this->action)['challenge'], flags: 0x85, extensions: CborWriter::map(['credProtect' => 2]));

        self::assertSame('ada', $this->stepUp->confirm('ada', $this->action, $answer['json'])->user);
    }

    public function testAnAnswerWithoutUserHandleIsReadAsTheCredentialSays(): void
    {
        $this->confirm($this->stepUp->options('ada', $this->action)['challenge'], userHandle: null);
        $this->credentials->credentials['ada'] = [new StoredCredential('credential-1', PublicKey::fromCose($this->authenticator->cose()), 1, null, null)];

        self::assertSame('ada', $this->confirm($this->stepUp->options('ada', $this->action)['challenge'], signCount: 2, userHandle: 'anyone')->user);
    }

    public function testAChallengeIsUsedOnce(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $this->confirm($challenge);

        $this->expectExceptionObject(Refused::expired());
        $this->confirm($challenge, signCount: 2);
    }

    public function testAChallengeIsSpentEvenByAnAnswerThatFails(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];

        try {
            $this->confirm($challenge, flags: 0x01);
            self::fail('An unverified person confirmed.');
        } catch (Refused $refused) {
            self::assertSame(Refused::REFUSED, $refused->reason);
        }

        $this->expectExceptionObject(Refused::expired());
        $this->confirm($challenge);
    }

    public function testAChallengeAnswersItsOwnActionOnly(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $other = new SensitiveAction('site.delete', ['site' => 43]);
        $this->stepUp->options('ada', $other);

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('another challenge');
        $this->stepUp->confirm('ada', $other, $this->authenticator->assert($challenge)['json']);
    }

    public function testAnAnswerForAnotherPersonFindsNoChallenge(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];

        $this->expectExceptionObject(Refused::expired());
        $this->stepUp->confirm('bob', $this->action, $this->authenticator->assert($challenge)['json']);
    }

    public function testAChallengeLapsesAfterTheTimeout(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $this->clock->sleep(120);
        $this->confirm($challenge);
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $this->clock->sleep(121);

        $this->expectExceptionObject(Refused::expired());
        $this->confirm($challenge, signCount: 2);
    }

    public function testAChallengeFromTheFutureIsRefused(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $this->clock->modify('-1 second');

        $this->expectExceptionObject(Refused::expired());
        $this->confirm($challenge);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storedChallenges(): iterable
    {
        yield 'no space' => ['1700000000'];
        yield 'no time' => [' challenge'];
        yield 'a time that is not a number' => ['soon challenge'];
        yield 'a signed time' => ['+1764928800 challenge'];
        yield 'a time too long' => ['17649288000000000000 challenge'];
    }

    #[DataProvider('storedChallenges')]
    public function testAStoredChallengeThatCannotBeReadIsExpired(string $stored): void
    {
        $this->stepUp->options('ada', $this->action);
        $key = Base64Url::encode(hash('sha256', '3:ada'.$this->action->digest(), true));
        self::assertNotNull($this->store->take($key));
        $this->store->put($key, $stored);

        $this->expectExceptionObject(Refused::expired());
        $this->confirm('challenge');
    }

    public function testAChallengeKeptWithAnEarlierTimeStillHolds(): void
    {
        $this->stepUp->options('ada', $this->action);
        $key = Base64Url::encode(hash('sha256', '3:ada'.$this->action->digest(), true));
        $this->store->take($key);
        $this->store->put($key, ($this->clock->now()->getTimestamp() - 5).' challenge with spaces');

        self::assertSame('ada', $this->confirm('challenge with spaces')->user);
    }

    /**
     * @return iterable<string, array{callable(Authenticator, string): array{json: string, clientDataJSON: string, authenticatorData: string}, string}>
     */
    public static function refusedAnswers(): iterable
    {
        yield 'a registration' => [static fn (Authenticator $a, string $c): array => $a->assert($c, clientData: ['type' => 'webauthn.create']), 'another ceremony'];
        yield 'another origin' => [static fn (Authenticator $a, string $c): array => $a->assert($c, clientData: ['origin' => 'https://evil.example']), 'origin'];
        yield 'an origin with a slash' => [static fn (Authenticator $a, string $c): array => $a->assert($c, clientData: ['origin' => 'https://example.com/']), 'origin'];
        yield 'a cross-origin frame' => [static fn (Authenticator $a, string $c): array => $a->assert($c, clientData: ['crossOrigin' => true]), 'origin'];
        yield 'another relying party' => [static fn (Authenticator $a, string $c): array => $a->assert($c, rpId: 'evil.example'), 'another relying party'];
        yield 'nobody present' => [static fn (Authenticator $a, string $c): array => $a->assert($c, flags: 0x04), 'not present'];
        yield 'a touch without verification' => [static fn (Authenticator $a, string $c): array => $a->assert($c, flags: 0x01), 'not verified'];
        yield 'an unknown passkey' => [static fn (Authenticator $a, string $c): array => $a->assert($c, credentialId: 'stolen'), 'not one of the person'];
        yield 'another user handle' => [static fn (Authenticator $a, string $c): array => $a->assert($c, userHandle: 'user-2'), 'another user handle'];
        yield 'attested credential data' => [static fn (Authenticator $a, string $c): array => $a->assert($c, flags: 0x45), 'attested credential data'];
        yield 'bytes after the data' => [static fn (Authenticator $a, string $c): array => $a->assert($c, extensions: "\x00"), 'bytes after'];
    }

    /**
     * @param callable(Authenticator, string): array{json: string, clientDataJSON: string, authenticatorData: string} $answer
     */
    #[DataProvider('refusedAnswers')]
    public function testAnAnswerThatDoesNotHoldIsRefused(callable $answer, string $why): void
    {
        $answer = $answer($this->authenticator, $this->stepUp->options('ada', $this->action)['challenge']);

        try {
            $this->stepUp->confirm('ada', $this->action, $answer['json']);
            self::fail('The answer was accepted.');
        } catch (Refused $refused) {
            self::assertSame(Refused::REFUSED, $refused->reason);
            self::assertStringContainsString($why, $refused->getMessage());
        }

        self::assertSame([], $this->credentials->uses);
        self::assertFalse($this->stepUp->isConfirmed('ada', $this->action));
    }

    public function testABadSignatureIsRefused(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];
        $answer = $this->authenticator->assert($challenge, tamper: static fn (array $answer): array => self::response($answer, 'signature', Authenticator::encode(new Authenticator()->sign('something else'))));

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('signature');
        $this->stepUp->confirm('ada', $this->action, $answer['json']);
    }

    public function testAnotherPasskeyOfThePersonDoesNotVerifyTheSignature(): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains('signature');
        $this->stepUp->confirm('ada', $this->action, $this->authenticator->assert($challenge, credentialId: 'other')['json']);
    }

    /**
     * @return iterable<string, array{?bool, int, bool}>
     */
    public static function eligibilities(): iterable
    {
        yield 'not known' => [null, 0x0D, true];
        yield 'eligible still' => [true, 0x1D, true];
        yield 'not eligible still' => [false, 0x05, true];
        yield 'gained' => [false, 0x1D, false];
        yield 'lost' => [true, 0x05, false];
    }

    #[DataProvider('eligibilities')]
    public function testABackupEligibilityKeptByTheApplicationNeverChanges(?bool $stored, int $flags, bool $accepted): void
    {
        $this->credentials->credentials['ada'] = [new StoredCredential('credential-1', PublicKey::fromCose($this->authenticator->cose()), 0, null, $stored)];

        if (!$accepted) {
            $this->expectException(Refused::class);
            $this->expectExceptionMessageIsOrContains('changed its backup eligibility');
        }

        $answer = $this->authenticator->assert($this->stepUp->options('ada', $this->action)['challenge'], flags: $flags);

        self::assertSame('ada', $this->stepUp->confirm('ada', $this->action, $answer['json'])->user);
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function counters(): iterable
    {
        yield 'no counter on either side' => [0, 0, true];
        yield 'a counter that starts' => [0, 1, true];
        yield 'a counter that moves forward' => [5, 6, true];
        yield 'a counter that stays' => [5, 5, false];
        yield 'a counter that goes back' => [5, 4, false];
        yield 'a counter that stops' => [5, 0, false];
    }

    #[DataProvider('counters')]
    public function testACounterMustMoveForwardWhenTheAuthenticatorKeepsOne(int $stored, int $sent, bool $accepted): void
    {
        $this->credentials->credentials['ada'] = [new StoredCredential('credential-1', PublicKey::fromCose($this->authenticator->cose()), $stored, null, null)];

        try {
            $this->confirm($this->stepUp->options('ada', $this->action)['challenge'], signCount: $sent);
            self::assertTrue($accepted);
            self::assertSame([['ada', 'credential-1', $sent]], $this->credentials->uses);
        } catch (Refused $refused) {
            self::assertFalse($accepted);
            self::assertStringContainsString('cloned', $refused->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedAnswers(): iterable
    {
        yield 'not JSON' => ['{'];
        yield 'too long' => [str_repeat(' ', AssertionResponse::MAX_LENGTH + 1)];
        yield 'too deep' => ['{"a":{"b":{"c":{"d":1}}}}'];
        yield 'a list' => ['[]'];
        yield 'another type' => ['{"type":"password","response":{}}'];
        yield 'no response' => ['{"type":"public-key"}'];
        yield 'a response that is text' => ['{"type":"public-key","response":"x"}'];
        yield 'no identifier' => ['{"type":"public-key","response":{}}'];
    }

    #[DataProvider('malformedAnswers')]
    public function testAMalformedAnswerIsRefused(string $json): void
    {
        $this->stepUp->options('ada', $this->action);

        try {
            $this->stepUp->confirm('ada', $this->action, $json);
            self::fail('The answer was read.');
        } catch (Refused $refused) {
            self::assertSame(Refused::REFUSED, $refused->reason);
        }
    }

    /**
     * @return iterable<string, array{callable(array<mixed>): array<mixed>, string}>
     */
    public static function tamperedAnswers(): iterable
    {
        yield 'two identifiers' => [static fn (array $a): array => ['id' => 'b3RoZXI'] + $a, 'given twice'];
        yield 'an empty identifier' => [static fn (array $a): array => ['id' => '', 'rawId' => ''] + $a, 'empty'];
        yield 'an identifier too long' => [static fn (array $a): array => ['id' => Authenticator::encode(str_repeat('a', 1024)), 'rawId' => Authenticator::encode(str_repeat('a', 1024))] + $a, 'too long'];
        yield 'a padded identifier' => [static fn (array $a): array => ['id' => 'Y3JlZGVudGlhbC0x==', 'rawId' => 'Y3JlZGVudGlhbC0x=='] + $a, 'base64url'];
        yield 'an empty signature' => [static fn (array $a): array => self::response($a, 'signature', ''), 'signature is empty'];
        yield 'a signature too long' => [static fn (array $a): array => self::response($a, 'signature', Authenticator::encode(str_repeat('s', 1025))), 'too long'];
        yield 'a signature that is a number' => [static fn (array $a): array => self::response($a, 'signature', 7), 'no member signature'];
        yield 'no client data' => [static fn (array $a): array => self::response($a, 'clientDataJSON', null), 'no member clientDataJSON'];
        yield 'client data that is not JSON' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('{')), 'not JSON'];
        yield 'client data too long' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode(str_repeat(' ', ClientData::MAX_LENGTH + 1))), 'too long'];
        yield 'client data too deep' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('{"a":{"b":{"c":{"d":1}}}}')), 'not JSON'];
        yield 'client data without origin' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('{"type":"webauthn.get","challenge":"x"}')), 'an origin'];
        yield 'client data without type' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('{"challenge":"x","origin":"x"}')), 'an origin'];
        yield 'client data without challenge' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('{"type":"x","origin":"x"}')), 'an origin'];
        yield 'client data that is a string' => [static fn (array $a): array => self::response($a, 'clientDataJSON', Authenticator::encode('"x"')), 'an origin'];
        yield 'authenticator data cut short' => [static fn (array $a): array => self::response($a, 'authenticatorData', Authenticator::encode(str_repeat("\x05", 36))), '37 to 4096'];
        yield 'authenticator data too long' => [static fn (array $a): array => self::response($a, 'authenticatorData', Authenticator::encode(str_repeat("\x05", AuthenticatorData::MAX_LENGTH + 1))), '37 to 4096'];
        yield 'a user handle that is a number' => [static fn (array $a): array => self::response($a, 'userHandle', 7), 'no member userHandle'];
    }

    /**
     * @param callable(array<mixed>): array<mixed> $tamper
     */
    #[DataProvider('tamperedAnswers')]
    public function testATamperedAnswerIsRefusedForWhatItBreaks(callable $tamper, string $why): void
    {
        $challenge = $this->stepUp->options('ada', $this->action)['challenge'];

        $this->expectException(Refused::class);
        $this->expectExceptionMessageIsOrContains($why);
        $this->stepUp->confirm('ada', $this->action, $this->authenticator->assert($challenge, tamper: $tamper)['json']);
    }

    public function testTheLongestAnswersAreRead(): void
    {
        $authenticatorData = hash('sha256', 'example.com', true)."\x85".pack('N', 1).CborWriter::map([1 => CborWriter::bytes(str_repeat('e', 1024 - 37 - 5))]);
        self::assertSame(1024, \strlen($authenticatorData));
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => 'x', 'origin' => 'https://example.com', 'pad' => str_repeat('p', 4000)], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        $clientData .= str_repeat(' ', ClientData::MAX_LENGTH - \strlen($clientData));

        self::assertSame(AuthenticatorData::USER_PRESENT | AuthenticatorData::USER_VERIFIED | AuthenticatorData::EXTENSIONS, AuthenticatorData::parse($authenticatorData)->flags);
        self::assertSame('https://example.com', ClientData::parse($clientData)->origin);

        $id = Authenticator::encode(str_repeat('i', AssertionResponse::MAX_CREDENTIAL_ID));
        $json = json_encode(['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => ['clientDataJSON' => '', 'authenticatorData' => '', 'signature' => Authenticator::encode(str_repeat('s', AssertionResponse::MAX_SIGNATURE))]], \JSON_THROW_ON_ERROR);
        $json .= str_repeat(' ', AssertionResponse::MAX_LENGTH - \strlen($json));
        $response = AssertionResponse::parse($json);

        self::assertSame(AssertionResponse::MAX_CREDENTIAL_ID, \strlen($response->credentialId));
        self::assertSame(AssertionResponse::MAX_SIGNATURE, \strlen($response->signature));
        self::assertNull($response->userHandle);
    }

    public function testTheCounterIsReadAsAnUnsignedBigEndianInteger(): void
    {
        $data = AuthenticatorData::parse(str_repeat("\x00", 32)."\x01\xFF\xFE\xFD\xFC");

        self::assertSame(0xFFFEFDFC, $data->signCount);
        self::assertTrue($data->has(AuthenticatorData::USER_PRESENT));
        self::assertFalse($data->has(AuthenticatorData::USER_VERIFIED));
        self::assertSame(str_repeat("\x00", 32), $data->rpIdHash);
        self::assertTrue(ClientData::parse('{"type":"t","challenge":"c","origin":"o","crossOrigin":"yes"}')->crossOrigin);
        self::assertFalse(ClientData::parse('{"type":"t","challenge":"c","origin":"o"}')->crossOrigin);
    }

    public function testExtensionsMustBeOneCborItem(): void
    {
        $this->expectException(MalformedInput::class);

        AuthenticatorData::parse(str_repeat("\x00", 32)."\x85\x00\x00\x00\x01");
    }

    public function testAConfirmationForEachUseIsSpentOnceAndLapses(): void
    {
        $this->confirm($this->stepUp->options('ada', $this->action)['challenge']);
        $this->clock->sleep(SensitiveAction::ONCE_WINDOW);

        self::assertTrue($this->stepUp->isConfirmed('ada', $this->action));
        self::assertTrue($this->stepUp->spend('ada', $this->action));
        self::assertFalse($this->stepUp->isConfirmed('ada', $this->action));
        self::assertFalse($this->stepUp->spend('ada', $this->action));

        $this->confirm($this->stepUp->options('ada', $this->action)['challenge'], signCount: 2);
        $this->clock->sleep(SensitiveAction::ONCE_WINDOW + 1);

        self::assertFalse($this->stepUp->spend('ada', $this->action));
        self::assertNull($this->store->find('ada', $this->action->digest()));
    }

    public function testAConfirmationWithAFreshnessHoldsForItsMaxAge(): void
    {
        $action = new SensitiveAction('email.change', [], 300);
        $this->confirm($this->stepUp->options('ada', $action)['challenge'], action: $action);
        $this->clock->sleep(300);

        self::assertTrue($this->stepUp->isConfirmed('ada', $action));

        $this->clock->sleep(1);

        self::assertFalse($this->stepUp->isConfirmed('ada', $action));
    }

    private function confirm(string $challenge, int $flags = 0x05, int $signCount = 1, ?string $userHandle = 'user-1', ?SensitiveAction $action = null): Confirmation
    {
        return $this->stepUp->confirm('ada', $action ?? $this->action, $this->authenticator->assert($challenge, flags: $flags, signCount: $signCount, userHandle: $userHandle)['json']);
    }

    /**
     * @param array<mixed> $answer
     *
     * @return array<mixed>
     */
    private static function response(array $answer, string $member, mixed $value): array
    {
        $response = $answer['response'];
        self::assertIsArray($response);
        $response[$member] = $value;
        $answer['response'] = $response;

        return $answer;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storedTimesNearNow(): iterable
    {
        yield 'a sign before the time' => ['+%d challenge'];
        yield 'a letter after the time' => ['%dx challenge'];
        yield 'a new line after the time' => ["%d\n challenge"];
        yield 'no challenge after the time' => ['%d'];
    }

    #[DataProvider('storedTimesNearNow')]
    public function testAStoredTimeIsOnlyDigits(string $format): void
    {
        $this->stepUp->options('ada', $this->action);
        $key = Base64Url::encode(hash('sha256', '3:ada'.$this->action->digest(), true));
        $this->store->take($key);
        $this->store->put($key, \sprintf($format, $this->clock->now()->getTimestamp()));

        $this->expectExceptionObject(Refused::expired());
        $this->confirm('challenge');
    }

    public function testAnAnswerIsReadWithBounds(): void
    {
        $answer = json_decode($this->authenticator->assert('c')['json'], true, 8, \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        $long = json_encode($answer + ['pad' => str_repeat('p', AssertionResponse::MAX_LENGTH)], \JSON_THROW_ON_ERROR);

        foreach ([[$long, 'too long'], ['{"type":"password","response":{}}', 'public key credential'], ['{"type":"public-key","response":"x"}', 'public key credential'], ['"x"', 'public key credential']] as [$json, $why]) {
            try {
                AssertionResponse::parse($json);
                self::fail('The answer was read.');
            } catch (MalformedInput $malformed) {
                self::assertStringContainsString($why, $malformed->getMessage());
            }
        }
    }

    public function testAnAnswerMayCarryExtensionResultsEightLevelsDeep(): void
    {
        $answer = json_decode($this->authenticator->assert('c')['json'], true, 8, \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        $answer['clientExtensionResults'] = ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => 'g']]]]]];

        self::assertSame('credential-1', AssertionResponse::parse(json_encode($answer, \JSON_THROW_ON_ERROR))->credentialId);

        $answer['clientExtensionResults'] = ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g']]]]]]];

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('not JSON');
        AssertionResponse::parse(json_encode($answer, \JSON_THROW_ON_ERROR));
    }

    public function testClientDataIsReadFourLevelsDeep(): void
    {
        self::assertSame('o', ClientData::parse('{"type":"t","challenge":"c","origin":"o","tokenBinding":{"a":{"b":1}}}')->origin);

        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('not JSON');
        ClientData::parse('{"type":"t","challenge":"c","origin":"o","tokenBinding":{"a":{"b":[1]}}}');
    }
}
