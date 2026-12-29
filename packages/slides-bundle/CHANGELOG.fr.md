<!-- phil-dev source-sha256=64b0444d0fea07b02bd150ca91b9c86cd2404161be378294d6522d82e00dc51d -->
<!-- phil-dev source-sha256=0 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/slides-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement prennent `phil/paged-media-bundle` 0.4, la version mineure publiée avec lui, et
  aucune plus ancienne.

## 0.1.8-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

### Sécurité

- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.7-alpha - 2026-12-22

### Retiré

- Le kit Shadcn n'est plus pris en charge : `phil/ux-kit-shadcn` quitte les dépendances de développement, les
  boutons sont dessinés et testés avec la recette `Button` de `phil/ux-kit-bundle` seule, et la feuille de style ne se
  replie plus sur les jetons du kit Shadcn.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/ujo-bundle` 0.1.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.6-alpha - 2026-12-18

### Modifié

- Le paquet s'appelle désormais `phil/slides-bundle`, comme le disent sa classe `PhilSlidesBundle` et son type
  `symfony-bundle` : son espace de noms est `Phil\SlidesBundle\`, ses ressources `@phil/slides-bundle` et ses
  contrôleurs Stimulus `phil--slides-bundle--deck` et `phil--slides-bundle--presenter`. `phil/slides` ne sort plus ;
  il n'y a pas d'alias.
- Les dépendances de développement prennent `phil/paged-media-bundle` 0.2, la version mineure publiée le 2026-12-16, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Exige `phil/markup` 0.4 et `phil/ujo` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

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
- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/paged-media` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ujo-bundle` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige `phil/paged-media` 0.1.2-alpha, qui met un délai d'expiration sur ses appels au coffre et n'accepte plus les
  versions vulnérables de ses propres dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Modifié

- Les dépendances de développement exigent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déclare obsolète
  (DEP0205).
- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `phil/markup` 0.3) et de chaque dépendance de développement (`symfony/ux-toolkit` 3.8, `twig/html-extra` 3.31).

## 0.1.0-alpha - 2026-11-18

### Ajouté

- `Slicer` : un document UJO coupé en diapositives à ses blocs séparateurs, `delimiter` et `pageBreak`, à ses titres
  jusqu'à un niveau, aux deux, ou automatiquement ; des classes `pageStyle` et des sauts de `pageNumber` par
  diapositive ; les diapositives vides écartées ; le titre de chaque diapositive ; un identifiant de présentation tiré
  de l'empreinte des blocs ; au plus 500 diapositives et 64 niveaux d'imbrication.
- Les notes de l'orateur retirées de ce que voit l'auditoire, où qu'elles soient imbriquées : les blocs `container` de
  la classe des notes, et l'air `note` de tout bloc, que `phil/markup` donne au bloc qui suit un commentaire HTML ; la
  note d'un séparateur, ou d'un titre qui ouvre une diapositive, gardée avec la diapositive qu'il ferme.
- `CommentDirectives` : une note faite seulement de directives Marp lue comme directives de sa diapositive — `_class`
  et `_paginate` pour la diapositive, `class` et `paginate` pour elle et les suivantes —, les autres listées sur la
  présentation ; une cible de fuzz, `comment-directives`.
- `Directives` : les directives globales `title`, `lang`, `class`, `paginate`, `header`, `footer`, `size` et
  `headingDivider` lues dans les métadonnées d'une source, celles qui ne sont pas gardées listées sur la présentation.
- `Deck`, `Slide` avec `showsNumber()`, `DeckSettings`, `SplitMode`, `AspectRatio`, `NotesPageSize`, et les exceptions
  `DeckRefused` et `InvalidOption` sous `SlidesException`.
- `DeckReader` : des présentations à partir d'un document, de son JSON UJO, d'une lecture de `phil/markup`, ou d'une
  source lue par `phil/markup` au niveau configuré, jusqu'à une taille.
- `SlideRenderer` : chaque diapositive, et ses notes à part, rendues par le service `Ujo` de `phil/ujo-bundle`.
- Les fonctions Twig `slides_deck`, `slides_markup`, `slides_content`, `slides_notes`, `slides_fragment_class` et
  `slides_kit`.
- Les gabarits `@PhilSlides/deck.html.twig`, `presenter.html.twig`, `presenter_page.html.twig`, `layout.html.twig`,
  `print.html.twig` et `_slide.html.twig` : une présentation lue dans l'ordre sans script, les notes seulement dans la
  vue de présentateur ; chaque bouton et lien dessiné avec la recette `Button` de la trousse PHIL UX ou de la trousse
  Shadcn, testé avec les deux.
- Les routes de présentateur de `config/routes.php`, importées par l'application quand elle les veut : la vue de
  présentateur et le PDF avec les notes, `PresenterController`, pour le rôle `presenter_role` seulement
  (`ROLE_SLIDES_PRESENTER` par défaut, 403 pour tous les autres, avant qu'aucune présentation soit cherchée), jamais
  mises en cache ; les présentations provenant des `PresentedDecks` de l'application, comme une `Presentation`, aucune
  par défaut (`NoPresentedDecks`).
- Le contrôleur Stimulus `deck` : une diapositive à la fois, les fragments un par un, le clavier, le plein écran,
  l'adresse sur la diapositive courante, une région active.
- Le contrôleur Stimulus `presenter` : la diapositive courante et ses notes, la diapositive suivante, une minuterie avec
  le temps restant.
- Chaque fenêtre d'une présentation gardée à la même position par un `BroadcastChannel`, sans serveur.
- Les feuilles de style `slides.css`, sur les jetons de PHIL UX, sinon ceux de la trousse Shadcn, avec des états `isX`
  et `hasX`, des couleurs mélangées en OKLCH, le mouvement réduit respecté et une diapositive par page imprimée, et
  `slides-print.css`.
- `DeckPrint` : le corps, la règle `@page` de `phil/paged-media` et le document d'une présentation imprimée, une page par
  diapositive, les notes sur une page en portrait sur demande ; `DeckPdf` : son PDF par `phil/paged-media-bundle`.
- La configuration `phil_slides`, avec `presenter_role`, `layout` et `kit_subdirectory` ; le niveau Markdown `all` par
  défaut, le HTML brut laissé au refus des blocs `raw` par `phil/ujo-bundle` ; la passe de compilation
  `SlidesServicesPass` ; les ressources associées pour AssetMapper.
- Les libellés en anglais et en français, dans le domaine de traduction `phil_slides`.
- La recette Flex `recipe/0.1` : le bundle, `config/packages/phil_slides.yaml` avec le rôle de présentateur, et
  `config/routes/phil_slides.yaml` avec l'importation des routes de présentateur en commentaire.
- La documentation dans `doc/` : l'installation et la trousse, la configuration, la rédaction et les notes dans des
  commentaires HTML, l'affichage d'une présentation, la vue de présentateur, ses routes et leur sécurité, l'exportation
  en PDF, les points d'extension, les tests et la référence.
- Un banc d'essai d'une présentation de deux cents diapositives coupée, lue à partir de Markdown et rendue.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
