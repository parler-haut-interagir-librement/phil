<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\MailAttempt;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A free product against an address, by double opt-in: the form sends a confirmation link to the address, and the
 * page of that link grants the product with a button, never on its GET, which mail scanners open before people. Once
 * confirmed, the address gets its download page, by email and at once.
 *
 * The form answers the same whether a link was sent or not, so that it tells nobody which addresses asked. The emails
 * leave once the response is gone; a confirmation link the mail server refuses is forgotten, so that the address asks
 * again at once.
 */
final readonly class GiveawayController
{
    public const string REQUEST = 'phil_digital_downloads_giveaway';

    public const string CONFIRM = 'phil_digital_downloads_giveaway_confirm';

    public function __construct(
        private Giveaways $giveaways,
        private Downloads $downloads,
        private DownloadMail $mail,
        private DownloadPages $downloadPages,
        private Pages $pages,
        private DownloadsGuard $guard,
        private AfterResponse $afterResponse,
        private MailAttempt $attempt,
    ) {
    }

    public function request(Request $request, string $product): Response
    {
        $given = $this->giveaways->product($product) ?? throw new NotFoundHttpException('No free product has this identifier.');

        if (!$request->isMethod('POST')) {
            return $this->form($given);
        }

        if (!$this->guard->isTrustedRequest($request)) {
            return $this->form($given, 'downloads.refused.stale', Response::HTTP_FORBIDDEN);
        }

        try {
            $email = Email::normalize($request->request->getString('email'));
            DownloadMail::check($email);
        } catch (InvalidDownload) {
            return $this->form($given, 'downloads.refused.email', Response::HTTP_UNPROCESSABLE_ENTITY, $request->request->getString('email'));
        }

        $secret = $this->giveaways->request($email, $given->id);

        if (null !== $secret) {
            $link = $this->pages->emailedUrl(self::CONFIRM, ['secret' => $secret]);
            $titles = $this->titles($given);
            $locale = $request->getLocale();
            $this->afterResponse->defer(function () use ($email, $secret, $link, $titles, $locale): void {
                if (!$this->attempt->send(fn () => $this->mail->confirmation($email, $link, $titles, $locale), 'The confirmation link of a free product')) {
                    $this->giveaways->withdraw($secret);
                }
            });
        }

        return $this->pages->render('sent.html.twig', ['email' => $email]);
    }

    public function confirm(Request $request, #[SensitiveParameter] string $secret): Response
    {
        $claim = $this->giveaways->claim($secret);
        $product = $claim instanceof Claim ? $this->giveaways->product($claim->product) : null;

        if (!$claim instanceof Claim || !$product instanceof Product) {
            return $this->pages->render('refused.html.twig', ['message' => 'downloads.refused.confirmation'], Response::HTTP_NOT_FOUND);
        }

        if (!$request->isMethod('POST')) {
            return $this->confirmation($secret, $product);
        }

        if (!$this->guard->isTrustedRequest($request)) {
            return $this->confirmation($secret, $product, 'downloads.refused.stale', Response::HTTP_FORBIDDEN);
        }

        $name = trim($request->request->getString('name'));

        try {
            $name = '' === $name ? null : Downloads::stampedName($name, Giveaways::orderOf($claim->email));
        } catch (InvalidDownload) {
            return $this->confirmation($secret, $product, 'downloads.refused.name', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$this->giveaways->confirm($secret, $name) instanceof Entitlement) {
            return $this->pages->render('refused.html.twig', ['message' => 'downloads.refused.confirmation'], Response::HTTP_NOT_FOUND);
        }

        // The redirection needs the new page, and the link just used proved the address: the page is opened at once, and
        // its email, should it be refused, is only a copy of it.
        $email = $claim->email;
        $page = Downloads::drawSecret();
        $link = $this->downloadPages->link($page);
        $locale = $request->getLocale();
        $this->downloads->openPage($email, $page);
        $this->afterResponse->defer(function () use ($email, $link, $locale): void {
            $this->attempt->send(fn () => $this->mail->page($email, $link, $locale), 'The download page of a free product');
        });

        return $this->pages->redirect(PageController::SHOW, ['secret' => $page]);
    }

    private function form(Product $product, ?string $error = null, int $status = Response::HTTP_OK, string $email = ''): Response
    {
        return $this->pages->render('giveaway/request.html.twig', ['product' => $product->id, 'titles' => $this->titles($product), 'error' => $error, 'email' => $email], $status);
    }

    private function confirmation(string $secret, Product $product, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->pages->render('giveaway/confirm.html.twig', ['secret' => $secret, 'titles' => $this->titles($product), 'error' => $error], $status);
    }

    /**
     * @return list<string>
     */
    private function titles(Product $product): array
    {
        $titles = [];

        foreach ($product->files as $file) {
            if (!$file->withdrawn) {
                $titles[] = $file->title;
            }
        }

        return $titles;
    }
}
