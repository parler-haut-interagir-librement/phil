<?php

declare(strict_types=1);

namespace Phil\BounceParser\Webhook;

use Phil\BounceParser\StatusCode;

/**
 * Reads, in the webhook payload of a mail provider, why a message was bounced or dropped: the event Symfony makes of
 * it says only that it was. The provider is recognised by a key of its own; `doc/webhooks.md` lists what each one says.
 *
 * What the provider states comes first, except that a permanent failure is read again: a status code of a passing
 * failure or of a refusal by policy, `4.x.x` or `5.7.x`, means the address may still be good. A failure without a
 * known type, or of a provider that is not recognised, is permanent.
 */
final readonly class ProviderBounce
{
    private const array POSTMARK_PASSING = ['Transient', 'SoftBounce', 'DnsError', 'Blocked', 'SpamNotification', 'VirusNotification', 'DMARCPolicy', 'SMTPApiError', 'TemplateRenderingFailed'];

    private const array POSTMARK_AUTOMATIC = ['AutoResponder', 'AddressChange', 'ChallengeVerification', 'Subscribe', 'OpenRelayTest', 'InboundError'];

    private const array SENDGRID_PASSING_REASONS = ['Invalid SMTPAPI header', 'Invalid Template', 'Template Render Failure', 'Domain is not allowed', 'Expired'];

    private const array SENDGRID_PASSING_CLASSES = ['Technical', 'Content', 'Reputation', 'Frequency/Volume', 'Frequency/Volume Too High', 'Mailbox Unavailable'];

    private const array MAILJET_PASSING_CAUSES = ['content', 'spam', 'policy issue', 'system'];

    private const array MAILJET_PASSING_ERRORS = ['quota exceeded', 'greylisted', 'relay/access denied', 'duplicate in campaign'];

    private const array RESEND_PASSING_SUBTYPES = ['MailboxFull', 'MessageTooLarge', 'ContentRejected', 'AttachmentRejected', 'MessageRejected'];

    /**
     * @param array<array-key, mixed> $payload the payload of a bounce or of a message the provider did not send
     * @param string                  $reason  the provider's or the server's own words, when known apart from the payload
     */
    public static function of(array $payload, string $reason = ''): ProviderVerdict
    {
        [$verdict, $details] = self::read($payload);

        if (ProviderVerdict::Permanent !== $verdict) {
            return $verdict;
        }

        foreach ([$reason, ...$details] as $detail) {
            if (self::mayPass($detail)) {
                return ProviderVerdict::Passing;
            }
        }

        return ProviderVerdict::Permanent;
    }

    /**
     * Whether the provider did not send the message because the address is on its own suppression list, after an earlier
     * failure: `of()` says as for a first bounce that it is permanent. `false` when the provider does not tell it apart.
     *
     * @param array<array-key, mixed> $payload
     */
    public static function wasSuppressed(array $payload): bool
    {
        return match (true) {
            isset($payload['RecordType']) => 'ManuallyDeactivated' === self::text($payload, 'Type'),
            isset($payload['delivery-status']) => '605' === self::text($payload, 'delivery-status', 'code') || 'suppress-bounce' === self::text($payload, 'reason'),
            isset($payload['sg_message_id']) || isset($payload['sg_event_id']) => 'Bounced Address' === self::text($payload, 'reason'),
            isset($payload['MessageID']) => \in_array(self::text($payload, 'error'), ['preblocked', 'blacklisted'], true),
            isset($payload['message_id']) => str_contains(self::text($payload, 'reason'), 'suppression list'),
            isset($payload['deliveryAttemptTimeStamp']) => 'Suppressed' === self::text($payload, 'status'),
            'activity.suppressed' === self::text($payload, 'type') => ProviderVerdict::Permanent === self::mailersend($payload),
            default => \in_array(self::text($payload, 'type'), ['email.suppressed', 'message.suppressed', 'email_blocklisted'], true)
                || 'Suppressed' === self::text($payload, 'data', 'bounce', 'subType'),
        };
    }

    /**
     * @param array<array-key, mixed> $payload
     *
     * @return array{ProviderVerdict, list<string>} what the provider states, and where a status code may be
     */
    private static function read(array $payload): array
    {
        $type = self::text($payload, 'type');

        return match (true) {
            isset($payload['RecordType']) => [self::postmark(self::text($payload, 'Type')), [self::text($payload, 'Details')]],
            isset($payload['delivery-status']) || isset($payload['reject']) => [self::mailgun($payload), [
                self::text($payload, 'delivery-status', 'enhanced-code'),
                self::text($payload, 'delivery-status', 'code'),
                self::text($payload, 'delivery-status', 'message'),
            ]],
            isset($payload['sg_message_id']) || isset($payload['sg_event_id']) => [self::sendgrid($payload), [self::text($payload, 'status'), self::text($payload, 'reason')]],
            isset($payload['ts_event']) => [self::brevo($payload), [self::text($payload, 'reason')]],
            isset($payload['MessageID']) => [self::mailjet($payload), [self::text($payload, 'comment')]],
            isset($payload['msg']) => [self::passingWhen(\in_array(self::text($payload, 'event'), ['soft_bounce', 'deferral'], true)), [self::text($payload, 'msg', 'diag')]],
            isset($payload['message_id']) => [self::mailtrap($payload), [self::text($payload, 'response'), self::text($payload, 'response_code')]],
            isset($payload['deliveryAttemptTimeStamp']) => [self::passingWhen(\in_array(self::text($payload, 'status'), ['Quarantined', 'FilteredSpam'], true)), [self::text($payload, 'deliveryStatusDetails', 'statusMessage')]],
            isset($payload['eventType']) => [self::mailomat($payload), [
                self::text($payload, 'payload', 'delivery-status', 'enhanced-code'),
                self::text($payload, 'payload', 'delivery-status', 'code'),
                self::text($payload, 'payload', 'delivery-status', 'message'),
            ]],
            isset($payload['event_type']) => [self::passingWhen(\in_array(self::text($payload, 'event_type'), ['soft-bounce', 'soft_bounce'], true)), [self::text($payload, 'response_code')]],
            isset($payload['mid']) => [self::turboSmtp($payload), [self::text($payload, 'reason'), self::text($payload, 'reason', 'response')]],
            str_starts_with($type, 'email.') => [self::resend($type, $payload), [self::text($payload, 'data', 'bounce', 'message')]],
            str_starts_with($type, 'activity.') => [self::mailersend($payload), [self::text($payload, 'data', 'morph', 'reason'), self::text($payload, 'data', 'meta', 'bounce_reason'), self::text($payload, 'data', 'meta', 'bounce_code')]],
            str_starts_with($type, 'message.') => [self::passingWhen('message.transient_error' === $type), []],
            str_starts_with($type, 'email_') => [self::passingWhen('email_deferred' === $type), [self::text($payload, 'email_response_code'), self::text($payload, 'email_response_message')]],
            default => [ProviderVerdict::Permanent, []],
        };
    }

    private static function passingWhen(bool $passing): ProviderVerdict
    {
        return $passing ? ProviderVerdict::Passing : ProviderVerdict::Permanent;
    }

    private static function postmark(string $type): ProviderVerdict
    {
        return match (true) {
            'Unsubscribe' === $type => ProviderVerdict::Unsubscribe,
            'SpamComplaint' === $type => ProviderVerdict::Complaint,
            \in_array($type, self::POSTMARK_AUTOMATIC, true) => ProviderVerdict::Automatic,
            default => self::passingWhen(\in_array($type, self::POSTMARK_PASSING, true)),
        };
    }

    /**
     * The codes above 600 are Mailgun's own: 605 for an address that bounced before, 606 for one that unsubscribed, 607
     * for one that complained, 625 for a list of poor quality. A rejected message was refused before any delivery.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function mailgun(array $payload): ProviderVerdict
    {
        $code = self::text($payload, 'delivery-status', 'code');
        $reason = self::text($payload, 'reason');

        return match (true) {
            '606' === $code || 'suppress-unsubscribe' === $reason => ProviderVerdict::Unsubscribe,
            '607' === $code || 'suppress-complaint' === $reason => ProviderVerdict::Complaint,
            default => self::passingWhen('625' === $code || 'temporary' === self::text($payload, 'severity') || isset($payload['reject'])),
        };
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function sendgrid(array $payload): ProviderVerdict
    {
        return match (self::text($payload, 'reason')) {
            'Unsubscribed Address', 'Group Unsubscribe' => ProviderVerdict::Unsubscribe,
            'Spam Reporting Address' => ProviderVerdict::Complaint,
            default => self::passingWhen(
                'blocked' === self::text($payload, 'type')
                || \in_array(self::text($payload, 'bounce_classification'), self::SENDGRID_PASSING_CLASSES, true)
                || \in_array(self::text($payload, 'reason'), self::SENDGRID_PASSING_REASONS, true),
            ),
        };
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function mailjet(array $payload): ProviderVerdict
    {
        $error = self::text($payload, 'error');

        return 'spam reporter' === $error ? ProviderVerdict::Complaint : self::passingWhen(
            false === ($payload['hard_bounce'] ?? null)
            || \in_array(self::text($payload, 'error_related_to'), self::MAILJET_PASSING_CAUSES, true)
            || \in_array($error, self::MAILJET_PASSING_ERRORS, true),
        );
    }

    /**
     * A suspension is of the account, which reached its limit. A rejection names the reason of the suppression list.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function mailtrap(array $payload): ProviderVerdict
    {
        $reason = self::text($payload, 'reason');

        return match (true) {
            str_contains($reason, 'unsubscription') => ProviderVerdict::Unsubscribe,
            str_contains($reason, 'spam') => ProviderVerdict::Complaint,
            default => self::passingWhen(
                \in_array(self::text($payload, 'event'), ['soft bounce', 'suspension'], true)
                || \in_array(self::text($payload, 'bounce_category'), ['spam', 'greylisting'], true),
            ),
        };
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function resend(string $type, array $payload): ProviderVerdict
    {
        return self::passingWhen(
            'email.delivery_delayed' === $type
            || \in_array(self::text($payload, 'data', 'bounce', 'type'), ['Transient', 'Temporary'], true)
            || \in_array(self::text($payload, 'data', 'bounce', 'subType'), self::RESEND_PASSING_SUBTYPES, true)
            // The quota, the key or the domain of the sending account.
            || 1 === preg_match('/quota|api[_ ]?key|verif/i', self::text($payload, 'data', 'failed', 'reason')),
        );
    }

    /**
     * The reasons of a suppression, at https://developers.mailersend.com/api/v1/webhooks.html: `on_hold`,
     * `hard_bounced`, `unsubscribed`, `spam_complained` and `blocklisted`.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function mailersend(array $payload): ProviderVerdict
    {
        $type = self::text($payload, 'type');

        return match ('activity.suppressed' === $type ? self::text($payload, 'data', 'meta', 'suppression_reason') : '') {
            'unsubscribed' => ProviderVerdict::Unsubscribe,
            'spam_complained' => ProviderVerdict::Complaint,
            default => self::passingWhen(\in_array($type, ['activity.soft_bounced', 'activity.deferred'], true)),
        };
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function brevo(array $payload): ProviderVerdict
    {
        return str_contains(self::text($payload, 'reason'), 'unsubscribed')
            ? ProviderVerdict::Unsubscribe
            : self::passingWhen(\in_array(self::text($payload, 'event'), ['soft_bounce', 'blocked', 'error', 'deferred'], true));
    }

    /**
     * A message is not accepted, among other causes, when the account has no email left to send.
     *
     * @param array<array-key, mixed> $payload
     */
    private static function mailomat(array $payload): ProviderVerdict
    {
        return self::passingWhen(
            'failure_tmp' === self::text($payload, 'eventType')
            || str_starts_with(self::text($payload, 'payload', 'reason'), 'Not enough remaining emails'),
        );
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function turboSmtp(array $payload): ProviderVerdict
    {
        $reason = self::text($payload, 'reason', 'response');

        return match (true) {
            str_contains($reason, 'unsubscri') => ProviderVerdict::Unsubscribe,
            str_contains($reason, 'complain') => ProviderVerdict::Complaint,
            default => self::passingWhen('deferred' === strtolower(self::text($payload, 'status'))),
        };
    }

    /**
     * Whether the words of a server hold the code of a passing failure or of one about the message: an enhanced status
     * code, else the basic reply code they start with.
     */
    private static function mayPass(string $detail): bool
    {
        $status = StatusCode::find($detail);

        return $status instanceof StatusCode
            ? $status->isTransient() || $status->isAboutTheMessage()
            : 1 === preg_match('/^\s*(?:smtp;\s*)?4\d\d\b/i', $detail);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function text(array $payload, string ...$path): string
    {
        $value = $payload;

        foreach ($path as $key) {
            $value = \is_array($value) ? $value[$key] ?? null : null;
        }

        return \is_string($value) || \is_int($value) ? (string) $value : '';
    }
}
