<?php

declare(strict_types=1);

namespace Phil\ErrorTracking\Tests\Unit;

use Phil\ErrorTracking\ErrorEvent;
use Phil\ErrorTracking\Exception\InvalidOption;
use Phil\ErrorTracking\ExceptionRecord;
use Phil\ErrorTracking\Fingerprinter;
use Phil\ErrorTracking\Frame;
use Phil\ErrorTracking\RequestSummary;
use Phil\ErrorTracking\Scrubber;
use Phil\ErrorTracking\Tests\Unit\Fixture\Events;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scrubber::class)]
final class ScrubberTest extends TestCase
{
    #[TestWith(['Authorization'])]
    #[TestWith(['proxy-authorization'])]
    #[TestWith(['Cookie'])]
    #[TestWith(['set-cookie'])]
    #[TestWith(['X-Api-Key'])]
    #[TestWith(['x-csrf-token'])]
    #[TestWith(['user_password'])]
    #[TestWith(['PASSWD'])]
    #[TestWith(['client_secret'])]
    #[TestWith(['apikey'])]
    #[TestWith(['session_id'])]
    #[TestWith(['credentials'])]
    #[TestWith(['card_number'])]
    #[TestWith(['private_key'])]
    #[TestWith(['xsrf'])]
    #[TestWith(['signature'])]
    #[TestWith(['cvv'])]
    #[TestWith(['iban'])]
    #[TestWith(['ssn'])]
    #[TestWith(['api-key'])]
    #[TestWith(['private-key'])]
    #[TestWith(['Cf-Access-Jwt'])]
    #[TestWith(['client_assertion'])]
    #[TestWith(['X-Amzn-Oidc-Data'])]
    #[TestWith(['X-Access-Key'])]
    #[TestWith(['aws_access_key_id'])]
    public function testASensitiveName(string $name): void
    {
        self::assertTrue(new Scrubber()->isSensitive($name));
    }

    #[TestWith(['accept'])]
    #[TestWith(['user-agent'])]
    #[TestWith(['transport'])]
    #[TestWith(['a.b'])]
    public function testAnOrdinaryName(string $name): void
    {
        self::assertFalse(new Scrubber()->isSensitive($name));
    }

    public function testFieldsOfTheApplication(): void
    {
        $scrubber = new Scrubber(['birth.date']);

        self::assertTrue($scrubber->isSensitive('user_birth.date'));
        self::assertFalse($scrubber->isSensitive('birthxdate'));
        self::assertTrue($scrubber->isSensitive('token'));
        self::assertSame('birth.date=[Filtered] birthxdate=1', $scrubber->text('birth.date=1 birthxdate=1'));
    }

    #[TestWith(['Mail to jane.doe@example.com failed', 'Mail to [email] failed'])]
    #[TestWith(['Header Bearer abc.def-ghi refused', 'Header Bearer [Filtered] refused'])]
    #[TestWith(['basic  dXNlcjpwYXNz', 'basic  [Filtered]'])]
    #[TestWith(['Connect to mysql://app:s3cret@db/app failed', 'Connect to mysql://[Filtered]@db/app failed'])]
    #[TestWith(['Clone https://ghp_t0ken@localhost/repo failed', 'Clone https://[Filtered]@localhost/repo failed'])]
    #[TestWith(['Fetch https://t~k!n@example.com/x', 'Fetch https://[Filtered]@example.com/x'])]
    #[TestWith(['Fetch https://a:b@c@example.com/x', 'Fetch https://[Filtered]@example.com/x'])]
    #[TestWith(['See https://example.com/@jane and https://example.com?from=x@y', 'See https://example.com/@jane and https://example.com?from=x@y'])]
    #[TestWith(['Login with password=hunter2&next=1', 'Login with password=[Filtered]&next=1'])]
    #[TestWith(['{"api_key": "abc", "id": 1}', '{"api_key": "[Filtered]", "id": 1}'])]
    #[TestWith(['user.token: abc def', 'user.token: [Filtered] def'])]
    #[TestWith(["secret='x'", "secret='[Filtered]'"])]
    #[TestWith(['Nothing to hide', 'Nothing to hide'])]
    #[TestWith(['No route for "/u/alice%40example.com"', 'No route for "/u/[email]"'])]
    #[TestWith(['50%40 of /u/%40alice', '50%40 of /u/%40alice'])]
    #[TestWith(["['password' => 'abc123', 'name' => 'abc']", "['password' => '[Filtered]', 'name' => 'abc']"])]
    #[TestWith(["[Password] => abc\nnext", "[Password] => [Filtered]\nnext"])]
    #[TestWith(['token => abc', 'token => [Filtered]'])]
    #[TestWith(['token = abc', 'token = [Filtered]'])]
    #[TestWith(['{\"password\":\"abc123\",\"id\":1}', '{\"password\":\"[Filtered]\",\"id\":1}'])]
    #[TestWith(['{\"password\":\"a\\\"b c\",\"id\":1}', '{\"password\":\"[Filtered]\",\"id\":1}'])]
    #[TestWith(['{"password": "a\"b c", "id": 1}', '{"password": "[Filtered]", "id": 1}'])]
    #[TestWith(['password="two words" id=1', 'password="[Filtered]" id=1'])]
    #[TestWith(["password=\"two\nlines\" id=1", 'password="[Filtered]" id=1'])]
    #[TestWith(['password="cut before its', 'password="[Filtered]'])]
    #[TestWith(['password=dir\file id=1', 'password=[Filtered] id=1'])]
    #[TestWith(['reason="login with password=hunter2"', 'reason="login with password=[Filtered]"'])]
    public function testATextIsScrubbed(string $text, string $scrubbed): void
    {
        self::assertSame($scrubbed, new Scrubber()->text($text));
    }

    #[TestWith(['Mail to andré@example.net failed', 'Mail to [email] failed'])]
    #[TestWith(['Mail to renée@example.net failed', 'Mail to [email] failed'])]
    #[TestWith(['Mail to élodie@example.net failed', 'Mail to [email] failed'])]
    #[TestWith(["Mail to andre\u{301}@example.net failed", 'Mail to [email] failed'])]
    #[TestWith(['Mail to joe@exämple.com failed', 'Mail to [email] failed'])]
    #[TestWith(['Mail to joe@mail.québec failed', 'Mail to [email] failed'])]
    #[TestWith(['Mail to ИВАН@ПРИМЕР.РФ failed', 'Mail to [email] failed'])]
    #[TestWith(['Mail to «andré@example.net», then', 'Mail to «[email]», then'])]
    #[TestWith(['/u/andr%C3%A9%40example.net', '/u/[email]'])]
    #[TestWith(['/u/joe%40ex%c3%a4mple.com%20x', '/u/[email]%20x'])]
    #[TestWith(['{"to":"andr\u00e9@ex\u00E4mple.com"}', '{"to":"[email]"}'])]
    #[TestWith(['{\"to\":\"\\\\u00e9lodie.c\\\\u00f4te@example.com\"}', '{\"to\":\"[email]\"}'])]
    #[TestWith(["Mail to andr\xE9@example.net failed", 'Mail to [email] failed'])]
    #[TestWith(["Mail to joe@ex\xE4mple.com failed \xE9", "Mail to [email] failed \xE9"])]
    #[TestWith(['token andré@example.com refused', 'token [email] refused'])]
    #[TestWith(['Écrit à @example.com, élan@local', 'Écrit à @example.com, élan@local'])]
    public function testAnAddressWithAccentsIsFilteredWhole(string $text, string $scrubbed): void
    {
        self::assertSame($scrubbed, new Scrubber()->text($text));
    }

    /**
     * A message in another encoding loses its accents before it is scrubbed.
     */
    public function testAnAddressInAMessageThatIsNotUtf8IsFilteredWhole(): void
    {
        self::assertSame('RuntimeException: No [email] nor [email]', new Scrubber()->scrub(Events::one("No andr\xE9@example.net nor joe@ex\xE4mple.com"))->title());
    }

    #[TestWith(['https://example.com/reset?token=abc&email=a@b.co&page=2#top', 'https://example.com/reset?token=[Filtered]&email=[Filtered]&page=[Filtered]'])]
    #[TestWith(['/search?q=jane&&flag', '/search?q=[Filtered]&flag=[Filtered]'])]
    #[TestWith(['/users/jane@example.com/edit#x', '/users/[email]/edit'])]
    #[TestWith(['/plain', '/plain'])]
    #[TestWith(['/users/jane%40example.com/edit', '/users/[email]/edit'])]
    #[TestWith(['/empty?', '/empty?'])]
    #[TestWith(['/a?=x&b', '/a?b=[Filtered]'])]
    #[TestWith(['https://t0ken@localhost/hook?x=1#top', 'https://[Filtered]@localhost/hook?x=[Filtered]'])]
    #[TestWith(['https://user:pa:ss@localhost/', 'https://[Filtered]@localhost/'])]
    public function testAnAddressIsScrubbed(string $url, string $scrubbed): void
    {
        self::assertSame($scrubbed, new Scrubber()->url($url));
    }

    public function testAnEventIsScrubbedBeforeItIsWritten(): void
    {
        $request = new RequestSummary('POST', 'https://example.com/login?next=/me', 'login', [
            'Authorization' => 'Bearer abc',
            'Cookie' => 'PHPSESSID=1',
            'Referer' => 'https://example.com/reset/abc?from=jane@example.com#top',
            'Origin' => 'https://example.com',
            'Accept' => 'text/html',
        ], '192.0.2.0', ['authorization', 'cookie']);
        $event = Events::one('No user jane@example.com', request: $request, context: ['password' => 'hunter2', 'note' => 'from jane@example.com', 'retries' => 2]);
        $scrubbed = new Scrubber()->scrub($event);

        self::assertSame('RuntimeException: No user [email]', $scrubbed->title());
        self::assertSame($event->exceptions[0]->frames, $scrubbed->exceptions[0]->frames);
        self::assertSame('RuntimeException', $scrubbed->exceptions[0]->type);
        self::assertSame(['password' => '[Filtered]', 'note' => 'from [email]', 'retries' => 2], $scrubbed->context);
        self::assertSame('https://example.com/login?next=[Filtered]', $scrubbed->request?->url);
        self::assertSame([
            'authorization' => '[Filtered]',
            'cookie' => '[Filtered]',
            'referer' => 'https://example.com/reset/abc?from=[Filtered]',
            'origin' => 'https://example.com',
            'accept' => 'text/html',
        ], $scrubbed->request->headers);
        self::assertSame(['POST', 'login', '192.0.2.0'], [$scrubbed->request->method, $scrubbed->request->route, $scrubbed->request->clientAddress]);
        self::assertSame($event->id, $scrubbed->id);
        self::assertSame('https://example.com/reset/[Filtered]?from=[Filtered]', new Scrubber([], ['/reset/'])->scrub($event)->request?->headers['referer']);
        self::assertNull(new Scrubber()->scrub(Events::one())->request);
        self::assertSame(['[Filtered]', '[email]'], [Scrubber::FILTERED, Scrubber::EMAIL]);
    }

    /**
     * The file of a script written in a page is the address of that page.
     */
    public function testTheAddressOfAPageInAFrameIsFiltered(): void
    {
        $scrubber = new Scrubber([], ['/invitation/']);
        $event = static fn (string $file): ErrorEvent => Events::one()->with([new ExceptionRecord('TypeError', 'x', [new Frame($file, 12, 'f', true)])], null, []);
        $scrubbed = $scrubber->scrub($event('HTTPS://a.ca/invitation/SECRET?next=SECRET'));

        self::assertEquals(new Frame('HTTPS://a.ca/invitation/[Filtered]?next=[Filtered]', 12, 'f', true), $scrubbed->culprit());
        self::assertStringNotContainsString('SECRET', (string) json_encode($scrubbed->toArray()));
        self::assertSame(new Fingerprinter()->fingerprint($scrubber->scrub($event('https://a.ca/invitation/one'))), new Fingerprinter()->fingerprint($scrubber->scrub($event('https://a.ca/invitation/two'))));

        $file = $event('/invitation/https://x');
        self::assertSame($file->culprit(), $scrubber->scrub($file)->culprit(), 'a file is no address');
    }

    /**
     * @param string $value the value of a header the application named
     */
    #[TestWith(['https://a.ca/invitation/SECRET?q=SECRET', 'https://a.ca/invitation/[Filtered]?q=[Filtered]'])]
    #[TestWith(['HTTP://a.ca/invitation/SECRET', 'HTTP://a.ca/invitation/[Filtered]'])]
    #[TestWith(['/invitation/SECRET', '/invitation/[Filtered]'])]
    #[TestWith(['see /invitation/x?q=1 of jane@example.com', 'see /invitation/x?q=1 of [email]'])]
    public function testAnAddressInANamedHeaderIsFiltered(string $value, string $scrubbed): void
    {
        $request = new RequestSummary('GET', '/', headers: ['X-Original-URL' => $value], extraHeaders: ['x-original-url']);

        self::assertSame(['x-original-url' => $scrubbed], new Scrubber([], ['/invitation/'])->scrub(Events::one(request: $request))->request?->headers);
    }

    public function testARefererOfAnotherSchemeIsAnAddress(): void
    {
        $request = new RequestSummary('GET', '/', headers: ['Referer' => 'android-app://com.example/a?q=jane']);

        self::assertSame(['referer' => 'android-app://com.example/a?q=[Filtered]'], new Scrubber()->scrub(Events::one(request: $request))->request?->headers);
    }

    #[TestWith(['https://example.com/reset-password/reset/abc123', 'https://example.com/reset-password/reset/[Filtered]'])]
    #[TestWith(['HTTPS://example.com/Reset-Password/RESET/abc123/next?x=1#top', 'HTTPS://example.com/Reset-Password/RESET/[Filtered]/next?x=[Filtered]'])]
    #[TestWith(['/reset-password/reset/abc123?lang=fr', '/reset-password/reset/[Filtered]?lang=[Filtered]'])]
    #[TestWith(['/p/abc', '/p/[Filtered]'])]
    #[TestWith(['/p/x/abc', '/p/[Filtered]/[Filtered]'])]
    #[TestWith(['/p/', '/p/[Filtered]'])]
    #[TestWith(['/shop/p/abc', '/shop/p/abc'])]
    #[TestWith(['https://example.com/shop/p/abc', 'https://example.com/shop/p/abc'])]
    #[TestWith(['https://example.com', 'https://example.com'])]
    #[TestWith(['mysql://app:s3cret@db/p/abc', 'mysql://[Filtered]@db/p/[Filtered]'])]
    public function testATokenInThePathIsFiltered(string $url, string $scrubbed): void
    {
        self::assertSame($scrubbed, new Scrubber([], ['/reset-password/reset/', '/p/x/', '/p/'])->url($url));
    }

    public function testWithoutPrefixesThePathIsKept(): void
    {
        self::assertSame('https://example.com/reset-password/reset/abc123', new Scrubber()->url('https://example.com/reset-password/reset/abc123'));
    }

    #[TestWith(['p/'])]
    #[TestWith(['/p'])]
    #[TestWith(['shop/p/'])]
    #[TestWith(['/p/x'])]
    #[TestWith(["/p/\n"])]
    #[TestWith(['//'])]
    #[TestWith(['/a b/'])]
    #[TestWith(['/a?/'])]
    #[TestWith(['/a#/'])]
    public function testAMalformedPrefixIsRefused(string $prefix): void
    {
        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a token path prefix: expected one or more path segments between slashes, such as "/reset-password/reset/".', $prefix));

        new Scrubber([], [$prefix]);
    }
}
