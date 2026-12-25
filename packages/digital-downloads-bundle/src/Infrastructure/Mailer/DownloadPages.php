<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Mailer;

use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Phil\DigitalDownloadsBundle\Infrastructure\Routing\PublicOrigin;
use SensitiveParameter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Gives an address a new download page and emails its address there: after a purchase, a confirmed giveaway, or a
 * request for the page again. The new page ends the previous one, whose emailed address stops working once the new one
 * is accepted by the mail server: an email refused takes nothing from the buyer.
 */
final readonly class DownloadPages
{
    public function __construct(
        private Downloads $downloads,
        private UrlGeneratorInterface $urls,
        private DownloadMail $mail,
        private ?PublicOrigin $origin = null,
    ) {
    }

    /**
     * @return string the secret of the new page
     */
    public function send(string $email, ?string $locale): string
    {
        $secret = Downloads::drawSecret();
        $this->sendDrawn($email, $secret, $this->link($secret), $locale);

        return $secret;
    }

    /**
     * Emails the link of a secret drawn before, then opens the page at that secret.
     */
    public function sendDrawn(string $email, #[SensitiveParameter] string $secret, #[SensitiveParameter] string $link, ?string $locale): void
    {
        $this->mail->page($email, $link, $locale);
        $this->downloads->openPage($email, $secret);
    }

    /**
     * The address of the page of this secret, as an email carries it.
     */
    public function link(#[SensitiveParameter] string $secret): string
    {
        return ($this->origin ?? new PublicOrigin($this->urls))->url(PageController::SHOW, ['secret' => $secret]);
    }
}
