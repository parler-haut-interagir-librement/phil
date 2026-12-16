<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Http;

use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Email;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The download page of an address, at its secret address, and the form that sends that address again to whoever
 * lost it. The form answers the same whether the address holds purchases or not, so that it tells nobody who bought.
 */
final readonly class PageController
{
    public const string SHOW = 'phil_digital_downloads_page';

    public const string RESEND = 'phil_digital_downloads_page_resend';

    public function __construct(
        private Downloads $downloads,
        private EntitlementStore $store,
        private DownloadPages $mail,
        private Pages $pages,
        private DownloadsGuard $guard,
    ) {
    }

    /**
     * Each format of each file links to the download route, signed now for the lifetime of a link: a page left open
     * longer is reloaded.
     */
    public function show(#[SensitiveParameter] string $secret): Response
    {
        $shelf = $this->downloads->shelf($secret) ?? throw new NotFoundHttpException('The download page is not there.');
        $route = $this->pages->absoluteUrl(FileController::DOWNLOAD);
        $holdings = [];

        foreach ($shelf->holdings as $holding) {
            $files = [];

            foreach ($holding->files as $file) {
                $formats = [];

                foreach ($file->formats as $format) {
                    $formats[] = ['name' => $format->name, 'bytes' => $format->bytes, 'url' => $this->downloads->link($secret, $holding->entitlement->id, $file->id, $format->name, $route)];
                }

                $files[] = ['title' => $file->title, 'version' => $file->version, 'formats' => $formats];
            }

            $holdings[] = ['files' => $files];
        }

        return $this->pages->render('page/show.html.twig', ['email' => $shelf->email, 'holdings' => $holdings]);
    }

    public function resend(Request $request): Response
    {
        if (!$request->isMethod('POST')) {
            return $this->form();
        }

        if (!$this->guard->isTrustedRequest($request)) {
            return $this->form('downloads.refused.stale', Response::HTTP_FORBIDDEN);
        }

        try {
            $email = Email::normalize($request->request->getString('email'));
        } catch (InvalidDownload) {
            return $this->form('downloads.refused.email', Response::HTTP_UNPROCESSABLE_ENTITY, $request->request->getString('email'));
        }

        if (array_find($this->store->forEmail($email), static fn (Entitlement $right): bool => !$right->isRevoked()) instanceof Entitlement) {
            $this->mail->send($email, $request->getLocale());
        }

        return $this->pages->render('sent.html.twig', ['email' => $email]);
    }

    private function form(?string $error = null, int $status = Response::HTTP_OK, string $email = ''): Response
    {
        return $this->pages->render('page/resend.html.twig', ['error' => $error, 'email' => $email], $status);
    }
}
