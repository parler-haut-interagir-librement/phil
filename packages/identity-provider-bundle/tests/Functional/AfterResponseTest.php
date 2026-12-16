<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Infrastructure\Http\AccountController;
use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use Phil\IdentityProviderBundle\Tests\Functional\App\TestKernel;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\MemoryActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

/**
 * What a form that answers a known and an unknown address alike keeps until the response is out: the request is
 * handled, then the kernel terminates it, and nothing of the work may show in between.
 */
#[CoversClass(Accounts::class)]
#[CoversClass(AccountController::class)]
#[CoversClass(LoginLinkController::class)]
final class AfterResponseTest extends FunctionalTestCase
{
    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(identity: ['audit' => 'test.activity', 'activity' => ['log' => 'test.activity']]);
    }

    public function testARegistrationWritesNothingBeforeTheResponseIsOut(): void
    {
        $this->account('grace@example.com');

        foreach (['ada@example.com' => 1, 'grace@example.com' => 0] as $address => $verifications) {
            $known = $this->accounts()->findByEmail($address)?->id();
            $sent = \count(self::getMailerMessages());

            [$request, $response] = $this->handle('/register', 'Create the account', ['email' => $address, 'password' => self::PASSWORD]);
            self::assertStringContainsString('Check your email', (string) $response->getContent());
            self::assertSame($known, $this->accounts()->findByEmail($address)?->id(), 'No row is written before the response is out.');
            self::assertCount($sent, self::getMailerMessages());

            $this->terminate($request, $response);
            self::assertNotNull($this->accounts()->findByEmail($address));
            self::assertCount($sent + $verifications, self::getMailerMessages());
        }
    }

    public function testTheSignInLinkIsLookedUpSignedSentAndJournaledOnceTheResponseIsOut(): void
    {
        $account = $this->account();
        $sent = \count(self::getMailerMessages());

        [$request, $response] = $this->handle('/login/link', 'Send me a link', ['email' => 'ada@example.com']);
        self::assertStringContainsString('Check your email', (string) $response->getContent());
        self::assertCount($sent, self::getMailerMessages());
        self::assertNotContains(IdentityEventType::LoginLinkSent, $this->journaled($account->id()));

        $this->terminate($request, $response);
        self::assertCount($sent + 1, self::getMailerMessages());
        self::assertContains(IdentityEventType::LoginLinkSent, $this->journaled($account->id()));
    }

    /**
     * The form of the page posted to the kernel directly, in the session of the browser, without terminating it.
     *
     * @param array<string, string> $fields
     *
     * @return array{Request, Response}
     */
    private function handle(string $page, string $button, array $fields): array
    {
        $form = $this->client->request('GET', $page)->selectButton($button)->form($fields);
        $request = Request::create($form->getUri(), 'POST', $form->getPhpValues(), $this->client->getCookieJar()->allRawValues($form->getUri()));
        $response = $this->client->getKernel()->handle($request);
        self::assertSame(200, $response->getStatusCode());

        return [$request, $response];
    }

    private function terminate(Request $request, Response $response): void
    {
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TerminableInterface::class, $kernel);
        $kernel->terminate($request, $response);
    }

    /**
     * @return list<IdentityEventType>
     */
    private function journaled(string $accountId): array
    {
        $entries = $this->service(MemoryActivity::class, 'test.activity')->entries($accountId, new DateTimeImmutable('@0'));

        return array_values(array_map(static fn (ActivityEntry $entry): IdentityEventType => $entry->type, [...$entries]));
    }
}
