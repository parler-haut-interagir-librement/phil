<!-- phil-dev source-sha256=a40f1b70ea735a561509504e34c93e2a8f7bacd4131ea4de1fdbebb040616a6f -->
# Réseau

Plusieurs sites d'un réseau peuvent partager un seul centre de notifications : un site reçoit dans son propre centre
les notifications qu'un autre envoie, sous l'origine de l'expéditeur. Ce bundle les reçoit ; la façon de les envoyer
(par chaque site, ou par une plateforme centrale) appartient à l'application.

## Réception

Avec phil/standard-webhooks-bundle configuré avec les clés de vérification des expéditeurs, et `remote.enabled`, chaque
origine reçue avec les clés qui signent ses livraisons, `whpk_` ou `whsec_`, les mêmes que sous
`phil_standard_webhooks.verification_keys` :

```yaml
phil_notifications:
    remote:
        enabled: true
        origins:
            events: ['%env(EVENTS_WEBHOOK_PUBLIC_KEY)%']
            shop: ['%env(SHOP_WEBHOOK_PUBLIC_KEY)%', '%env(SHOP_WEBHOOK_NEXT_PUBLIC_KEY)%']
```

Le bundle accepte une livraison signée par la clé de n'importe quel expéditeur ; celui-ci ne la reçoit que si une clé
de l'origine qu'elle nomme l'a signée, si bien qu'un site du réseau ne peut parler au nom d'un autre. Donnez à chaque
expéditeur sa propre clé : avec un secret partagé par tous, chacun peut signer comme n'importe quel autre. La liste de
noms de la 0.6, `origins: [events, shop]`, est refusée à la construction.

Le point de terminaison accepte une livraison Standard Webhooks de type `notification.created`, sa signature vérifiée
avant l'exécution du contrôleur :

```json
{
    "type": "notification.created",
    "timestamp": "2026-11-08T12:00:00Z",
    "data": {
        "origin": "events",
        "notification": "comment.replied",
        "recipients": ["42"],
        "subject": {"type": "comment", "id": "981"},
        "data": {"event": 7},
        "actor": "17"
    }
}
```

| Livraison | Réponse |
|---|---|
| Non signée, périmée, signée par aucune clé de confiance | `400` ou `401`, par phil/standard-webhooks-bundle |
| Un corps qui n'est pas une enveloppe | `400` |
| Un autre type, une charge utile de mauvaise forme, une origine absente d'`origins` ou qu'aucune de ses clés n'a signée, un type que ce site ne déclare pas | `422`, que l'expéditeur ne retente pas |
| Déjà traitée, avec les identifiants traités du bundle | `204`, non livrée de nouveau |
| Reçue | `204` |

Les destinataires sont des identifiants que ce site connaît : le réseau partage les identifiants de ses membres. Le
type doit être déclaré sur ce site aussi, avec les canaux que ce site lui donne.

## Le port

`RemoteNotificationReceiver::receive(RemoteNotification $notification)` reçoit une notification vérifiée.
`ForwardingRemoteReceiver` la livre par `Notifications::send()` avec son origine ; une application nomme le sien sous
`remote.receiver` pour faire correspondre les identifiants ou les types d'un site à l'autre.
