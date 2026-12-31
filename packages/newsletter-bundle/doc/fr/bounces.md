<!-- phil-dev source-sha256=7bcb6f8d5b25263c48bf4f37a56b43adae9019e5c6b218e5b617c8b71f956f87 -->
# Rebonds

Un rebond change l'abonné dont il s'agit :

| Rebond | Effet |
|---|---|
| Dur : boîte inexistante, domaine disparu | L'adresse est supprimée : `bounced`, plus jamais écrite |
| Souple : boîte pleine, serveur occupé, message refusé pour son contenu ou la réputation de l'expéditeur | Compté, une fois par message ; à `bounces.soft_threshold`, trois par défaut, l'adresse est supprimée ; un message que le transport accepte remet le compte à zéro |
| Plainte : un rapport d'abus | L'adresse est supprimée : `complained` |
| Une demande de départ | L'abonné est désinscrit |
| Une réponse automatique, tout le reste | Rien |

Un message de la boîte des rebonds ne change un abonné que s'il nomme un envoi par une étiquette VERP signée (voir
plus bas) ; un événement de fournisseur, publié sur un webhook signé, retrouve son envoi ou son abonné comme le dit la
dernière section.

Un serveur qui refuse un message pour l'instant est sollicité de nouveau, et chaque refus peut donner un avis : les avis
d'un même message comptent une fois, comme un rapport de la boîte lu deux fois. Quand l'événement d'un fournisseur ne
nomme aucun envoi, l'identifiant que le fournisseur donne au message les distingue. Les avis comptés sont gardés dans
`phil_newsletter_soft_bounce` jusqu'à l'oubli de l'abonné.

Le bundle sait que le transport a accepté un message, pas qu'il a été livré : la plupart des fournisseurs l'acceptent,
puis rapportent son échec des minutes ou des heures plus tard. Une boîte pleine pendant des mois peut donc ne jamais
atteindre le seuil.

Une adresse supprimée est gardée dans `phil_newsletter_suppression` comme un HMAC du site et de l'adresse sous la clé du
bundle : elle survit à l'effacement de l'abonné sans garder l'adresse. Chaque changement est annoncé par un événement
`AudienceChanged`, `bounced` ou `complained`.

Elle est gardée avec sa première cause, une `SuppressionReason` que lit `SuppressionRepository::reason()`, pour répondre
à la personne qui ne reçoit plus rien :

| `SuppressionReason` | Cause |
|---|---|
| `bounced` | L'adresse a refusé un message pour de bon |
| `provider_bounced` | Le fournisseur a gardé le message : l'adresse est sur sa propre liste de suppression, depuis un échec antérieur. Retirez-la là aussi avant de lui écrire de nouveau |
| `soft_bounces` | L'adresse a atteint `bounces.soft_threshold` |
| `complained` | La personne a signalé un message comme pourriel |

## La boîte des rebonds

Avec `bounces.imap`, la planification `newsletter` lit la boîte toutes les cinq minutes, et
`phil:newsletter:fetch-bounces` la lit tout de suite. Le client IMAP du bundle se connecte en TLS implicite, le
certificat vérifié, lit chaque message non lu sans le marquer, le remet à `phil/bounce-parser` — notifications d'état de
livraison, rapports d'abus, rebonds écrits en texte, réponses automatiques —, puis le marque comme lu, ou supprimé avec
`delete: true`. Un message laissé à la revue est marqué lu et `\Flagged`, jamais supprimé, pour qu'un opérateur le
trouve dans le dossier. Chaque ligne et chaque message lu est borné.

Avec `delete: true`, seuls les messages traités par cette lecture sont effacés, par `UID EXPUNGE`, sur un serveur qui
annonce `UIDPLUS` ou `IMAP4rev2`, comme presque tous. Un autre serveur ne sait qu'effacer tous les messages marqués
supprimés dans le dossier, y compris ceux qu'un autre client de courriel a marqués : **donnez aux rebonds un dossier à
eux**. Une lecture interrompue laisse les messages qu'elle a traités marqués `\Deleted` ; ils sont lus, donc aucune
lecture suivante ne les traite de nouveau, ni ne les efface.

Le client ne parle que le TLS implicite, sur le port 993 par défaut, comme le recommande la RFC 8314 : la connexion est
chiffrée dès son premier octet, et rien n'est jamais envoyé en clair. Il ne parle pas STARTTLS sur le port 143, qu'un
attaquant sur le chemin peut retirer quand un client ne l'exige pas ; tous les grands fournisseurs de courriel offrent
le port 993. Une boîte qui n'offre que STARTTLS est lue par un `BounceMailbox` de l'application (voir
[Points d'extension](extension-points.md)).

Avec `bounces.verp`, le chemin de retour de chaque message est `bounces+<delivery>.<signature>@example.com` : le rebond
nomme son envoi, signé sous la clé du bundle pour que personne ne puisse faire rebondir un autre abonné, et l'abonné est
retrouvé même quand le rapport nomme une autre adresse. L'étiquette est lue dans l'adresse à laquelle le rapport est
arrivé, sinon dans le chemin de retour du message que renvoie un rapport d'abus.

N'importe qui peut écrire à la boîte des rebonds, et l'adresse que nomme un rapport est écrite par qui l'envoie : un
rapport qui ne nomme aucun envoi par une étiquette signée valide — sans `bounces.verp`, tout rapport — ne change rien.
`BounceHandler` répond `BounceOutcome::Review` et le message est mis de côté pour un opérateur, comme les rapports que
`phil/bounce-parser` laisse à la revue, tel un rapport d'abus dont son `ReportAuthenticator` ne se porte pas garant. Un
message que le parseur ne reconnaît pas — un pourriel envoyé à l'adresse des rebonds, une réponse écrite par une
personne — est ignoré : marqué lu, ou supprimé avec `delete: true`, comme un rapport traité. Activez `bounces.verp` avec
`bounces.imap` : le bundle accepte la boîte sans lui, et `phil:newsletter:fetch-bounces` avertit alors que ses rapports
ne changent aucun abonné.

Un serveur qui remet un message à un destinataire et le refuse à un autre dit les deux dans un seul rapport. Quand les
résultats d'un rapport diffèrent, seul compte ce qu'il dit de l'abonné de l'envoi, par son destinataire final ou
d'origine : remis, rien ne change ; retardé ou refusé, ce résultat s'applique. Un rapport qui ne nomme pas l'abonné, qui
le nomme avec deux résultats, ou qu'a tranché une règle de `phil/bounce-parser`, qui lit tout le message, est laissé à
la revue.

## Les webhooks des fournisseurs

Un fournisseur qui publie ses événements — par le composant Webhook de Symfony et le pont Mailer du fournisseur —
atteint `MailerEventConsumer` quand `bounces.remote_event_consumers` nomme la route de webhook du fournisseur :

```yaml
framework:
    webhook:
        routing:
            mail_provider:
                service: mailer.webhook.request_parser.<provider>
                secret: '%env(MAIL_PROVIDER_WEBHOOK_SECRET)%'

phil_newsletter:
    bounces:
        remote_event_consumers: [mail_provider]
```

Chaque profil d'expéditeur part par son propre transport, souvent par son propre compte chez un fournisseur, qui publie
sur sa propre route de webhook avec son propre secret. La liste nomme chacune d'elles, et l'unique consommateur reçoit
les événements de toutes :

```yaml
framework:
    webhook:
        routing:
            news_provider:
                service: mailer.webhook.request_parser.<provider>
                secret: '%env(NEWS_WEBHOOK_SECRET)%'
            alerts_provider:
                service: mailer.webhook.request_parser.<other_provider>
                secret: '%env(ALERTS_WEBHOOK_SECRET)%'

phil_newsletter:
    bounces:
        remote_event_consumers: [news_provider, alerts_provider]
```

Un nom seul est aussi accepté, sous la forme `remote_event_consumers: mail_provider` ou
`remote_event_consumer: mail_provider`. Les noms de plusieurs fichiers de configuration s'additionnent.

| Événement | Effet |
|---|---|
| `bounce`, `dropped` | Selon le type que donne le fournisseur, ci-dessous |
| `deferred` | Rebond souple |
| `spam` | Plainte |
| `unsubscribe` | Une demande de départ |

Symfony fait un même événement d'une boîte qui n'existe pas et d'un message refusé pour son contenu. Le type est lu dans
la charge du fournisseur, par `ProviderBounce` de `phil/bounce-parser` : ce qui peut passer est un rebond souple, un
échec définitif ou **d'un type inconnu** est un rebond dur, et une réponse automatique ne change rien. Quel que soit le
nom que lui donne le fournisseur, un état 4.x.x ou 5.7.x peut passer. Une personne que le fournisseur tient pour
désabonnée — le code 606 de Mailgun — est désinscrite, et son adresse n'est pas supprimée : elle peut s'abonner de
nouveau.

| Pont | Passager | Définitif | Autre |
|---|---|---|---|
| Postmark | `Transient`, `SoftBounce`, `DnsError`, `Blocked`, `SpamNotification`, `VirusNotification`, `DMARCPolicy`, `SMTPApiError`, `TemplateRenderingFailed` | `HardBounce`, `BadEmailAddress`, `ManuallyDeactivated`, `Unknown`, `Unconfirmed` | `Unsubscribe` : désabonnement ; `AutoResponder`, `AddressChange`, `ChallengeVerification`, `Subscribe`, `OpenRelayTest`, `InboundError` : rien |
| Mailgun | code 625 (liste de mauvaise qualité) ; `rejected` | les autres codes, et 605 (déjà rebondie) | 606 : désabonnement ; 607 : plainte |
| SendGrid | type `blocked` ; classé `Technical`, `Content`, `Reputation`, `Frequency/Volume`, `Mailbox Unavailable` ; abandonné pour son en-tête, son gabarit, son domaine ou `Expired` | `Invalid Address`, `Unclassified` ; abandonné pour `Bounced Address` ou `Invalid` | `Unsubscribed Address`, `Group Unsubscribe` : désabonnement ; `Spam Reporting Address` : plainte |
| Brevo | `soft_bounce`, `blocked`, `error` | `hard_bounce`, `invalid_email` | `blocked` pour une personne désabonnée : désabonnement |
| Mailjet | `hard_bounce` faux ; `content`, `spam`, `policy issue`, `system` ; `quota exceeded`, `greylisted`, `relay/access denied`, `duplicate in campaign` | les autres erreurs avec `hard_bounce` vrai ; `preblocked`, `blacklisted` | `spam reporter` : plainte |
| Resend | `Transient` ; une boîte pleine, un message trop gros, un contenu refusé ; `email.failed` pour le quota, la clé ou le domaine du compte | `Permanent`, `Undetermined`, `email.suppressed`, un autre `email.failed` | |
| Mailchimp | `soft_bounce` | `hard_bounce`, `reject` | |
| MailerSend | `activity.soft_bounced`, `activity.deferred` | `activity.hard_bounced` ; `activity.suppressed` pour une adresse qui a rebondi, bloquée ou retenue, ou pour une raison inconnue | `activity.suppressed` pour un destinataire désabonné : désabonnement ; pour un plaignant : plainte |
| AhaSend | | `message.bounced`, `message.failed`, `message.suppressed` | |
| Azure | `Quarantined`, `FilteredSpam` | `Bounced`, `Suppressed`, `Failed` | |
| Mailomat | `not_accepted` quand le compte n'a plus de courriels à envoyer | `failure_perm`, un autre `not_accepted` | |
| Mailtrap | `soft bounce`, `suspension` (le compte a atteint sa limite) ; catégorie `spam` ou `greylisting` | `bounce`, `reject` | `reject` pour un désabonnement : désabonnement ; pour du pourriel : plainte |
| Scaleway | | `email_mailbox_not_found`, `email_dropped`, `email_blocklisted` | |
| Sweego | `soft-bounce`, `soft_bounce` | `hard_bounce` | |
| TurboSMTP | | `bounced`, `dropped` | `dropped` pour un destinataire désabonné : désabonnement ; pour un destinataire qui s'est plaint : plainte |

Un pont que Symfony livre sans convertisseur d'événements, ou un pont propre à l'application, donne des types inconnus :
ses événements `bounce` et `dropped` sont des rebonds durs, sauf si leur raison contient un état qui peut passer.

L'envoi est retrouvé par la métadonnée que le bundle a posée sur chaque message, sinon l'abonné par l'adresse.
