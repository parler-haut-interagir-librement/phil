<!-- phil-dev source-sha256=f6e3d4730f8097244c8dd80626ff4ee8414dea45cba2a204492a224a38597dd1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-statement-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/legal-notices-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.2.

### Sécurité

- Exige `phil/accessibility-check` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/accessibility-statement` 0.1.6-alpha, sa dernière version de sécurité ; les versions antérieures ne
  sont plus acceptées.

## 0.3.0-alpha - 2026-12-22

### Modifié

- L'administration suit la nouvelle `Alert` de `phil/ux-kit-bundle` : un refus est en `danger`, et ni lui ni l'avis
  d'une publication, rendus avec la page, ne prennent de rôle dynamique.

### Retiré

- Le kit Shadcn du Symfony UX Toolkit n'est plus pris en charge : les gabarits sont dessinés par `phil/ux-kit-bundle`
  seul, et les dépendances de développement perdent `symfony/ux-toolkit` et `twig/html-extra`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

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
- Exige `phil/accessibility-check` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/accessibility-statement` 0.1.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/legal-notices-bundle` 0.2, la version mineure publiée le 2026-12-11,
  et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/accessibility-statement` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- La formulation `sgqri-008`, pour les organismes publics du Québec : l'engagement que leur demande le standard
  québécois sur l'accessibilité du Web, et SGQRI 008 3.0, qui exige WCAG 2.1 AA et certains critères de succès des
  WCAG 2.2.
- La page montre quand la version a été revue pour la dernière fois, d'après `reviewed_at`, à part de sa publication ;
  une date que YAML lit comme un horodatage est lue comme le moment qu'elle est, comme pour `published_at`.
- Chaque formulation sauf `wcag` renvoie à la norme qu'elle nomme (`hreflang` de sa page) ; `wcag` nomme la norme de
  la déclaration, et y renvoie, quand la déclaration en a une. Les gabarits la reçoivent sous le nom `framework`. Le
  lien suit la locale de la requête : la page française renvoie à la page française de CAN/ASC-EN 301 549
  (`hreflang="fr"`).
- `phil:accessibility-statement:review <version> [--at=…]` et `Application\StatementReviewer`, avec la source
  `doctrine` : une version gardée dans la table reçoit la date de sa revue après sa publication, maintenant ou au moment
  où la revue a été faite, gardée en UTC. Seul `reviewed_at` de son document est réécrit ; une revue antérieure à la
  publication ou à la revue déjà notée, ou encore à venir, est refusée, tout comme une version que la table ne garde
  pas (`StatementNotStored::notKept()`) ou une déclaration de la configuration (`ReviewRefused::readOnly()`), qui se
  revoit en y écrivant `reviewed_at`. Un stockage propre à l'application accepte les revues en implémentant
  `Domain\Contract\ReviewableStatements`.

### Modifié

- Les formulations `en-301-549` et `aca` nomment la norme par son édition et la cible WCAG qu'exige cette édition, puis
  la cible que vise la déclaration, qui peut être plus forte : EN 301 549 V3.2.1, l'édition citée au Journal officiel
  de l'UE, sauf si la déclaration nomme la V4.1.1 ; CAN/ASC-EN 301 549:2024, qui exige WCAG 2.1 AA. Une déclaration
  `aca` visant WCAG 2.2 ne dit plus que la norme canadienne applique WCAG 2.2.
- Une déclaration qui ne va pas avec la formulation — une cible plus faible que ce qu'exige la norme de la
  formulation, ou une norme dont la formulation ne parle pas — fait échouer la construction du conteneur quand elle
  vient de la configuration, et la page d'administration refuse de la publier (`PublicationRefused::inconsistent()`).
  Une configuration `aca` ou `en-301-549` visant WCAG 2.0, ou le niveau A, échoue désormais : visez WCAG 2.1 AA ou
  plus, ou choisissez `wcag`.
- Le brouillon de la page d'administration laisse de côté la revue de la version qu'il copie : la version suivante
  n'est pas encore revue.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/accessibility-statement` 0.1.2-alpha, qui vérifie l'adresse d'un contact de rétroaction avec
  `phil/email-address` ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_accessibility_statement+intl-icu` (`content.occurrences`,
  `feedback.response_days`, `preparation.pages`) nomme la catégorie `one` à côté de son `=1` exact, comme le demandent
  les règles de pluriel de l'anglais et du français pour les nombres entiers et comme le cherche un outil de
  traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`content.occurrences`, `feedback.response_days`, `preparation.pages`) sont des
  messages ICU du catalogue `phil_accessibility_statement+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait
  plus lever au traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au
  singulier, comme le demandent ses règles de pluriel. Un nombre s'imprime dans le format de la langue (`1,000,000`,
  `1 000 000`). Une application qui redéfinit l'une de ces clés la déplace dans son propre catalogue
  `phil_accessibility_statement+intl-icu`, en ICU MessageFormat.

### Sécurité

- Exige `phil/accessibility-statement` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `symfony/translation-contracts` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `symfony/service-contracts` 3.8, …). Les dates de publication
  sont lues par le fournisseur de types de la connexion, comme le demande DBAL 4.6, au lieu du `Type::getType()`
  statique.
- Les dépendances de développement exigent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `PhilAccessibilityStatementBundle` et sa configuration `phil_accessibility_statement` : la source des versions, la
  connexion, l'horloge, la langue par défaut, le libellé, la mise en page, l'âge du cache, la route de rétroaction, le
  formulaire de rétroaction de `phil/forms-bundle`, le sous-répertoire des recettes de la trousse, la page
  d'administration, la déclaration lue et vérifiée à la construction du conteneur — les dates YAML sans guillemets
  relues comme des moments —, et l'audit.
- `Domain\Contract\StatementRepository` — `latest()`, `find()`, `publications()`, `writable()`, `add()` — et
  `StatementNotStored` ; `Infrastructure\Config\ConfiguredStatements`, la déclaration de la configuration, en lecture
  seule, aucune publiée tant que la configuration n'en contient aucune ;
  `Infrastructure\Doctrine\DbalStatements`, les versions dans la table `phil_accessibility_statement`, insérées une
  seule fois, listées par numéro et par moment sans lire les documents, la configuration une version tant que la table
  n'en contient aucune de son numéro, une ligne la plus récente qui ne se lit plus ne laissant aucune version en vigueur
  et un avertissement avec son numéro dans le journal, le moment de chaque publication écrit et relu en UTC ;
  `StatementTables` et `StatementSchemaListener`, la table ajoutée au schéma de l'ORM.
- `Infrastructure\Http\StatementController` et `config/routes.php` : la version en vigueur à `/accessibility` et
  `/accessibilite`, chaque version à `/accessibility/v{n}` et `/accessibilite/v{n}`, 404 quand il n'y en a aucune,
  `Cache-Control` tiré de `cache_max_age`.
- Les gabarits `layout.html.twig`, `statement.html.twig`, `_versions.html.twig` et les libellés `wcag`, `en-301-549` et
  `aca`, dessinés avec les recettes `Card`, `Badge`, `Table` et `Button` de la trousse PHIL UX ou de la trousse Shadcn
  installée par le Symfony UX Toolkit, ne passant que les propriétés que partagent les deux trousses et n'écrivant aucun
  mot qui leur soit propre, nommés par `KitComponents` d'après le sous-répertoire du Toolkit (`KitSubdirectoryPass`) ou
  `kit_subdirectory` : l'engagement,
  l'état et la recommandation du W3C, le contenu non accessible par motif avec ses occurrences, ses solutions de rechange
  et ses dates de correction, les solutions de rechange, les canaux de rétroaction avec la route d'un formulaire, la
  procédure d'application, la préparation et les versions dans un tableau ; un bouton vers le formulaire de
  `feedback_form` ou vers `feedback_route` ; les traductions en anglais et en français, les titres des critères de
  succès compris,
  les titres français étant ceux de la traduction autorisée du W3C lue dans `phil/accessibility-statement`.
- `Infrastructure\Twig\StatementExtension` : `phil_accessibility_statement_link()`, un lien de pied de page traduit et
  échappé avec des attributs simples seulement, `phil_accessibility_statement_path()`, `phil_accessibility_kit()` et le
  filtre `phil_accessibility_text`.
- `Infrastructure\LegalNotices\StatementFooterLink` : la déclaration parmi les liens légaux de
  `phil/legal-notices-bundle`.
- `Infrastructure\Audit\ReportDirectory` : le dernier audit comme répertoire de rapports JSON de
  `phil/accessibility-check`, daté par le plus récent, au plus 1 000 rapports de 5 Mio vérifiés avant d'être lus ;
  `audit.source` pour une `AuditSource` de l'application.
- `Application\StatementRegenerator` et `NothingToRegenerate` : la version suivante tirée de la version en vigueur et du
  dernier audit, affichée ou publiée.
- `Application\StatementPublisher` et `PublicationRefused` : le brouillon de la version suivante — tiré du dernier
  audit, ou la version en vigueur renumérotée et datée de maintenant, en UTC — et sa publication à partir d'un
  document, refusée à moins qu'il se lise et porte le numéro suivant.
- `Infrastructure\Http\StatementAdminController`, `config/admin_routes.php` et `admin.html.twig` : la page
  d'administration, derrière le rôle `admin.role` et un jeton CSRF, dessinée avec les recettes `Alert`, `Field`,
  `Textarea`, `Button`, `Table` et `Badge` ; les versions, le brouillon, le motif d'un refus ; avec la source `config`,
  la version suivante à y écrire.
- `Infrastructure\Console\RegenerateCommand`, `phil:accessibility-statement:generate` : publie la version suivante, ou
  l'affiche avec `--dry-run` et avec la source `config`, sous forme de résumé ou en JSON.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_accessibility_statement.yaml` avec la
  première version en commentaire, pour que rien ne soit publié tant que l'application ne l'écrit pas, et
  `config/routes/phil_accessibility_statement.yaml` avec la page.
