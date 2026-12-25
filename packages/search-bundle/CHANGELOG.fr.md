<!-- phil-dev source-sha256=9602719e7715a57b0721dddc4408e5e2b5b77883f2329f7d3f622a8944242a97 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/search-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_search.kit_subdirectory`, la classe `KitComponents` et
  la méthode `kit()` du composant disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `this.kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.5.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/outbox-bundle` 0.3, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Un test tient une recherche à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les
  dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Sécurité

- `VisibleDocuments`, qu'un fournisseur implémente : à chaque recherche, `Search::search()` lui demande lesquels des
  documents trouvés la personne qui cherche peut encore voir, et écarte les autres de la page et de son total. Une page
  devenue privée, ou supprimée, n'est plus montrée pendant la mise à jour de l'index.
- Avec `index_entities: outbox`, ce qui ne doit plus être trouvé quitte l'index dès que le `flush` est validé, sans
  attendre le relais : les documents d'une entité supprimée, et ceux d'une entité mise à jour que son fournisseur ne
  donne plus (`Search::hiddenAt()`). Les enregistrements les retirent quand même une fois relayés ; un `flush` dans une
  transaction encore ouverte les laisse au relais.

### Ajouté

- `SearchRequest::status()` : 404 pour une page de résultats dont l'adresse répète une valeur, dont les valeurs
  choisies ne trouvent rien, ou au-delà de sa dernière page, comme Google le demande de la navigation à facettes ; 200
  sinon.
- `Day`, un jour dans le fuseau d'une personne : sa date du calendrier, `date()`, et les quarts d'heure en UTC qu'il
  couvre, `quarters()`, qui trouvent les instants qu'un fournisseur indexe avec `Day::quarterOf()`.
- `SearchResult::keeping()`, la même page avec une partie seulement de ses documents.

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

## 0.4.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- `InvalidSearch::because()` prend en deuxième argument l'exception à l'origine du refus, un fichier ou un verrou qui a
  échoué sous un adaptateur.

- `loupe.lock`, un nœud comme dans phil/backup-bundle : `factory`, l'identifiant de service de la fabrique Symfony Lock
  que partagent les processus qui écrivent dans un index Loupe, donnée à `LoupeIndex` en troisième argument, et `ttl`,
  les secondes que vit au plus un verrou dans un stockage dont les verrous expirent, une heure par défaut, donnée en
  cinquième : des processus de
  plusieurs hôtes qui écrivent dans un même répertoire nomment une fabrique dont ils partagent le stockage. Sans
  fabrique, le verrou reste un fichier flock dans le répertoire de chaque index.

### Modifié

- L'alias de la branche `main` est `0.4.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.4 s'installent à côté de la branche principale.

- `adapter: loupe` donne à `LoupeIndex` le service `logger`, quand il y en a un, en quatrième argument : avec
  `phil/search-loupe` 0.2, un ancien répertoire qui ne peut être supprimé devient un avertissement dans le journal.

- Les dépendances de développement acceptent `phil/outbox` 0.3, la version mineure de sa branche principale et aucune
  plus ancienne, pour que le paquet s'installe seul à côté de ce paquet.

## 0.3.0-alpha - 2026-11-25

Un changement de comportement en alpha, une version mineure — avec Meilisearch ou Loupe, les entités sont
indexées par `phil/outbox-bundle` par défaut, qu'une application installe ou remplace par `index_entities:
direct`.

### Ajouté

- L'indexation par la boîte d'envoi, `index_entities: outbox` : `OutboxIndexingListener` consigne, dans la transaction
  du *flush*, chaque entité connue d'un fournisseur qui a été insérée ou mise à jour, par sa classe et son identifiant,
  et chaque document d'une entité supprimée, par son index et son identifiant, les enregistrements d'une même entité
  sous une seule clé d'ordre ; `SearchOutboxCodec` les reconstruit en `IndexEntity` et `RemoveDocument`, en sautant une
  classe qu'aucun gestionnaire d'entités n'associe plus, et `OutboxIndexer` indexe l'entité telle qu'elle est alors, ou
  retire le document, quand `phil/outbox-bundle` les relaie. Un *flush* annulé ne consigne rien ; un moteur en panne
  laisse les enregistrements au relais, qui réessaie.

### Ajouté

- `meilisearch.http_client`, `meilisearch.timeout` et `meilisearch.max_duration` : le client HTTP qui appelle
  Meilisearch, `http_client` par défaut, et la durée que peut prendre un appel, 5 et 10 secondes par défaut ;
  `MeilisearchIndex::TIMEOUT` et `MAX_DURATION`, et ses deux derniers arguments, facultatifs.

### Modifié

- Les dépendances de développement acceptent `phil/ux-kit` 0.6, la version mineure de sa branche principale et aucune
  plus ancienne, pour que le paquet s'installe seul à côté de ce paquet.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6) et de chaque
  dépendance de développement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `php-webdriver/webdriver` 1.16, …).
- `index_entities` vaut `outbox` par défaut avec Meilisearch et Loupe, et a besoin de `phil/outbox-bundle` sur la
  connexion des entités ; `direct`, l'indexation après chaque *flush*, reste une option et la valeur par défaut avec la
  table de la base ; `none` n'indexe rien. `true` est la valeur par défaut de l'adaptateur, `false` vaut `none`. Le
  bundle exige `doctrine/persistence`.
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Un index hors de la base ne reçoit plus les documents d'un *flush* dont la transaction est annulée, et ne manque plus
  ceux d'un *flush* validé pendant que le moteur était en panne : avec `index_entities: outbox`, la valeur par défaut
  pour Meilisearch et Loupe, l'index suit la base par la boîte d'envoi.

### Sécurité

- `MeilisearchIndex` appelait Meilisearch sans délai d'expiration : un serveur lent retenait un *worker* jusqu'à
  `default_socket_timeout`, 60 secondes. Chaque appel attend au plus 5 secondes un octet et dure au plus 10 secondes par
  défaut.

## 0.2.0-alpha - 2026-11-18

L'index et l'identifiant d'un document se comparent octet par octet sur MySQL et MariaDB.
Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- `SearchTable::configure()` reçoit la plateforme de la connexion comme deuxième argument, et l'écouteur de schéma la
  lui donne : sur MySQL et MariaDB, `index_name` et `document_id` de `phil_search_document` prennent le jeu de
  caractères `utf8mb4` et la collation `utf8mb4_bin`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare
  déjà les octets.

### Corrigé

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, indexer le document `post-a` remplaçait le
  document `Post-A` du même index, et retirer l'un retirait l'autre.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Document`, `Index`, `SearchQuery`, `SearchResult`, `SearchException` et `InvalidSearch` ; un filtre qui est une liste
  de valeurs, dont un document peut avoir n'importe laquelle ; les facettes, comptées par valeur dans
  `SearchResult::$facets` comme `FacetValue`, la plus fréquente d'abord, chaque facette comptée sans son propre filtre ;
  la langue d'une requête, donnée ou lue dans son filtre `locale` ; ses termes et leurs solutions de rechange ;
  `Phrase`, la façon dont les mots sont comparés.
- Les synonymes par langue : `SynonymRule`, équivalente ou à sens unique ; le port `SynonymProvider`, étiqueté
  `phil_search.synonym_provider` par autoconfiguration ; `SynonymExpander`, qui lit les règles d'une langue une seule
  fois jusqu'à la réinitialisation du conteneur et donne à chaque expression d'une requête ses solutions de rechange,
  l'expression la plus longue d'abord ; `RejectedForms` et `RejectedFormSynonyms`, les formes qu'un vocabulaire rejette
  comme synonymes à sens unique ; `SynonymAwareIndex`, pour un moteur qui garde lui-même les synonymes ;
  `SynonymStoreProvider`, le stockage de `phil/search-synonyms` ; `Search::publishSynonyms()`, aussi appelé après une
  reconstruction ; `SynonymsCommand`, `phil:search:synonyms`.
- Les filtres d'une page de résultats : `SearchRequest`, les mots, les valeurs choisies et la page lus dans une chaîne
  de requête, et les chaînes de requête qui retirent un filtre ou tous ; le composant Twig `PhilSearchFilters`, dessiné
  avec les recettes Badge, Button, Checkbox et Field de la trousse PHIL UX, qui fonctionne avec de simples liens et un
  simple formulaire, son nombre de résultats dans une région active ; `KitComponents` et `KitSubdirectoryPass` ; les
  traductions `phil_search` en anglais et en français ; le contrôleur Stimulus `filters`, qui applique une case dès
  qu'elle est cochée, suit les liens sur place, redessine les filtres et les résultats sans rechargement, rend le focus,
  annonce le nombre, et dessine les filtres précédents au retour en arrière ; son répertoire associé pour AssetMapper.
- `Search`, `SearchIndex` et `DocumentProvider` ; `Search::index()`, qui reçoit plusieurs ressources et envoie leurs
  documents en un seul appel à l'index ; `Search::addressesOf()`, `Search::removeAt()` et `Search::forget()` ; chaque
  nom d'index vérifié avant qu'un adaptateur le voie ; `SearchIndex::rebuild()`, qui garde l'index interrogeable et le
  laisse tel qu'il était quand la reconstruction échoue.
- `SearchActionSchema` : la recherche du site comme `WebSite` schema.org avec son `SearchAction`.
- `DbalSearchIndex`, dont la reconstruction est une seule transaction, dont le retrait de plusieurs documents est une
  seule instruction, dont la recherche sans mots, filtres ni facettes pagine en SQL, qui trouve un terme par n'importe
  laquelle de ses solutions de rechange, une expression d'une ligne à l'autre, et compte les facettes sur les lignes
  qu'il lit ; `SearchTable` ; `SearchSchemaListener`.
- `MeilisearchIndex`, qui ajoute des attributs filtrables à ceux qu'a l'index et ne les écrit que lorsqu'ils
  augmentent, met entre guillemets les valeurs de filtre telles quelles, filtre sur une liste avec `IN`, compte les
  facettes avec sa distribution de facettes — une requête de plus par facette dont le filtre est fixé, envoyées
  ensemble à `/multi-search` —, écrit les synonymes de l'index, et reconstruit dans `{index}__rebuild` avant l'échange ;
  `SearchFailed`.
- L'adaptateur `loupe`, avec la clé `loupe.directory` : le `LoupeIndex` de `phil/search-loupe`, nommé et enregistré
  quand ce paquet est installé ; `LOUPE_INDEX` et `LOUPE_FACTORY`.
- `PhilSearchBundle`, alias d'extension `phil_search`, clés `adapter`, `connection`, `meilisearch`, `loupe`,
  `index_entities`, `batch`, `synonyms` — `languages`, `directory`, `store`, `rejected_forms` — et
  `kit_subdirectory`.
- `IndexOnFlushListener`, qui lit la place d'une entité supprimée dans les index avant le *flush*, note ce que fera un
  *flush* par gestionnaire d'entités, indexe ensemble les entités d'un *flush* et ses retraits en un appel par index,
  dans l'ordre des changements, et l'oublie quand le *flush* échoue, que le gestionnaire d'entités est vidé ou que le
  conteneur est réinitialisé.
- `ReindexCommand`.
- Les bancs d'essai de l'index de la base, avec facettes, et de l'expanseur de synonymes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
