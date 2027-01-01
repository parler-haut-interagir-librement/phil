<!-- phil-dev source-sha256=940551c31fff5d0a44135474f0dbe150248f8c65875d5a921661a7a914f59d59 -->
# Envoi

## Types

Un type se déclare sous `phil_notifications.types`, par une clé : lettres minuscules, chiffres, `_`, `.` et `-`. Ses
gabarits sont des clés de traduction du domaine `phil_notifications`, `<key>.title` et `<key>.body` par défaut, que
l'application traduit dans chaque locale :

```yaml
# translations/phil_notifications+intl-icu.fr.yaml
comment.replied.title: '{actor} a répondu à {subject}'
comment.replied.body: '{count, plural, one {Une réponse} other {# réponses}}'
```

Chaque gabarit reçoit `%actor%` (le nom de l'acteur tiré de l'annuaire), `%subject%` (le libellé du sujet tiré de son
résolveur), `%count%` (combien de notifications il représente après regroupement) et chaque entrée de données par sa
clé. Avec un domaine ICU, les mêmes valeurs sont nommées sans les signes de pourcentage.

`%actor%` est vide quand il n'y a pas d'acteur, quand l'annuaire ne donne aucun nom, ou une fois le membre effacé.
`%actor_known%` le dit, `yes` ou `no`, pour qu'un message ICU s'en passe : `{actor_known, select, yes {{actor} a
répondu} other {Une nouvelle réponse}}`.

### Le regroupement

Avec `collapse: true`, une notification rejoint celle du destinataire qui est non lue, du même type, au même sujet et
venue du même site : une de plus dans son compte, avec l'acteur et les données de la plus récente. Sans sujet, toutes
les notifications non lues du type n'en font plus qu'une, qui ne garde que les dernières données : donnez un
`SubjectReference` à ce qui doit rester distinct.

Le sujet décide : deux offres pour deux séances d'une même série se rejoignent si la série est leur sujet, et il ne
reste que la plus récente. Donnez la séance comme sujet.

## Le point d'entrée

```php
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;

$notifications->send(
    'comment.replied',
    [$author->id],                              // a string or a list, up to 1 000
    new SubjectReference('comment', $reply->id),
    ['event' => $event->id],                    // identifiers only
    actor: $replier->id,
);

$notifications->sendToAudience('event.cancelled', 'event:'.$event->id.':attendees', new SubjectReference('event', $event->id));

$notifications->send('event.reminder', $member->id, new SubjectReference('event', $event->id), dedupeKey: 'event:'.$event->id.':day-before');
```

Une `dedupeKey`, un identifiant, rend deux notifications identiques dans la fenêtre des doublons quand leur sujet et leurs
données ne suffisent pas ; voir [Livraison](delivery.md#la-fenêtre-des-doublons).

Tout est vérifié à l'appel : un type non déclaré est une `UnknownNotificationType`, un identifiant de mauvaise forme une
`InvalidNotification`. Un identifiant contient des lettres, des chiffres, `_`, `.`, `:` et `-`, jusqu'à 190
caractères : jamais une espace ni un `@`, pour qu'aucun nom, aucune phrase ni aucune adresse ne voyage avec une
notification.

## Publics

Un public est un nom que l'application donne à un groupe de destinataires. Un service `AudienceProvider`, configuré
automatiquement, le transforme en identifiants à la livraison de la notification, pour que le message ne porte que le
nom :

```php
final readonly class Attendees implements AudienceProvider
{
    public function supports(string $audience): bool { return str_starts_with($audience, 'event:'); }

    public function recipients(string $audience): iterable { /* yields identifiers, a page at a time */ }
}
```

Un public qu'aucun fournisseur ne prend en charge fait échouer la livraison avec `UnknownAudience`.

## Messenger

Le message `SendNotification` contient le type, les destinataires ou le public, le type et l'identifiant du sujet, les
données, l'acteur, l'origine et la clé des doublons. Avec un bus, un message pour plusieurs destinataires, ou pour un public, est séparé en
un message par destinataire, pour qu'un échec soit retenté pour ce seul destinataire ; seul le premier message publie
sur les canaux de diffusion. Les messages par destinataire partent par lots de 500 par le `BatchDispatcher` de
Messenger : un transport qui envoie plusieurs messages à la fois — Doctrine, Redis, AMQP, Amazon SQS — fait une requête
par lot plutôt qu'une par destinataire. Un lot que le transport refuse fait échouer le premier message, dont la
nouvelle tentative remet chaque destinataire en file ; activez la [fenêtre des doublons](delivery.md#la-fenêtre-des-doublons)
pour qu'aucun ne la reçoive deux fois. L'acheminement appartient à l'application : envoyées à un transport asynchrone, les
notifications sont livrées par un *worker*.

```yaml
framework:
    messenger:
        routing:
            Phil\NotificationsBundle\Application\Message\SendNotification: async
```

Une livraison qui n'a joint aucun canal et pourrait réussir plus tard lance `DeliveryFailed`, et le *worker* retente le
message ; voir [Livraison](delivery.md#le-résultat).

Sans cet acheminement, le bus livre sur-le-champ le message de chaque destinataire, et `BatchDispatcher` s'arrête au
premier qui lance une exception : ceux qui suivent ne reçoivent rien. Sans aucun bus, le gestionnaire sert chaque
destinataire, puis lance la première erreur.

N'acheminez que `SendNotification`. Les expéditeurs du bundle — les canaux courriel, SMS, push et chat du mode
`first_success` et le résumé — envoient par les transports de Symfony Mailer (`mailer.transports`) et ceux du texter et
du chatter de Notifier (`texter.transports`, `chatter.transports`), jamais par `MailerInterface`, le texter ou le
chatter : quoi que l'application achemine et quoi que dise `framework.notifier.message_bus`, ils ne mettent ni adresse,
ni numéro de téléphone, ni texte rendu dans une file Messenger, et le refus d'un fournisseur est connu quand ils
rendent la main.

Le mode `fan_out` confie les autres canaux à Symfony Notifier lui-même, dont les canaux suivent la configuration de
l'application : avec `framework.notifier.message_bus` réglé et `SendEmailMessage`, `SmsMessage` ou `ChatMessage`
acheminés vers un transport, l'adresse ou le numéro de téléphone du destinataire et tout le texte attendent dans la
file, et dans sa file des échecs, aussi longtemps que le message y reste. Laissez ces messages sans acheminement et
gardez `framework.notifier.message_bus` désactivé. Une application qui les achemine malgré tout pour ses propres
messages garde des renseignements personnels dans son transport Messenger et dans sa file des échecs : il lui faut une
règle de conservation pour la file des échecs — `messenger:failed:show` pour regarder, `messenger:failed:remove` pour
purger — et un mot dans sa politique de confidentialité.

Chaque service de la livraison ne garde aucun état entre les messages, comme l'exige un *worker*.
