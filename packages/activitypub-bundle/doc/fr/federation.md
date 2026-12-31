<!-- phil-dev source-sha256=85b89047ff8955252072439282829d400fa94162a877c47e456ab77b49271a82 -->
# Fédération

## Trouver un acteur

Un autre serveur change `@alice@example.com` en acteur en demandant
`GET /.well-known/webfinger?resource=acct:alice@example.com`. `WebFinger` répond quand l'hôte est parmi `hosts` et
que `LocalActors::byUsername()` renvoie un acteur, avec un lien `self` vers son document ; la réponse permet toutes les
origines, comme le demande la RFC 7033. Un groupe Lemmy, `!jdr@example.com`, et un identifiant Mastodon,
`@alice@example.com`, se lisent de la même façon.

`GET /actors/{username}` sert le document de l'acteur en `application/activity+json` : son type (`Person`, `Group`,
`Service`, `Application` ou `Organization`), ses boîtes de réception et d'envoi, ses abonnés, sa boîte partagée quand
il en a une, et sa clé publique, dont l'identifiant est le `keyId` de ses signatures.

## Les signatures

Toute requête à une boîte de réception est signée, dans l'une des deux générations de signatures HTTP que parle le
Fediverse :

| | RFC 9421 | draft-cavage |
|---|---|---|
| Choisie par | Un en-tête `Signature-Input` | Son absence |
| Ce qui doit être signé | `@method` ; l'adresse entière, par `@target-uri`, ou par `@authority` avec `@request-target` ou `@path` et `@query` ; `content-digest` avec un corps | `(request-target)`, `host`, `date`, et `digest` avec un corps |
| La date | `created`, et `expires` s'il est là | `Date` |
| L'empreinte du corps | `Content-Digest` (RFC 9530), SHA-256 ou SHA-512 | `Digest`, SHA-256 |
| L'algorithme | `rsa-v1_5-sha256`, ou aucun nommé | `rsa-sha256` ou `hs2019` |

Une requête qui a un `Signature-Input` n'est vérifiée que selon la RFC 9421 : quand cette signature est fausse,
l'ancienne n'est pas essayée, même si la requête porte les deux. Le groupe qui écrit le profil suggère de l'essayer ;
le bundle ne le fait pas, pour qu'une signature refusée le reste. `HttpSignatureVerifier` refuse, par `401` :

- une requête sans signature, qui en a plusieurs, ou dont la signature ne nomme pas de clé ou n'est pas en base64 ;
- un autre algorithme, ou une clé qui n'est pas RSA ;
- une signature qui couvre moins que ce que demande le tableau ;
- une date plus loin de l'horloge que `signature_max_skew`, ou au-delà de `expires` ;
- une empreinte qui ne correspond pas au corps ;
- une signature déjà reçue ;
- une clé qui ne se lit pas, que son acteur ne détient pas, ou qui ne vérifie pas la signature ; la clé d'un autre
  serveur que celui de l'acteur est refusée avant d'être lue ;
- une clé dont la date `expires` ou `revoked` est passée, écrite sur la clé ou sur sa jumelle sous `assertionMethod`
  (FEP-521a).

La clé est lue dans le document de l'acteur, sans le fragment du `keyId`, par `phil/safe-http` : adresses publiques
seulement, temps et octets bornés. Le document doit nommer l'adresse où il a été lu, pour qu'un serveur ne puisse pas
parler pour l'acteur d'un autre. Une clé publiée à sa propre adresse, comme le fait GoToSocial, nomme son détenteur sur
le même serveur, dont le document est lu à son tour et fait foi.

Le site signe ce qu'il envoie selon la RFC 9421 : `@method`, `@target-uri` et `content-digest`, avec `created`,
`keyid` et `alg`, ce que vérifient Mastodon 4.5 et les suivants. Quand le serveur répond `400`, `401` ou `403`, ou
`500` à la première rencontre, `DoubleKnock` renvoie la requête signée selon draft-cavage. La génération qu'un serveur
a acceptée est retenue et essayée d'abord par la suite, et l'autre quand elle est refusée : un serveur qui passe à la
RFC 9421 est suivi.

Certains serveurs ne répondent qu'à une lecture signée : Mastodon en mode sécurisé, et GoToSocial. Nommez dans
`fetch_actor` l'acteur qui signe celles du site, de préférence un acteur du type `Application` qui n'est personne, pour
qu'aucun membre ne soit vu en train de lire.

## La version suivie

Le bundle suit la recommandation ActivityPub du 23 janvier 2018, la norme en vigueur. ActivityPub 1.1 est un brouillon
de travail, et le bundle n'annonce aucune conformité à celui-ci ; ce qu'il fait est compatible avec les deux. En
particulier, une livraison écartée par la politique des serveurs, ce que le brouillon permet en toutes lettres, et la
collection publique lue aussi sous le nom `as:Public`.

## La boîte de réception

`Inbox::receive()` lit l'activité, vérifie le serveur de son acteur selon la politique des serveurs — `403` avant toute
requête vers lui —, vérifie la signature, puis exige que le signataire soit l'acteur de l'activité.

| Activité | Ce qui suit |
|---|---|
| `Follow` d'un acteur du site | L'abonné est gardé et un `Accept` est livré à sa boîte de réception, ou la demande attend quand l'acteur approuve ses abonnés à la main. |
| `Undo` d'un `Follow` | L'abonné, ou sa demande, est retiré. |
| `Accept` ou `Reject` d'un `Follow` envoyé par le site | L'abonnement est noté comme accepté, ou retiré ; `ActivityReceived` est aussi diffusé. |
| `Delete` de l'expéditeur lui-même | Le bundle l'oublie, comme abonné et comme acteur suivi, et diffuse `RemoteActorGone` ; `ActivityReceived` est aussi diffusé quand sa signature a pu être vérifiée. |
| Toute autre | `ActivityReceived` est diffusé, avec l'activité, son expéditeur et l'acteur de la boîte (aucun pour la boîte partagée). |

Un serveur efface souvent un acteur avant que son `Delete` parte, et plus personne ne peut lire sa clé. Le bundle
demande alors l'acteur à sa propre adresse : un `410` de son serveur vaut la signature, toute autre réponse refuse le
`Delete`.

La boîte répond `202` une fois l'activité traitée, `400` pour un corps qui n'est pas une activité que le bundle lit, et
`413` au-delà de `max_bytes`. Les types lus sont `Create`, `Update`, `Delete`, `Follow`, `Accept`, `Reject`, `Undo`,
`Announce`, `Like`, `Dislike`, `Flag` et `Block` ; un autre est refusé, pour qu'un type que personne ne traite ne soit
pas pris pour accepté.

## La boîte d'envoi

`Outbox::publish()` livre une activité d'un acteur du site à chacun de ses abonnés, une fois par serveur qui a une boîte
partagée ; `Outbox::send()` livre à un seul acteur. Chaque livraison nomme l'acteur qui signe plutôt que de garder sa
clé, pour qu'une file qui la garde ne garde jamais une clé privée. `Deliverer` la signe et la poste : un `2xx` la livre,
un `5xx`, un `408`, un `429` ou le silence demande un nouvel essai, toute autre réponse, une redirection comprise,
l'abandonne, comme un acteur que le site n'a plus.

Un serveur que la politique refuse ne reçoit rien, qu'il soit celui de l'acteur ou celui de sa boîte de réception, et
les messages qui attendent déjà quand il est bloqué sont abandonnés. ActivityPub permet une boîte n'importe où ; le
bundle demande qu'elle soit sur l'hôte de son acteur, comme chez Mastodon, Lemmy et les autres, pour que bloquer un
serveur bloque ses acteurs. Un acteur dont la boîte est ailleurs est refusé. Une boîte partagée ailleurs n'est qu'un
raccourci : l'acteur est joint à la sienne.

Avec `delivery: messenger`, une livraison qui demande un nouvel essai retourne à son transport après 1 minute, puis 5 et
30 minutes, 2, 6 et 12 heures, et trois fois un jour : dix essais sur environ quatre jours, quelle que soit la stratégie
de reprise du transport. Un serveur muet depuis `dead_after_days` reçoit un essai par jour ; les autres livraisons vers
lui sont abandonnées, jusqu'à ce qu'il réponde à l'une d'elles, même par un refus. Avec `delivery: immediate`, rien
n'est réessayé.

Avant chaque essai, le texte est relu : corrigé depuis, il part tel qu'il est maintenant ; supprimé depuis, ou si ses
lecteurs ont changé, la livraison est abandonnée, et l'`Update` ou le `Delete` suit dans une livraison à lui.
Un texte dont l'auteur a annoncé son départ est abandonné aussi, même si cet auteur est d'un autre serveur et qu'un
groupe relaie son texte. Cela vaut
pour les textes du `Publisher` et pour ce qu'un groupe relaie par `GroupRelay`. Le bundle ne peut pas le savoir d'un texte
que l'application envoie par `Outbox` sans le `Publisher` : il part tel qu'il était.
