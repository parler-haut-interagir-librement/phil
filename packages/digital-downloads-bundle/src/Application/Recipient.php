<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Application;

/**
 * Who receives the files of an order: the address its download page goes to, the name stamped on its PDF, and the
 * locale of the email that sends the page.
 */
final readonly class Recipient
{
    /**
     * @param string|null $name   the name stamped on the PDF; the address when `null`
     * @param string|null $locale the locale of the email; the application's default when `null`
     */
    public function __construct(
        public string $email,
        public ?string $name = null,
        public ?string $locale = null,
    ) {
    }
}
