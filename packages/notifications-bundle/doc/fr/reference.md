<!-- phil-dev source-sha256=f8e4b2407da865b52666e6871ea6dd721bed2efd65a5384d546a165d25c3378f -->
# Référence

## Domaine

| Classe | Rôle |
|---|---|
| `Domain\Model\Notification` | Une notification d'un destinataire : références, état, nombre, regroupement, lecture, archivage |
| `Domain\Status\NotificationState` | `unread`, `read`, `archived` |
| `Domain\ValueObject\SubjectReference` | Ce dont il s'agit : une sorte et un identifiant |
| `Domain\ValueObject\NotificationData` | Jusqu'à seize clés qui nomment des entiers ou des identifiants |
| `Domain\Identifiers` | Les formes des clés et des identifiants |
| `Domain\Contract\MemberNotifications` | Tout ce que le magasin garde d'un membre, pour l'export et l'effacement |
| `Domain\Contract\NotificationRepository` | L'endroit où sont gardées les notifications du centre |
| `Domain\Exception\NotificationsException`, `InvalidNotification` | Les exceptions du bundle |

## Application

| Classe | Rôle |
|---|---|
| `Notifications` | Le point d'entrée |
| `NotificationType`, `NotificationTypes`, `Channels` | Les types déclarés et les noms des canaux |
| `Message\SendNotification`, `Handler\SendNotificationHandler` | Le message d'identifiants, séparé par destinataire |
| `NotificationDispatcher` | La livraison à un destinataire, dans le mode de son type, et la diffusion |
| `Delivery\DeliveryMode`, `DeliveryStatus`, `SkipReason`, `ChannelOutcome` | Les modes, les statuts d'une livraison, les raisons pour lesquelles un canal est sauté, la réponse d'une tentative |
| `Delivery\DeliveryResult`, `NotificationDelivered` | Le résultat d'une livraison, et son événement |
| `Delivery\DeliveryPolicy` | Les expéditeurs de canal, la fenêtre des doublons, la limite de débit, les disjoncteurs et les consentements d'une livraison |
| `Delivery\DedupeTicket` | Un doublon, ou la réservation d'une livraison, comme la donne `DeliveryDedupe` |
| `Delivery\RecipientRateLimit` | La limite de chaque destinataire, sur un limiteur de symfony/rate-limiter |
| `OutgoingNotification` | Une notification telle que Symfony Notifier l'envoie ; sur un canal de clavardage, le titre, une ligne vide et le corps |
| `CheckedCurrentRecipient` | Le destinataire courant de l'application, refusé quand il ressemble à une adresse courriel ou n'est pas un identifiant |
| `NotificationRenderer`, `RenderedNotification`, `ResolvedSubject` | La rédaction d'une notification |
| `WebPushMessage` | Ce qu'envoie un `WebPushSender` : la charge utile, l'urgence, le sujet et la durée de vie |
| `WebPush\PushSubscription` | L'abonnement d'un navigateur : son point de terminaison, une adresse HTTPS d'un hôte public, et ses deux clés |
| `WebPush\PushSubscriber` | Garder et oublier ce qu'un navigateur a envoyé, son service de poussée vérifié parmi ceux qui sont autorisés |
| `Preferences\RecipientSettings`, `QuietHours`, `DigestFrequency`, `ConfiguredPreferences` | Les choix d'un destinataire |
| `Digests`, `Message\SendDigests`, `Message\SendDigest`, `Handler\DigestHandler` | Les résumés |
| `Retention`, `Message\PurgeNotifications`, `Handler\PurgeNotificationsHandler` | La purge |
| `RemoteNotification`, `ForwardingRemoteReceiver` | Une notification d'un autre site, et son récepteur par défaut |
| `Contract\*` | Les ports : voir [Points d'extension](extension-points.md) |
| `Exception\UnknownNotificationType`, `UnknownAudience` | Un type non déclaré, un public inconnu |
| `Exception\DeliveryFailed` | Aucun canal n'a joint le destinataire, et une tentative ultérieure le peut |
| `Exception\InvalidPushSubscription` | Un abonnement qui ne peut pas être gardé |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Privacy\NotificationsPrivacy` | L'export et l'effacement d'un membre, avec phil/privacy-bundle |
| `Doctrine\DbalNotificationRepository`, `DbalDigestRuns`, `DbalPreferences`, `KnownRecipientUnsubscriber`, `DbalPushSubscriptions`, `NotificationTables`, `NotificationSchemaListener`, `StoredRow` | Le stockage DBAL |
| `Memory\InMemoryNotificationRepository`, `InMemoryPushSubscriptions` | Le stockage en mémoire, réinitialisé entre les requêtes |
| `Mercure\MercureToasts`, `Http\FlashToasts`, `Http\NullToasts` | Les messages éphémères |
| `Http\CentreController`, `Http\CentreRequest`, `Http\Routes` | Les points de terminaison du centre et leur vérification CSRF |
| `Twig\CentreView`, `BellComponent`, `ListComponent`, `ToastsComponent`, `WebPushComponent` | Les composants |
| `Http\PushSubscriptionController` | Les points de terminaison de Web Push |
| `Http\DigestLinks`, `Http\DigestUnsubscribeController` | Les liens d'un résumé, et le point de terminaison de son lien signé qui l'arrête |
| `WebPush\MinishlinkWebPushSender`, `WebPush\VapidKeys` | L'expéditeur Web Push du bundle sur minishlink/web-push, et les clés VAPID dont il signe |
| `Mailer\MailerDigestSender` | Le résumé par les transports de Symfony Mailer |
| `Idempotency\NotificationDedupe` | Le `DeliveryDedupe` sur phil/idempotency : une seule livraison de la même notification par fenêtre |
| `CircuitBreaker\ChannelBreakers` | Le `ChannelCircuits` sur phil/circuit-breaker : les circuits `notifications.<channel>[.<transport>]` |
| `Mailer\MailerChannelSender` | Le canal `email` du mode `first_success`, par les transports de Symfony Mailer |
| `Notifier\NotifierChannelSender` | Les canaux `sms`, `push` et `chat` du mode `first_success`, par les transports du texter et du chatter de Notifier |
| `Sms\SmsChannelConsent` | Le `ChannelConsent` sur phil/sms-bundle : aucun texto à un numéro qui a retiré son consentement |
| `Scheduler\NotificationSchedule` | Le calendrier `phil_notifications` |
| `Console\PurgeCommand` | `phil:notifications:purge` |
| `Console\VapidKeysCommand` | `phil:notifications:vapid-keys` |
| `Remote\RemoteNotificationController` | Le point de terminaison d'un réseau |
| `Security\NoCurrentRecipient` | Aucun destinataire courant, quand l'application n'en nomme aucun |
| `Notifier\EmptyRecipientDirectory`, `PlainTranslator` | Les replis |
| `DependencyInjection\NotificationsServices`, `NotificationsPass` | Les services et leurs replis |
| `PhilNotificationsBundle` | Le bundle et sa configuration |

## Services

`Notifications`, `NotificationRenderer`, `Digests`, `Retention`, `CentreView`, `CentreController` et les alias
`NotificationRepository`, `NotificationPreferences` et `CurrentRecipient` sont publics ; `DbalPreferences` aussi quand
il est employé. Avec `web_push` activé, `PushSubscriber`, `PushSubscriptionController`, `MinishlinkWebPushSender` et
l'alias `PushSubscriptions` sont publics.

## Ressources

| Fichier | Rôle |
|---|---|
| `assets/src/notifications_controller.js` | Le contrôleur Stimulus |
| `assets/src/lib/updates.js` | Lire une mise à jour, construire un message éphémère |
| `assets/src/web_push_controller.js`, `assets/src/lib/push.js` | Le contrôleur Web Push, et ce qu'il lit du navigateur |
| `assets/worker/push-worker.js` | Le *service worker* qui affiche les messages |
| `assets/styles/notifications.css` | La feuille de style, sur les jetons de PHIL UX |
| `config/routes.php`, `config/remote_routes.php`, `config/push_routes.php`, `config/digest_routes.php` | Les routes |
| `templates/`, `translations/` | Les gabarits, et les libellés en anglais et en français |
