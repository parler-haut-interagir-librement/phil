<!-- phil-dev source-sha256=46f91e4934bbf15279361ebf6c51c7819cd5bb9d052f0fc4a1be4872a31708bb -->
# Rebonds

Un rebond change l'abonné dont il s'agit :

| Rebond | Effet |
|---|---|
| Dur : boîte inexistante, domaine disparu | L'adresse est supprimée : `bounced`, plus jamais écrite |
| Souple : boîte pleine, serveur occupé | Compté ; à `bounces.soft_threshold`, trois par défaut, l'adresse est supprimée ; un message livré remet le compte à zéro |
| Plainte : un rapport d'abus | L'adresse est supprimée : `complained` |
| Une demande de départ | L'abonné est désinscrit |
| Une réponse automatique, tout le reste | Rien |

Un message de la boîte des rebonds ne change un abonné que s'il nomme un envoi par une étiquette VERP signée (voir
plus bas) ; un événement de fournisseur, publié sur un webhook signé, retrouve son envoi ou son abonné comme le dit la
dernière section.

Une adresse supprimée est gardée dans `phil_newsletter_suppression` comme un HMAC du site et de l'adresse sous la clé du
bundle : elle survit à l'effacement de l'abonné sans garder l'adresse. Chaque changement est annoncé par un événement
`AudienceChanged`, `bounced` ou `complained`.

## La boîte des rebonds

Avec `bounces.imap`, la planification `newsletter` lit la boîte toutes les cinq minutes, et
`phil:newsletter:fetch-bounces` la lit tout de suite. Le client IMAP du bundle se connecte en TLS implicite, le
certificat vérifié, lit chaque message non lu sans le marquer, le remet à `phil/bounce-parser` — notifications d'état de
livraison, rapports d'abus, rebonds écrits en texte, réponses automatiques —, puis le marque comme lu, ou supprimé avec
`delete: true`. Un message laissé à la revue est marqué lu et `\Flagged`, jamais supprimé, pour qu'un opérateur le
trouve dans le dossier. Chaque ligne et chaque message lu est borné.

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
| `bounce`, `dropped` | Rebond dur |
| `deferred` | Rebond souple |
| `spam` | Plainte |
| `unsubscribe` | Une demande de départ |

L'envoi est retrouvé par la métadonnée que le bundle a posée sur chaque message, sinon l'abonné par l'adresse.
