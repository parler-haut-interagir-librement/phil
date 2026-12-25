<!-- phil-dev source-sha256=a6624da51ac7d5b896f9e9e57ee952ec08f539b8dbddad1f53ec1f557475f30c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/data-table-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_data_table.kit_subdirectory`, la classe `KitComponents` et
  `phil_data_table_kit()` disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `phil_data_table_kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Avec `phil_data_table.access` laissé à `null`, les *voters* de Symfony Security sont consultés, quel que soit l'ordre
  d'enregistrement des bundles : chaque attribut était refusé, même avec SecurityBundle. Après la mise à niveau, les
  actions et les colonnes modifiables qui nomment un attribut apparaissent à ceux à qui les *voters* l'accordent ;
  aucune option n'est à changer.
- Une ligne sélectionnée a un bord à 3:1, comme dans `phil/ux-css`, qui reste là où le système force ses couleurs : son
  fond seul était trop proche de la page pour dire la sélection (WCAG 1.4.11).
- La feuille de style lisait six jetons que `phil/ux-css` ne déclare pas, et gardait donc leur repli clair dans une page
  sombre, où une ligne sélectionnée était claire sous un texte clair. Elle lit ceux qui sont déclarés :
  `--phil-color-brand-fill-quiet` et `--phil-color-brand-on-quiet` pour une ligne sélectionnée,
  `--phil-color-neutral-border-loud`, `--phil-color-surface-raised`, `--phil-color-danger-on-quiet`, `--phil-space-sm` et
  `--phil-space-md`. Une application qui donnait une valeur à `--phil-color-accent-soft`, `--phil-color-border-strong`,
  `--phil-color-surface-muted`, `--phil-color-danger`, `--phil-space-s` ou `--phil-space-m` pour ce tableau la donne à
  ceux-ci.
- Le test navigateur mesure la ligne sélectionnée dans un seul script : les couvertures de sa page, encore en chargement
  entre deux, déplaçaient les cellules et le faisaient échouer par moments.

### Sécurité

- Refuse `phil/data-table-export` avant la 0.2.1-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/settings-bundle` 0.4, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Le bouton d'une action destructrice, et celui qui la confirme, prennent la variante `danger` du nouveau Button de
  `phil/ux-kit-bundle`, qui remplace `destructive` ; les autres confirmations prennent `primary`, qui remplace `default`.
- `DoctrineDataSource::fetch()` lit ses entités pour l'affichage seulement : un changement fait à l'une d'elles n'est
  pas enregistré. Les lignes qu'une action reçoit, par `find()`, se modifient comme avant.
- Un test tient une page de `DoctrineDataSource` à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour
  chaque ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- `Column::enum()`, `Filter::enum()` et `Choices::of()` prennent une fermeture `choiceLabel`, qui donne la clé de
  traduction de chaque cas d'une enum à valeurs au lieu de son nom.

### Modifié

- Un tri est dans le `\SortDirection` de PHP, `Ascending` ou `Descending`, déclaré sur PHP 8.5 par
  `symfony/polyfill-php86`, désormais exigé : `Sort::$direction` et `TableBuilder::sortBy()` le prennent, et
  `DoctrineDataSource` le donne à `addOrderBy()` comme le demande l'ORM 3.7 de Doctrine, au lieu de `'ASC'` ou `'DESC'`,
  que l'ORM 4.0 refuse. Remplacez `SortDirection::Asc` par `\SortDirection::Ascending` et `SortDirection::Desc` par
  `\SortDirection::Descending`.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Retiré

- `Application\Query\SortDirection`, remplacée par le `\SortDirection` de PHP.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.
- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/settings-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.2.
- Les dépendances de développement prennent `phil/data-table-export` 0.2, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/validator` en 8.2.2 et
  `symfony/ux-live-component` en 3.9.1 : les versions de sécurité de Symfony et de Symfony UX du 2026-12-16 corrigent
  les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`,
  `CVE-2026-152733`, `CVE-2026-152734` et `CVE-2026-153407` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), pour son
  durcissement des requêtes auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_data_table+intl-icu` (`table.confirm.question`, `table.pagination.range`) nomme la
  catégorie `one` à côté de son `=1` exact, comme le demandent les règles de pluriel de l'anglais et du français pour
  les nombres entiers et comme le cherche un outil de traduction ; le texte de `=1` reste, et `one` prend le singulier.
  L'intervalle d'une seule ligne se lit « Row 1 of 1 », « Ligne 1 sur 1 ».

## 0.1.3-alpha - 2026-12-01

### Corrigé

- Les libellés qui suivent un compte (`table.results`, `table.confirm.question`, `table.pagination.range`) sont des
  messages ICU du catalogue `phil_data_table+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever au
  traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme
  le demandent ses règles de pluriel. Un nombre s'imprime dans le format de la langue (`1,000,000`, `1 000 000`). Une
  application qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_data_table+intl-icu`, en ICU
  MessageFormat.

## 0.1.2-alpha - 2026-11-25

### Ajouté

- `LiveRequestsTest` : le composant à travers les requêtes de LiveComponent 3.8.1, qui ne le sert que sous son nom,
  n'en rend rien sur un 422 levé avant son action, et répond par une redirection sans `X-Live-Url`.

### Sécurité

- Exige `symfony/ux-live-component` 3.8.1 ou plus récent, qui corrige les avis du 2026-11-24 : une requête groupée sans
  action qui rendait un composant au-delà de son `#[IsGranted]`, et un composant ayant sa propre route encore atteint
  par `/_components` ; `symfony/ux-twig-component` 3.8 ou plus récent à côté.
- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déclare obsolète
  (DEP0205).
- Les dépendances de développement acceptent `phil/settings-bundle` 0.2, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`symfony/ux-live-component` 3.8.1, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/translation-contracts` 3.8) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/dom-crawler` 8.2, `symfony/stimulus-bundle` 3.8) :
  `symfony/ux-live-component` 3.8.1 corrige CVE-2026-133774 et CVE-2026-133778. La fenêtre d'une page donnée au
  paginateur commence à zéro ou plus loin et contient une ligne ou plus.

### Sécurité

- Le sceau du contexte d'une table était le HMAC sous le secret lui-même, `%kernel.secret%` par défaut, avec lequel
  d'autres bundles calculaient leurs propres empreintes. `TableGuard` dérive sa clé par HKDF-SHA256 sous
  `phil_data_table.table_guard` (`TableGuard::USAGE`). Une page ouverte avant la mise à jour demande à être rechargée.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- Une table déclarée en PHP : le port `DataTable`, `TableBuilder` et `TableDefinition` ; `Column` pour du texte, des
  nombres, des dates, des énumérations, des booléens, des liens et des blocs Twig, un bloc dessiné par une
  `Twig\BlockChain` des `cell_themes` de l'application puis du gabarit propre à la colonne (`CellBlocks`,
  `phil_data_table_cell()`) ; des libellés par clé de traduction, un tri par défaut, des tailles de page jusqu'à 500 et
  le décalage le plus éloigné à partir duquel une page commence. Une table est construite chaque fois qu'elle est
  ouverte, et une erreur dans sa déclaration apparaît au premier rendu avec `InvalidDefinition`.
- Le port `DataSource`, qui retourne une `ResultPage` à partir d'une `TableQuery` typée, avec `InMemoryDataSource` et
  `DoctrineDataSource`. L'adaptateur Doctrine ne connaît que les champs de sa liste d'autorisation, lie chaque valeur,
  échappe les jokers d'un filtre de texte, travaille sur une copie de son QueryBuilder et lit une page par
  l'`OffsetPaginator` de l'ORM et une `Window`. Les tris se terminent sur l'identifiant, pour que les lignes à égalité
  gardent leur place d'une page à l'autre. Un décalage est borné par le `maxOffset` de la table.
- `Filter` pour du texte, des énumérations, des intervalles de dates et des booléens, et `StateResolver`, qui vérifie
  chaque valeur de l'adresse contre la déclaration de la table avant qu'elle atteigne une requête.
- `TableViews` : la table disposée pour un gabarit, traduite et mise en forme pour la langue, avec `TableLinks` pour les
  adresses de ses états et les numéros de page autour de la page courante.
- Le Live Component `PhilDataTable:Table` : son état dans l'adresse par des LiveProps `url`, sous un préfixe quand une
  page contient plusieurs tables ; les autres paramètres de la page gardés dans ses liens ; chaque contrôle un simple
  lien ou un simple formulaire qui fonctionne de la même façon sans JavaScript.
- `Action` sur une ligne, sur une sélection ou les deux, qui interroge son attribut de voter sur chaque ligne à chaque
  appel et demande une confirmation sauf indication contraire, dans un `<dialog>` natif dessiné ouvert — dans la page
  sans JavaScript, modal avec, fermé par Échap, le focus revenant au bouton qui l'a demandé — ; `TableOperations` relit
  les lignes dans la source de données propre à la table, si bien qu'un identifiant hors de celle-ci ne fait rien.
  `ActionRefused` dit pourquoi une action s'est arrêtée.
- La modification en ligne par colonne avec `Editing` : le voter interrogé de nouveau, la valeur typée selon sa colonne
  et vérifiée par Symfony Validator, les conflits selon la version de la ligne ou `EditConflict`, ce qui arrête la
  modification annoncé et lié à son contrôle, et un avis dans la région active quand la ligne en cours de modification
  n'est plus sur la page.
- `TableGuard` : le jeton CSRF sans état `phil_data_table` sur chaque changement et le sceau du contexte que porte un
  simple formulaire ; `TableController` et `config/routes.php` pour les changements d'un navigateur sans JavaScript,
  avec un retour vers un chemin du site seulement ; `CsrfProtectionPass`.
- Le port `TableAccess`, répondu par Symfony Security quand il est présent et qui refuse tout attribut sinon.
- Le port `TablePreferences` pour les colonnes et la taille de page qu'un utilisateur garde : rien n'est stocké par
  défaut, `SettingsTablePreferences` quand phil/settings-bundle est présent, qui journalise un avertissement, avec la
  table et la longueur, quand des choix de plus de 2 000 caractères ne sont pas gardés.
- L'exportation d'une table qui l'offre avec `exportable()` : ses lignes filtrées et triées, page par page, dans ses
  colonnes visibles, en CSV ou en XLSX par phil/data-table-export quand il est installé ; `ExportRows`, `TableExports`,
  la route `phil_data_table_export` et `TableExportController`, qui demande le sceau, les voters et le plus grand nombre
  de lignes avant d'écrire quoi que ce soit.
- L'accessibilité : une vraie `<table>` avec sa `<caption>`, `scope`, `aria-sort`, des boutons dans ses en-têtes, le
  nombre de résultats dans une région active, la pagination comme `nav` étiquetée, Entrée et Échap dans une cellule, et
  le contrôleur Stimulus `table` qui rend le focus après un nouveau rendu.
- Les boutons dessinés avec la recette Button de la trousse PHIL UX, nommée par `phil_data_table_kit()` d'après le
  sous-répertoire du Symfony UX Toolkit ou `kit_subdirectory` (`KitComponents`, `KitSubdirectoryPass`,
  `DataTableExtension`) ; les champs des filtres donnés au Live Component sous chaque clé, pour que la saisie dans un
  filtre fixe sa valeur.
- La feuille de style `data-table.css`, sur les jetons de PHIL UX avec ses propres valeurs, sans styles en ligne : dans
  un conteneur étroit, les lignes sont empilées sous les en-têtes de `data-label`, et les rôles du gabarit en font
  toujours une table ; la boîte de dialogue d'une action et le texte visuellement masqué qui lui est propre.
- Des traductions en anglais et en français.
- La suite de navigateur sous Panther : les filtres, les colonnes, le tri, le focus et la boîte de dialogue dans
  Chrome, exécutée à part, et sautée quand son Stimulus n'est pas installé.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_data_table.yaml` sans thème de
  cellule et `config/routes/phil_data_table.yaml` avec les routes des simples formulaires et de l'exportation.
