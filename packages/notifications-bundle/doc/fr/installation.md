<!-- phil-dev source-sha256=74e8893ac860961e38aa0812432785c22c253cc16275ae0c5e89c53c5592a3c8 -->
# Installation

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent avec FrameworkBundle, Symfony Notifier, Doctrine DBAL,
phil/rate-limit, qui distingue un stockage local à chaque serveur d'un stockage partagé, et phil/standard-webhooks 0.2.
Facultatifs, chacun employé lorsqu'il est installé :

| Paquet | Pour |
|---|---|
| `symfony/messenger` | Livrer les notifications et les résumés en arrière-plan, un destinataire par message |
| `symfony/mercure-bundle` | Pousser en direct les messages éphémères et le nombre de non-lues |
| `symfony/ux-twig-component`, `symfony/stimulus-bundle` | Les composants de la cloche, de la liste et des messages éphémères, et leur contrôleur |
| `symfony/asset-mapper` | Servir le contrôleur et la feuille de style sans étape de construction |
| `symfony/mailer`, `symfony/twig-bridge` | Le résumé par courriel, et le canal `email` du mode `first_success` |
| `phil/idempotency`, avec `symfony/lock` pour un pool de cache | Une seule livraison de la même notification par fenêtre |
| `symfony/rate-limiter` | Une limite de notifications par destinataire |
| `phil/circuit-breaker-bundle` | Sauter un canal du mode `first_success` tant que le circuit de son fournisseur est ouvert |
| `symfony/scheduler` | Envoyer les résumés et purger selon le calendrier |
| `doctrine/orm` | Ajouter les tables au schéma que génère l'ORM |
| `phil/standard-webhooks-bundle` | Recevoir les notifications d'un réseau |
| `symfony/slack-notifier`, `symfony/discord-notifier` | Les canaux `chat/slack` et `chat/discord` |
| `symfony/ux-turbo` | Garder la cloche d'une visite de page Turbo à l'autre |
| `minishlink/web-push`, une implémentation PSR-7 comme `nyholm/psr7`, `symfony/http-client` | L'expéditeur Web Push du bundle |
| `symfony/asset` | Donner au bouton Web Push l'URL du *service worker* du bundle |

Une application qui montre le centre à des membres connectés les nomme par un identifiant stable, au moyen d'un service
`CurrentRecipient` qui lui est propre : voir [Points d'extension](extension-points.md).

## Activer le bundle

```php
// config/bundles.php
Phil\NotificationsBundle\PhilNotificationsBundle::class => ['all' => true],
```

## Les tables

Avec l'ORM, le bundle ajoute ses tables au schéma de la connexion configurée : `doctrine:migrations:diff` écrit la
migration. `phil_notifications` contient les notifications, `phil_notification_preferences` les choix des
destinataires quand `preferences: dbal`, `phil_notification_push_subscriptions` les navigateurs abonnés avec `web_push`
activé, et `phil_notification_digest_run` jusqu'où les résumés de chaque fréquence ont été balayés, avec `store: dbal`.
Sans l'ORM, l'application les crée à partir de `NotificationTables::configure()`. Ses instants — création,
modification, lecture, résumé, abonnement, balayage — sont des colonnes `datetime_utc_immutable` : écrites et lues en UTC,
quel que soit le fuseau horaire du processus PHP ou du serveur de base de données.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare. Le destinataire décide de quelles notifications,
préférences et inscriptions une requête lit : celles de `member:Ann` ne sont jamais lues pour `member:ann` ni
`member:ánn`, et un groupe ne rassemble jamais les notifications de deux sujets dont les identifiants ne diffèrent que
par la casse.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_notifications` | `id`, `recipient`, `type`, `actor`, `subject_type`, `subject_id`, `group_key` |
| `phil_notification_preferences` | `recipient` |
| `phil_notification_push_subscriptions` | `id`, `recipient` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents.
Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et SQLite compare
les octets : leurs colonnes gardent la valeur par défaut.

#### Mise à niveau depuis 0.1

Les tables d'une installation 0.1 sur MySQL ou MariaDB gardaient la collation de la connexion.
`doctrine:migrations:diff` écrit la migration qui amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le changement ne fait que distinguer davantage les valeurs : aucune ligne existante ne
brise une clé. Les lignes qu'une collation insensible à la casse avait déjà fusionnées restent fusionnées ; les valeurs
écrites à partir de la migration sont gardées distinctes. Sur PostgreSQL et SQLite, le diff est vide.

## Mise à niveau depuis 0.9

- `NotificationRepository` gagne `delete()` : un stockage de l'application retire la notification de ce destinataire et
  dit si elle était là.
- `DeliveryStatus` gagne `Withdrawn` : un `match` de votre code sur ses cas en prend un de plus.

## Mise à niveau depuis 0.8

- Avec `phil/sms-bundle`, un membre qui a répondu ARRÊT ne reçoit plus les textos des notifications. Quand votre annuaire
  donne des numéros sans leur indicatif de pays, réglez `phil_sms.default_region` : sans lui, ces numéros ne reçoivent
  plus aucun texto. Voir [Le consentement aux textos](channels.md#le-consentement-aux-textos).
- `DigestSender::send()` dit si le résumé est parti : un expéditeur propre à l'application retourne `true` une fois qu'il
  l'a envoyé.
- `ChannelOutcome` et `SkipReason` gagnent `Rejected`, pour un refus que réessayer ne changerait pas : un `match` à vous
  sur leurs cas en prend un de plus.
- Un gabarit à vous qui en remplace un du bundle teste un corps par `is not empty`, sinon un corps « 0 » reste caché.

## Mise à niveau depuis 0.7

- Avec `phil/privacy-bundle`, retirez votre propre exportateur et votre propre effaceur de notifications, que
  `NotificationsPrivacy` remplace : un module nommé lui aussi `notifications` arrête toutes les demandes d'accès et
  d'effacement avec `MisconfiguredPrivacy`.
- **Une migration est obligatoire** avec `store: dbal` : `doctrine:migrations:diff` écrit celle qui crée
  `phil_notification_digest_run`. Exécutez-la avant le prochain résumé, qui échoue sans la table.
- Un résumé ne contient plus les types sans le canal `email`, ni ceux dont le destinataire a refusé le courriel. Un type
  déclare `channels: [site]` par défaut : ajoutez `email` à ceux que le résumé doit contenir.
- `Digests` prend les `NotificationTypes` en troisième argument, et un `DigestRuns` facultatif en dernier.
- `NotificationRepository::undigested()` prend `?array $types`, les clés des types à garder, tous les types quand il est
  null : un magasin propre à l'application ajoute le paramètre et le respecte.
- `NotificationRepository::markDigested()` prend les notifications qu'a données `undigested()`, et non plus leurs
  identifiants : un magasin propre à l'application ne marque que celles encore non lues et de même compte.
- `NotificationRepository::undigestedCount()` compte ce que donnerait `undigested()` sans limite, et
  `DigestSender::send()` prend `int $left`, combien d'autres attendent dans le centre : un magasin ou un expéditeur
  propre à l'application les ajoute. Un gabarit propre à l'application lit `left`.
- Une notification `fan_out` qu'aucun canal n'a prise, pas même le centre, finit en `failed`, et non plus en `sent` : sa
  fenêtre des doublons se rouvre, et une poussée refusée, seul canal, lance `DeliveryFailed`, pour que Messenger la
  retente. Chaque essai compte dans la limite de débit du destinataire, et la diffusion l'attend.
- Routes push déclarées à la main : ajoutez `phil_notifications_push_status`, `POST /push/status`, sans quoi le bouton
  Web Push ne peut pas s'afficher. Une application qui importe `push_routes.php` n'a rien à faire.
- Sur un navigateur partagé, mettez le contrôleur `web-push-logout` sur le formulaire de déconnexion, pour retirer
  l'abonnement du membre qui part : voir [Canaux](channels.md).
- Un message de clavardage est du texte brut, et n'appelle plus tout un salon. Nommez sous `chat_services` le service de
  chaque transport qui ne s'appelle pas `discord` ou `slack`.

## Mise à niveau depuis 0.3

- Chaque résumé porte un lien signé qui l'arrête, dans son pied, dans sa partie texte et dans `List-Unsubscribe` avec
  `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, quand un `DigestUnsubscriber` l'enregistre : les préférences
  `dbal`, ou le service nommé dans `digest.unsubscriber`. Importez `digest_routes.php` hors du pare-feu de connexion
  (voir [Les routes](#les-routes)) et définissez `framework.router.default_uri`, car le lien est écrit dans un
  *worker* ; tant que la route n'est pas importée, les résumés partent sans le lien et une erreur est journalisée.
  `digest.unsubscribe: false` le désactive.
- Avec les préférences `config` et un `defaults.digest` autre que `never`, le conteneur refuse de se construire à moins
  que `digest.unsubscriber` nomme un service ou que `digest.unsubscribe` soit faux : personne ne pourrait arrêter un
  résumé envoyé à tout le monde.
- Le résumé a une partie texte, `@PhilNotifications/email/digest.txt.twig` (`digest.text_template`). Une application qui
  redéfinit `digest.html.twig` redéfinit aussi celle-ci, et lit `preferences_url` et `unsubscribe_url`, chacun nul quand
  il n'y en a pas. `digest.preferences_route` nomme sa page de préférences de notifications.
- `MailerDigestSender` reçoit un `DigestLinks` et le gabarit texte comme ses deux derniers arguments, facultatifs.

## Mise à niveau depuis 0.2

- `WebPushSender::send()` retourne un `ChannelOutcome`. Un expéditeur propre à l'application retourne `Accepted` quand un
  service de poussée a pris le message, `Unreachable` quand le destinataire n'avait aucun abonnement, ou seulement des
  abonnements expirés, et `Refused` autrement.
- `NotificationDispatcher::deliver()` retourne un `DeliveryResult`, et lance `DeliveryFailed` quand un type
  `first_success` n'a joint aucun canal et pourra le faire plus tard ; un type `fan_out` ne le faisait jamais avant la
  0.8.0. Le code qui se contentait de l'appeler ne change pas.
- `MailerDigestSender` prend un `TransportInterface` de Mailer — le service `mailer.transports` — au lieu de
  `MailerInterface`, et un `BodyRendererInterface` comme dernier argument. Le résumé ne passe plus par un
  `SendEmailMessage` acheminé ; une application qui construit elle-même l'expéditeur lui passe les transports.
- Une notification qui ne joint aucune adresse n'est plus journalisée par sa propre ligne nommant le destinataire :
  chaque livraison journalise une ligne, sans le destinataire, et distribue `NotificationDelivered`.
- Un identifiant, une clé ou une valeur refusés sont nommés par leur longueur dans le message d'`InvalidNotification`,
  jamais cités.
- Les nouvelles options sont désactivées par défaut : `delivery` sur un type vaut `fan_out`, et `delivery.dedupe` et
  `delivery.rate_limiter` ne sont pas définis. Voir [Livraison](delivery.md) pour les activer.

## Les routes

Les points de terminaison du centre, derrière le pare-feu de l'application :

```yaml
# config/routes/phil_notifications.yaml
phil_notifications:
    resource: '@PhilNotificationsBundle/config/routes.php'
    prefix: /notifications
```

Le point de terminaison d'un réseau, hors du pare-feu de connexion, puisque sa signature est l'authentification :

```yaml
# config/routes/phil_notifications_remote.yaml
phil_notifications_remote:
    resource: '@PhilNotificationsBundle/config/remote_routes.php'
    prefix: /notifications
```

Le lien signé qui arrête un résumé, hors du pare-feu de connexion — sa signature est l'authentification, et un client de
courriel envoie son `POST` sans témoins :

```yaml
# config/routes/phil_notifications_digest.yaml
phil_notifications_digest:
    resource: '@PhilNotificationsBundle/config/digest_routes.php'
    prefix: /notifications
```

Les points de terminaison de Web Push, avec `web_push` activé, derrière le pare-feu de l'application :

```yaml
# config/routes/phil_notifications_push.yaml
phil_notifications_push:
    resource: '@PhilNotificationsBundle/config/push_routes.php'
    prefix: /notifications
```

## Web Push

```sh
composer require minishlink/web-push nyholm/psr7 symfony/http-client
bin/console phil:notifications:vapid-keys
```

La commande écrit une nouvelle paire de clés VAPID sous forme de deux variables : la clé publique va dans
l'environnement, la privée dans les secrets de l'application
(`bin/console secrets:set PHIL_NOTIFICATIONS_VAPID_PRIVATE_KEY`). Puis :

```yaml
phil_notifications:
    web_push:
        enabled: true
        subject: 'mailto:ops@example.com'
```

Le bouton va là où les membres choisissent leurs notifications : `<twig:PhilNotifications:WebPush />`. Le formulaire de
déconnexion prend un contrôleur qui retire l'abonnement du navigateur, pour la personne qui l'utilisera ensuite. Voir
[Canaux](channels.md#un-navigateur-partagé).

## Mercure

Avec MercureBundle enregistré, les messages éphémères sont poussés vers le sujet privé de chaque destinataire,
`urn:phil:notifications:<id>`. L'application autorise chaque destinataire à s'abonner à son propre sujet, par le témoin
d'autorisation de MercureBundle ; voir [Centre de notifications](centre.md).

Le hub est un hub Mercure 1.1.10 ou plus récent, ou FrankenPHP 1.14.3 ou plus récent pour son hub intégré, la directive
`mercure` de son Caddyfile : cette version embarque Mercure 1.1.10. Sur Mercure 1.1.7 à 1.1.9, un seul abonné peut
ralentir toute la publication du hub par un *URL Pattern* forgé (GHSA-rfxm-m5vr-5j49, haute), sans jeton quand le hub
accepte les abonnés anonymes ; les versions antérieures ont leurs propres failles. Les failles sont dans le hub et dans
FrankenPHP, donc aucune version de symfony/mercure ni de MercureBundle ne les ferme ; une image construite sur une
étiquette flottante comme `dunglas/frankenphp:1` prend les correctifs lorsqu'elle est reconstruite avec `--pull`.

## Le contrôleur et la feuille de style

Avec AssetMapper, le bundle associe ses contrôleurs sous `@phil/notifications-bundle`, sa feuille de style sous
`phil-notifications` et le *service worker* de Web Push sous `phil-notifications-worker` :

```twig
<link rel="stylesheet" href="{{ asset('phil-notifications/notifications.css') }}">
```

Les contrôleurs — `notifications`, chargé d'emblée, `web-push` et `web-push-logout`, chargés quand leur bouton ou leur
formulaire est sur la page — s'enregistrent par `assets/controllers.json`, comme tout paquet de Symfony UX.

## Protection CSRF

Les formulaires du centre sont vérifiés par la protection CSRF sans état de FrameworkBundle, que configure le bundle :
le conteneur s'arrête avec un message quand `framework.csrf_protection` vaut false.
