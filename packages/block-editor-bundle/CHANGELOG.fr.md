<!-- phil-dev source-sha256=2527aad81306a572df0af39469847adafa4adbe5aea310d58070aeb4f9c93e5e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/block-editor-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- La feuille de style lisait sept jetons que `phil/ux-css` ne déclare pas : elle gardait ses valeurs de repli, claires,
  sur une page sombre, et ignorait les couleurs du site. Elle lit ceux qui sont déclarés :
  `--phil-color-surface-raised`, `--phil-color-brand-on-quiet`, `--phil-color-brand-fill-quiet`,
  `--phil-color-info-fill-loud`, et `--phil-color-danger-on-quiet` avec ses semblables de `success` et de `warning`.

## 0.2.0-alpha - 2026-12-29

### Ajouté

- L'événement `phil-block-editor:settle`, qui écrit tout de suite ce que l'éditeur allait enregistrer.

### Corrigé

- L'événement `change` d'un bloc précède l'événement `focus` du suivant, et Retour arrière ou Supprimer ne fusionne plus
  un bloc avec celui qu'une autre personne tient.

## 0.1.5-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1 et 0.3.

## 0.1.4-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/ujo-bundle` 0.1.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-18

### Modifié

- Exige `phil/ujo` 0.2.1, pour `isBlank()`.
- Accepte `phil/ujo` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1.

### Corrigé

- `BlockEditorType` lit un document de blocs vides envoyé sans l'éditeur (un paragraphe vide, une liste d'éléments
  vides, une bascule sans rien dedans) comme une absence de valeur, `null`, comme l'éditeur lui-même l'enregistre, si
  bien que `NotBlank` le refuse aussi côté serveur ; il ne lisait ainsi qu'un document sans bloc.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.2-alpha - 2026-12-16

### Modifié

- Les dépendances de développement exigent Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des
  requêtes auxquelles les composants répondent.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/stimulus-bundle` 3.8).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation` et `symfony/security-core` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.
- Exige `phil/ujo-bundle` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-11-20

Des marques au curseur sans sélection, une marque retirée d'une sélection qui finit sur ses bords,
et des champs enrichis exposés comme zones de texte multiligne nommées.

### Ajouté

- Chaque champ enrichi modifiable est une zone de texte multiligne pour les technologies d'assistance :
  `role="textbox"`, `aria-multiline="true"` et un nom accessible, le nom de son bloc (*Texte*, *Titre 2*, *Citation*,
  *Légende*…), *Élément de liste* pour un élément de liste, et *Rangée 1, colonne 2* pour une cellule de tableau ; les
  libellés `listItem` et `cell`, en anglais et en français.
- `doc/prosemirror-trial.md`, un essai archivé : une vue ProseMirror dans chaque champ enrichi, mesurée contre les
  champs propres de l'éditeur sur 26 scénarios, avec le poids et les temps de dessin ; l'éditeur garde ses propres
  champs.
- `tests/Browser/measure.mjs` : les scénarios de l'essai, exécutés sur les champs propres de l'éditeur dans un Chrome
  sans interface par le protocole DevTools, avec deux scénarios de plus sur une marque activée ou désactivée au curseur.

### Corrigé

- Le raccourci d'une marque au curseur sans sélection s'applique maintenant à ce qui est tapé ensuite : une marque vide
  attend au curseur, et le même raccourci à l'intérieur d'une marque la coupe à cet endroit, pour que le texte tapé
  ensuite s'écrive sans elle. Auparavant, le raccourci ne faisait rien sans sélection, et à l'intérieur d'une marque il
  retirait toute la marque et déplaçait le curseur au début du champ.
- Le raccourci d'une marque sur une sélection dont les extrémités se trouvent juste à l'extérieur de l'élément de la
  marque retire la marque. Auparavant, il ajoutait une seconde marque et en laissait une vide derrière
  (`one <b>two</b><b></b> three`).

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Toolset` : les types de blocs et les outils en ligne qu'offre un champ, nommés comme `phil/ujo` les nomme, avec les
  préréglages `full` et `reduced` ; `InvalidToolset` pour un outil ou un préréglage inconnu, ou une boîte à outils sans
  paragraphes.
- `ToolsetNormalizers` : un normaliseur `phil/ujo` par boîte à outils, sur le registre des types de blocs de
  l'application, qui refuse les types de blocs que la boîte à outils exclut et déballe ses éléments en ligne.
- `DocumentReferences` : les mentions, les liens de page et les adresses de fichiers d'un document, pour le suivi des
  utilisations.
- `PhilBlockEditorBundle`, configuré sous `phil_block_editor` : `preset`, `tools`, `inline_tools`, `colors`,
  `image_uploader`, `mention_search`, `link_search`, `max_upload_bytes` et `access` ; le jeton CSRF de l'éditeur ajouté
  aux jetons sans état de FrameworkBundle, et `CsrfProtectionPass`, qui arrête le conteneur avec un message quand
  `framework.csrf_protection` est faux ; le contrôleur et la feuille de style associés pour AssetMapper.
- `BlockEditorType` et `BlockEditorTransformer` : l'éditeur comme champ de formulaire, son JSON vérifié par l'`Ujo` de
  l'application et restreint à la boîte à outils, gardé en JSON canonique ou en `Document`, un document sans blocs
  n'étant aucune valeur ; des options pour le préréglage, les outils, le mode lecture seule, le texte indicatif, la
  langue, les libellés, les couleurs, les points de terminaison et les blocs étrangers ; le nom du témoin CSRF donné à
  l'éditeur.
- Le thème de formulaire `@PhilBlockEditor/form/block_editor.html.twig`, ajouté à ceux de Twig : le champ caché,
  l'élément de l'éditeur et sa région active, et un libellé auquel l'éditeur renvoie.
- `ImageUploader`, `ImageUpload`, `UploadedImage` et `UploadRefused` : le port derrière les téléversements d'images, et
  `ImageUploadController`, qui répond comme l'attend l'outil d'image d'Editor.js.
- `ReferenceSearch` et `Suggestion` : le port derrière les menus `@` et `[[`, `InvalidSuggestion`, et
  `ReferenceSearchController`.
- `EditorRequest` et `Endpoints` : l'attribut `access`, `IS_AUTHENTICATED` par défaut, accordé par le vérificateur
  d'autorisation de l'application avant que le téléverseur ou une recherche soit appelé, chaque appel refusé sans lui,
  aucun vérifié quand il est nul ; l'en-tête propre à l'éditeur, le `Sec-Fetch-Site` du navigateur et la vérification
  CSRF sans état de Symfony du jeton `phil_block_editor` sur le téléversement, les recherches `GET` n'en portant aucun,
  et les URL des points de terminaison données à l'éditeur quand leur service est configuré et leurs routes importées ;
  les routes dans `config/routes.php`.
- Le contrôleur Stimulus `editor` : des blocs modifiés sur place et réécrits en UJO, le menu barre oblique, le bouton +,
  les poignées de glissement, le menu de bloc (transformer en, actions du type, dupliquer, déplacer, supprimer), la
  sélection de blocs, la barre d'outils en ligne (gras, italique, souligné, barré, code en ligne, lien, surlignage,
  couleur, exposant, indice), les raccourcis clavier et les marques à la Markdown, annuler et rétablir, les listes
  imbriquées, les tableaux, les bascules et les colonnes, les mentions `@` et les liens de page `[[`, les téléversements
  d'images par bouton, dépôt ou collage, le collage propre depuis Word, Google Docs et HTML, les blocs d'autres types
  gardés tels quels, le mode lecture seule, les libellés en anglais et en français, un nouveau jeton CSRF envoyé avec
  chaque téléversement. L'écriture à plusieurs : l'événement `focus`
  pour le bloc où se trouve le rédacteur, et les événements `phil-block-editor:apply`, `remove` et `lock`, par lesquels
  un contrôleur de collaboration met en place les blocs que les autres rédacteurs enregistrent, retire ceux qu'ils
  retirent, et ferme ceux qu'ils détiennent.
- Les modules purs du contrôleur — nettoyeur en ligne, lecteur de collage, modèle de document avec le placement d'un
  bloc enregistré ailleurs, outils, menus, clavier, libellés, le jeton CSRF à double soumission — et leurs tests sous
  l'exécuteur de tests de Node.
- La feuille de style `block-editor.css`, sur des propriétés personnalisées qui suivent PHIL UX ou les couleurs propres
  à la page.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
