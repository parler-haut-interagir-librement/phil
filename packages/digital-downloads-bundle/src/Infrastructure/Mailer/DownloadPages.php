<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Mailer;

use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Gives an address a new download page and emails its address there: after a purchase, a confirmed giveaway, or a
 * request for the page again. The new page ends the previous one, whose emailed address stops working.
 */
final readonly class DownloadPages
{
    public function __construct(
        private Downloads $downloads,
        private UrlGeneratorInterface $urls,
        private DownloadMail $mail,
    ) {
    }

    /**
     * @return string the secret of the new page
     */
    public function send(string $email, ?string $locale): string
    {
        $secret = $this->downloads->issuePage($email);
        $this->mail->page($email, $this->urls->generate(PageController::SHOW, ['secret' => $secret], UrlGeneratorInterface::ABSOLUTE_URL), $locale);

        return $secret;
    }
}
