<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Infrastructure\WebPush;

use ErrorException;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Override;
use Phil\NotificationsBundle\Application\Contract\PushSubscriptions;
use Phil\NotificationsBundle\Application\Contract\WebPushSender;
use Phil\NotificationsBundle\Application\Delivery\ChannelOutcome;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\Application\RenderedNotification;
use Phil\NotificationsBundle\Application\WebPushMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttplugClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * The `web_push` channel on minishlink/web-push: the notification, as `WebPushMessage::of()` gives it, is encrypted for
 * each browser the recipient subscribed (RFC 8291), signed with the application's VAPID keys (RFC 8292) and posted to
 * its push service with Symfony HttpClient, redirections refused: a push service accepts it with a 2xx status. A
 * subscription its push service no longer knows — `404` or `410` — is forgotten; any other answer, or none, is logged
 * with the push service's host, never the endpoint, which is a secret of its browser. A browser no message can be
 * written for is logged the same way and leaves the others theirs.
 *
 * The notification is `Accepted` when one push service took it, `Refused` when one may take it later, `Rejected` when
 * none ever will — wrong VAPID keys, a message too large or that cannot be written —, and `Unreachable` when the
 * recipient has no subscription or only forgotten ones. A rejected subscription is kept: the fault may be in the keys.
 *
 * Nothing is kept between two notifications: each one gets its own queue, so that a worker serves the next request
 * clean.
 */
final readonly class MinishlinkWebPushSender implements WebPushSender
{
    /** How long a push service has to answer, in seconds. */
    public const float TIMEOUT = 10.0;

    /** The 4xx answers that ask to try again later: request timeout, too early, too many requests. */
    private const array PASSING = [408, 425, 429];

    /** The answers to a VAPID signature the push service does not accept. */
    private const array UNSIGNED = [401, 403];

    private Psr18Client $client;

    private HttplugClient $asyncClient;

    public function __construct(
        private NotificationTypes $types,
        private PushSubscriptions $subscriptions,
        private VapidKeys $vapid,
        HttpClientInterface $http,
        private int $ttl = WebPushMessage::TTL,
        private ?LoggerInterface $logger = null,
        float $timeout = self::TIMEOUT,
    ) {
        $http = $http->withOptions(['max_redirects' => 0, 'timeout' => $timeout]);
        $this->client = new Psr18Client($http);
        $this->asyncClient = new HttplugClient($http);
    }

    /**
     * @throws ErrorException when the library refuses the VAPID keys
     */
    #[Override]
    public function send(string $recipient, RenderedNotification $notification): ChannelOutcome
    {
        $subscriptions = $this->subscriptions->of($recipient);

        if ([] === $subscriptions) {
            return ChannelOutcome::Unreachable;
        }

        $message = WebPushMessage::of($notification, $this->types->get($notification->notification->type), $this->ttl);
        $push = new WebPush(
            ['VAPID' => ['subject' => $this->vapid->subject, 'publicKey' => $this->vapid->publicKey, 'privateKey' => $this->vapid->privateKey]],
            [],
            $this->client,
            $this->client,
            $this->client,
            $this->asyncClient,
            $this->logger,
        );
        $push->setReuseVAPIDHeaders(true);

        // The library leaves out an option that is null, as the topic of a message that collapses nothing.
        $options = ['TTL' => $message->ttl, 'urgency' => $message->urgency, 'topic' => $message->topic];
        $outcome = ChannelOutcome::Unreachable;

        foreach ($subscriptions as $subscription) {
            try {
                $report = $push->sendOneNotification(
                    new Subscription($subscription->endpoint, $subscription->publicKey, $subscription->authToken, $subscription->contentEncoding),
                    $message->payload,
                    $options,
                );
            } catch (Throwable $throwable) {
                $outcome = $this->best($outcome, ChannelOutcome::Rejected);
                // The class alone: the message of the exception could quote a key or the endpoint.
                $this->logger?->error('A notification of type {type} could not be written for a browser of the push service {host}: {exception}.', [
                    'type' => $notification->notification->type,
                    'host' => $subscription->host,
                    'exception' => $throwable::class,
                ]);

                continue;
            }

            $status = $report->getResponse()?->getStatusCode();

            // The library takes a redirection for a success; a push service accepts a message with a 2xx status only.
            if (null !== $status && $status >= 200 && $status < 300) {
                $outcome = ChannelOutcome::Accepted;

                continue;
            }

            if ($report->isSubscriptionExpired()) {
                $this->subscriptions->forget($subscription->endpoint);

                continue;
            }

            if (\in_array($status, self::UNSIGNED, true)) {
                $outcome = $this->best($outcome, ChannelOutcome::Rejected);
                $this->logger?->error('The push service {host} refused the VAPID signature of a notification of type {type}: {status}. Check the VAPID keys and subject.', [
                    'host' => $subscription->host,
                    'type' => $notification->notification->type,
                    'status' => $status,
                ]);

                continue;
            }

            $forGood = null !== $status && $status >= 400 && $status < 500 && !\in_array($status, self::PASSING, true);
            $outcome = $this->best($outcome, $forGood ? ChannelOutcome::Rejected : ChannelOutcome::Refused);
            $this->logger?->warning('The push service {host} refused a notification of type {type}: {status}.', [
                'host' => $subscription->host,
                'type' => $notification->notification->type,
                'status' => $status ?? 'no answer',
            ]);
        }

        return $outcome;
    }

    /**
     * One browser that took the notification is enough, and one that may take it later is worth another try.
     */
    private function best(ChannelOutcome $before, ChannelOutcome $after): ChannelOutcome
    {
        return \in_array($before, [ChannelOutcome::Accepted, ChannelOutcome::Refused], true) ? $before : $after;
    }
}
