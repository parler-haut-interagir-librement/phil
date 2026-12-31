<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application;

use Closure;
use Override;
use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Application\AccountLinks;
use Phil\IdentityProviderBundle\Application\Contract\LinkOrigin;
use Phil\IdentityProviderBundle\Application\Contract\Transactions;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\FormerSecrets;
use Phil\IdentityProviderBundle\Application\SignedLinks;
use Phil\IdentityProviderBundle\Domain\Model\Link\LinkToken;
use Phil\IdentityProviderBundle\Infrastructure\Http\TerminateAfterResponse;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkTokenRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Query;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingMailer;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

#[CoversClass(FormerSecrets::class)]
#[CoversClass(SignedLinks::class)]
#[CoversClass(AccountLinks::class)]
final class LinksTest extends TestCase
{
    private const string SECRET = 'a secret of the application, long enough';

    public function testALinkVerifiesItsAddressOnce(): void
    {
        $services = new Services($this->systemNow());
        $links = new SignedLinks(self::SECRET, $services->clock);
        $account = $services->account();
        $link = $links->sign(SignedLinks::VERIFY, $account);

        self::assertSame($services->clock->now()->getTimestamp() + 86_400, $link['expires']);
        self::assertTrue($links->verify(SignedLinks::VERIFY, $account, $link['expires'], $link['signature']));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
        self::assertFalse($links->verify(SignedLinks::VERIFY, $account, $link['expires'] + 1, $link['signature']));
        self::assertFalse($links->verify(SignedLinks::VERIFY, $account, $link['expires'], 'forged'));
        self::assertFalse(new SignedLinks('another secret of the application, as long', $services->clock)->verify(SignedLinks::VERIFY, $account, $link['expires'], $link['signature']));

        $account->verifyEmail($services->clock->now());
        self::assertFalse($links->verify(SignedLinks::VERIFY, $account, $link['expires'], $link['signature']));
    }

    public function testTheLinksMadeUnderAFormerSecretStillWork(): void
    {
        $services = new Services($this->systemNow());
        $account = $services->account();
        $new = 'the new secret of the application, as long';
        $older = 'a secret even older than the former one';

        foreach ([null, new InMemoryLinkTokenRepository()] as $tokens) {
            $former = new SignedLinks(self::SECRET, $services->clock, tokens: $tokens);
            $link = $former->sign(SignedLinks::RESET, $account);
            $rotated = new SignedLinks($new, $services->clock, tokens: $tokens, previousSecrets: [$older, self::SECRET]);

            self::assertFalse(new SignedLinks($new, $services->clock, tokens: $tokens)->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
            self::assertTrue($rotated->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
            self::assertFalse($rotated->verify(SignedLinks::VERIFY, $account, $link['expires'], $link['signature']));
            self::assertTrue($rotated->consume($link['signature']));
            self::assertSame(!$rotated->isStored(), $rotated->consume($link['signature']), 'A stored link is used once.');

            $fresh = $rotated->sign(SignedLinks::RESET, $account);
            self::assertTrue($rotated->verify(SignedLinks::RESET, $account, $fresh['expires'], $fresh['signature']));
            self::assertFalse($former->verify(SignedLinks::RESET, $account, $fresh['expires'], $fresh['signature']), 'No link is made under a former secret.');
        }
    }

    public function testAFormerSecretIsAsLongAsASecret(): void
    {
        $services = new Services($this->systemNow());
        new SignedLinks(self::SECRET, $services->clock, previousSecrets: [str_repeat('s', 32)]);

        $this->expectExceptionObject(InvalidValue::because('A former secret of the identity provider holds at least 32 bytes.'));

        new SignedLinks(self::SECRET, $services->clock, previousSecrets: [str_repeat('s', 32), str_repeat('s', 31)]);
    }

    public function testAResetLinkStopsWorkingOnceThePasswordChangedOrItExpired(): void
    {
        $services = new Services($this->systemNow());
        $links = new SignedLinks(self::SECRET, $services->clock, 100, 60);
        $account = $services->account();
        $link = $links->sign(SignedLinks::RESET, $account);

        self::assertSame($services->clock->now()->getTimestamp() + 60, $link['expires']);
        self::assertSame($services->clock->now()->getTimestamp() + 100, $links->sign(SignedLinks::VERIFY, $account)['expires']);
        self::assertTrue($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
        $account->verifyEmail($services->clock->now());
        self::assertTrue($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));

        $services->clock->modify('+61 seconds');
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
        $services->clock->modify('-61 seconds');

        $account->changePassword('new hash', $services->clock->now()->modify('+1 second'));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
    }

    public function testAResetLinkSentToTheFormerAddressStopsWorkingOnceTheAddressChanged(): void
    {
        $services = new Services($this->systemNow());

        foreach (['signed' => new SignedLinks(self::SECRET, $services->clock), 'stored' => new SignedLinks(self::SECRET, $services->clock, tokens: new InMemoryLinkTokenRepository())] as $mode => $links) {
            $confirmed = $services->account('ada@'.$mode.'.example');
            $link = $links->sign(SignedLinks::RESET, $confirmed);
            $confirmed->requestEmailChange('new@'.$mode.'.example');
            self::assertTrue($links->verify(SignedLinks::RESET, $confirmed, $link['expires'], $link['signature']), 'A change that only waits leaves the link working.');
            $confirmed->confirmEmailChange($services->clock->now());
            self::assertFalse($links->verify(SignedLinks::RESET, $confirmed, $link['expires'], $link['signature']));

            $changed = $services->account('bob@'.$mode.'.example');
            $link = $links->sign(SignedLinks::RESET, $changed);
            $changed->changeEmail('other@'.$mode.'.example');
            self::assertFalse($links->verify(SignedLinks::RESET, $changed, $link['expires'], $link['signature']));
        }
    }

    public function testTheLinksSentByEmail(): void
    {
        $services = new Services($this->systemNow());
        $mailer = new RecordingMailer();
        $links = new AccountLinks(new SignedLinks(self::SECRET, $services->clock), $this->urls(), $services->accounts, $services->journal, $mailer);
        $account = $services->account();
        $links->sendVerification($account);

        self::assertCount(1, $mailer->sent);
        [$message, $id, $url] = $mailer->sent[0];
        self::assertSame(['verify', $account->id()], [$message, $id]);
        self::assertStringStartsWith('https://id.example/verify-email?account='.$account->id().'&expires=', $url);
        self::assertStringNotContainsString('ada', $url);
        self::assertSame($url, preg_replace('/&signature=.*/', '', $links->verificationUrl($account)).substr($url, (int) strpos($url, '&signature=')));

        $query = Query::of($url);
        self::assertEquals($account, $links->account(SignedLinks::VERIFY, $query['account'], (int) $query['expires'], $query['signature']));
        self::assertNull($links->account(SignedLinks::VERIFY, 'unknown', (int) $query['expires'], $query['signature']));

        $account->verifyEmail($services->clock->now());
        $services->accounts->save($account);
        $links->sendVerification($account);
        self::assertCount(1, $mailer->sent);

        $links->requestPasswordReset('ADA@example.com');
        self::assertCount(2, $mailer->sent);
        self::assertSame('reset', $mailer->message(1)[0]);
        self::assertStringStartsWith('https://id.example/reset-password?account=', $mailer->message(1)[2]);
        self::assertSame(IdentityEventType::PasswordResetRequested->value, array_last($services->audit->actions()));

        $links->requestPasswordReset('nobody@example.com');
        $links->requestPasswordReset('not an address');
        self::assertCount(2, $mailer->sent);

        $account->disable($services->clock->now());
        $services->accounts->save($account);
        $links->requestPasswordReset('ada@example.com');
        self::assertCount(2, $mailer->sent);
        $query = Query::of($mailer->message(1)[2]);
        self::assertNull($links->account(SignedLinks::RESET, $query['account'], (int) $query['expires'], $query['signature']));
    }

    public function testWithAfterResponseAResetIsLookedUpSignedAndSentOnceTheResponseIsOut(): void
    {
        $services = new Services($this->systemNow());
        $mailer = new RecordingMailer();
        $afterResponse = new TerminateAfterResponse();
        $links = new AccountLinks(new SignedLinks(self::SECRET, $services->clock), $this->urls(), $services->accounts, $services->journal, $mailer, afterResponse: $afterResponse);
        $account = $services->account();
        $before = $services->audit->actions();

        $links->requestPasswordReset('ada@example.com');
        $links->requestPasswordReset('nobody@example.com');
        self::assertCount(0, $mailer->sent);
        self::assertSame($before, $services->audit->actions());

        $afterResponse->run();
        self::assertCount(1, $mailer->sent);
        self::assertSame(['reset', $account->id()], \array_slice($mailer->message(0), 0, 2));
        self::assertSame(IdentityEventType::PasswordResetRequested->value, array_last($services->audit->actions()));
    }

    public function testALinkConfirmsTheAddressThatWaitsOnceAndTheFormerOneIsTold(): void
    {
        $services = new Services($this->systemNow());
        $mailer = new RecordingMailer();
        $signed = new SignedLinks(self::SECRET, $services->clock, 100, 60);
        $links = new AccountLinks($signed, $this->urls(), $services->accounts, $services->journal, $mailer);
        $account = $services->account();
        $links->sendEmailChange($account);
        self::assertArrayNotHasKey(0, $mailer->sent, 'no change waits, no link');

        $account->requestEmailChange('ada@lovelace.example');
        $links->sendEmailChange($account);
        [$message, $id, $url] = $mailer->message(0);
        self::assertSame(['change', $account->id()], [$message, $id]);
        self::assertStringStartsWith('https://id.example/confirm-email?account='.$account->id().'&expires='.($services->clock->now()->getTimestamp() + 100).'&signature=', $url);
        self::assertStringNotContainsString('ada', $url);

        $query = Query::of($url);
        self::assertNull($links->account(SignedLinks::CHANGE, $query['account'], (int) $query['expires'], $query['signature']), 'the account stored waits for no address yet');
        $services->accounts->save($account);
        self::assertEquals($account, $links->account(SignedLinks::CHANGE, $query['account'], (int) $query['expires'], $query['signature']));
        self::assertNull($links->account(SignedLinks::VERIFY, $query['account'], (int) $query['expires'], $query['signature']));

        // Another address asked for meanwhile, or the change made, ends the link.
        $account->requestEmailChange('countess@lovelace.example');
        self::assertFalse($signed->verify(SignedLinks::CHANGE, $account, (int) $query['expires'], $query['signature']));
        $account->requestEmailChange('ada@lovelace.example');
        self::assertTrue($signed->verify(SignedLinks::CHANGE, $account, (int) $query['expires'], $query['signature']));
        $account->confirmEmailChange($services->clock->now());
        self::assertFalse($signed->verify(SignedLinks::CHANGE, $account, (int) $query['expires'], $query['signature']));

        $links->sendEmailChanged($account, 'ada@example.com');
        self::assertSame(['changed', $account->id(), 'ada@example.com'], $mailer->message(1));

        // Without a mailer, nothing is sent and nothing fails.
        $silent = new AccountLinks($signed, $this->urls(), $services->accounts, $services->journal);
        $account->requestEmailChange('countess@lovelace.example');
        $silent->sendEmailChange($account);
        $silent->sendEmailChanged($account, 'ada@example.com');

        $account->cancelEmailChange();
        $links->sendEmailChange($account);
        self::assertSame(['', '', ''], $mailer->message(2), 'no change waits any more');
    }

    public function testAStoredLinkWorksOnceAndCanBeRevoked(): void
    {
        $services = new Services($this->systemNow());
        $tokens = new InMemoryLinkTokenRepository();
        $links = new SignedLinks(self::SECRET, $services->clock, 100, 60, $tokens);
        $account = $services->account();
        $other = $services->account('bob@example.com');
        $link = $links->sign(SignedLinks::RESET, $account);
        $id = hash_hmac('sha256', $link['signature'], hash_hmac('sha256', 'phil_identity_provider.link_token', self::SECRET));

        self::assertTrue($links->isStored());
        self::assertFalse(new SignedLinks(self::SECRET, $services->clock)->isStored());
        self::assertSame($services->clock->now()->getTimestamp() + 60, $link['expires']);
        self::assertSame(43, \strlen($link['signature']));
        $stored = $tokens->get($id);
        self::assertInstanceOf(LinkToken::class, $stored);
        self::assertSame([$account->id(), 'reset', $link['expires'], $services->clock->now()->getTimestamp()], [$stored->accountId(), $stored->purpose(), $stored->expiresAt()->getTimestamp(), $stored->createdAt()->getTimestamp()]);
        self::assertSame(new SignedLinks(self::SECRET, $services->clock, 100, 60)->sign(SignedLinks::RESET, $account)['signature'], $stored->fingerprint());

        self::assertTrue($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
        self::assertFalse($links->verify(SignedLinks::VERIFY, $account, $link['expires'], $link['signature']));
        self::assertFalse($links->verify(SignedLinks::RESET, $other, $link['expires'], $link['signature']));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'] - 1, $link['signature']));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], ''));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], $stored->fingerprint()));
        self::assertFalse(new SignedLinks('another secret of the application, as long', $services->clock, 100, 60, $tokens)->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));

        $changed = clone $account;
        $changed->changePassword('new hash', $services->clock->now()->modify('+1 second'));
        self::assertFalse($links->verify(SignedLinks::RESET, $changed, $link['expires'], $link['signature']));

        self::assertFalse($links->consume(''));
        self::assertFalse($links->consume('unknown'));
        self::assertTrue($links->consume($link['signature']));
        self::assertFalse($links->consume($link['signature']));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $link['expires'], $link['signature']));
        self::assertTrue(new SignedLinks(self::SECRET, $services->clock)->consume('anything'));

        $first = $links->sign(SignedLinks::RESET, $account);
        $verify = $links->sign(SignedLinks::VERIFY, $account);
        $links->sign(SignedLinks::RESET, $other);
        self::assertSame($services->clock->now()->getTimestamp() + 100, $verify['expires']);
        self::assertSame(1, $links->revoke($account, SignedLinks::RESET));
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $first['expires'], $first['signature']));
        self::assertTrue($links->verify(SignedLinks::VERIFY, $account, $verify['expires'], $verify['signature']));
        self::assertSame(2, $links->revoke($account) + $links->revoke($other));
        self::assertSame(0, new SignedLinks(self::SECRET, $services->clock)->revoke($account));

        $expired = $links->sign(SignedLinks::RESET, $account);
        $services->clock->modify('+61 seconds');
        self::assertFalse($links->verify(SignedLinks::RESET, $account, $expired['expires'], $expired['signature']));
    }

    public function testTheLinksOfAnAccountAreRevokedAndJournaled(): void
    {
        $services = new Services($this->systemNow());
        $stored = new SignedLinks(self::SECRET, $services->clock, tokens: new InMemoryLinkTokenRepository());
        $links = new AccountLinks($stored, $this->urls(), $services->accounts, $services->journal);
        $account = $services->account();
        $query = Query::of($links->verificationUrl($account));

        self::assertEquals($account, $links->account(SignedLinks::VERIFY, $query['account'], (int) $query['expires'], $query['signature']));
        self::assertSame(1, $links->revoke($account));
        self::assertSame([IdentityEventType::LinksRevoked->value, $account->id(), ['purpose' => null, 'count' => 1]], $services->audit->last());
        self::assertNull($links->account(SignedLinks::VERIFY, $query['account'], (int) $query['expires'], $query['signature']));
        $count = \count($services->audit->records);
        self::assertSame(0, $links->revoke($account, SignedLinks::RESET));
        self::assertCount($count, $services->audit->records);

        $query = Query::of($links->verificationUrl($account));
        self::assertTrue($links->consume($query['signature']));
        self::assertFalse($links->consume($query['signature']));
        $links->verificationUrl($account);
        self::assertSame(1, $links->revoke($account, SignedLinks::VERIFY));
        self::assertSame([IdentityEventType::LinksRevoked->value, $account->id(), ['purpose' => 'verify', 'count' => 1]], $services->audit->last());
    }

    public function testAChangeThatFailsLeavesTheLinkWorking(): void
    {
        $services = new Services($this->systemNow());
        $tokens = new InMemoryLinkTokenRepository();
        $transactions = new class($tokens) implements Transactions {
            public int $rollbacks = 0;

            public function __construct(
                private readonly InMemoryLinkTokenRepository $tokens,
            ) {
            }

            #[Override]
            public function run(Closure $work): mixed
            {
                $held = new ReflectionProperty($this->tokens, 'tokens');
                $before = $held->getValue($this->tokens);

                try {
                    return $work();
                } catch (Throwable $throwable) {
                    ++$this->rollbacks;
                    $held->setValue($this->tokens, $before);

                    throw $throwable;
                }
            }
        };
        $links = new AccountLinks(new SignedLinks(self::SECRET, $services->clock, tokens: $tokens), $this->urls(), $services->accounts, $services->journal, transactions: $transactions);
        $account = $services->account();
        $signature = Query::of($links->verificationUrl($account))['signature'];

        try {
            $links->consume($signature, static function (): never {
                throw new RuntimeException('The database is gone.');
            });
            self::fail('A change that failed was not reported.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The database is gone.', $runtimeException->getMessage());
        }

        self::assertSame(1, $transactions->rollbacks);
        $changed = 0;
        self::assertTrue($links->consume($signature, static function () use (&$changed): void {
            ++$changed;
        }));
        self::assertSame(1, $changed);
        self::assertFalse($links->consume($signature, static function () use (&$changed): void {
            ++$changed;
        }));
        self::assertSame(1, $changed, 'A link used up runs no change.');
    }

    public function testWithoutMailerNothingIsSent(): void
    {
        $services = new Services($this->systemNow());
        $links = new AccountLinks(new SignedLinks(self::SECRET, $services->clock), $this->urls(), $services->accounts, $services->journal);
        $links->sendVerification($services->account());
        $links->requestPasswordReset('ada@example.com');

        self::assertContains(IdentityEventType::PasswordResetRequested->value, $services->audit->actions());
    }

    public function testALinkIsGeneratedOnTheOriginWhenThereIsOne(): void
    {
        $services = new Services($this->systemNow());
        $origin = new class implements LinkOrigin {
            public int $generated = 0;

            public function link(callable $generate): string
            {
                ++$this->generated;

                $generate();

                return 'https://canonical.example/verify-email';
            }
        };
        $links = new AccountLinks(new SignedLinks(self::SECRET, $services->clock), $this->urls(), $services->accounts, $services->journal, null, $origin);

        self::assertSame('https://canonical.example/verify-email', $links->verificationUrl($services->account()));
        self::assertSame(1, $origin->generated);
    }

    /**
     * The links are also checked against the system clock (SignatureHasher), and the MockClock of the fixture reads
     * its time in UTC: the wall time of the default time zone would put it hours away from the system clock.
     */
    private function systemNow(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function urls(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add(AccountLinks::VERIFY_ROUTE, new Route('/verify-email'));
        $routes->add(AccountLinks::RESET_ROUTE, new Route('/reset-password'));
        $routes->add(AccountLinks::CHANGE_ROUTE, new Route('/confirm-email'));

        return new UrlGenerator($routes, new RequestContext(host: 'id.example', scheme: 'https'));
    }
}
