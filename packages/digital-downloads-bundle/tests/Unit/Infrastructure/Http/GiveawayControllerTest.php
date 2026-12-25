<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use Override;
use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\GiveawayController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Routing\RequestContext;

#[CoversClass(GiveawayController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(DownloadsGuard::class)]
#[CoversClass(DownloadMail::class)]
#[CoversClass(DownloadPages::class)]
final class GiveawayControllerTest extends TestCase
{
    private Web $web;

    private GiveawayController $controller;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
        $this->controller = $this->controller();
    }

    public function testTheFormNamesTheFilesOnOffer(): void
    {
        $response = $this->controller->request(Request::create('/downloads/free/sample'), 'sample');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<li>The first chapter</li><li>The afterword</li>', $html);
        self::assertStringNotContainsString('An old map', $html);
        self::assertStringContainsString('action="/downloads/free/sample"', $html);
        self::assertStringContainsString('name="_token" value="valid"', $html);
        self::assertStringNotContainsString('aria-invalid', $html);
    }

    #[TestWith(['guide'])]
    #[TestWith(['poster'])]
    public function testOnlyAFreeProductHasAForm(string $product): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->request(Request::create('/downloads/free/'.$product), $product);
    }

    public function testTheRequestSendsAConfirmationLinkAndGrantsNothingYet(): void
    {
        $response = $this->asked($this->post('/downloads/free/sample', ['email' => 'Zoe@Example.org'], 'fr'), 'sample');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Check your email', (string) $response->getContent());
        self::assertCount(1, $this->web->transport->sent);
        $email = $this->web->transport->sent[0];
        self::assertSame('Confirmez votre adresse pour obtenir vos fichiers', $email->getSubject());
        self::assertSame('Zoe@example.org', $email->getTo()[0]->getAddress());
        $body = (string) $email->getTextBody();
        self::assertStringContainsString("Vous avez demandé ces fichiers :\n\n- The first chapter\n", $body);
        self::assertStringNotContainsString('An old map', $body);
        self::assertStringContainsString('https://shop.example/downloads/confirm/'.$this->web->lastSecret(), $body);
        self::assertStringContainsString('rien n’est envoyé', $body);
        self::assertNotNull($this->web->giveaways->claim($this->web->lastSecret()));
        self::assertSame([], $this->web->store->forEmail('Zoe@example.org'));
    }

    public function testTheSameRequestWithinAMinuteGetsTheSameAnswerAndNoEmail(): void
    {
        $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');
        $response = $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Check your email', (string) $response->getContent());
        self::assertCount(1, $this->web->transport->sent);
    }

    #[TestWith(['wrong'])]
    #[TestWith([''])]
    public function testARequestWithoutItsTokenIsRefused(string $token): void
    {
        $response = $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org', '_token' => $token]), 'sample');

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('The page was out of date.', (string) $response->getContent());
        self::assertSame([], $this->web->transport->sent);
    }

    public function testAMalformedAddressIsShownBackWithItsError(): void
    {
        $response = $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe']), 'sample');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('Give an email address of the form name@domain.', $html);
        self::assertStringContainsString('value="zoe"', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
    }

    public function testTheLinkShowsAButtonAndGrantsNothingOnItsGet(): void
    {
        $secret = $this->requested();

        $response = $this->controller->confirm(Request::create('/downloads/confirm/'.$secret), $secret);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertStringContainsString('<li>The first chapter</li>', $html);
        self::assertStringContainsString('action="/downloads/confirm/'.$secret.'"', $html);
        self::assertStringContainsString('aria-describedby="phil-downloads-name-help"', $html);
        self::assertSame([], $this->web->store->forEmail('zoe@example.org'));
    }

    public function testTheButtonGrantsTheFilesAndOpensTheirPage(): void
    {
        $secret = $this->requested();

        $response = $this->confirmed($this->post('/downloads/confirm/'.$secret, ['name' => '  Zoé   Côté '], 'fr'), $secret);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('/downloads/page/'.$this->web->lastSecret(), $response->getTargetUrl());
        self::assertSame('Vos téléchargements', $this->web->transport->sent[1]->getSubject());
        $rights = $this->web->store->forEmail('zoe@example.org');
        self::assertCount(1, $rights);
        self::assertSame([Giveaways::orderOf('zoe@example.org'), 'sample', 'Zoé Côté'], [$rights[0]->order, $rights[0]->product, $rights[0]->buyer]);
        self::assertNotNull($this->web->downloads->shelf($this->web->lastSecret()));
    }

    public function testTheButtonWithoutANameStampsTheAddress(): void
    {
        $secret = $this->requested();

        $response = $this->confirmed($this->post('/downloads/confirm/'.$secret, ['name' => " \t "]), $secret);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertNull($this->web->store->forEmail('zoe@example.org')[0]->buyer);
    }

    public function testAButtonWithoutItsTokenGrantsNothing(): void
    {
        $secret = $this->requested();

        $response = $this->confirmed($this->post('/downloads/confirm/'.$secret, ['_token' => 'wrong']), $secret);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('The page was out of date.', (string) $response->getContent());
        self::assertSame([], $this->web->store->forEmail('zoe@example.org'));
        self::assertNotNull($this->web->giveaways->claim($secret));
    }

    public function testAMalformedNameIsRefusedAndTheLinkStillWorks(): void
    {
        $secret = $this->requested();

        $response = $this->confirmed($this->post('/downloads/confirm/'.$secret, ['name' => str_repeat('é', 161)]), $secret);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('Give a name of 160 characters at most', $html);
        self::assertStringContainsString('aria-describedby="phil-downloads-name-help phil-downloads-error" aria-invalid="true"', $html);
        self::assertNotNull($this->web->giveaways->claim($secret));
    }

    public function testAUsedOrUnknownLinkSaysItNoLongerWorks(): void
    {
        $secret = $this->requested();
        $this->controller->confirm($this->post('/downloads/confirm/'.$secret), $secret);

        foreach ([Request::create('/downloads/confirm/'.$secret), $this->post('/downloads/confirm/'.$secret)] as $request) {
            $response = $this->controller->confirm($request, $secret);

            self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
            self::assertStringContainsString('This confirmation link no longer works', (string) $response->getContent());
            self::assertStringContainsString('href="/downloads/page"', (string) $response->getContent());
        }
    }

    public function testAProductNoLongerGivenSaysTheLinkNoLongerWorks(): void
    {
        $secret = $this->requested();
        $this->web->catalog->put(Web::book());
        $this->web->catalog->put(new Product('sample', Web::sample()->files));

        $response = $this->controller->confirm(Request::create('/downloads/confirm/'.$secret), $secret);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testALinkTakenByAnotherConfirmationMeanwhileGrantsNothing(): void
    {
        $secret = $this->requested();
        $taken = new readonly class($this->web->claims) implements ClaimStore {
            public function __construct(
                private ClaimStore $claims,
            ) {
            }

            #[Override]
            public function save(Claim $claim): void
            {
                $this->claims->save($claim);
            }

            #[Override]
            public function pending(string $email, string $product): ?Claim
            {
                return $this->claims->pending($email, $product);
            }

            #[Override]
            public function find(string $hash): ?Claim
            {
                return $this->claims->find($hash);
            }

            #[Override]
            public function take(string $hash): ?Claim
            {
                return null;
            }

            #[Override]
            public function purge(DateTimeImmutable $before): int
            {
                return 0;
            }
        };
        $controller = $this->controller(new Giveaways($this->web->downloads, $this->web->catalog, $taken, $this->web->clock));

        $response = $controller->confirm($this->post('/downloads/confirm/'.$secret), $secret);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertStringContainsString('This confirmation link no longer works', (string) $response->getContent());
        self::assertCount(1, $this->web->transport->sent);
    }

    public function testTheEmailsLeaveOnceTheResponseIsGone(): void
    {
        $this->controller->request($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');
        self::assertSame(0, $this->web->transport->count());
        $this->web->afterResponse->run();
        self::assertSame(1, $this->web->transport->count());

        $secret = $this->web->lastSecret();
        $this->controller->confirm($this->post('/downloads/confirm/'.$secret), $secret);
        self::assertSame(1, $this->web->transport->count());
        $this->web->afterResponse->run();
        self::assertSame(2, $this->web->transport->count());
    }

    public function testAConfirmationLinkRefusedIsForgottenSoThatTheAddressAsksAgainAtOnce(): void
    {
        $this->web->transport->refuses = true;
        $refused = $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');

        self::assertSame(Response::HTTP_OK, $refused->getStatusCode());
        self::assertNull($this->web->claims->pending('zoe@example.org', 'sample'));
        self::assertSame([['error', '{what} was not sent: {error}, code {code}.', ['what' => 'The confirmation link of a free product', 'error' => TransportException::class, 'code' => 550]]], $this->web->logger->records);

        $this->web->transport->refuses = false;
        $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');
        self::assertCount(1, $this->web->transport->sent);
    }

    public function testAPageWhoseEmailIsRefusedOpensAllTheSame(): void
    {
        $secret = $this->requested();
        $this->web->transport->refuses = true;

        $response = $this->confirmed($this->post('/downloads/confirm/'.$secret), $secret);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertCount(1, $this->web->downloads->shelf(basename($response->getTargetUrl()))->holdings ?? []);
        self::assertSame([['error', '{what} was not sent: {error}, code {code}.', ['what' => 'The download page of a free product', 'error' => TransportException::class, 'code' => 550]]], $this->web->logger->records);
    }

    public function testTheLinksOfTheEmailsAreOnTheCanonicalAddressWhateverTheHostOfTheRequest(): void
    {
        $this->web = new Web('https://canonical.example');
        $this->web->urls->setContext(new RequestContext(host: 'attacker.example', scheme: 'https'));

        $this->controller = $this->controller();
        $secret = $this->requested();
        $this->confirmed($this->post('/downloads/confirm/'.$secret), $secret);

        foreach (['/downloads/confirm/', '/downloads/page/'] as $sent => $path) {
            $email = $this->web->transport->sent[$sent];
            self::assertStringContainsString('https://canonical.example'.$path, (string) $email->getTextBody());
            self::assertStringNotContainsString('attacker.example', $email->getTextBody().$email->getHtmlBody());
        }
    }

    public function testAnAddressNoEmailCanBeWrittenToIsRefusedWithTheForm(): void
    {
        $response = $this->asked($this->post('/downloads/free/sample', ['email' => 'jean..doux@example.org']), 'sample');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertNull($this->web->claims->pending('jean..doux@example.org', 'sample'));
    }

    public function testTheLongestNameTheFormAcceptsIsStampedAndDelivered(): void
    {
        $secret = $this->requested();
        $name = str_repeat('é', 160);

        $this->confirmed($this->post('/downloads/confirm/'.$secret, ['name' => $name]), $secret);

        $right = $this->web->store->forEmail('zoe@example.org')[0];
        $link = $this->web->downloads->link($this->web->lastSecret(), $right->id, 'chapter', 'pdf', 'https://shop.example/downloads/file');
        self::assertSame($name.' · '.$right->order, $this->web->downloads->deliver(Request::create($link))->mark?->text);
    }

    private function controller(?Giveaways $giveaways = null): GiveawayController
    {
        return new GiveawayController($giveaways ?? $this->web->giveaways, $this->web->downloads, $this->web->mail, $this->web->downloadPages, $this->web->pages, $this->web->guard, $this->web->afterResponse, $this->web->attempt);
    }

    /**
     * The answer of the form, once the request has ended.
     */
    private function asked(Request $request, string $product): Response
    {
        $response = $this->controller->request($request, $product);
        $this->web->afterResponse->run();

        return $response;
    }

    /**
     * The answer of the button, once the request has ended.
     */
    private function confirmed(Request $request, string $secret): Response
    {
        $response = $this->controller->confirm($request, $secret);
        $this->web->afterResponse->run();

        return $response;
    }

    private function requested(): string
    {
        $this->asked($this->post('/downloads/free/sample', ['email' => 'zoe@example.org']), 'sample');

        return $this->web->lastSecret();
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(string $uri, array $fields = [], string $locale = 'en'): Request
    {
        $request = Request::create($uri, 'POST', $fields + ['_token' => 'valid']);
        $request->setLocale($locale);

        return $request;
    }
}
