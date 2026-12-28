<!-- phil-dev source-sha256=6dc15cd9bdec2d90863caaf238d9e00717d20aea6e86e3b5121c25ccae34ad2a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/activitypub-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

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
