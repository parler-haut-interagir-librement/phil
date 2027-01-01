<!-- phil-dev source-sha256=5dad9428efa12d34d3b233f0756b5d50198509ba054360a42c17285f30e558a0 -->
# Canaux

Un type nomme les canaux de chaque destinataire ; le destinataire peut désactiver n'importe lequel d'entre eux. Dans le
mode `fan_out`, celui par défaut, le répartiteur sert alors chacun d'eux ; dans le mode `first_success`, il essaie ceux
qui sont hors du centre tour à tour jusqu'à ce qu'un accepte la notification, comme le dit [Livraison](delivery.md) :

| Canal | Livraison |
|---|---|
| `site` | Gardée dans le centre du destinataire, regroupée dans une notification semblable non lue quand le type le dit, et affichée comme message éphémère avec le nouveau nombre de non-lues |
| `email` | Le canal courriel de Symfony Notifier, à l'adresse de l'annuaire ; laissée au résumé quand le destinataire en a choisi un, que le type le permet et que le centre garde la notification |
| `web_push` | Le `WebPushSender` : celui du bundle, sur minishlink/web-push, avec `web_push` activé, ou celui de l'application |
| `sms`, `push`, `chat`, `desktop`… | Le canal de Symfony Notifier, à l'adresse de l'annuaire ; un transport après une barre oblique, `sms/twilio` |

## Canaux de diffusion

`broadcast` nomme les canaux où une notification est publiée une fois, quels que soient ses destinataires : un canal
Slack ou Discord par `chat/slack` ou `chat/discord`, avec les ponts de Symfony Notifier. Son texte est rédigé dans la
locale par défaut : le titre, une ligne vide et le corps, puisque la plupart des ponts publient le texte seul d'un
message — le webhook de Discord laisserait tomber le corps. Slack reçoit aussi le titre et le corps comme deux blocs,
avec ce texte en repli.

Un canal de clavardage affiche du texte, quoi que contienne le nom d'un membre ou un titre qu'il a choisi : `@everyone`
ou `<!channel>` n'appelle personne. Discord reçoit l'ordre de n'accepter aucune mention, Slack des blocs de texte brut,
et pour tout autre service une espace sans chasse coupe ce qui serait une mention ou une balise. Du gras, un lien ou une
mention écrits dans une traduction s'affichent donc tels quels chez Slack ; Discord rend encore son Markdown, liens
compris.

Un transport nommé `discord` ou `slack` mène à ce service. Nommez le service de tout autre transport, et de celui qui
porte ce nom mais mène ailleurs — ou à plusieurs services, avec un secours —, sous [`chat_services`](configuration.md) :

```yaml
phil_notifications:
    chat_services: { team: slack, slack: other }
```

## Heures de silence

Pendant les heures de silence d'un destinataire, le message éphémère et chaque canal sauf le centre et le courriel sont
retenus : la notification attend dans le centre. Les heures de silence vont de `start` inclus à `end` exclu, dans le
fuseau horaire du destinataire, au-delà de minuit quand `start` vient après `end`.

## Refus

`type:channel` désactive un canal pour un type, `*:channel` pour chaque type. Le centre lui-même peut être désactivé.

## Web Push

Avec `web_push` activé, le bundle garde les navigateurs de chaque destinataire et leur envoie ; une application qui
nomme son propre `web_push_sender` garde les abonnements, les points de terminaison et le bouton, et envoie comme elle
l'entend.

### L'activer dans un navigateur

`<twig:PhilNotifications:WebPush />` montre au destinataire courant un bouton à bascule, `aria-pressed`, dans un
navigateur qui peut enregistrer un *service worker* et recevoir des messages poussés ; ailleurs, et sans JavaScript, rien
ne s'affiche. Son contrôleur Stimulus enregistre le *service worker* du bundle, demande la permission quand le membre
appuie sur le bouton — jamais avant —, abonne le navigateur avec la clé publique VAPID de l'application et envoie
l'abonnement à `push_routes.php`, avec le jeton CSRF du centre. Quand on appuie de nouveau, il oublie l'abonnement des
deux côtés. Une région d'état dit ce qui s'est passé, une permission refusée comprise.

Les points de terminaison ne répondent qu'au destinataire courant, vérifié comme le sont les changements du centre :

| Point de terminaison | Réponse |
|---|---|
| `POST /push/subscribe` | `201`, l'abonnement gardé ; `422` quand ce n'est pas un abonnement ou que son service de poussée n'est pas autorisé ; `413` au-delà de 4096 octets |
| `POST /push/unsubscribe` | `204`, le point de terminaison oublié ; `404` quand le destinataire ne l'avait pas abonné |
| `POST /push/status` | `200` avec `{"subscribed": bool}` : si c'est bien le destinataire qui a abonné le point de terminaison |

### Un navigateur partagé

Un navigateur garde son abonnement quand un membre se déconnecte, et continue d'afficher ses notifications à qui
l'utilise ensuite. Retirez-le à la déconnexion, avec le contrôleur du bundle sur le formulaire qui déconnecte :

```twig
<form method="post" action="{{ path('app_logout') }}"
      data-controller="phil--notifications-bundle--web-push-logout"
      data-phil--notifications-bundle--web-push-logout-worker-value="{{ asset('phil-notifications-worker/push-worker.js') }}">
```

Le formulaire est toujours envoyé, après deux secondes au plus quand le navigateur ne répond pas ; le service de poussée
répond ensuite `404` ou `410` au prochain message, et l'abonnement est oublié. La valeur est l'URL du *service worker*,
`web_push.worker` quand l'application le règle ; l'abonnement de ce *worker* est retiré, peu importe qui l'a créé.

Une session qui expire n'envoie aucun formulaire. Le navigateur affiche alors les notifications du membre parti jusqu'à
ce qu'une page montre `<twig:PhilNotifications:WebPush />` au suivant : le bouton demande au site si l'abonnement est le
sien, et le retire sinon. Placez-le là où passe chaque membre quand les navigateurs sont partagés. Un refus ou une
connexion perdue ne retire rien, et le bouton ne touche jamais, à son affichage, un abonnement créé avec une autre clé
que celle de l'application.

### Ce qui est gardé

Un abonnement est le point de terminaison du navigateur et deux clés, lus par `PushSubscription`. Le point de
terminaison est une adresse HTTPS d'un hôte public — une adresse IP, `localhost`, des identifiants de connexion ou le
port 0 sont refusés — sur l'un des `push_services`, les services de poussée de Chrome, Edge, Firefox et Safari par
défaut : le site ne poste à aucune autre adresse qu'un membre pourrait nommer. La clé publique est un point de la courbe
P-256, sinon l'abonnement est refusé : aucun message ne pourrait être chiffré pour elle. Chaque destinataire garde ses
dix derniers navigateurs ; un point de terminaison abonné de nouveau passe au destinataire qui l'a fait, comme quand
quelqu'un d'autre ouvre une session dans le même navigateur. `PushSubscriptions::forgetRecipient()` les oublie tous
quand un membre part.

### L'envoi

`MinishlinkWebPushSender` envoie une notification à chaque navigateur de son destinataire avec minishlink/web-push :
chiffrée pour ce navigateur (RFC 8291), signée avec les clés VAPID (RFC 8292), postée avec Symfony HttpClient — réseaux
privés refusés, redirections non suivies, dix secondes pour répondre. Un service de poussée qui répond `404` ou `410` ne
connaît plus l'abonnement, qui est oublié ; toute autre réponse est journalisée avec l'hôte du service de poussée,
jamais le point de terminaison, qui est un secret de son navigateur. Un navigateur pour lequel aucun message ne peut
être chiffré est journalisé de la même façon, et les autres reçoivent le leur. Les heures de silence et les refus
(`*:web_push`) s'appliquent comme à n'importe quel canal.

`send()` dit comment les services de poussée ont répondu : `Accepted` quand l'un d'eux a pris le message, `Unreachable`
quand le destinataire n'a aucun abonnement ou seulement des abonnements tout juste oubliés, `Refused` quand l'un d'eux
peut le prendre plus tard — `408`, `425`, `429`, un `5xx`, une redirection ou l'absence de réponse —, et `Rejected` quand
aucun ne le prendra : tout autre `4xx`, ou un message qui ne peut pas être chiffré. Un `401` ou un `403` dit que le
service de poussée n'accepte pas les clés VAPID : il est journalisé comme une erreur, et l'abonnement est gardé. Le mode
`first_success` passe au canal suivant après toute réponse autre qu'`Accepted`.

`WebPushMessage::of()` donne ce qui est envoyé pour une notification d'un type :

| Propriété | Ce qu'elle contient |
|---|---|
| `payload` | Le JSON que le *service worker* affiche : `id`, `type`, `title`, `body`, `url`, `count` ; au plus 3993 octets, ce que contient un enregistrement chiffré de 4096 octets, le corps étant d'abord raccourci par une ellipse, puis le titre ; une URL qui ne laisse pas de place au titre est retirée avant eux |
| `urgency` | L'en-tête `Urgency` : `high` pour un type `urgent` ou `high`, `normal` pour `medium`, `low` pour `low` |
| `topic` | L'en-tête `Topic` d'un type qui se regroupe — 32 caractères sûrs pour une URL, tirés d'une empreinte de son groupe et de son site —, afin qu'un service de poussée remplace un message plus ancien du même groupe qu'il détient encore ; `null` sinon |
| `ttl` | L'en-tête `TTL` : `web_push.ttl`, un jour par défaut, quatre semaines au plus |

### Le *service worker*

`assets/worker/push-worker.js` affiche chaque message comme une notification marquée de l'identifiant de sa notification,
de sorte qu'un message ultérieur d'une notification regroupée la remplace, et ouvre sa page au clic — une page de ce
site seulement. AssetMapper le sert sous `phil-notifications-worker/`, sa portée étant le dossier d'où il est servi : il
traite les messages poussés et laisse en paix les pages du site. Une application qui a son propre *service worker* donne
à `web_push.worker` l'URL de ce *worker* et y charge le script du bundle avec `importScripts()`, à l'URL qu'AssetMapper
donne à `phil-notifications-worker/push-worker.js` ; ses deux écouteurs, `push` et `notificationclick`, se placent à côté
de ceux du *worker*.

### Un expéditeur propre à l'application

```php
final readonly class BrowserPush implements WebPushSender
    {
    public function __construct(private NotificationTypes $types, private PushSubscriptions $subscriptions) {}

    public function send(string $recipient, RenderedNotification $notification): ChannelOutcome
    {
        $message = WebPushMessage::of($notification, $this->types->get($notification->notification->type));
        $outcome = ChannelOutcome::Unreachable;

        foreach ($this->subscriptions->of($recipient) as $subscription) {
            // Encrypt $message->payload for $subscription and post it with its urgency, topic and time to live;
            // a 2xx makes it Accepted, a 404 or 410 forgets the subscription, any other 4xx but 408, 425 and 429
            // makes it Rejected, any other answer Refused.
}

        return $outcome;
}
}
```

## Adresses

Les canaux qui ont besoin d'une adresse la demandent au `RecipientDirectory` au moment de l'envoi de la notification,
jamais avant : un `EmailRecipientInterface` pour le courriel, un `SmsRecipientInterface` pour le SMS. Un canal pour lequel
l'annuaire ne donne rien est sauté comme `no_contact`, et le résultat de la livraison le dit.

## Le consentement aux textos

Une personne retire son consentement en répondant ARRÊT à un texto, hors du site et de ses préférences. Avec
`phil/sms-bundle` 0.3 ou plus récent, un numéro qui a retiré son consentement ne reçoit aucun texto, dans les deux modes
de livraison : le canal `sms`, quel que soit son transport, est sauté comme `opted_out`, et les autres sont servis. Rien
n'est à configurer, et START rouvre le canal.

Un numéro est comparé sous sa forme internationale. Quand l'annuaire donne des numéros sans leur indicatif de pays, réglez
`phil_sms.default_region` : sans lui, un tel numéro ne peut pas être comparé aux retraits. Il ne reçoit pas de texto, et
le journal le dit par un avertissement, sans le numéro.

Sans `phil/sms-bundle`, nommez un service `ChannelConsent` dans `phil_notifications.delivery.consent` ; sinon, seul le
retrait de votre fournisseur compte ; voir [Points d'extension](extension-points.md#channelconsent). Ce que l'application
envoie elle-même par Symfony Notifier, comme un code de connexion, ne passe pas par ici.
