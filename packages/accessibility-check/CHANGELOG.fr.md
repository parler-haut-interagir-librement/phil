<!-- phil-dev source-sha256=5edf372bfca47f0a53e01168ed3f6b77610e5a46d9fae6dd645d11e6901b3743 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-check` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement prennent `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus
  ancienne.
- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Les messages et l'extrait d'un constat ne citent plus ce qui peut être propre à une personne dans une adresse : la
  requête, les informations d'utilisateur, ce qui suit `mailto:` ou un autre schéma sans hôte, et les segments du chemin
  qui ne se lisent pas comme des mots s'écrivent `…`. Un lien de désabonnement sans texte passait en entier dans le
  rapport, son JSON et ses messages traduits.

## 0.1.3-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Refuse `symfony/validator` et `symfony/workflow` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/validator` `CVE-2026-151738` (élevé) ;
  `symfony/workflow` `CVE-2026-151742`.

## 0.1.2-alpha - 2026-11-25

### Ajouté

- `table-header-levels`, dans `DefaultRules::all()` après `table-headers` : un avertissement du critère 1.3.1 pour une
  cellule d'en-tête — un `th`, ou une cellule de rôle `columnheader` ou `rowheader` — avec un `colspan` ou un `rowspan`
  supérieur à 1, ou un `rowspan` de 0, `table-header-levels.merged`, et pour un `thead` de plus d'une rangée de cellules
  d'en-tête, `table-header-levels.rows`, dans les six langues des messages.

## 0.1.1-alpha - 2026-11-24

### Ajouté

- `tab-name`, dans `DefaultRules::all()` après `button-name` : un élément de rôle `tab` a un nom accessible, sinon une
  erreur du critère 4.1.2, `tab-name.empty`, dans les six langues des messages.
- Le catalogue des règles liste les critères de succès ajoutés par les WCAG 2.2 qui sont laissés aux tests dans un
  navigateur : 2.4.11, 2.5.7, 2.5.8, 3.2.6, 3.3.7 et 3.3.8.

### Modifié

- Exige la dernière version mineure de chaque dépendance (`symfony/translation-contracts` 3.8) et de chaque dépendance
  de développement (`symfony/event-dispatcher-contracts` 3.8).

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `AccessibilityChecker` : `checkHtml()` vérifie une page entière ou un fragment de HTML, `checkUjo()` un document UJO
  (Universal JSON Output), avec les règles que garde la politique, dans l'ordre où elles ont été données ;
  `DefaultRules::all()` quand aucune ne l'est ; deux règles d'un même identifiant refusées (`InvalidPolicy`).
- `Html\HtmlTarget` : le HTML analysé par `Dom\HTMLDocument`, refusé avant l'analyse quand il dépasse `maxBytes` ou
  n'est pas en UTF-8, ses éléments indexés une seule fois sans récursion, dans l'ordre du document, par nom et par
  identifiant, refusé quand il est imbriqué plus profondément que `maxDepth` ou compte plus de `maxElements` éléments ;
  une page entière distinguée d'un fragment ; la ligne, le chemin d'élément et la balise ouvrante d'un élément ; sa
  langue, s'il est masqué, son style en ligne, son rôle, son nom accessible.
- `Ujo\UjoTarget` et `UjoReader` : les blocs d'un document dans l'ordre du document, les blocs imbriqués après leur
  parent, normalisés ou non, avec leur pointeur et leur langue tirée de l'air `language` ; chaque texte des données qui
  contient du HTML analysé à part et situé dans son bloc et son champ, sauf les champs simples de `Ujo\PlainFields` ;
  les blocs comptés contre `maxElements`, l'imbrication contre `maxDepth`.
- Des règles, chacune une classe avec un identifiant, le critère de succès des WCAG 2.2 qu'elle teste et une gravité :
  `image-alt`, `heading-order`, `heading-h1`, `empty-heading`, `link-name`, `button-name`, `link-text`,
  `color-contrast`, `table-headers`, `html-lang`, `lang-change`, `frame-title`, `video-captions`, `duplicate-id`,
  `svg-name` ; `Contract\Rule`, `HtmlRule` et `UjoRule`, et `Rule\FragmentRule` pour une règle qui lit les deux.
- `Colour\Colour` et `ColourParser` : les couleurs du CSS — hexadécimal, `rgb()`, `hsl()`, `oklch()`, les couleurs
  nommées de CSS Color 4, `transparent`, l'opacité —, superposées, avec la luminance relative et le rapport de contraste
  des WCAG ; `var()` et `color-mix()` distingués par `isUnresolved()` et signalés par `color-contrast` comme une
  remarque, `color-contrast.unresolved`.
- `Language\LanguageTag` : les étiquettes de langue bien formées de BCP 47.
- `Rule\FileName` : un texte de remplacement qui est un nom de fichier, celui de l'image elle-même compris, lu dans le
  dernier segment de son adresse par l'analyseur d'URL WHATWG de PHP, comme le lit un navigateur : relative ou absolue,
  une barre oblique inverse prise pour une barre oblique, la requête, le fragment et les informations d'utilisateur
  laissés de côté, les échappements décodés.
- `Policy` : les limites, `HeadingPolicy`, `ContrastLevel`, l'avant-plan et l'arrière-plan par défaut, les couleurs des
  jetons de l'apparence, la langue d'un contenu, les textes de lien génériques par langue — anglais, français, espagnol,
  allemand, italien, portugais —, les règles désactivées ou dotées d'une autre gravité, la langue des messages.
- `Report` : le `RuleResult` de chaque règle et les `Finding` — règle, `SuccessCriterion`, `Severity`, `Message`,
  `Location` —, filtrés par gravité et par règle, traduits, sérialisables en JSON.
- `SuccessCriterion` : les 86 critères de succès des WCAG 2.2 avec leur titre, leur `ConformanceLevel` et leur page du
  W3C.
- `Translation\Messages` : les messages des règles en anglais, en français, en espagnol, en allemand, en italien et en
  portugais pour `symfony/translation`, dans le domaine `phil_accessibility_check`, une langue lue avec ses replis, le
  traducteur du vérificateur et du rapport remplaçable par celui de l'application.
- `Validator\AccessibleContent` et `AccessibleContentValidator` : une contrainte `symfony/validator` sur du HTML ou un
  `Document` UJO, chaque constat de gravité égale ou supérieure à `minSeverity` une violation, `INACCESSIBLE_ERROR`, un
  contenu refusé une seule violation, `REFUSED_ERROR`.
- `Workflow\PublicationGuard` et `Contract\SubjectContent` : une garde de `symfony/workflow` qui bloque une transition,
  comme `workflow.phil_content.guard.publish`, quand le contenu de son sujet a un constat de gravité égale ou supérieure
  à `blockAt`, avec le rapport dans les paramètres du bloqueur, ou est refusé.
- `Console\CheckCommand` : `phil:accessibility:check`, un fichier ou le HTML donné en argument, en HTML ou en UJO, en
  texte ou en JSON, en échec à partir d'une gravité minimale ; jamais une adresse.
- `AccessibilityCheckException`, implémentée par `InvalidPolicy`, `LimitExceeded` et `InvalidContent`.
- La cible de fuzz `html-checker` et le banc d'essai d'un document de 50 pages.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
