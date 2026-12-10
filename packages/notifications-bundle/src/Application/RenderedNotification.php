<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application;

use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Phil\NotificationsBundle\Domain\Model\Notification;

/**
 * A notification written out for its recipient: its title and body from its type's templates, the page it opens, and,
 * for an email a recipient can stop, the link that stops it.
 */
final readonly class RenderedNotification
{
    /**
     * RFC 8058 asks for one HTTPS URI; a comma would split it in `List-Unsubscribe` (RFC 2369), and a space or a control
     * character would break the header.
     */
    private const string UNSUBSCRIBE_URL = "~^https://[A-Za-z0-9.\\-\\[\\]:]+(?:[/?#][A-Za-z0-9\\-._\\~:/?#\\[\\]@!$&'()*+;=%]*)?$~D";

    /**
     * @param string|null $unsubscribeUrl the absolute HTTPS link that unsubscribes the recipient at once when POSTed
     *                                    `List-Unsubscribe=One-Click`; the email channel puts it in `List-Unsubscribe`
     *
     * @throws InvalidNotification when the unsubscribe link is not an HTTPS URI without a comma
     */
    public function __construct(
        public Notification $notification,
        public string $title,
        public string $body,
        public ?string $url = null,
        public ?string $unsubscribeUrl = null,
    ) {
        if (null !== $unsubscribeUrl && 1 !== preg_match(self::UNSUBSCRIBE_URL, $unsubscribeUrl)) {
            throw InvalidNotification::because('The unsubscribe link of a notification is an HTTPS URI without a comma, a space or a control character.');
        }
    }

    /**
     * What a toast shows, as the browser receives it: never the unsubscribe link, which carries the recipient's token.
     *
     * @return array{id: string, type: string, title: string, body: string, url: ?string, count: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->notification->id,
            'type' => $this->notification->type,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'count' => $this->notification->count,
        ];
    }
}
