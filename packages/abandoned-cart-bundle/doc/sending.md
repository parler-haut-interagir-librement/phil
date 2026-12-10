# Sending

The sweep hands each reminder to an `Application\Port\ReminderSender`. The bundle gives one, on
`phil/notifications-bundle`; an application that wants its own message writes another.

## By the email channel of phil/notifications-bundle

```yaml
phil_abandoned_cart:
    notifications:
        enabled: true
        reopen_route: shop_cart_reopen
        unsubscribe_route: shop_cart_unsubscribe
        channel: email          # or email/<transport>
        locale: fr              # for a cart without a language; the translator's when left out
```

`Infrastructure\Notifications\NotificationsReminderSender` hands the reminder to the email channel of
`phil/notifications-bundle`, which sends a plain text email at once through the transports of Symfony Mailer, from the
address of `phil_notifications.delivery.from`. Neither the address nor the tokens wait in a Messenger queue, and the
reminder is not a notification of the centre, which keeps those of members by identifier. A channel that refuses the
email, or cannot reach the address, makes the sender throw `ReminderNotSent`: the sweep counts the cart as failed and
never reminds it again.

The two routes take the parameter `token`, and the sender makes absolute URLs of them, from the request context of the
router — set `router.request_context.host` and `scheme` for the console:

```php
#[Route('/cart/reopen/{token}', name: 'shop_cart_reopen', methods: ['GET'])]
#[Route('/cart/unsubscribe/{token}', name: 'shop_cart_unsubscribe', methods: ['GET', 'POST'])]
```

The unsubscribe route answers a GET with a confirmation page, and a POST at once: when its URL is HTTPS, the email
carries it in `List-Unsubscribe` with `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, the one-click unsubscription
of RFC 8058, and the mail provider then POSTs `List-Unsubscribe=One-Click` to it without a confirmation. The DKIM
signature of the Mailer transport must cover both headers. Over plain HTTP, the link stays in the body alone.

The title and the body are the translations `abandoned_cart.reminder.title` and `abandoned_cart.reminder.body` of the
domain `phil_abandoned_cart`, in English and in French in the package, translated into the language kept with the cart,
or into `locale` for a cart without one. Each receives:

| Parameter | Value |
|---|---|
| `%order%` | The order number |
| `%reopen_url%`, `%reopen_until%` | The link back to the cart, and its expiry in UTC, `2026-12-10 20:00 UTC` |
| `%unsubscribe_url%` | The unsubscribe link |
| `%sender%`, `%mailing_address%`, `%contact%` | The sender identity (CASL, s. 6(2)) |

Override them in the application's `translations/phil_abandoned_cart.<locale>.php` to speak of the store; keep the two
links and the three parts of the sender identity. A store that serves customers in another language than English and
French adds its catalogue for that locale.

## A sender of the application's own

Alias the port to a service of the application, and leave `notifications` off:

```yaml
services:
    Phil\AbandonedCartBundle\Application\Port\ReminderSender: '@App\Cart\MailedReminderSender'
```

It sends one message to `$reminder->address`, in `$reminder->language`, with the sender identity, the unsubscribe link
and the reopen link, and throws `ReminderNotSent` when it could not — see [Reminders](reminders.md#writing-the-reminder).
