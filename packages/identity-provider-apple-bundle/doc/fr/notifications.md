<!-- phil-dev source-sha256=96ba638aa48d16506b39cd30db4d448926ed0f3561c5dc8a3b13ba9dc346f0ff -->
# Notifications

Apple prévient l'application, de serveur à serveur, quand quelque chose change pour un identifiant Apple qui s'y est
connecté : la personne cesse d'utiliser la connexion avec Apple pour l'application, efface son identifiant Apple, ou
coupe ou rétablit le courriel de son adresse du relais privé. Le paquet reçoit ces notifications et ferme les sessions
qu'elles demandent.

## Le point d'entrée

Avec `notifications.enabled: true`, `POST /identity/apple/notifications` — sous le préfixe des routes du paquet — reçoit
les notifications d'Apple. Inscrivez son adresse chez Apple, sur le Services ID, comme **Server-to-Server Notification
Endpoint**. Tant que l'option est désactivée, le point d'entrée répond `404`.

Apple envoie `{"payload": "<JWT>"}` en `application/json`. Le point d'entrée répond :

| Statut | Quand |
|---|---|
| `200` | La notification a été traitée, ou avait déjà été reçue. |
| `400` | Elle est refusée : pas du JSON, pas un jeton qu'Apple a signé, destinée à une autre application, trop vieille, ou pas formée comme Apple les forme. Le corps dit pourquoi, sous la forme `{"error": "invalid_notification", "description": "…"}`. |
| `503` | Les clés d'Apple n'ont pas pu être lues, ou la notification n'a pas pu être marquée comme reçue : `Retry-After: 60`, pour qu'Apple la renvoie. |

Un corps est lu par `RequestBody::read()` de phil/safe-http avant toute vérification : un `Content-Length` au-delà de
20 Kio est refusé avant qu'un octet soit lu, et le flux est lu jusqu'à un octet au-delà de 20 Kio et pas plus loin, quoi
qu'en dise l'en-tête. Les deux reçoivent un `400`, décrit par `The body is too long.`

## Ce qui est vérifié

1. La signature du jeton, contre les clés d'Apple — les mêmes clés, en cache de la même façon, que celles de la
   connexion.
2. Son `iss` : `https://appleid.apple.com`.
3. Son `aud` : l'une des `notifications.audiences`, le Services ID par défaut.
4. Son `iat` : pas plus loin dans le futur que l'écart d'horloge, et pas plus vieux que `notifications.max_age`.
5. Ses `events`, un objet JSON qu'Apple donne en chaîne : un `type` et un `sub`, en ASCII imprimable de 1 à 255 octets,
   et un `event_time`, lu en secondes — ou en millisecondes quand le nombre est trop grand pour des secondes.

Une notification est connue par son `jti`, ou par le SHA-256 de son jeton quand elle n'en a pas, et n'est traitée
qu'une fois : elle est réservée sous verrou avant d'être traitée, marquée une fois traitée, aussi longtemps que
`max_age`, et rendue quand quoi que ce soit échoue en chemin, pour que le nouvel envoi d'Apple fasse le travail.

## Ce que fait chaque notification

| Type | Sessions du compte lié | Liaison | Événement |
|---|---|---|---|
| `consent-revoked` : la personne a cessé d'utiliser la connexion avec Apple pour l'application | fermées | gardée, ou retirée avec `unlink_on_consent_revoked: true` | diffusé |
| `account-delete` : la personne a effacé son identifiant Apple | fermées | retirée, ou gardée avec `unlink_on_account_delete: false` | diffusé |
| `email-disabled` : l'adresse du relais ne fait plus suivre | — | gardée | diffusé |
| `email-enabled` : l'adresse du relais fait suivre de nouveau | — | gardée | diffusé |
| tout autre type | — | gardée | aucun |

Les sessions sont fermées par les `Sessions` du bundle, qui révoque les jetons émis dans celles-ci ; sans le module
`sessions` du bundle, rien n'est fermé. Une liaison retirée laisse le compte et ses autres façons de se connecter : un
compte dont Apple était la seule façon se connecte alors par la récupération de compte du bundle. Un identifiant Apple
lié à aucun compte est accusé, sans plus.

L'événement `AppleNotificationReceived` porte le type, l'identifiant du compte — nul quand l'identifiant Apple n'est
lié à aucun —, les sessions fermées, si la liaison a été retirée, et l'identifiant stable de la notification ; jamais
le sujet ni l'adresse. Une application cesse d'écrire à une adresse du relais sur `email-disabled` avec un écouteur à
elle.

## Ce qui n'est pas fait

Le paquet ne garde aucun jeton d'Apple : il n'en révoque donc aucun chez Apple (`/auth/revoke`) quand un compte est
effacé, et n'a pas à le faire. Le `transfer_sub` d'une application passée à une autre équipe n'est pas lu.
