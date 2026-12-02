<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Browser;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;

/**
 * The Stimulus controllers `passkey` and `passkey-signal` in a headless Chrome, against a stand-in for WebAuthn that
 * records each call: the sign-in by conditional mediation started only beside a field whose `autocomplete` holds
 * `webauthn`, when `isConditionalMediationAvailable()` exists and says yes, given way to the button and started again
 * after it; the signals sent only through the methods the browser has, and no error when it has none or refuses them.
 *
 * It needs the chromedriver of the system and a build of Stimulus, named by the environment variable
 * `PHIL_STIMULUS_JS`; it is skipped without it. Run apart, like Infection: `composer test:browser`.
 */
#[CoversNothing]
final class PasskeyBrowserTest extends TestCase
{
    private const string HOST = '127.0.0.1';

    private const int PORT = 9191;

    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9591;

    private static ?WebServerManager $server = null;

    private static ?Client $browser = null;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $stimulus = (string) getenv('PHIL_STIMULUS_JS');

        if ('' === $stimulus || !is_file($stimulus)) {
            self::markTestSkipped('PHIL_STIMULUS_JS names no build of Stimulus.');
        }

        $public = __DIR__.'/public';
        self::$server = new WebServerManager($public, self::HOST, self::PORT, $public.'/index.php', '', ['PHIL_STIMULUS_JS' => (string) realpath($stimulus)]);
        self::$server->start();

        self::$browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT], 'http://'.self::HOST.':'.self::PORT);
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        self::$browser?->quit();
        self::$browser = null;
        self::$server?->quit();
        self::$server = null;
    }

    public function testAPasskeyPickedInTheAutofillSignsIn(): void
    {
        $this->open('/sign-in?case=available');
        $this->waitUntil('window.calls.some((call) => call[0] === "get")');

        self::assertSame([['available'], ['fetch', '/passkey/options', true], ['get', 'conditional', true]], $this->read('window.calls'));

        $this->browser()->executeScript('window.pick()');
        $this->waitUntil('location.hash === "#signed-in"');
        self::assertSame(['fetch', '/passkey/login', true], $this->read('window.calls.at(-1)'));
        self::assertSame('', $this->read('document.querySelector("[role=status]").textContent'));
        self::assertSame([], $this->read('window.errors'));
    }

    public function testTheButtonAbortsTheAutofillRequestAndStartsItAgainWhenItFails(): void
    {
        $this->open('/sign-in?case=available');
        $this->waitUntil('window.calls.some((call) => call[0] === "get")');

        $this->browser()->executeScript('document.querySelector("button[data-action]").click()');
        $this->waitUntil('window.calls.filter((call) => call[1] === "conditional").length === 2');

        self::assertSame([
            ['available'],
            ['fetch', '/passkey/options', true],
            ['get', 'conditional', true],
            ['aborted'],
            ['fetch', '/passkey/options', false],
            ['get', 'modal'],
            ['available'],
            ['fetch', '/passkey/options', true],
            ['get', 'conditional', true],
        ], $this->read('window.calls'));
        self::assertSame('Cancelled', $this->read('document.querySelector("[role=status]").textContent'), 'the aborted autofill request says nothing; the cancelled button does');
        self::assertSame([], $this->read('window.errors'));
    }

    /**
     * @return iterable<string, array{string, list<list<string>>}>
     */
    public static function noConditionalMediation(): iterable
    {
        yield 'unavailable' => ['unavailable', [['available']]];
        yield 'no isConditionalMediationAvailable()' => ['absent', []];
        yield 'isConditionalMediationAvailable() refused' => ['refused', []];
        yield 'no field with webauthn' => ['no-field', []];
        yield 'turned off' => ['off', []];
    }

    /**
     * @param list<list<string>> $calls
     */
    #[DataProvider('noConditionalMediation')]
    public function testNoAutofillRequestWithoutConditionalMediation(string $case, array $calls): void
    {
        $this->open('/sign-in?case='.$case);

        self::assertSame($calls, $this->read('window.calls'));
        self::assertSame('', $this->read('document.querySelector("[role=status]").textContent'));
        self::assertSame([], $this->read('window.errors'));
    }

    public function testTheSignalsNameThePasskeysThatRemainAndTheCurrentNames(): void
    {
        $this->open('/signals?case=present');

        // The driver hands an object back with its keys sorted: compared by key.
        self::assertEquals([
            ['all', ['rpId' => 'example.com', 'userId' => 'dXNlci0x', 'allAcceptedCredentialIds' => ['Y3JlZC0x', 'Y3JlZC0y']]],
            ['details', ['rpId' => 'example.com', 'userId' => 'dXNlci0x', 'name' => 'ada@example.com', 'displayName' => 'Ada Lovelace']],
        ], $this->read('window.calls'));
    }

    public function testWithoutCredentialIdsOnlyTheNamesAreSignalled(): void
    {
        $this->open('/signals?case=without-credentials');

        self::assertEquals([
            ['details', ['rpId' => 'example.com', 'userId' => 'dXNlci0x', 'name' => 'ada@example.com', 'displayName' => 'Ada Lovelace']],
        ], $this->read('window.calls'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noSignal(): iterable
    {
        yield 'no Signal API' => ['absent'];
        yield 'signals refused' => ['refused'];
        yield 'no WebAuthn' => ['no-webauthn'];
    }

    #[DataProvider('noSignal')]
    public function testABrowserWithoutTheSignalsGetsNoCallAndNoError(string $case): void
    {
        $this->open('/signals?case='.$case);

        self::assertSame([], $this->read('window.calls'));
        self::assertSame([], $this->read('window.errors'));
    }

    private function open(string $page): void
    {
        $this->browser()->request('GET', $page);
        $this->waitUntil('document.documentElement.dataset.settled === "true"');
    }

    private function browser(): Client
    {
        self::assertInstanceOf(Client::class, self::$browser);

        return self::$browser;
    }

    private function read(string $expression): mixed
    {
        return $this->browser()->executeScript('return '.$expression);
    }

    private function waitUntil(string $condition): void
    {
        $this->browser()->wait(10)->until(fn (): bool => true === $this->read('Boolean('.$condition.')'));
        self::assertTrue($this->read('Boolean('.$condition.')'), $condition);
    }
}
