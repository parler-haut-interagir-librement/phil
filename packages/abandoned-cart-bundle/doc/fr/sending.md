<!-- phil-dev source-sha256=7bfa1e2ba93e8dd53f7fe6fe0f1406fd27d90c92fd4723e625693a98b9a4f0e3 -->
# Envoi

Le balayage remet chaque rappel à un `Application\Port\ReminderSender`. Le bundle en fournit un, sur
`phil/notifications-bundle` ; une application qui veut son propre message en écrit un autre.

## Par le canal courriel de phil/notifications-bundle

```yaml
phil_abandoned_cart:
    notifications:
        enabled: true
        reopen_route: shop_cart_reopen
        unsubscribe_route: shop_cart_unsubscribe
        channel: email          # or email/<transport>
        locale: fr              # for a cart without a language; the translator's when left out
```

`Infrastructure\Notifications\NotificationsReminderSender` remet le rappel au canal courriel de
`phil/notifications-bundle`, qui envoie aussitôt un courriel en texte brut par les transports de Symfony Mailer, depuis
l'adresse de `phil_notifications.delivery.from`. Ni l'adresse ni les jetons n'attendent dans une file Messenger, et le
rappel n'est pas une notification du centre, qui garde celles des membres par identifiant. Un canal qui refuse le
courriel, ou qui ne peut joindre l'adresse, fait lancer `ReminderNotSent` à l'expéditeur : le balayage compte le panier
comme manqué et ne le rappelle plus jamais.

Les deux routes prennent le paramètre `token`, et l'expéditeur en fait des URL absolues, à partir du contexte de requête
du routeur — réglez `router.request_context.host` et `scheme` pour la console :

```php
#[Route('/cart/reopen/{token}', name: 'shop_cart_reopen', methods: ['GET'])]
#[Route('/cart/unsubscribe/{token}', name: 'shop_cart_unsubscribe', methods: ['GET', 'POST'])]
```

La route de désabonnement répond à un GET par une page de confirmation, et à un POST sur-le-champ : quand son URL est en
HTTPS, le courriel la porte dans `List-Unsubscribe` avec `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, le
désabonnement en un clic de la RFC 8058, et le fournisseur de courriel y envoie alors `List-Unsubscribe=One-Click` en
POST, sans confirmation. La signature DKIM du transport de Mailer doit couvrir les deux en-têtes. En HTTP simple, le
lien reste dans le corps seulement.

Le titre et le corps sont les traductions `abandoned_cart.reminder.title` et `abandoned_cart.reminder.body` du domaine
`phil_abandoned_cart`, en anglais et en français dans le paquet, traduites dans la langue gardée avec le panier, ou dans
`locale` pour un panier sans langue. Chacune reçoit :

| Paramètre | Valeur |
|---|---|
| `%order%` | Le numéro de commande |
| `%reopen_url%`, `%reopen_until%` | Le lien de retour au panier, et son échéance en UTC, `2026-12-10 20:00 UTC` |
| `%unsubscribe_url%` | Le lien de désabonnement |
| `%sender%`, `%mailing_address%`, `%contact%` | L'identité de l'expéditeur (LCAP, art. 6(2)) |

Remplacez-les dans `translations/phil_abandoned_cart.<locale>.php` de l'application pour parler du commerce ; gardez les
deux liens et les trois parties de l'identité de l'expéditeur. Un commerce qui sert des clients dans une autre langue que
l'anglais et le français ajoute son catalogue pour cette locale.

## Un expéditeur propre à l'application

Faites pointer le port vers un service de l'application, et laissez `notifications` désactivé :

```yaml
services:
    Phil\AbandonedCartBundle\Application\Port\ReminderSender: '@App\Cart\MailedReminderSender'
```

Il envoie un message à `$reminder->address`, dans `$reminder->language`, avec l'identité de l'expéditeur, le lien de
désabonnement et le lien de retour au panier, et lance `ReminderNotSent` quand il n'a pas pu — voir [Rappels](reminders.md#écrire-le-rappel).
