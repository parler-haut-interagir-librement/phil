<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Sending;

use DateInterval;
use DateTimeImmutable;
use Phil\NewsletterBundle\Application\Content\ContentRenderer;
use Phil\NewsletterBundle\Application\Content\RenderedMessage;
use Phil\NewsletterBundle\Application\Inactivity;
use Phil\NewsletterBundle\Application\NewsletterUrls;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\TemplateRepository;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\SenderIdentity;
use Psr\Clock\ClockInterface;
use Twig\Environment;

/**
 * The message that asks an inactive subscriber to stay: the site's template `stay_subscribed`, or the shared one,
 * rendered in the sandbox; without one, the bundle's own.
 */
final readonly class StayMessage
{
    public const string BUILT_IN = '@PhilNewsletter/email/stay.html.twig';

    public function __construct(
        private Subscriptions $subscriptions,
        private TemplateRepository $templates,
        private ContentRenderer $renderer,
        private SignedLinks $links,
        private NewsletterUrls $urls,
        private Environment $twig,
        private ClockInterface $clock,
        private string $stopAfter = '30 days',
    ) {
    }

    /**
     * @return list<MailingList> the lists the subscriber is asked to keep; none when they were asked already, or did
     *                           something since the message was queued
     */
    public function lists(Delivery $delivery, Subscriber $subscriber): array
    {
        $acted = $subscriber->actedAt instanceof DateTimeImmutable && $subscriber->actedAt >= $delivery->createdAt;

        return $acted || $subscriber->stayAskedAt instanceof DateTimeImmutable ? [] : $this->subscriptions->activeLists($subscriber->id);
    }

    /**
     * @param non-empty-list<MailingList> $lists
     * @param array<string, string>       $context what every template of a message is given
     */
    public function render(Subscriber $subscriber, array $lists, array $context, SenderIdentity $sender): RenderedMessage
    {
        $context = [
            ...$context,
            'list_name' => implode(', ', array_map(static fn (MailingList $list): string => $list->name, $lists)),
            'stay_url' => $this->urls->to(NewsletterUrls::STAY, $this->links->sign(LinkPurpose::Stay, $subscriber->id), $subscriber->site),
            'stop_on' => $this->clock->now()->add(DateInterval::createFromDateString($this->stopAfter))->format('Y-m-d'),
        ];
        $template = $this->templates->find($subscriber->site, Inactivity::TEMPLATE);

        if ($template instanceof Template) {
            return $this->renderer->template($template, $context, $sender);
        }

        $page = $this->twig->load(self::BUILT_IN);

        return $this->renderer->message(trim($page->renderBlock('subject', $context)), $page->renderBlock('html', [...$context, 'sender' => $sender->toArray()]), $sender);
    }
}
