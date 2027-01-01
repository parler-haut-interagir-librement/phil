<!-- phil-dev source-sha256=f74ff40aa0f956c35fb8a2038b3bc030d36c17d9fea1df6f2cbaeeedc61d408a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/email-templates-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

### Ajouté

- `locale_fallbacks` : les locales essayées après celle qui est demandée et sa langue, avant la locale par défaut, pour
  qu'un courriel qui manque en `fr` parte en `fr_CA` plutôt qu'en anglais. Voir
  [Quel gabarit est envoyé](doc/fr/sites-and-versions.md#quel-gabarit-est-envoyé).
- `allow_localhost`, éteint par défaut : une variable `url` et l'adresse d'un bouton peuvent nommer `localhost` ou un
  nom sous `.localhost`, pour le développement et les tests. `VariableSchema::validate()` le prend, en dernier et
  facultatif.

### Modifié

- Les dépendances de développement acceptent `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- Une page ouverte sur un brouillon dont les changements ont été abandonnés depuis n'enregistre plus par-dessus le
  brouillon suivant : abandonner les changements donne au brouillon une révision jamais employée, alors qu'il reprenait
  celle de la version publiée, dans le magasin de contenus comme dans celui en mémoire. Un `TemplateStore` de
  l'application fait de même.
- Un enregistrement et un abandon des changements comparent la révision que la base contient une fois la racine
  verrouillée, et non celle lue plus tôt dans la requête : deux enregistrements simultanés à partir de la même révision
  ne passent plus tous les deux sur MySQL.
- Un `Email` qui contient déjà les images d'un gabarit rendu auparavant est refusé par `EmailComposer`, avec
  `RenderingFailed`, au lieu d'être envoyé avec les images des deux.
- Une cellule de tableau marquée `hidden` ou `data-text="skip"` est omise de la partie en texte brut, comme tout autre
  élément : son texte ressortait.
- La partie en texte brut garde les lignes vides d'un bloc `pre`, et le retrait de sa première ligne au début d'un
  courriel : plusieurs lignes vides n'en faisaient plus qu'une.
- Un courriel demandé par `SendTemplatedEmail`, pour lequel le `DeliveryResolver` ne trouve rien, laisse une entrée de
  niveau `notice` au journal, avec son gabarit et sa référence : il était abandonné sans un mot, même quand le worker
  était seulement plus rapide que la transaction.

### Sécurité

- **Rupture.** Dans un corps en Markdown, une valeur est échappée comme du Markdown en plus du HTML : un nom donné par
  un visiteur pouvait ajouter un lien ou une image à un courriel. Un gabarit qui écrivait `<{{ url }}>`, ou du Markdown
  dans une variable ou une expression, l'écrit plutôt dans sa source : voir [Markdown](doc/fr/sandbox.md#markdown).
- **Rupture.** Depuis un site, les gabarits que tous les sites partagent demandent `admin.shared_role`, en plus de
  `admin.role` : l'administrateur d'un seul site pouvait changer les courriels de tous les autres. Sans lui, personne ne
  les ouvre de là ; nommer un rôle pour les garder. Rien ne change pour une application d'un seul site, sans `site` ni
  locataire.
- Un gabarit ne peut plus épuiser la mémoire du serveur avec `format`, `split`, `replace`, `join`, `number_format` ou un
  texte doublé encore et encore : ce qu'une source calcule est borné pendant le rendu, et non plus mesuré une fois
  celui-ci fini. Voir [les limites](doc/fr/sandbox.md#les-limites).
- Exige `phil/content-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.4.1-alpha - 2026-12-29

### Sécurité

- Exige `phil/content-bundle` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- L'identification de l'expéditeur des courriels commerciaux, comme le demande la loi canadienne anti-pourriel :
  `commercial.templates` les nomme, `commercial.sender` dit qui les envoie pour une application d'un seul site,
  `commercial.sites` pour chacun de plusieurs sites, avec un nom, une adresse postale et un moyen de contact. La mise en
  page par défaut les montre ; un site sans le sien n'envoie rien : `render()` lance `SenderNotIdentified`.
  `commercial.sender` avec plusieurs sites est refusé. Voir [Les courriels commerciaux](doc/fr/rendering.md#les-courriels-commerciaux).
- Les mises en page reçoivent `sender`, nul pour un courriel qui n'est pas commercial.

### Modifié

- Exige `phil/content-bundle` 0.5.2-alpha ; les versions antérieures ne sont plus acceptées.
- La recette Flex de cette version est `recipe/0.4`, avec l'expéditeur des courriels commerciaux en commentaire ;
  `recipe/0.1` reste telle que publiée.

### Sécurité

- La marque d'un composant se reconnaît par une comparaison de son nonce en temps constant.
- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Refuse `phil/tenancy-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les dépendances de développement prennent `phil/audit-bundle` 0.4 et `phil/tenancy-bundle` 0.3, les versions mineures
  publiées le 2026-12-18, et aucune plus ancienne.
- L'administration suit les nouveaux `Button` et `Alert` de `phil/ux-kit-bundle` : le bouton de remise à zéro et
  les refus sont en `danger` ; le message d'un changement effectué est une alerte rendue avec la page, sans région
  `role="status"` autour.
- Un test tient la liste des modèles à son nombre de requêtes, trois par élément au plus. Les dépendances de
  développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Retiré

- Le kit Shadcn n'est plus pris en charge ni testé : l'administration est dessinée par les seules recettes de
  `phil/ux-kit-bundle`. Les dépendances de développement laissent `symfony/ux-toolkit` et `twig/html-extra`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`. `CVE-2026-156288` touchait les gabarits que ce paquet rend dans un bac à sable : le résultat d'un
  opérateur, comme `[objet] + []`, affichait un objet dont la politique ne permet pas `__toString()`.
- Exige `phil/content-bundle` 0.5.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.4-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/routing` et
  `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution quand
  l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et
  `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/content-bundle` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-16

### Modifié

- Exige `phil/markup` 0.4 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/audit-bundle` 0.3, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `symfony/mime` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mime` `CVE-2026-149604` (élevé),
  `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608`.
- Exige `phil/content-bundle` 0.4.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/content-bundle` 0.4.1-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- `SendTemplatedEmailHandler` gère un transport Mailer qui dépasse la limite de son propre `rate_limiter` : il lève une
  `RecoverableMessageHandlingException` dont le délai est celui du limiteur, aussi quand le propre *handler* de Mailer
  pour `SendEmailMessage`, laissé sans routage, l'a enveloppée, pour que Messenger envoie de nouveau le courriel une
  fois que le limiteur le permet.
  Voir [Envoyer depuis un message](doc/fr/rendering.md#envoyer-depuis-un-message).

### Modifié

- `InMemoryTemplateStore` sans horloge date une publication par l'horloge globale de `symfony/clock`, `Clock::get()`, en
  UTC, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `symfony/clock` 8.2.

### Sécurité

- Exige `phil/content-bundle` 0.4, la version mineure publiée le 2026-12-01 : 0.3.0-alpha, qui signait les liens
  d'aperçu sous le secret lui-même et acceptait un `twig/twig` vulnérable jusqu'à 0.3.1-alpha, n'est plus acceptée.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Domain\ValueObject\TemplateKey`, `Site` — un site ou la portée partagée —, `Locale` — `fr-CA` lu comme `fr_CA`, sa
  langue —, `TemplateDefinition` — objet, préentête, corps HTML ou Markdown, partie en texte brut, schéma des variables,
  segments, images intégrées, chaque limite vérifiée et chaque raison énumérée —, `TemplateDraft` — version, révision,
  état, version envoyée — et `TemplateVersion`, une version publiée ; `BodyFormat`, `TemplateOrigin`,
  `PublicationState` ; les exceptions `InvalidTemplate`, `InvalidVariables`, `UnknownTemplate`, `VersionConflict` et
  `RenderingFailed`, toutes des `EmailTemplatesException` ; les événements `TemplateSaved`, `TemplatePublished`,
  `TemplateDraftDiscarded` et `TemplateReset`, identifiants seulement.
- `Domain\Schema\VariableSchema`, `Variable` et `VariableType` : des emplacements nommés de neuf types — texte, entier,
  nombre, booléen, date, adresse `http(s)` lue par `phil/url`, adresse courriel lue par `phil/email-address`, liste,
  objet —, obligatoires ou non, avec des valeurs par défaut et des valeurs d'exemple vérifiées selon leur type, une
  description et des limites ; au plus 100 variables, imbriquées sur 3 niveaux ; les valeurs vérifiées et normalisées,
  chaque violation nommée par son chemin et jamais par sa valeur.
- `Application\TemplateResolver` : locale par locale — celle demandée, sa langue, la locale par défaut —, la version que
  le site a publiée, la version partagée, puis le fichier par défaut, jamais un brouillon envoyé ; le brouillon d'un
  aperçu ; une version publiée par son numéro.
- `Infrastructure\Twig\SandboxedEngine` : chaque source dans le `Sandbox` de Twig, strict, dans un environnement à lui,
  avec la liste d'autorisation de `SandboxRules` et les filtres Intl quand ils sont installés ; variables strictes ; un
  corps échappé comme HTML, l'objet, le préentête et le texte brut comme texte ; un corps Markdown lu par `phil/markup`
  et purifié, ses composants gardés entiers ; `check()` — syntaxe, politique, boucles imbriquées sur deux niveaux au
  plus, variables que le schéma ne déclare pas — ; un plafond de sortie ; les gabarits compilés mis en cache selon le
  hachage de leur source ; `reset()` entre les requêtes. Les filtres et fonctions des extensions de l'application
  étiquetées `phil_email_templates.sandbox_extension` une fois énumérés ; avec `twig/html-extra` 3.31.1 ou plus récent,
  dont `html_cva()` s'en tient à la liste d'autorisation des propriétés du bac à sable.
- `Infrastructure\Twig\EmailComponents` : `button()`, `table()`, `image()`, `panel`, `footer` et `segment()`, dessinés
  avec des tableaux et des styles en ligne, qui écrivent du texte dans l'objet, le préentête et la partie en texte brut ;
  adresses vérifiées, chaque texte échappé.
- `Application\Rendering\EmailRenderer` : produire le rendu sans envoyer, les valeurs vérifiées selon le schéma, la mise
  en page de la maison, les styles mis en ligne, la partie en texte brut écrite par `HtmlToText` à moins que le gabarit
  écrive la sienne, les images intégrées ; `RenderedEmail` avec `isClippedByGmail()` et `htmlForBrowser()` ;
  `RenderOptions`, `RenderContext`, `RenderedParts`, `EmbeddedImage` et `Theme`, les couleurs claires et sombres et la
  police, vérifiées.
- `templates/email/layout.html.twig`, la mise en page de la maison dans le Twig de l'application : préentête caché,
  marque, une colonne de 600 pixels, `color-scheme` et un thème sombre par `prefers-color-scheme` ; `TwigLayout` ;
  `CssInlinerStyles` sur `twig/cssinliner-extra`, `NoStyleInliner` sans lui ; `DirectoryEmbedLoader` pour les images
  PNG, JPEG et GIF d'un répertoire ; `MarkupMarkdown`.
- `Application\EmailComposer` : un `Email` de Symfony Mailer prêt à envoyer, ses images jointes en ligne, l'expéditeur
  configuré quand il n'en a pas. `Infrastructure\Messenger\SendTemplatedEmail`, identifiants seulement, et son *handler*
  par le `DeliveryResolver` de l'application et Mailer ; `Application\Delivery`.
- `Application\EmailTemplates` et `TemplateValidator` : enregistrer le brouillon après les vérifications — compilation,
  politique, variables déclarées, chaque variante rendue avec les valeurs d'exemple —, un enregistrement sur une
  révision périmée refusé ; publier après les vérifications de nouveau ; revenir en arrière en copiant une version
  publiée dans le brouillon ; abandonner les changements pour revenir à la version publiée ; réinitialiser en mettant la
  locale hors ligne, brouillon et versions gardés ; la version courante, le brouillon, l'historique des versions publiées
  et le catalogue d'un site — origine de ce qui est envoyé, version envoyée, état du brouillon du site — ; seulement les
  clés qu'un fichier par défaut déclare ; l'auteur un identifiant ou personne ; les événements distribués par PSR-14.
- `Infrastructure\Yaml\YamlDefaultTemplates` : un fichier YAML par clé et locale, les répertoires de l'application avant
  ceux du bundle ; les gabarits par défaut `confirmation`, `ticket` et `cancellation` en anglais et en français.
- `Infrastructure\Content\ContentTemplateStore`, le magasin par défaut : les gabarits comme contenus de
  `phil/content-bundle`, une racine par gabarit, portée et locale (`EmailTemplateContent`, son site, sa clé et sa locale
  uniques et en `utf8mb4_bin` sur MySQL et MariaDB par `TemplateKeysCollation`) et ses lignes par étape et version
  (`EmailTemplateDimension`, `TemplateCapable` et `WorkflowCapable`, le gabarit dans ses valeurs de champs par
  `TemplatePayload`) ; les écritures par `ContentManager` et son flux de travail, un enregistrement verrouillant la
  racine ; le mappage et la racine ajoutés en tête de `doctrine` et de `phil_content` quand DoctrineBundle et
  PhilContentBundle sont activés ; les locales celles de `phil_content.locales`. `InMemoryTemplateStore`, avec les mêmes
  règles, ses publications datées par l'horloge.
- `Application\Contract\SiteScope`, `FixedSiteScope` et `TenancySiteScope`, le locataire actif de
  `phil/tenancy-bundle` ; `AuditTemplateChanges`, chaque changement dans la piste de `phil/audit-bundle`.
- `Application\Contract\PreviewRenderer`, `SamplePreviews` et `PreviewVariant` : chaque variante — aucun segment,
  chaque segment, tous — avec ses valeurs d'exemple.
- `Infrastructure\Http\AdminController` et `config/routes_admin.php` : la liste des gabarits d'un site ou de la portée
  partagée avec l'état de chaque brouillon, la page d'un gabarit — formulaire du brouillon, enregistrer, publier,
  revenir en arrière, abandonner, mettre hors ligne, versions publiées, aperçu du brouillon —, le cadre d'une variante,
  telle qu'envoyée, comme brouillon ou à une version, dans un `<iframe sandbox>` servi avec une politique qui n'exécute
  aucun script ; un rôle configurable, le jeton CSRF sans état `phil_email_templates_admin` ; des pages dessinées par les
  recettes de la trousse PHIL UX ou de la trousse Shadcn, en anglais et en français ; `KitComponents`,
  `AdminExtension`, `KitSubdirectoryPass`, `CsrfProtectionPass`.
- `phil:email-templates:list`, avec l'état de chaque brouillon, `phil:email-templates:check` et
  `phil:email-templates:render`, avec `--draft` et `--template-version`.
- `PhilEmailTemplatesBundle` et sa configuration `phil_email_templates`, `store: content` et `entity_manager` ; la
  recette Flex.
- La cible de fuzz `render` et ses germes nommés ; le banc d'essai `RenderBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec la copie des gabarits gardés dans une
  table de versions vers les contenus ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
