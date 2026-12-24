<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application;

use Symfony\Component\Notifier\Bridge\Discord\DiscordOptions;
use Symfony\Component\Notifier\Bridge\Slack\Block\SlackSectionBlock;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\Message\ChatMessage;

/**
 * Writes a notification for a chat service so that a member's name or a title they chose stays text: it calls no one,
 * neither `@everyone` nor `<!channel>`. Discord and Slack are told so in their own options; anywhere else, a zero-width
 * space breaks what would be a mention.
 *
 * The text is the title, a blank line and the body, since most bridges post a message's subject alone: Discord's webhook
 * would drop the body.
 */
final readonly class ChatMessages
{
    public const string DISCORD = 'discord';

    public const string SLACK = 'slack';

    public const string OTHER = 'other';

    /** A bridge refuses the options of another: a name that says nothing is `other`. */
    private const array KNOWN = ['discord' => self::DISCORD, 'slack' => self::SLACK];

    private const string MENTION = '/@(?=everyone|here|channel|all\b)|(?<![\p{L}\p{N}._%+-])@|</iu';

    /**
     * @param array<array-key, string> $services the service each chatter transport leads to, by the name of the transport
     */
    public function __construct(
        private array $services = [],
    ) {
    }

    public function of(OutgoingNotification $notification, ?string $transport): ChatMessage
    {
        $name = $transport ?? '';
        $service = $this->services[$name] ?? self::KNOWN[$name] ?? self::OTHER;

        return match (true) {
            self::DISCORD === $service && class_exists(DiscordOptions::class) => $this->message($notification)->options(new DiscordOptions(['allowed_mentions' => ['parse' => []]])),
            self::SLACK === $service && class_exists(SlackOptions::class) => $this->slack($notification),
            // Its notification is broken up as well: a bridge that is not known may write its own blocks from it.
            default => $this->message((clone $notification)
                ->subject($this->withoutMention($notification->getSubject()))
                ->content($this->withoutMention($notification->getContent()))),
        };
    }

    private function slack(OutgoingNotification $notification): ChatMessage
    {
        $options = new SlackOptions();

        foreach ([$notification->getSubject(), $notification->getContent()] as $text) {
            if ('' !== $text) {
                $options->block(new SlackSectionBlock()->text($text, false));
            }
        }

        $message = $this->message($notification);

        return $message->subject(str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $message->getSubject()))->options($options);
    }

    private function message(OutgoingNotification $notification): ChatMessage
    {
        $body = $notification->getContent();
        $message = ChatMessage::fromNotification($notification);

        return '' === $body ? $message : $message->subject($notification->getSubject()."\n\n".$body);
    }

    private function withoutMention(string $text): string
    {
        // A text that is no UTF-8 has no word to tell an address from a mention: every sign is broken up.
        return preg_replace(self::MENTION, "\$0\u{200B}", $text) ?? str_replace(['@', '<'], ["@\u{200B}", "<\u{200B}"], $text);
    }
}
