<!-- phil-dev source-sha256=eba97ed598a1f803d82963cb0a66b604f6a741b431294c80a9851cb78b5f7c4b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/comments-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit, qui ajoute `edited_by`
et le numéro du texte aux commentaires, ainsi que la table `phil_record_version` ; chaque ligne est gardée. Voir
[Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).

### Ajouté

- Chaque modification d'un commentaire garde le texte qu'elle remplace, avec son auteur et sa date ; il était perdu,
  seule la date de la modification restait. `Comments::history()` et le point d'accès
  `GET /comments/{comment}/history` donnent les anciens textes à l'auteur et aux modérateurs seulement.
- Une correction de l'auteur dans les cinq minutes, avant que quelqu'un d'autre ait commenté, ne laisse ni ancien texte
  ni mention de modification ; `correction_seconds` règle la durée.
- `Comment::editedBy()` nomme qui a changé le texte la dernière fois.
- `MemberComments` exporte ce qu'un membre a écrit, anciens textes compris, et le cède à `stand_in` quand son compte est
  effacé ; `privacy: true` enregistre `CommentsPrivacy`, qui répond aux demandes d'effacement et d'accès de
  `phil/privacy-bundle`. Les commentaires manquaient aux deux.

### Modifié

- **Rupture** : `Comment::edit()` prend qui modifie, et dit si le texte a changé. Un `CommentRepository` de
  l'application ajoute `edit()`, `formerTexts()`, `by()` et `reassign()`, et supprime les anciens textes dans
  `remove()` ; un `ThreadRepository` ajoute `by()` et `reassign()`.
- Requiert `phil/doctrine-behaviours`, dont les versions portent les anciens textes.

### Corrigé

- La feuille de style lisait trois jetons que `phil/ux-css` ne déclare pas : elle gardait ses propres couleurs,
  quelles que soient celles du site. Elle lit ceux qui sont déclarés : `--phil-color-brand-fill-loud` pour l'accent,
  `--phil-color-warning-fill-quiet` pour le texte commenté et `--phil-color-warning-border-quiet` pour celui du fil
  ouvert.

## 0.4.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.4.0-alpha - 2026-12-22

### Ajouté

- `user_blocks` nomme le service `UserBlocks` de `phil/user-blocks` : un membre ne répond plus dans le fil d'un membre
  qui le bloque, ou qu'il bloque, refusé comme tout autre refus de la politique. Le port est `Application\Interactions`,
  toutes les réponses permises par `AllInteractions` sans lui.

### Modifié

- Le bouton de suppression prend la variante `danger` du nouveau Button de `phil/ux-kit-bundle`, qui remplace
  `destructive` ; l'avis qui invite à se connecter, rendu avec la page, n'a plus de rôle live.
- Un test tient les fils d'une page à leur nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.3-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.2-alpha - 2026-12-16

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.3.1-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/service-contracts` 3.8) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `phil/ux-kit` 0.5, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.3.0-alpha - 2026-11-18

Les sujets, auteurs et identifiants des fils et des commentaires se comparent octet par
octet sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `id`, `subject`, `author` et `resolved_by` de `phil_comment_thread` et `id`, `thread` et
  `author` de `phil_comment` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que
  génère l'ORM, par `Infrastructure\Doctrine\BinaryKeysListener`, enregistré avec le magasin Doctrine. PostgreSQL et
  SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, les fils et commentaires du sujet `post:Abc`
  étaient montrés sous `post:abc`, dont les lecteurs n'ont peut-être pas le droit de lire le premier.

## 0.2.1-alpha - 2026-11-15

### Ajouté

- Le libellé `decided` du contrôleur, en anglais et en français, que `messages` peut remplacer.

### Corrigé

- Le contrôleur répond à une décision sur une suggestion arrivée en second, un `409` dont le corps nomme l'erreur
  `decided`, par *This suggestion has already been decided.* dans la région active du panneau, puis charge de nouveau
  les fils pour que le lecteur voie la décision qui a été gardée ; tout autre `409` dit encore *The request failed.*,
  sans rechargement.

## 0.2.0-alpha - 2026-11-14

### Ajouté

- `SuggestionDecided` : une décision sur une suggestion qui arrive en second, à laquelle les points d'accès répondent
  `409` avec l'erreur `decided`.

### Modifié

- `ThreadRepository::decide()` ajoutée à l'interface : garde une décision sur une suggestion seulement tant que celle
  qui est stockée est encore en attente ; `DoctrineThreadRepository` la réclame par un
  `UPDATE … WHERE suggestion_state = 'pending'` dans la transaction du *flush* et détache un fil qui perd, son
  gestionnaire d'entités laissé ouvert ; `InMemoryThreadRepository` garde la même règle. Un magasin de l'application
  doit l'implémenter.

### Corrigé

- Deux décisions sur la même suggestion, `accept()`, `reject()` ou `applySuggestion()`, ne réussissent plus toutes les
  deux avec la dernière écrite : la première est gardée, la seconde lève `SuggestionDecided`.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Anchor` : où se trouve un passage — un bloc, le chemin d'un champ dans ses données et des positions de caractères
  dans le texte du champ, ou un texte brut — avec le passage lui-même et jusqu'à 32 caractères de contexte de chaque
  côté ; `InvalidComment` pour ce dont on ne peut faire une ancre, un fil ou un commentaire, et `CommentsException`
  pour chaque exception du bundle.
- `Thread` et `Comment` : une discussion sur un passage ou sur la page entière, ouverte ou résolue, attachée ou
  orpheline, avec un remplacement suggéré — sur un passage seulement — en attente, accepté ou rejeté, et ses
  commentaires en texte brut ; auteurs et acteurs nommés par des identifiants stables, un identifiant contenant `@`
  refusé par `Member` ; mappés pour Doctrine comme les tables `phil_comment_thread` et `phil_comment` ; `Suggestion`,
  `ThreadStatus` et `SuggestionState`.
- `Passage` et `InlineHtml` : les textes où les passages sont cherchés, le texte du HTML en ligne tel qu'un navigateur
  le lit, et un passage de celui-ci remplacé avec chaque balise gardée.
- `Reanchoring` : un passage retrouvé par son texte exact dans des textes modifiés — son champ d'abord, puis son bloc,
  puis une autre occurrence des mêmes mots ; puis par son contexte ; puis par son ancienne place, de façon
  déterministe —, ou disparu ; les contextes comparés octet par octet, pour qu'un champ où le passage revient partout
  coûte un temps borné par sa longueur ; `AnchoringBench` et la cible de fuzz `reanchoring`.
- `Comments` : des fils ouverts sur un passage ou, avec `openOnPage`, sur la page entière, auxquels on répond, modifiés,
  supprimés, résolus, rouverts, leurs suggestions acceptées, rejetées ou appliquées à un document UJO, et déplacés avec
  leurs passages par `reanchor`, `reanchorDocument` et `reanchorText`, qui laissent tranquilles les fils de la page ;
  `CommentWritten` et `CommentDeleted`, annoncés au répartiteur d'événements quand il est donné ;
  `Discussion` ; `CommentPolicy` et `DefaultCommentPolicy` ; `AuthorProvider` et `AuthorDirectory` ; `NotFound` et
  `CommentRefused`.
- `UjoPassages` : les textes d'un document UJO par bloc et chemin, HTML en ligne ou source brute, et un passage
  remplacé dans celui-ci.
- `ThreadRepository` et `CommentRepository` ; `DoctrineThreadRepository` et `DoctrineCommentRepository`, sur le
  gestionnaire d'entités ; `InMemoryThreadRepository` et `InMemoryCommentRepository`, pour les tests, étiquetés
  `kernel.reset` et vidés entre les requêtes.
- `PhilCommentsBundle`, configuré sous `phil_comments` : `store`, `entity_manager`, `author_provider`, `policy`,
  `author_directory`, `aria_roles` et `kit_subdirectory` ; les tables mappées pour Doctrine ; le jeton CSRF du
  contrôleur ajouté aux jetons sans état de FrameworkBundle, et `CsrfProtectionPass`, qui arrête le conteneur avec un
  message quand `framework.csrf_protection` est faux ; le contrôleur et la feuille de style mappés dans l'extension
  d'AssetMapperBundle quand il est activé.
- `CommentsController`, `CommentsRequest`, `DiscussionJson`, `Routes` et les routes dans `config/routes.php` : lister,
  ouvrir, répondre, résoudre, rouvrir, accepter, rejeter, modifier et supprimer, chacune soumise à l'en-tête propre du
  contrôleur, au `Sec-Fetch-Site` du navigateur, à la vérification CSRF sans état de Symfony du jeton `phil_comments`
  sur chaque `POST` (la liste, un `GET`, n'en porte aucun), à un auteur et à la politique de l'application.
- `ClientConfig` : la configuration du contrôleur pour une ressource et un lecteur, avec le nom de son témoin CSRF, si
  le panneau offre de commenter la page entière et, avec `phil/mentions-bundle` activé, l'adresse de la recherche de
  membres, et si les rôles de WAI-ARIA 1.3 sont écrits ; `open` sans ancre, pour un fil sur la page entière.
- `PageCommentsComponent`, le composant Twig `PhilComments:Page` : les commentaires sur une page entière dessinés par
  le serveur avec les recettes de la trousse PHIL UX — `Alert`, `Badge`, `Button`, `Card`, `Field`, `Textarea` —,
  trouvées sous le sous-répertoire du Toolkit (`KitComponents`, `KitSubdirectoryPass`) ; `PageController`, `PageForm`
  et la route dans `config/page_routes.php` : des formulaires simples qui ouvrent, répondent, modifient, suppriment,
  résolvent et rouvrent sans JavaScript, à une adresse signée, sous la vérification CSRF sans état et la politique de
  l'application, de retour à la page ou à `stopped.html.twig`, qui garde le texte envoyé ; leurs libellés en anglais
  et en français, domaine `phil_comments`.
- Le contrôleur Stimulus `comments` : une sélection dans un champ de l'éditeur de blocs offre de commenter ou de
  suggérer, les fils listés à côté de l'éditeur dans l'ordre de leurs passages, les passages surlignés par l'API CSS
  Custom Highlight et suivis pendant que la personne qui écrit tape, les fils orphelins signalés comme tels, les
  commentaires sur la page entière et leur formulaire, sur une page avec ou sans éditeur, les réponses, résoudre et
  rouvrir, modifier et supprimer, les suggestions acceptées dans l'éditeur, les libellés en anglais et en français, un
  nouveau jeton CSRF avec chaque `POST`, les rôles `comment` et `suggestion` de WAI-ARIA 1.3 et `aria-details` d'un
  passage vers ses commentaires sur demande ; chargé paresseusement ; ses
  modules — passages,
  requêtes, le jeton à double soumission, les éléments du panneau, les libellés — et
  les tests des modules purs sous l'exécuteur de tests de Node.
- Les zones de texte du panneau et de la page avec l'autocomplétion `@` de `phil/mentions-bundle`, quand sa recherche
  de membres est connue.
- La feuille de style `comments.css`, sur des propriétés personnalisées qui suivent PHIL UX ou les couleurs propres à
  la page.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
