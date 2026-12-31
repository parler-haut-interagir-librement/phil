<!-- phil-dev source-sha256=0d84f019c741cee0ca93b825602779c239052d19e12dc4d13ead0f75c141be6d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/activitypub-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Avec `delivery: messenger`, un texte supprimé ou corrigé pendant que sa livraison attendait n'est plus envoyé tel qu'il
  était : la livraison prend le texte d'aujourd'hui, et elle est abandonnée quand le texte a été supprimé ou que ses
  lecteurs ont changé. Avant, un serveur qui ne répondait pas pouvait recevoir l'ancien texte jusqu'à quatre jours plus
  tard, après sa suppression.
- `GroupRelay` marque les textes d'autres serveurs qu'il relaie comme corrigés ou supprimés, pour qu'un `Announce`
  antérieur ne ramène plus l'ancien texte. La marque garde l'adresse et une empreinte dans `phil_activitypub_objects`,
  jamais le texte. Les tables ne changent pas.
- Dès que `Departure::announce()` annonce qu'un membre part, aucun de ses textes qui attendent encore n'est plus envoyé,
  ni relayé par un groupe : ils partaient pendant quatre jours au plus, jusqu'à `Departure::erase()`. L'annonce
  elle-même part. Un groupe ne relaie plus non plus le texte d'un acteur que `LocalActors` ne renvoie plus. Une
  `Departure` que vous construisez vous-même prend `CurrentTexts` en dernier argument, et `CurrentTexts` prend
  `LocalActors` ; sans eux, rien ne change.
- Quand un compte d'un autre serveur annonce son départ, ses textes qui attendent encore dans le relais d'un groupe sont
  retenus : ils partaient pendant quatre jours au plus. L'annonce par adresse, qui ne contient aucun texte, part encore.
  `GroupRelay` garde l'adresse de chaque auteur d'un autre serveur qu'il relaie dans `phil_activitypub_objects` ; les
  tables ne changent pas. Une `Inbox` que vous construisez vous-même prend `CurrentTexts` en dernier argument ; sans
  lui, rien ne change.

### Ajouté

- `Application\Delivery\CurrentTexts`, qu'une `DeliveryQueue` de l'application qui livre plus tard interroge avant chaque
  essai. Un `GroupRelay` que vous construisez vous-même le prend en deuxième argument ; sans lui, rien n'est marqué.

## 0.1.0-alpha - 2026-12-29

### Ajouté

- La couche ActivityPub commune : le vocabulaire lu strictement (`Address`, `Handle`, `Actor`,
  `RemoteActor`, `Activity`, `PublicKey`), WebFinger, les documents des acteurs, la boîte de réception et la
  boîte partagée (abonnements gardés et acceptés, leur retrait, les autres activités diffusées par `ActivityReceived`),
  la politique des serveurs (`blocked_instances`, `allowed_instances`), la boîte d'envoi et ses livraisons signées, une
  fois par boîte partagée.
- Les acteurs des autres serveurs crus seulement quand leur propre origine les sert en ActivityStreams, avec leur boîte
  de réception sur leur hôte ; un serveur bloqué ne reçoit rien, où que soient ses boîtes, et une valeur de la politique
  qui n'est pas un domaine est refusée.
- Les signatures HTTP selon la RFC 9421, vérifiées et faites : la méthode, l'adresse entière et le `Content-Digest`
  (RFC 9530) doivent être signés, `created` reste dans les limites de `signature_max_skew`. Un en-tête `Signature-Input`
  la choisit ; sans lui, la signature draft-cavage est vérifiée (RSA-SHA256, `Digest`, `Date`). Une signature RFC 9421
  fausse n'est jamais rattrapée par l'ancienne.
- La double tentative : une requête part signée selon la RFC 9421, puis selon draft-cavage quand le serveur la refuse,
  et ce que chaque serveur accepte est retenu.
- Une requête signée reçue deux fois est refusée, dans les deux versions.
- `as:Public` et `Public` lus comme la collection publique.
- `LocalActors`, écrit par l'application, dit quels acteurs le site a ; sans lui, le bundle reste inactif.
- Les abonnés en mémoire ou dans le stockage de l'application, les livraisons immédiates ou gardées en mémoire.
- Le stockage dans Doctrine DBAL (`store: doctrine`) : huit tables, ajoutées au schéma de l'ORM, pour les abonnés, les
  abonnements à approuver, ceux du site, les textes publiés, les clés, les serveurs muets, la signature que chaque
  serveur accepte et les signatures déjà vues.
- La livraison par Messenger (`delivery: messenger`) : dix essais sur environ quatre jours, et les serveurs morts
  laissés en paix.
- `manuallyApprovesFollowers`, `Followers` et l'événement `FollowRequested` : les abonnés approuvés à la main.
- `ActorFinder` et `Follows` : les acteurs des autres serveurs trouvés par `@nom@hôte` ou `!groupe@hôte`, et suivis.
- `Publisher` et `Note` : des textes publiés, mis à jour et supprimés, servis à leur adresse et listés dans la boîte
  d'envoi ; la collection des abonnés, qui donne un nombre et aucun nom.
- L'événement `ReplyReceived`, pour les réponses aux pages du site.
- L'événement `RemoteActorGone` : un acteur d'un autre serveur effacé, par son `Delete` ou par le `410` de son serveur.
- `GroupRelay`, pour les groupes que lisent Lemmy et Mbin ; `Votes`, désactivé par défaut.
- `KeyRing`, `KeyRotation` et la commande `phil:activitypub:rotate-key` ; les clés privées scellées dans la base.
- `Departure` : la fin d'un acteur, annoncée, puis effacée.
- `fetch_actor` : la lecture des autres serveurs signée, pour ceux qui l'exigent ; les clés publiées à part sont lues
  aussi.
- Les pages de `phil/publishing` annoncées.
- La page de partage et son bouton, dessinés avec le kit UX de PHIL, en anglais et en français ; la feuille de style
  de la page, `public/share.css`, est publiée par `assets:install`.
- La recette Flex : le bundle, sa configuration et ses routes.
- `http://localhost` fédéré en débogage seulement.
- Cinq cibles de fuzzing : les en-têtes de signature, ancien et nouveaux, l'activité postée à une boîte de réception,
  son texte, et l'acteur d'un autre serveur.
- Le [modèle de menaces](doc/fr/threat-model.md).
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Les clés expirées et révoquées (FEP-521a) refusées.
