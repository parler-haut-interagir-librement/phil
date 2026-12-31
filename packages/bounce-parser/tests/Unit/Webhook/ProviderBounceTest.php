<?php

declare(strict_types=1);

namespace Phil\BounceParser\Tests\Unit\Webhook;

use Phil\BounceParser\Webhook\ProviderBounce;
use Phil\BounceParser\Webhook\ProviderVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The type each provider gives a failure, by the names of its documentation. The bundles that read the events of the
 * Mailer bridges test the same payloads through the converters of Symfony.
 */
#[CoversClass(ProviderBounce::class)]
final class ProviderBounceTest extends TestCase
{
    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('payloads')]
    public function testTheVerdict(ProviderVerdict $expected, array $payload, string $reason = ''): void
    {
        self::assertSame($expected, ProviderBounce::of($payload, $reason));
    }

    /**
     * A provider that sent nothing repeats a refusal of the past: the address may work again since.
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('suppressions')]
    public function testWhetherTheProviderKeptTheMessage(bool $expected, array $payload): void
    {
        self::assertSame($expected, ProviderBounce::wasSuppressed($payload));
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>}>
     */
    public static function suppressions(): iterable
    {
        foreach ([
            'Postmark' => [['RecordType' => 'Bounce'], ['Type' => 'ManuallyDeactivated'], ['Type' => 'HardBounce']],
            'Mailgun, by its code' => [['event' => 'failed'], ['delivery-status' => ['code' => 605]], ['delivery-status' => ['code' => 550]]],
            'Mailgun, by its reason' => [['delivery-status' => ['code' => 0]], ['reason' => 'suppress-bounce'], ['reason' => 'bounce']],
            'SendGrid' => [['sg_message_id' => 'm', 'event' => 'dropped'], ['reason' => 'Bounced Address'], ['reason' => 'Invalid']],
            'SendGrid, without its message' => [['sg_event_id' => 'e', 'event' => 'dropped'], ['reason' => 'Bounced Address'], ['reason' => '550 no']],
            'Mailjet, on its list' => [['MessageID' => 1, 'event' => 'bounce'], ['error' => 'preblocked'], ['error' => 'user unknown']],
            'Mailjet, blacklisted' => [['MessageID' => 1, 'event' => 'blocked'], ['error' => 'blacklisted'], ['error' => 'invalid domain']],
            'Mailtrap' => [['message_id' => 'm', 'event' => 'reject'], ['reason' => 'Recipient in suppression list. Reason: hard bounce'], ['reason' => 'Domain not verified']],
            'Azure' => [['deliveryAttemptTimeStamp' => 't'], ['status' => 'Suppressed'], ['status' => 'Bounced']],
            'Resend' => [[], ['type' => 'email.suppressed'], ['type' => 'email.failed']],
            'Resend, as a bounce' => [['type' => 'email.bounced'], ['data' => ['bounce' => ['subType' => 'Suppressed']]], ['data' => ['bounce' => ['subType' => 'General']]]],
            'AhaSend' => [[], ['type' => 'message.suppressed'], ['type' => 'message.bounced']],
            'MailerSend' => [['type' => 'activity.suppressed'], ['data' => ['meta' => ['suppression_reason' => 'hard_bounced']]], ['type' => 'activity.hard_bounced']],
            'MailerSend, unsubscribed' => [['type' => 'activity.suppressed'], [], ['data' => ['meta' => ['suppression_reason' => 'unsubscribed']]]],
            'MailerSend, after a complaint' => [['type' => 'activity.suppressed'], ['data' => ['meta' => ['suppression_reason' => 'a reason of tomorrow']]], ['data' => ['meta' => ['suppression_reason' => 'spam_complained']]]],
            'Scaleway' => [[], ['type' => 'email_blocklisted'], ['type' => 'email_mailbox_not_found']],
            'an unknown provider' => [[], ['type' => 'email.suppressed', 'other' => true], ['suppressed' => true]],
        ] as $provider => [$common, $kept, $sent]) {
            yield $provider.', kept' => [true, $kept + $common];
            yield $provider.', sent' => [false, $sent + $common];
        }
    }

    /**
     * @return iterable<string, array{0: ProviderVerdict, 1: array<string, mixed>, 2?: string}>
     */
    public static function payloads(): iterable
    {
        foreach (self::cases() as $provider => [$common, $cases]) {
            foreach ($cases as $n => [$verdict, $payload]) {
                yield $provider.' '.$n.': '.json_encode($payload, \JSON_THROW_ON_ERROR) => [ProviderVerdict::from($verdict), $payload + $common];
            }
        }

        yield 'the words of the event, apart from the payload' => [ProviderVerdict::Passing, [], '550 5.7.1 Message refused'];

        foreach (['5.2.2' => 'passing', '4.0.0' => 'passing', '5.1.1' => 'permanent', '450 try later' => 'passing', ' SMTP; 421 busy' => 'passing', '4500 messages' => 'permanent', 'line 450' => 'permanent', '550 no' => 'permanent', '450 5.1.1 no' => 'permanent', '' => 'permanent'] as $words => $verdict) {
            yield 'an unknown provider, "'.$words.'"' => [ProviderVerdict::from($verdict), ['event' => 'bounce', 'type' => 'other', 'hard_bounce' => false], $words];
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<array{string, array<string, mixed>}>}>
     */
    private static function cases(): iterable
    {
        $postmark = [];

        foreach ([
            'passing' => ['Transient', 'SoftBounce', 'DnsError', 'Blocked', 'SpamNotification', 'VirusNotification', 'DMARCPolicy', 'SMTPApiError', 'TemplateRenderingFailed'],
            'permanent' => ['HardBounce', 'BadEmailAddress', 'ManuallyDeactivated', 'Unknown', 'Unconfirmed', 'SomethingNew'],
            'automatic' => ['AutoResponder', 'AddressChange', 'ChallengeVerification', 'Subscribe', 'OpenRelayTest', 'InboundError'],
            'unsubscribe' => ['Unsubscribe'],
            'complaint' => ['SpamComplaint'],
        ] as $verdict => $types) {
            foreach ($types as $type) {
                $postmark[] = [$verdict, ['Type' => $type, 'Details' => 'smtp;550 5.1.1 unknown']];
            }
        }

        // The message identifier of Mailjet has the same name.
        yield 'Postmark' => [['RecordType' => 'Bounce', 'MessageID' => 'm', 'hard_bounce' => false], [
            ...$postmark,
            ['passing', ['Type' => 'HardBounce', 'Details' => 'smtp;550 5.7.1 refused']],
            ['permanent', []],
        ]];

        yield 'Mailgun' => [['event' => 'failed', 'severity' => 'permanent'], [
            ['permanent', ['reason' => 'bounce', 'delivery-status' => ['code' => 550, 'enhanced-code' => '', 'message' => 'No Such User Here']]],
            ['permanent', ['reason' => 'suppress-bounce', 'delivery-status' => ['code' => 605]]],
            ['unsubscribe', ['delivery-status' => ['code' => 606]]],
            ['unsubscribe', ['reason' => 'suppress-unsubscribe', 'delivery-status' => ['code' => 600]]],
            ['complaint', ['delivery-status' => ['code' => 607]]],
            ['complaint', ['reason' => 'suppress-complaint', 'delivery-status' => ['code' => 600]]],
            ['passing', ['delivery-status' => ['code' => 625]]],
            ['passing', ['delivery-status' => ['code' => 550, 'enhanced-code' => '5.7.1']]],
            ['passing', ['delivery-status' => ['code' => 550, 'message' => '5.7.26 unauthenticated']]],
            ['passing', ['delivery-status' => ['code' => 452]]],
            ['passing', ['severity' => 'temporary', 'delivery-status' => ['code' => 550]]],
            ['passing', ['event' => 'rejected', 'reject' => ['reason' => 'Sandbox subdomains are for test purposes only']]],
        ]];

        $sendgrid = [
            ['permanent', ['event' => 'bounce', 'type' => 'bounce', 'bounce_classification' => 'Invalid Address', 'status' => '5.0.0', 'reason' => '500 unknown recipient']],
            ['permanent', ['event' => 'bounce', 'type' => 'bounce', 'bounce_classification' => 'Unclassified', 'reason' => '550 There was a problem']],
            ['passing', ['event' => 'bounce', 'type' => 'blocked', 'bounce_classification' => 'Unclassified', 'status' => '5.0.0']],
            ['passing', ['event' => 'bounce', 'type' => 'bounce', 'status' => '5.7.1']],
            ['passing', ['event' => 'bounce', 'type' => 'bounce', 'status' => '5.0.0', 'reason' => '550 5.7.1 refused']],
            ['permanent', ['event' => 'dropped', 'reason' => 'Bounced Address']],
            ['permanent', ['event' => 'dropped', 'reason' => 'Invalid']],
            ['unsubscribe', ['event' => 'dropped', 'reason' => 'Unsubscribed Address']],
            ['unsubscribe', ['event' => 'dropped', 'reason' => 'Group Unsubscribe']],
            ['complaint', ['event' => 'dropped', 'reason' => 'Spam Reporting Address']],
        ];

        foreach (['Technical', 'Content', 'Reputation', 'Frequency/Volume', 'Frequency/Volume Too High', 'Mailbox Unavailable'] as $class) {
            $sendgrid[] = ['passing', ['event' => 'bounce', 'type' => 'bounce', 'bounce_classification' => $class, 'status' => '5.0.0']];
        }

        foreach (['Invalid SMTPAPI header', 'Invalid Template', 'Template Render Failure', 'Domain is not allowed', 'Expired'] as $reason) {
            $sendgrid[] = ['passing', ['event' => 'dropped', 'reason' => $reason]];
        }

        yield 'SendGrid' => [['sg_message_id' => 'm'], $sendgrid];
        yield 'SendGrid without a message' => [['sg_event_id' => 'e'], [['passing', ['type' => 'blocked']]]];

        yield 'Brevo' => [['ts_event' => 1, 'message-id' => 'm'], [
            ['passing', ['event' => 'soft_bounce', 'reason' => 'server is down']],
            ['passing', ['event' => 'blocked']],
            ['passing', ['event' => 'error']],
            ['passing', ['event' => 'deferred']],
            ['permanent', ['event' => 'hard_bounce', 'reason' => 'server is down']],
            ['passing', ['event' => 'hard_bounce', 'reason' => '550 5.7.1 refused']],
            ['permanent', ['event' => 'invalid_email']],
            ['unsubscribe', ['event' => 'blocked', 'reason' => 'blocked : due to unsubscribed user']],
        ]];

        $mailjet = [
            ['permanent', ['hard_bounce' => true, 'error_related_to' => 'recipient', 'error' => 'user unknown']],
            ['passing', ['hard_bounce' => false, 'error_related_to' => 'recipient', 'error' => 'user unknown']],
            ['passing', ['hard_bounce' => true, 'error_related_to' => 'recipient', 'error' => 'user unknown', 'comment' => '550 5.7.1 refused']],
            ['permanent', ['error_related_to' => 'domain', 'error' => 'invalid domain']],
            ['permanent', ['error_related_to' => 'mailjet', 'error' => 'preblocked']],
            ['permanent', ['error_related_to' => 'blacklisted', 'error' => 'blacklisted']],
            ['complaint', ['error_related_to' => 'spam reporter', 'error' => 'spam reporter']],
        ];

        foreach (['content', 'spam', 'policy issue', 'system'] as $cause) {
            $mailjet[] = ['passing', ['hard_bounce' => true, 'error_related_to' => $cause, 'error' => 'any']];
        }

        foreach (['quota exceeded', 'greylisted', 'relay/access denied', 'duplicate in campaign'] as $error) {
            $mailjet[] = ['passing', ['error_related_to' => 'any', 'error' => $error]];
        }

        yield 'Mailjet' => [['event' => 'bounce', 'MessageID' => 1], $mailjet];

        yield 'Resend' => [['type' => 'email.bounced'], [
            ['permanent', ['data' => ['bounce' => ['type' => 'Permanent', 'subType' => 'General', 'message' => 'It bounced.']]]],
            ['permanent', ['data' => ['bounce' => ['type' => 'Undetermined', 'subType' => 'Undetermined']]]],
            ['passing', ['data' => ['bounce' => ['type' => 'Transient', 'subType' => 'General']]]],
            ['passing', ['data' => ['bounce' => ['type' => 'Temporary']]]],
            ['passing', ['data' => ['bounce' => ['type' => 'Permanent', 'message' => '550 5.7.1 refused']]]],
            ...array_map(static fn (string $type): array => ['passing', ['data' => ['bounce' => ['type' => 'Permanent', 'subType' => $type]]]], ['MailboxFull', 'MessageTooLarge', 'ContentRejected', 'AttachmentRejected', 'MessageRejected']),
            ['passing', ['type' => 'email.failed', 'data' => ['failed' => ['reason' => 'reached_daily_quota']]]],
            ['passing', ['type' => 'email.failed', 'data' => ['failed' => ['reason' => 'Invalid API key']]]],
            ['passing', ['type' => 'email.failed', 'data' => ['failed' => ['reason' => 'domain not verified']]]],
            ['permanent', ['type' => 'email.failed', 'data' => ['failed' => ['reason' => 'invalid_recipient']]]],
            ['permanent', ['type' => 'email.suppressed', 'data' => []]],
            ['passing', ['type' => 'email.delivery_delayed']],
        ]];

        yield 'Mailchimp' => [['msg' => ['diag' => 'smtp;550 5.1.1 unknown']], [
            ['passing', ['event' => 'soft_bounce']],
            ['passing', ['event' => 'deferral']],
            ['permanent', ['event' => 'hard_bounce']],
            ['permanent', ['event' => 'reject']],
            ['passing', ['event' => 'hard_bounce', 'msg' => ['diag' => 'smtp;550 5.7.1 refused']]],
        ]];

        yield 'MailerSend' => [['type' => 'activity.hard_bounced'], [
            ['passing', ['type' => 'activity.soft_bounced']],
            ['passing', ['type' => 'activity.deferred']],
            ['permanent', ['type' => 'activity.suppressed']],
            ['permanent', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'hard_bounced']]]],
            ['permanent', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'blocklisted']]]],
            ['permanent', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'on_hold']]]],
            ['permanent', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'a reason of tomorrow']]]],
            ['unsubscribe', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'unsubscribed']]]],
            ['complaint', ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'spam_complained']]]],
            ['permanent', ['data' => ['meta' => ['suppression_reason' => 'unsubscribed']]]],
            ['permanent', ['data' => ['morph' => ['reason' => '550 5.1.1 unknown'], 'meta' => ['bounce_code' => 550]]]],
            ['passing', ['data' => ['morph' => ['reason' => '550 5.7.1 refused']]]],
            ['passing', ['data' => ['meta' => ['bounce_reason' => '550 5.7.1 refused']]]],
            ['passing', ['data' => ['meta' => ['bounce_code' => 451]]]],
        ]];

        yield 'AhaSend' => [['data' => ['message_id_header' => 'm']], [
            ['passing', ['type' => 'message.transient_error']],
            ['permanent', ['type' => 'message.bounced']],
            ['permanent', ['type' => 'message.suppressed']],
            ['permanent', ['type' => 'message.failed']],
        ]];

        yield 'Azure' => [['messageId' => 'm', 'deliveryAttemptTimeStamp' => '2026-03-18T00:25:30+00:00'], [
            ['passing', ['status' => 'Quarantined']],
            ['passing', ['status' => 'FilteredSpam']],
            ['permanent', ['status' => 'Bounced', 'deliveryStatusDetails' => ['statusMessage' => 'The email address does not exist']]],
            ['passing', ['status' => 'Bounced', 'deliveryStatusDetails' => ['statusMessage' => '550 5.7.1 refused']]],
            ['permanent', ['status' => 'Suppressed']],
            ['permanent', ['status' => 'Failed']],
        ]];

        yield 'Mailomat' => [['messageUuid' => 'u'], [
            ['passing', ['eventType' => 'failure_tmp']],
            ['permanent', ['eventType' => 'failure_perm', 'payload' => ['delivery-status' => ['code' => 550, 'enhanced-code' => '5.1.1', 'message' => '5.1.1 unknown']]]],
            ['passing', ['eventType' => 'failure_perm', 'payload' => ['delivery-status' => ['code' => 550, 'enhanced-code' => '5.7.1']]]],
            ['passing', ['eventType' => 'failure_perm', 'payload' => ['delivery-status' => ['code' => 451]]]],
            ['passing', ['eventType' => 'failure_perm', 'payload' => ['delivery-status' => ['message' => '5.7.1 refused']]]],
            ['passing', ['eventType' => 'not_accepted', 'payload' => ['reason' => 'Not enough remaining emails available to send 1 emails']]],
            ['permanent', ['eventType' => 'not_accepted', 'payload' => ['reason' => 'refused']]],
            ['permanent', ['eventType' => 'not_accepted']],
        ]];

        yield 'Mailtrap' => [['message_id' => 'm'], [
            ['passing', ['event' => 'soft bounce', 'response_code' => 550]],
            ['passing', ['event' => 'suspension', 'reason' => 'Your account has reached its daily sending limit.']],
            ['passing', ['event' => 'bounce', 'response' => '[CS01] Message rejected due to local policy', 'response_code' => 555, 'bounce_category' => 'spam']],
            ['passing', ['event' => 'bounce', 'bounce_category' => 'greylisting']],
            ['passing', ['event' => 'bounce', 'response' => '5.7.1 refused']],
            ['passing', ['event' => 'bounce', 'response_code' => 451]],
            ['permanent', ['event' => 'bounce', 'response' => '5.1.1 unknown', 'response_code' => 550, 'bounce_category' => 'badmailbox']],
            ['permanent', ['event' => 'reject', 'reason' => 'Recipient in suppression list. Reason: hard bounce']],
            ['unsubscribe', ['event' => 'reject', 'reason' => 'Recipient in suppression list. Reason: unsubscription']],
            ['complaint', ['event' => 'reject', 'reason' => 'Recipient in suppression list. Reason: spam complaint']],
        ]];

        yield 'Scaleway' => [['email_id' => 'm'], [
            ['passing', ['type' => 'email_deferred']],
            ['permanent', ['type' => 'email_mailbox_not_found', 'email_response_code' => 550, 'email_response_message' => '5.1.1 Mailbox not found']],
            ['permanent', ['type' => 'email_dropped']],
            ['permanent', ['type' => 'email_blocklisted', 'blocklist_type' => 'mailbox_not_found']],
            ['passing', ['type' => 'email_dropped', 'email_response_code' => 550, 'email_response_message' => '5.7.1 refused']],
            ['passing', ['type' => 'email_dropped', 'email_response_code' => 452]],
        ]];

        yield 'Sweego' => [[], [
            ['passing', ['event_type' => 'soft-bounce', 'response_code' => 550]],
            ['passing', ['event_type' => 'soft_bounce', 'response_code' => 550]],
            ['permanent', ['event_type' => 'hard_bounce', 'response_code' => 550]],
            ['passing', ['event_type' => 'hard_bounce', 'response_code' => 452]],
        ]];

        yield 'TurboSMTP' => [['mid' => 'm'], [
            ['permanent', ['status' => 'BOUNCED', 'reason' => '550 mailbox unavailable']],
            ['passing', ['status' => 'BOUNCED', 'reason' => '550 5.7.1 refused']],
            ['passing', ['status' => 'DROPPED', 'reason' => ['response' => '5.7.1 refused']]],
            ['passing', ['status' => 'DEFERRED']],
            ['permanent', ['status' => 'DROPPED', 'reason' => ['response' => 'Dropped due to bouncing recipient']]],
            ['complaint', ['status' => 'DROPPED', 'reason' => ['response' => 'Dropped due to complaining recipient']]],
            ['unsubscribe', ['status' => 'DROPPED', 'reason' => ['response' => 'Dropped due to unsubscribed recipient']]],
        ]];
    }
}
