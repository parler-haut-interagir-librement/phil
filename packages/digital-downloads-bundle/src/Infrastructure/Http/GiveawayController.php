<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Phil\DigitalDownloads\Claim;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\PdfWatermark\Exception\InvalidMark;
use Phil\PdfWatermark\Mark;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A free product against an address, by double opt-in: the form sends a confirmation link to the address, and the
 * page of that link grants the product with a button, never on its GET, which mail scanners open before people. Once
 * confirmed, the address gets its download page, by email and at once.
 *
 * The form answers the same whether a link was sent or not, so that it tells nobody which addresses asked.
 */
final readonly class GiveawayController
{
    public const string REQUEST = 'phil_digital_downloads_giveaway';

    public const string CONFIRM = 'phil_digital_downloads_giveaway_confirm';

    public function __construct(
        private Giveaways $giveaways,
        private DownloadMail $mail,
        private DownloadPages $downloadPages,
        private Pages $pages,
        private DownloadsGuard $guard,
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
        } catch (InvalidDownload) {
            return $this->form($given, 'downloads.refused.email', Response::HTTP_UNPROCESSABLE_ENTITY, $request->request->getString('email'));
        }

        $secret = $this->giveaways->request($email, $given->id);

        if (null !== $secret) {
            $this->mail->confirmation($email, $this->pages->absoluteUrl(self::CONFIRM, ['secret' => $secret]), $this->titles($given), $request->getLocale());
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
            $name = '' === $name ? null : Mark::of($name)->text;
        } catch (InvalidMark) {
            return $this->confirmation($secret, $product, 'downloads.refused.name', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$this->giveaways->confirm($secret, $name) instanceof Entitlement) {
            return $this->pages->render('refused.html.twig', ['message' => 'downloads.refused.confirmation'], Response::HTTP_NOT_FOUND);
        }

        return $this->pages->redirect(PageController::SHOW, ['secret' => $this->downloadPages->send($claim->email, $request->getLocale())]);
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
