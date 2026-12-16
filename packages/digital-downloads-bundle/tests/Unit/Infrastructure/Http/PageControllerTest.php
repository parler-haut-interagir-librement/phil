<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Http;

use Override;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(PageController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(DownloadsGuard::class)]
#[CoversClass(DownloadMail::class)]
#[CoversClass(DownloadPages::class)]
final class PageControllerTest extends TestCase
{
    private Web $web;

    private PageController $controller;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
        $this->controller = new PageController($this->web->downloads, $this->web->store, $this->web->downloadPages, $this->web->pages, $this->web->guard);
    }

    public function testThePageListsEachFormatWithALinkSignedForTheDownloadRoute(): void
    {
        $right = $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');
        $secret = $this->web->downloads->issuePage('zoe@example.org');

        $response = $this->controller->show($secret);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertStringContainsString('Purchases and free files of zoe@example.org.', $html);
        self::assertStringContainsString('<h2>The field guide</h2>', $html);
        self::assertStringContainsString('Version 1.0', $html);
        self::assertStringContainsString('Download the PDF (2 KB)', $html);
        self::assertStringContainsString('Download the EPUB (2 KB)', $html);
        self::assertSame(1, preg_match('~href="(https://shop\.example/downloads/file\?[^"]+)"~', $html, $match));
        $link = html_entity_decode($match[1]);
        self::assertStringContainsString('entitlement='.$right->id.'&file=book&format=pdf', $link);
        self::assertSame($right, $this->web->downloads->deliver(Request::create($link))->entitlement);
        self::assertStringContainsString('<input type="hidden" name="_token" value="valid">', (string) $this->controller->resend(Request::create('/downloads/page'))->getContent());
    }

    public function testAPageWithoutPurchasesSaysSo(): void
    {
        $html = (string) $this->controller->show($this->web->downloads->issuePage('zoe@example.org'))->getContent();

        self::assertStringContainsString('This page holds no file at the moment.', $html);
    }

    public function testAnUnknownPageIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->show(str_repeat('a', 43));
    }

    public function testThePageIsSentAgainToAnAddressThatHoldsPurchases(): void
    {
        $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');
        $old = $this->web->downloads->issuePage('zoe@example.org');

        $response = $this->controller->resend($this->post(['email' => ' zoe@Example.org'], 'fr'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Check your email', (string) $response->getContent());
        self::assertStringContainsString('zoe@example.org', (string) $response->getContent());
        self::assertCount(1, $this->web->transport->sent);
        $email = $this->web->transport->sent[0];
        self::assertSame('Vos téléchargements', $email->getSubject());
        self::assertSame('zoe@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('shop@example.org', $email->getFrom()[0]->getAddress());
        self::assertStringContainsString('https://shop.example/downloads/page/'.$this->web->lastSecret(), (string) $email->getTextBody());
        self::assertStringContainsString('Gardez ce message', (string) $email->getTextBody());
        self::assertNull($this->web->downloads->shelf($old));
        self::assertNotNull($this->web->downloads->shelf($this->web->lastSecret()));
    }

    public function testAnAddressThatDiffersInTheCaseOfItsLocalPartIsAnotherMailbox(): void
    {
        // RFC 5321, section 2.4: only the domain is case-insensitive.
        $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');

        $response = $this->controller->resend($this->post(['email' => 'Zoe@example.org']));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame([], $this->web->transport->sent);
    }

    public function testAnAddressWithoutPurchasesGetsTheSameAnswerAndNoEmail(): void
    {
        $this->web->downloads->revokeOrder($this->web->downloads->grant('A-1', 'ada@example.org', 'guide')->order);

        foreach (['nobody@example.org', 'ada@example.org'] as $address) {
            $response = $this->controller->resend($this->post(['email' => $address]));

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertStringContainsString('Check your email', (string) $response->getContent());
        }

        self::assertSame([], $this->web->transport->sent);
    }

    public function testTheFormAsksForTheAddress(): void
    {
        $response = $this->controller->resend(Request::create('/downloads/page'));
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('action="/downloads/page"', $html);
        self::assertStringNotContainsString('aria-invalid', $html);
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    #[TestWith(['wrong'])]
    #[TestWith([''])]
    public function testAFormWithoutItsTokenIsRefused(string $token): void
    {
        $this->web->downloads->grant('A-1', 'zoe@example.org', 'guide');

        $response = $this->controller->resend($this->post(['email' => 'zoe@example.org', '_token' => $token]));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('The page was out of date.', (string) $response->getContent());
        self::assertSame([], $this->web->transport->sent);
    }

    public function testAMalformedAddressIsShownBackWithItsError(): void
    {
        $response = $this->controller->resend($this->post(['email' => 'zoe<b>']));
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('Give an email address of the form name@domain.', $html);
        self::assertStringContainsString('value="zoe&lt;b&gt;"', $html);
        self::assertStringContainsString('aria-invalid="true" aria-describedby="phil-downloads-error"', $html);
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields, string $locale = 'en'): Request
    {
        $request = Request::create('/downloads/page', 'POST', $fields + ['_token' => 'valid']);
        $request->setLocale($locale);

        return $request;
    }
}
