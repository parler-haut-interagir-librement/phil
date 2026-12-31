<!-- phil-dev source-sha256=b3092b294b697f071800ccc909e96649cf0f8d7c7d73ffe415ed4fcf8f066771 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/forum-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit, qui ajoute `edited_by`
et le numéro du texte aux fils et aux réponses, ainsi que la table `phil_record_version` ; chaque ligne est gardée. Voir
[Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03).

### Ajouté

- Chaque révision d'un fil ou d'une réponse garde le texte qu'elle remplace, avec son auteur et sa date ; il était
  perdu, seule la date de la modification restait. `ForumPages::history()` donne les anciens textes à l'auteur et aux
  modérateurs, aux modérateurs seulement une fois le message masqué, et `@PhilForum/history.html.twig` les montre.
- Une correction de l'auteur dans les cinq minutes, avant que quelqu'un ait répondu, ne laisse ni ancien texte ni
  mention de modification ; `correction_seconds` règle la durée.
- `Post::editedBy()` et `Thread::editedBy()` nomment qui a changé le texte la dernière fois.
- `ForumMaintenance::exportMember()` donne ce qu'un membre a écrit, anciens textes compris, et `privacy: true`
  enregistre `ForumPrivacy`, qui répond aux demandes d'effacement et d'accès de `phil/privacy-bundle`.
- `ForumMaintenance::emptyMerged()`, et `phil:forum:maintain --merged`, vident les fils fusionnés avant cette version.

### Sécurité

- Un fil fusionné dans un autre ne garde ni son titre, ni son lien, ni son texte : une copie restait en base, que son
  auteur ne pouvait ni corriger ni supprimer, même après avoir supprimé la réponse qui en était faite.
  `phil:forum:maintain` vide les fils fusionnés avant ; sans elle, appelez `ForumMaintenance::emptyMerged()` jusqu'à ce
  qu'elle rende 0.

### Modifié

- **Rupture** : un `ForumRepositoryInterface` de l'application ajoute `mergedWithText()`, et `ForumThreadTarget` prend le
  `ForumPostTarget` : un signalement sur un fil fusionné depuis montre, masque ou supprime la réponse faite de son
  ouverture.
- **Rupture** : `Post::revise()` et `Thread::revise()` prennent qui révise et quand, et disent si le texte a changé. Un
  `ForumRepositoryInterface` de l'application ajoute `revise()`, `isAnswered()`, `formerTexts()`, `moveFormerTexts()` et
  `writtenBy()`, et supprime les anciens textes dans `reassign()`, `remove()` et `removePost()`.
- Un changement des seules étiquettes n'est plus une modification : il ne date rien.
- Requiert `phil/doctrine-behaviours`, dont les versions portent les anciens textes.
- Supprimer un message, ou effacer le compte de son auteur, supprime ses anciens textes.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y
a rien à exécuter.

### Sécurité

- Refuse `phil/moderation-bundle` avant la 0.6.0-alpha quand il est installé, où MySQL faisait sortir un membre du bac à
  sable avec un autre ; les versions antérieures ne sont plus acceptées.
- Sur MySQL et MariaDB, `ann` vote après `Ann`, a ses propres marques de lecture, et n'enlève plus les votes d'`Ann` ;
  effacer l'une n'efface plus l'autre, et le forum `News` n'est plus lu pour `news` : ces colonnes ne fixaient aucune
  collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- **Rupture** : l'identifiant d'un membre qui finit par une espace est refusé, `InvalidForum` : `utf8mb4_bin` ignore
  l'espace, et MySQL et MariaDB prendraient deux membres pour un seul. Ce qu'une version précédente a écrit sous un tel
  identifiant n'est jamais lu, compté ni enlevé pour le membre sans l'espace ; le guide dit comment le réparer.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes. L'ORM
  l'installe déjà.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/forum.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/moderation-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Les gabarits Twig `@PhilForum/threads.html.twig` et `thread.html.twig`, avec leur propre mise en page et leurs messages
  anglais et français dans le domaine `phil_forum` : les fils d'un forum avec leurs ordres, leurs compteurs et leurs
  pages, les épinglés d'abord ; un fil avec ses avis — fermé, archivé, masqué, minuterie, mode lent —, son lien marqué
  `rel="ugc nofollow noopener noreferrer"`, et ses réponses, chacune liée au message auquel elle répond quand ce message
  est sur la page. Les corps s'affichent en texte brut tant que l'application ne remplace pas le bloc `post_body` ; ses
  formulaires vont dans `thread_actions`, `post_actions` et `reply_form`, ce dernier montré seulement tant que le fil
  prend des réponses.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilForumBundle` et sa configuration `phil_forum` : le magasin et son gestionnaire d'entités, la politique ou les
  modérateurs de tous les forums et de chaque forum, le classeur, les nouveaux comptes par service ou par niveau de
  confiance avec leurs limites quotidiennes et leurs liens, les blocages, la file de modération et le remplaçant des
  membres effacés.
- `Forums` : un arbre de forums d'au plus huit niveaux et de 500 forums sous un parent, avec une description, des
  étiquettes offertes ou exigées, un mode lent et un délai d'archivage ; des déplacements qui refusent les cycles ; la
  suppression des forums vides.
- `Threads` : des fils portant un lien normalisé par `phil/url`, un texte ou les deux, avec au plus cinq étiquettes ;
  des révisions et des suppressions par l'auteur ou un modérateur ; pour les modérateurs, des épinglages, des
  fermetures, des ouvertures, de l'archivage, des déplacements, du masquage, un mode lent et une minuterie par fil.
- `Replies` : des réponses qui gardent le message auquel elles répondent, jusqu'à 10 000 par fil ; des révisions, des
  suppressions, du masquage.
- `Votes` : un vote par membre et par message, jamais contre, jamais pour le sien, ni pour un message masqué ou
  archivé.
- `ForumPages` et `ThreadPage` : des listes par Latest, New, Top et Hot — la clé Hot de `phil/ranking` — avec les fils
  épinglés en premier, des pages d'un fil par date ou par le tri Best des votes, les fusions suivies, les messages
  masqués pour les modérateurs seulement, et l'endroit où vit maintenant une réponse.
- `Splits` : des fusions et des scissions qui gardent l'identifiant, les votes et le parent de chaque message.
- `ReadMarks` : une marque par membre et par fil, les fils non lus, le nombre de non-lus et la première réponse non
  lue.
- `PostingRules` : les limites quotidiennes et les liens des nouveaux comptes, le mode lent avec son attente dans
  `retryAfter`, et les blocages entre membres.
- `ForumMaintenance` : les minuteries échues, l'archivage après inactivité, le rafraîchissement des clés Hot encore en
  atténuation, chacun par lot borné, et l'oubli d'un membre effacé.
- La commande `phil:forum:maintain`, avec symfony/console.
- `ForumPolicyInterface` avec `OpenForumPolicy`, `NewcomersInterface` avec `NoNewcomers` et `TrustLevelsNewcomers`,
  `InteractionsInterface` avec `AllInteractions` et `UserBlocksInteractions`.
- `ForumThreadTarget` et `ForumPostTarget` : les types `forum.thread` et `forum.post` de phil/moderation-bundle.
- `ForumRepositoryInterface`, avec `DoctrineForumRepository` — cinq tables mappées par attributs, indexées pour les
  listes, les minuteries et les limites — et `InMemoryForumRepository` pour les tests, tous deux tenus aux mêmes tests
  de contrat.
- Les événements `ThreadStarted`, `ReplyPosted`, `ThreadDeleted`, `PostDeleted`, `ThreadClosed`, `ThreadOpened`,
  `ThreadArchived`, `ThreadMoved`, `VisibilityChanged`, `ThreadsMerged` et `ThreadSplit`, qui ne portent que des
  identifiants.
- La documentation dans `doc/` : installation, configuration, utilisation des forums, points d'extension, tests et
  référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Un banc d'essai de la liste Hot de 1 000 fils, d'un fil de 200 réponses triées par votes et d'une réponse publiée,
  sur SQLite.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
