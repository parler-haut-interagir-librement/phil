<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use Phil\BounceParser\Webhook\ProviderVerdict;
use Symfony\Component\Mailer\Bridge\AhaSend\RemoteEvent\AhaSendPayloadConverter;
use Symfony\Component\Mailer\Bridge\Azure\RemoteEvent\AzurePayloadConverter;
use Symfony\Component\Mailer\Bridge\Brevo\RemoteEvent\BrevoPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailchimp\RemoteEvent\MailchimpPayloadConverter;
use Symfony\Component\Mailer\Bridge\MailerSend\RemoteEvent\MailerSendPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailgun\RemoteEvent\MailgunPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailjet\RemoteEvent\MailjetPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailomat\RemoteEvent\MailomatPayloadConverter;
use Symfony\Component\Mailer\Bridge\Mailtrap\RemoteEvent\MailtrapPayloadConverter;
use Symfony\Component\Mailer\Bridge\Postmark\RemoteEvent\PostmarkPayloadConverter;
use Symfony\Component\Mailer\Bridge\Resend\RemoteEvent\ResendPayloadConverter;
use Symfony\Component\Mailer\Bridge\Scaleway\RemoteEvent\ScalewayPayloadConverter;
use Symfony\Component\Mailer\Bridge\Sendgrid\RemoteEvent\SendgridPayloadConverter;
use Symfony\Component\Mailer\Bridge\Sweego\RemoteEvent\SweegoPayloadConverter;
use Symfony\Component\Mailer\Bridge\TurboSmtp\RemoteEvent\TurboSmtpPayloadConverter;
use Symfony\Component\RemoteEvent\PayloadConverterInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;

/**
 * The failures each Mailer bridge reports, from the examples of the provider's documentation and of the bridge, made
 * events by the converter of Symfony.
 */
final class ProviderEvents
{
    public const string EMAIL = 'ada@example.com';

    /**
     * @return iterable<string, array{RemoteEvent, ProviderVerdict}>
     */
    public static function failures(): iterable
    {
        foreach (self::providers() as $provider => [$converter, $payload, $failures]) {
            foreach ($failures as $name => [$verdict, $failure]) {
                yield $provider.', '.$name => [$converter->convert(array_replace_recursive($payload, $failure)), $verdict];
            }
        }
    }

    /**
     * @return iterable<string, array{PayloadConverterInterface, array<string, mixed>, array<string, array{ProviderVerdict, array<string, mixed>}>}>
     */
    private static function providers(): iterable
    {
        $permanent = ProviderVerdict::Permanent;
        $passing = ProviderVerdict::Passing;
        $unsubscribe = ProviderVerdict::Unsubscribe;
        $complaint = ProviderVerdict::Complaint;

        yield 'Postmark' => [new PostmarkPayloadConverter(), ['RecordType' => 'Bounce', 'MessageID' => 'm', 'BouncedAt' => '2026-11-05T16:33:54Z', 'Email' => self::EMAIL, 'Metadata' => []], [
            'full mailbox' => [$passing, ['Type' => 'SoftBounce', 'Description' => 'Unable to temporarily deliver message (i.e. mailbox full)', 'Details' => 'smtp;452 4.2.2 The mailbox is over quota']],
            'refused as spam' => [$passing, ['Type' => 'SpamNotification', 'Description' => 'The message was delivered, but was either blocked by the user, or classified as spam']],
            'vacation reply' => [ProviderVerdict::Automatic, ['Type' => 'AutoResponder', 'Description' => 'Automatic email responder']],
            'removal request' => [$unsubscribe, ['Type' => 'Unsubscribe', 'Description' => 'Unsubscribe or Remove request']],
            'unknown user' => [$permanent, ['Type' => 'HardBounce', 'Description' => 'The server was unable to deliver your message', 'Details' => 'smtp;550 5.1.1 The email account does not exist']],
            'a type not known' => [$permanent, ['Type' => 'SomethingNew', 'Description' => '']],
        ]];

        yield 'Mailgun' => [new MailgunPayloadConverter(), ['event' => 'failed', 'id' => 'm', 'severity' => 'permanent', 'timestamp' => 1793896434.5, 'recipient' => self::EMAIL], [
            'refused by policy' => [$passing, ['reason' => 'generic', 'delivery-status' => ['code' => 550, 'enhanced-code' => '5.7.1', 'message' => 'Our system has detected that this message is suspicious']]],
            'asked again later' => [$passing, ['severity' => 'temporary', 'reason' => 'generic', 'delivery-status' => ['code' => 452, 'message' => 'Mailbox full']]],
            '606, unsubscribed before' => [$unsubscribe, ['reason' => 'suppress-unsubscribe', 'delivery-status' => ['code' => 606, 'message' => 'Not delivering to unsubscribed address']]],
            '607, complained before' => [$complaint, ['reason' => 'suppress-complaint', 'delivery-status' => ['code' => 607, 'message' => 'Not delivering to a user who marked your messages as spam']]],
            '605, bounced before' => [$permanent, ['reason' => 'suppress-bounce', 'delivery-status' => ['code' => 605, 'message' => 'Not delivering to previously bounced address']]],
            'unknown user' => [$permanent, ['reason' => 'bounce', 'delivery-status' => ['code' => 550, 'enhanced-code' => '', 'message' => '5.1.1 No Such User Here']]],
            'a reason not known' => [$permanent, ['reason' => 'something-new', 'delivery-status' => ['code' => 699, 'message' => '']]],
        ]];

        yield 'SendGrid' => [new SendgridPayloadConverter(), ['event' => 'bounce', 'sg_message_id' => 'm', 'sg_event_id' => 'e', 'timestamp' => '1793896434', 'email' => self::EMAIL], [
            'blocked' => [$passing, ['type' => 'blocked', 'reason' => '554 5.7.1 blocked by a list', 'status' => '5.7.1']],
            'reputation' => [$passing, ['type' => 'bounce', 'bounce_classification' => 'Reputation', 'reason' => '550 refused', 'status' => '5.0.0']],
            'unsubscribed before' => [$unsubscribe, ['event' => 'dropped', 'reason' => 'Unsubscribed Address']],
            'reported as spam before' => [$complaint, ['event' => 'dropped', 'reason' => 'Spam Reporting Address']],
            'unknown user' => [$permanent, ['type' => 'bounce', 'bounce_classification' => 'Invalid Address', 'reason' => '500 unknown recipient', 'status' => '5.0.0']],
            'a type not known' => [$permanent, ['type' => 'something-new', 'reason' => '']],
        ]];

        yield 'Brevo' => [new BrevoPayloadConverter(), ['message-id' => '<m@example.com>', 'ts_event' => '1793896434', 'email' => self::EMAIL, 'tags' => []], [
            'soft bounce' => [$passing, ['event' => 'soft_bounce', 'reason' => 'server is down']],
            'blocked' => [$passing, ['event' => 'blocked']],
            'unsubscribed before' => [$unsubscribe, ['event' => 'blocked', 'reason' => 'blocked : due to unsubscribed user']],
            'hard bounce' => [$permanent, ['event' => 'hard_bounce', 'reason' => 'server is down']],
            'a reason not known' => [$permanent, ['event' => 'invalid_email', 'reason' => '']],
        ]];

        yield 'Mailjet' => [new MailjetPayloadConverter(), ['event' => 'bounce', 'MessageID' => '19421777835146490', 'time' => '1793896434', 'email' => self::EMAIL], [
            'full mailbox' => [$passing, ['hard_bounce' => false, 'error_related_to' => 'recipient', 'error' => 'quota exceeded']],
            'content refused' => [$passing, ['hard_bounce' => true, 'error_related_to' => 'content', 'error' => 'content blocked', 'comment' => '554 refused']],
            'reported as spam before' => [$complaint, ['event' => 'blocked', 'error_related_to' => 'spam reporter', 'error' => 'spam reporter']],
            'unknown user' => [$permanent, ['hard_bounce' => true, 'error_related_to' => 'recipient', 'error' => 'user unknown', 'comment' => 'Host or domain name not found.']],
            'an error not known' => [$permanent, ['event' => 'blocked', 'error_related_to' => 'something', 'error' => 'new']],
        ]];

        yield 'Resend' => [new ResendPayloadConverter(), ['type' => 'email.bounced', 'created_at' => '2026-11-22T23:41:12.126Z', 'data' => ['email_id' => 'm', 'to' => [self::EMAIL]]], [
            'full mailbox' => [$passing, ['data' => ['bounce' => ['type' => 'Transient', 'subType' => 'MailboxFull', 'message' => 'The mailbox is full.']]]],
            'quota of the account' => [$passing, ['type' => 'email.failed', 'data' => ['failed' => ['reason' => 'reached_daily_quota']]]],
            'on the suppression list' => [$permanent, ['data' => ['bounce' => ['type' => 'Permanent', 'subType' => 'Suppressed', 'message' => 'The address is on the suppression list.']]]],
            'undetermined' => [$permanent, ['data' => ['bounce' => ['type' => 'Undetermined', 'subType' => 'Undetermined', 'message' => '']]]],
        ]];

        yield 'Mailchimp' => [new MailchimpPayloadConverter(), ['event' => 'soft_bounce', 'ts' => '1793896434', 'msg' => ['_id' => 'm', 'ts' => '1793896434', 'email' => self::EMAIL, 'metadata' => [], 'tags' => [], 'diag' => null, 'bounce_description' => null, 'smtp_events' => []]], [
            'full mailbox' => [$passing, ['msg' => ['bounce_description' => 'mailbox_full', 'diag' => 'smtp;552 5.2.2 Over Quota']]],
            'refused by policy' => [$passing, ['event' => 'hard_bounce', 'msg' => ['bounce_description' => 'general', 'diag' => 'smtp;550 5.7.1 refused']]],
            'unknown user' => [$permanent, ['event' => 'hard_bounce', 'msg' => ['bounce_description' => 'bad_mailbox', 'diag' => 'smtp;550 5.1.1 The email account does not exist']]],
            'a reason not known' => [$permanent, ['event' => 'reject']],
        ]];

        yield 'MailerSend' => [new MailerSendPayloadConverter(), ['type' => 'activity.hard_bounced', 'created_at' => '2026-11-27T13:16:14.000000Z', 'data' => ['message_id' => 'm', 'recipient' => self::EMAIL]], [
            'soft bounce' => [$passing, ['type' => 'activity.soft_bounced', 'data' => ['meta' => ['bounce_reason' => 'Unknown reason', 'bounce_code' => 554]]]],
            'hard bounce' => [$permanent, ['data' => ['meta' => ['bounce_reason' => 'Host or domain name not found', 'bounce_code' => 550]]]],
            'not sent, the address bounced before' => [$permanent, ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'hard_bounced']]]],
            'not sent, unsubscribed' => [$unsubscribe, ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'unsubscribed']]]],
            'not sent, reported as spam before' => [$complaint, ['type' => 'activity.suppressed', 'data' => ['meta' => ['suppression_reason' => 'spam_complained']]]],
            'a reason not known' => [$permanent, []],
        ]];

        yield 'AhaSend' => [new AhaSendPayloadConverter(), ['timestamp' => '2026-05-13T10:14:54.123456789Z', 'data' => ['message_id_header' => '<m@example.com>', 'recipient' => self::EMAIL]], [
            'transient error' => [$passing, ['type' => 'message.transient_error']],
            'bounced' => [$permanent, ['type' => 'message.bounced']],
            'suppressed' => [$permanent, ['type' => 'message.suppressed']],
            'a cause not told' => [$permanent, ['type' => 'message.failed']],
        ]];

        yield 'Azure' => [new AzurePayloadConverter(), ['eventType' => 'Microsoft.Communication.EmailDeliveryReportReceived', 'data' => ['messageId' => 'm', 'recipient' => self::EMAIL, 'deliveryAttemptTimeStamp' => '2026-09-18T00:22:20.2855749+00:00']], [
            'quarantined' => [$passing, ['data' => ['status' => 'Quarantined']]],
            'filtered as spam' => [$passing, ['data' => ['status' => 'FilteredSpam']]],
            'bounced' => [$permanent, ['data' => ['status' => 'Bounced', 'deliveryStatusDetails' => ['statusMessage' => 'The recipient address does not exist']]]],
            'a cause not told' => [$permanent, ['data' => ['status' => 'Failed']]],
        ]];

        yield 'Mailomat' => [new MailomatPayloadConverter(), ['eventType' => 'not_accepted', 'id' => 'e', 'messageUuid' => 'm', 'occurredAt' => '2026-02-26T13:20:54+00:00', 'recipient' => self::EMAIL], [
            'failed for now' => [$passing, ['eventType' => 'failure_tmp', 'payload' => ['delivery-status' => ['code' => 450, 'enhanced-code' => '4.2.0', 'message' => 'Greylisted']]]],
            'refused by policy' => [$passing, ['payload' => ['delivery-status' => ['code' => 550, 'enhanced-code' => '5.7.1', 'message' => 'refused']]]],
            'quota of the account' => [$passing, ['payload' => ['reason' => 'Not enough remaining emails in your plan']]],
            'unknown user' => [$permanent, ['eventType' => 'failure_perm', 'payload' => ['delivery-status' => ['code' => 550, 'enhanced-code' => '5.1.1', 'message' => 'User unknown']]]],
            'a cause not told' => [$permanent, ['payload' => []]],
        ]];

        yield 'Mailtrap' => [new MailtrapPayloadConverter(), ['event' => 'bounce', 'message_id' => 'm', 'event_id' => 'e', 'timestamp' => '1793896434', 'email' => self::EMAIL], [
            'soft bounce' => [$passing, ['event' => 'soft bounce', 'response' => '[CS01] Message rejected due to local policy', 'response_code' => 555, 'bounce_category' => 'spam']],
            'limit of the account' => [$passing, ['event' => 'suspension', 'reason' => 'Account sending limit reached']],
            'unsubscribed before' => [$unsubscribe, ['event' => 'reject', 'reason' => 'Recipient in suppression list. Reason: unsubscription']],
            'unknown user' => [$permanent, ['response' => '550 5.1.1 The email account does not exist', 'response_code' => 550, 'bounce_category' => 'badmailbox']],
            'a category not known' => [$permanent, ['bounce_category' => 'something-new']],
        ]];

        yield 'Scaleway' => [new ScalewayPayloadConverter(), ['email_id' => 'm', 'created_at' => '2026-07-29T09:49:42.301154594Z', 'email_to' => self::EMAIL], [
            'refused by policy' => [$passing, ['type' => 'email_dropped', 'email_response_code' => 550, 'email_response_message' => '5.7.1 refused']],
            'mailbox not found' => [$permanent, ['type' => 'email_mailbox_not_found', 'email_response_code' => 550, 'email_response_message' => 'user unknown']],
            'a cause not told' => [$permanent, ['type' => 'email_dropped']],
        ]];

        yield 'Sweego' => [new SweegoPayloadConverter(), ['timestamp' => '2026-08-05T16:01:49+00:00', 'recipient' => self::EMAIL, 'headers' => ['x-transaction-id' => 'm']], [
            'soft bounce' => [$passing, ['event_type' => 'soft-bounce']],
            'hard bounce' => [$permanent, ['event_type' => 'hard_bounce', 'response_code' => 550]],
            'a cause not told' => [$permanent, ['event_type' => 'hard_bounce']],
        ]];

        yield 'TurboSMTP' => [new TurboSmtpPayloadConverter(), ['mid' => 42, 'timestamp' => '1793896434', 'email' => self::EMAIL], [
            'refused by policy' => [$passing, ['status' => 'bounce', 'reason' => ['response' => '550 5.7.1 refused']]],
            'complained before' => [$complaint, ['status' => 'dropped', 'reason' => ['response' => 'Dropped due to complaining recipient']]],
            'unknown user' => [$permanent, ['status' => 'bounce', 'reason' => ['response' => '550 5.1.1 unknown user']]],
            'a cause not told' => [$permanent, ['status' => 'dropped']],
        ]];
    }
}
