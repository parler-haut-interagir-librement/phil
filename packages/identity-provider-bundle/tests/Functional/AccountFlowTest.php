<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\SecondFactors;
use Phil\IdentityProviderBundle\Domain\Totp\Totp;
use Phil\IdentityProviderBundle\Infrastructure\Http\AccountController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Pages;
use Phil\IdentityProviderBundle\Infrastructure\Mailer\MailerAccountMailer;
use Phil\IdentityProviderBundle\Infrastructure\Routing\RouteLoader;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserChecker;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserProvider;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasswordSignInListener;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionListener;
use Phil\IdentityProviderBundle\Infrastructure\Twig\IdentityExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

/**
 * Registration, the link that verifies the address, signing in with the password and its lock, the account page, and
 * the forgotten password.
 */
#[CoversClass(AccountController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(MailerAccountMailer::class)]
#[CoversClass(RouteLoader::class)]
#[CoversClass(AccountUserProvider::class)]
#[CoversClass(AccountUserChecker::class)]
#[CoversClass(PasswordSignInListener::class)]
#[CoversClass(SessionListener::class)]
#[CoversClass(IdentityExtension::class)]
final class AccountFlowTest extends FunctionalTestCase
{
    public function testRegistrationAndVerification(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Create an account');
        self::assertCount(1, $crawler->filter('input[type="email"][autocomplete="email"][required]'));
        self::assertCount(0, $crawler->filter('[data-controller="password-strength"], meter'), 'The strength meter stays off by default.');
        self::assertCount(1, $crawler->filter('label[for="phil-identity-password"]'));

        $this->client->submit($crawler->selectButton('Create the account')->form(['email' => 'ada@example.com', 'password' => self::PASSWORD, 'name' => 'Ada']));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Check your email');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Verify your email address for Example', $email->getSubject());
        preg_match('#href="([^"]+)"#', (string) $email->getHtmlBody(), $link);
        self::assertStringStartsWith('http://localhost/verify-email?account=', html_entity_decode($link[1] ?? ''));

        $crawler = $this->client->request('GET', html_entity_decode($link[1] ?? ''));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Verify your address');
        self::assertFalse($this->accounts()->findByEmail('ada@example.com')?->isEmailVerified(), 'Opening the link, as a mail scanner does, verifies nothing.');
        $form = $crawler->selectButton('Verify')->form();

        $this->client->request('POST', '/verify-email', ['_token' => 'forged'] + array_diff_key($form->getValues(), ['_token' => true]));
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->accounts()->findByEmail('ada@example.com')?->isEmailVerified());

        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Address verified');
        self::assertTrue($this->accounts()->findByEmail('ada@example.com')?->isEmailVerified());
        $this->client->request('GET', html_entity_decode($link[1] ?? ''));
        self::assertResponseStatusCodeSame(410);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(410);

        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('Create the account')->form(['email' => 'ADA@example.com', 'password' => self::PASSWORD]));
        self::assertSelectorTextContains('h1', 'Check your email');
    }

    public function testARefusedRegistrationAnswersAtOnce(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('Create the account')->form(['email' => 'ada@example.com', 'password' => self::PASSWORD, 'name' => str_repeat('a', 101)]));
        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->accounts()->findByEmail('ada@example.com'));
    }

    public function testANewAddressWaitsForItsLinkThenTheFormerOneIsTold(): void
    {
        $this->account();
        $this->account('bob@example.com');
        $this->signIn();
        $crawler = $this->client->request('GET', '/account');
        $this->client->submit($crawler->selectButton('Change the address')->form(['email' => 'ada@lovelace.example']));
        self::assertResponseRedirects('/account?sent=1', 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'ada@lovelace.example waits');
        self::assertCount(1, $crawler->selectButton('Send the link again'));

        // The account still signs in, and receives its links, at the former address, verified.
        $stored = $this->accounts()->findByEmail('ada@example.com');
        self::assertNotNull($stored);
        self::assertSame('ada@lovelace.example', $stored->pendingEmail());
        self::assertTrue($stored->isEmailVerified());
        self::assertNull($this->accounts()->findByEmail('ada@lovelace.example'));
        self::assertEmailCount(2);
        $notice = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $notice);
        self::assertSame('ada@example.com', $notice->getTo()[0]->getAddress());
        self::assertStringContainsString('asked to replace this address', (string) $notice->getTextBody());
        self::assertStringNotContainsString('lovelace', (string) $notice->getTextBody());
        $email = self::getMailerMessage(1);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('ada@lovelace.example', $email->getTo()[0]->getAddress());
        self::assertSame('Confirm your new email address for Example', $email->getSubject());
        self::assertStringContainsString('with ada@lovelace.example from now on', (string) $email->getTextBody());
        preg_match('#href="([^"]+)"#', (string) $email->getHtmlBody(), $link);
        $url = html_entity_decode($link[1] ?? '');
        self::assertStringStartsWith('http://localhost/confirm-email?account='.$stored->id().'&expires=', $url);

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Confirm your new address');
        self::assertSelectorTextContains('main', 'Confirm that ada@lovelace.example is yours');
        self::assertSame('ada@example.com', $this->accounts()->get($stored->id())?->email(), 'Opening the link, as a mail scanner does, changes nothing.');
        $form = $crawler->selectButton('Confirm')->form();

        $this->client->request('POST', '/confirm-email', ['_token' => 'forged'] + array_diff_key($form->getValues(), ['_token' => true]));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/confirm-email', ['signature' => 'forged'] + $form->getValues());
        self::assertResponseStatusCodeSame(410);

        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Address changed');
        $changed = $this->accounts()->get($stored->id());
        self::assertSame(['ada@lovelace.example', null, true], [$changed?->email(), $changed?->pendingEmail(), $changed?->isEmailVerified()]);
        self::assertEmailCount(3);
        $notice = self::getMailerMessage(2);
        self::assertInstanceOf(Email::class, $notice);
        self::assertSame('ada@example.com', $notice->getTo()[0]->getAddress());
        self::assertSame('Your email address changed on Example', $notice->getSubject());
        self::assertStringContainsString('now signs in with ada@lovelace.example', (string) $notice->getTextBody());

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(410);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(410);

        // An address another account takes meanwhile is refused when the link is followed.
        $crawler = $this->client->request('GET', '/account');
        $this->client->submit($crawler->selectButton('Change the address')->form(['email' => 'carol@example.com']));
        $message = self::getMailerMessage(4);
        self::assertInstanceOf(Email::class, $message);
        preg_match('#href="([^"]+)"#', (string) $message->getHtmlBody(), $link);
        $this->account('carol@example.com');
        $crawler = $this->client->request('GET', html_entity_decode($link[1] ?? ''));
        $this->client->submit($crawler->selectButton('Confirm')->form());
        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('[data-slot="alert"].isDanger:not([role])', 'Another account already has this address.');
        self::assertSame('ada@lovelace.example', $this->accounts()->get($stored->id())?->email());

        $crawler = $this->client->request('GET', '/account');
        $this->client->submit($crawler->selectButton('Change the address')->form(['email' => 'bob@example.com']));
        self::assertResponseStatusCodeSame(422);
    }

    public function testARefusedRegistrationSaysWhy(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('Create the account')->form(['email' => 'ada@example.com', 'password' => 'password']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-slot="alert"].isDanger:not([role])', 'too easy to guess');
    }

    public function testSignInTheAccountPageAndTheLock(): void
    {
        $this->account();
        $this->client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->signIn(password: 'wrong');
        }

        $this->client->followRedirect();
        $wrongPassword = $this->client->getCrawler()->filter('.error')->text();
        self::assertSame('Invalid credentials.', $wrongPassword);

        // The right password of a locked account is refused as a wrong one would be, and counts for nothing.
        $this->signIn();
        $this->client->followRedirect();
        self::assertSelectorTextSame('.error', $wrongPassword);

        $accounts = $this->accounts();
        $account = $accounts->findByEmail('ada@example.com');
        self::assertNotNull($account);
        self::assertSame(5, $account->failedSignIns(), 'a refusal of the lock does not lengthen it');
        $account->recordSignIn();
        $accounts->save($account);

        $this->signIn();
        self::assertResponseRedirects('http://localhost/account');
        $crawler = $this->client->request('GET', '/account');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('ada@example.com', $crawler->filter('main')->text());
        self::assertCount(1, $crawler->filter('a[href="/account/passkeys"]'));
        self::assertCount(1, $crawler->filter('a[href="/account/sessions"]'));
        // No trail to read back, no recent activity: neither its link nor its address.
        self::assertCount(0, $crawler->filter('a[href="/account/activity"]'));

        $this->client->submit($crawler->selectButton('Save')->form(['name' => 'Ada Lovelace']));
        self::assertResponseRedirects('/account?saved=1', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-slot="alert"]:not(.isDanger):not([role])', 'saved');
        self::assertSame('Ada Lovelace', $accounts->findByEmail('ada@example.com')?->displayName());

        $this->client->request('GET', '/account/activity');
        self::assertResponseStatusCodeSame(404);
    }

    public function testADisabledOrUnverifiedAccountDoesNotSignIn(): void
    {
        $account = $this->account(verified: false);
        $account->disable(new DateTimeImmutable());
        $this->accounts()->save($account);

        $this->signIn();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.error', 'Invalid credentials.');
    }

    public function testTheForgottenPassword(): void
    {
        $this->account();
        $crawler = $this->client->request('GET', '/forgot-password');
        self::assertSelectorTextContains('#phil-identity-passkey-invitation', 'Have a passkey?');
        $this->client->submit($crawler->selectButton('Send the link')->form(['email' => 'nobody@example.com']));
        self::assertSelectorTextContains('h1', 'Check your email');
        self::assertEmailCount(0);

        $crawler = $this->client->request('GET', '/forgot-password');
        $this->client->submit($crawler->selectButton('Send the link')->form(['email' => 'ada@example.com']));
        self::assertSelectorTextContains('h1', 'Check your email');
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        preg_match('#href="([^"]+)"#', (string) $email->getHtmlBody(), $link);
        $url = html_entity_decode($link[1] ?? '');
        self::assertStringStartsWith('http://localhost/reset-password?account=', $url);

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Save the password')->form(['password' => 'short']));
        self::assertResponseStatusCodeSame(422);
        $crawler = $this->client->getCrawler();
        $this->client->submit($crawler->selectButton('Save the password')->form(['password' => 'violet staple horse battery correct']));
        self::assertSelectorTextContains('main', 'Your password is changed');

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(410);
        $this->signIn(password: 'violet staple horse battery correct');
        self::assertResponseRedirects('/home');
    }

    public function testAResetListsWhatStillOpensTheAccount(): void
    {
        $account = $this->account();
        $account->verifyPhone('+15145550123', new DateTimeImmutable('2026-12-01 10:00:00'));
        $this->accounts()->save($account);
        $factors = $this->service(SecondFactors::class);
        $factors->confirm($account, Totp::fromBase32($factors->enroll($account)['secret'])->at(time()));

        $this->client->request('GET', '/forgot-password');
        $this->client->submitForm('Send the link', ['email' => 'ada@example.com']);
        $this->client->request('GET', $this->lastLink());

        $crawler = $this->client->submitForm('Save the password', ['password' => 'violet staple horse battery correct']);

        self::assertSame(['An authenticator application', '10 recovery codes', 'A phone number'], $crawler->filter('main li')->each(static fn (Crawler $item): string => $item->text()));
    }

    public function testANewPasswordEndsTheLinkOfAChangeOfAddress(): void
    {
        foreach (['reset', 'change'] as $way) {
            $account = $this->account($way.'@example.com', verified: false);
            $this->signIn($way.'@example.com');
            $this->client->request('GET', '/account');
            $this->client->submitForm('Change the address', ['email' => 'intruder-'.$way.'@example.com']);
            $link = $this->lastLink();
            $this->client->request('GET', $link);
            $form = $this->client->getCrawler()->selectButton('Confirm')->form();

            if ('reset' === $way) {
                $this->client->request('GET', '/forgot-password');
                $this->client->submitForm('Send the link', ['email' => 'reset@example.com']);
                $this->client->request('GET', $this->lastLink());
                $this->client->submitForm('Save the password', ['password' => 'violet staple horse battery correct']);
                self::assertSelectorTextContains('main', 'Your address had never been verified');
            } else {
                $this->client->request('GET', '/account');
                $this->client->submitForm('Change the password', ['password' => 'violet staple horse battery correct']);
                self::assertResponseRedirects('/account?saved=1');
            }

            $this->client->request('GET', $link);
            self::assertResponseStatusCodeSame(410);
            $this->client->submit($form);
            self::assertResponseStatusCodeSame(410);
            self::assertSame([$way.'@example.com', null], [$this->accounts()->get($account->id())?->email(), $this->accounts()->get($account->id())?->pendingEmail()]);
            $this->client->getCookieJar()->clear();
        }
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $this->client->request('POST', '/register', ['email' => 'ada@example.com', 'password' => self::PASSWORD, '_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }
}
