<!-- phil-dev source-sha256=6cc04a4f811706444878a558125289a91bf776e42eac3ea28afec70fe7219517 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-product-template-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.3-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.2.2-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, listez les lignes que l'ancienne collation avait confondues, puis
exécutez la migration que le prochain `doctrine:migrations:diff` écrit, qui amène les codes, les identifiants des
groupes et les UGS à `utf8mb4_bin` et garde chaque ligne. Cette version corrective la demande comme le ferait une
mineure. Voir [Mise à niveau vers la 0.2.2](doc/fr/installation.md#mise-à-niveau-vers-la-022). Sur PostgreSQL et SQLite,
il n'y a rien à exécuter.

### Sécurité

- **Migration.** Sur MariaDB, le motif `naq001`, le gabarit `UNISEX` ou le membre `naq001-m` n'est plus trouvé pour
  `NAQ001`, `unisex` ou `NAQ001-M` : `BinaryKeysListener` donne aux codes, aux identifiants des groupes et aux UGS des
  quatre tables la collation `utf8mb4_bin`, sur MySQL aussi.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Demande `phil/commerce-catalog-bundle` 0.4, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB,
  l'exemplaire communautaire de `Ann` était pris pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Corrigé

- Les tables peuvent être créées sur MySQL, qui refusait la valeur par défaut de la colonne JSON `print_layout` (erreur
  1101) : `DesignJsonDefaultListener` l'y laisse de côté. MariaDB, PostgreSQL et SQLite la gardent.

### Modifié

- `doctrine/dbal` est demandé par son nom : les écouteurs lisent la plateforme de la connexion.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.2.1-alpha - 2026-12-26

### Sécurité

- Une cellule CSV qui commence par un saut de ligne, ou par l'un des signes `=`, `+`, `-` et `@` en pleine largeur,
  que certains tableurs lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait
  s'exécuter comme une formule.

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Exige au moins `phil/commerce-catalog-bundle` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures,
  qui acceptent un `phil/redirects-bundle` dont l'export CSV pouvait exécuter une cellule comme une formule, ne sont
  plus acceptées.

## 0.2.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-catalog-bundle` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.5-alpha - 2026-12-16

### Modifié

- Exige `phil/commerce-catalog-bundle` 0.2, `phil/ddd-bundle` 0.4 et `phil/money` 0.2, les versions mineures publiées le
  2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/commerce-catalog-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Modifié

- `DirectoryImageStore`, et avec lui `DirectoryProductionStore`, écrit par `symfony/filesystem`, désormais exigé : le
  fichier temporaire prend son mode, puis remplace l'image, un lien symbolique à sa place compris. Un échec est la même
  `RuntimeException`, qui porte l'`IOException` de Symfony.

### Sécurité

- Le fichier temporaire d'une image était créé avec le mode par défaut du processus, si bien qu'un autre compte pouvait
  lire ses octets avant qu'ils prennent le mode configuré : il est créé lisible par son propriétaire seulement.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-catalog-bundle` 0.1.4-alpha, qui n'accepte plus les versions de `phil/commerce-bundle`
  antérieures à son correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-catalog-bundle` 0.1.3-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8) et de chaque dépendance de développement
  (`doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2,
  `symfony/event-dispatcher-contracts` 3.8).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le même soir.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `ProductTemplate` et `ProductDesign` : des modèles et des motifs stockés avec leurs définitions en JSON versionné,
  la sorte et la catégorie de taxe des produits d'un modèle, les options de chacun, et la mise en page d'impression d'un
  motif.
- `TemplateOption` : une option du noyau du commerce avec une condition sur les valeurs des axes, gardée comme tableau
  de scalaires et relue par les constructeurs du noyau ; une option de montant est refusée, choisie sur une ligne de
  commande, jamais dans un modèle ; chaque code une seule fois par propriétaire.
- `ProductGroup` et `GroupMember` : les produits d'un motif sur un modèle comme un seul groupe, chaque membre par son
  UGS avec ses valeurs, sa version linguistique, son état et ses maquettes ; retirés, jamais supprimés.
- `CatalogGeneration` : les produits d'un plan créés, mis à jour, restaurés et retirés dans le catalogue, chaque
  vérification avant le premier changement ; une UGS d'un autre groupe, un produit du catalogue hors de tout groupe, un
  changement de sorte ou de devise refusés. `GenerationReport`, par UGS.
- `ProductGroups` et `GroupPage` : la page d'un groupe dans une langue, un sélecteur par axe avec les valeurs vendues,
  et l'UGS des valeurs choisies.
- `TemplateOptions` : les `SellableOptions` du noyau pour le type configuré, les options du modèle puis celles du
  motif, celle d'un motif remplaçant celle d'un modèle de même code, chacune gardée quand sa condition correspond aux
  valeurs du produit ; les suppléments dans une autre devise refusés.
- `Mockups` et le port `ImageStore` : des maquettes composées par `phil/print-compositor` pour chaque membre actif et
  chaque face, nommées par un condensé de leur contenu, composées une fois par exécution et seulement quand elles
  manquent ; `DirectoryImageStore`, chemins vérifiés, écrites en entier.
- `PrintElement`, `DiceSlot` et `PrintElementKind` : la mise en page d'impression d'un motif — images fixes, le texte
  d'une option de texte dans sa police et son rectangle imposés, l'image du choix fait, un objet par dé d'un tirage —,
  chacun avec une condition sur les valeurs des axes et sur les choix de la ligne, et une encre ; gardée en JSON dans
  `print_layout`, relue vérifiée, au plus 64 éléments.
- `DiceCode` : les résultats de dés lus dans un tirage, en nombres ou un caractère par dé, et écrits un caractère par
  dé, `1` à `9` puis `A` à `K`.
- `PrintProduction` : les fichiers d'impression d'une commande composés par `phil/print-compositor`, un par zone et par
  encre, nommés par leur contenu et composés seulement quand ils manquent, et son ordre de production écrit en JSON et
  en CSV ; les unités imprimées de façon identique regroupées ; une commande non passée ou avec des tirages à faire
  refusée avant que quoi que ce soit soit écrit. `ProductionOrder`, `ProductionLine` et `PrintFile` ; les cellules CSV
  qu'un tableur lirait comme une formule échappées.
- `ProducePrintFiles`, qui ne porte que le numéro de la commande, son *handler* `ProducePrintFilesHandler`, qui retente
  les tirages encore à faire et un stockage qui ne peut pas écrire et rien d'autre, et `ProduceOnPurchase`, qui le
  distribue sur `OrderPurchased`.
- Les ports `ProductionStore` et `PrintFonts` ; `DirectoryProductionStore`, lisible par son propriétaire seulement, et
  `ConfiguredFonts` ; `DirectoryImageStore` reçoit les modes de ses répertoires et de ses fichiers.
- Le contrôleur Stimulus `variant-selector` : un produit d'un groupe choisi par un sélecteur par axe, les valeurs que
  le groupe ne vend pas avec les autres désactivées, son UGS et ses maquettes affichées, sans attribut `style` ; servi
  par AssetMapper.
- `TemplateRefused`, avec ses fabriques, et `isRetryable()` pour une commande dont les tirages ne sont pas encore faits.
- `ProductTemplateRepository`, `ProductDesignRepository`, `ProductGroupRepository` et leurs adaptateurs Doctrine, sur
  `phil_commerce_product_template`, `phil_commerce_product_design`, `phil_commerce_product_group` et
  `phil_commerce_product_group_member`.
- `PhilCommerceProductTemplateBundle`, qui refuse de se charger sans le noyau et le catalogue, avec les clés
  `sellable_type`, `default_locale`, `images_directory`, `mockups` et `production`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, ses valeurs par défaut n'exigeant aucun fichier de
  configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
