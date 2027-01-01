<!-- phil-dev source-sha256=69487493f6eb3f6e4b5d290b5c2caf12d1b32485999cdc0f80ecb1f083301ea5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/footnotes-sidenotes` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- La documentation ne dit plus que le préfixe couvre les titres, et dit quand en donner deux : une traduction ou une
  copie qui garde les identifiants de ses blocs a le même. Elle dit aussi comment numéroter les notes d'un texte brut.
- Une longue note de marge à la fin d'un texte ne déborde plus sur ce qui suit. Un site qui a copié `notes.css` la copie
  de nouveau ; l'espace au-dessus et au-dessous d'un tel texte peut changer un peu.

## 0.2.0-alpha - 2026-12-29

### Ajouté

- `NoteLabels::spanish()`, `german()`, `italian()` et `portuguese()` : les libellés dans ces langues, que
  `NoteLabels::forLocale()` donne pour leurs locales au lieu de ceux de l'anglais.
- `NoteResolver::withRestart()` et `NoteOptions::withRestart()` donnent la même numérotation avec un autre redémarrage,
  pour une seule liste de notes à la fin d'un document numéroté par chapitre.

### Corrigé

- `NoteLabels::forLocale()` lit la langue entière de la locale : `fry`, le frison, ne reçoit plus les libellés français.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `NoteResolver` : un seul parcours d'un document UJO (Universal JSON Output) normalisé qui recueille les références
  `<sup data-footnote>`, dans chaque texte de chaque bloc quelle que soit son imbrication, et les blocs `footnote`, et
  numérote les notes dans l'ordre de leur première référence ; `Resolution`, `Note` et `NoteReference`.
- `Problem` et `ProblemKind` : une référence sans note, une note jamais référencée, un identifiant en double, une
  référence à l'intérieur d'une note, une note référencée plusieurs fois.
- `NoteOptions`, `Restart` et `Numbering` : la numérotation reprise par document, par chapitre ou par marqueur de page ;
  décimale, en chiffres romains minuscules et majuscules, en suites de symboles ; une numérotation par locale ou par
  langue.
- `Html\NotesRenderer` et `Placement` : les notes à la fin du document, à la fin de chaque section, dans la marge ou au
  pied de la page imprimée, au moyen du `HtmlRenderer` de l'appelant ; des identifiants sous un préfixe, sûrs avec
  plusieurs documents sur une page ; les références à l'intérieur d'un lien écrites sans lien.
- Une sortie accessible : une paire lien et lien de retour pour chaque référence, un lien de retour par référence d'une
  note, une région étiquetée avec `doc-endnotes`, `doc-noteref` et `doc-backlink`, le texte des notes passé par
  l'`InlineSanitizer` de `phil/ujo`, sur une ligne quelle que soit sa source.
- `NoteLabels` : le titre et les noms accessibles en anglais et en français, ou fournis par l'application.
- `Text\NotesPlainText` : les références écrites `[1]` et les notes après le texte, pour un index de recherche ou une
  vérification d'accessibilité.
- `Stylesheet`, avec `resources/css/notes.css`, des notes en marge sur les fenêtres larges et une bascule en ligne sur
  les étroites, sans script, dans les classes et les jetons de PHIL UX, et `resources/css/notes-print.css`, en CSS
  GCPM : `float: footnote`, `::footnote-call`, `::footnote-marker`, la zone `@footnote` ;
  `resources/css/notes-print-per-page.css`, le compteur de notes du moteur ; `Stylesheet::contents()`, le texte d'une
  feuille.
- `Exception\FootnotesException` et `Exception\InvalidOptions`.
- Le banc d'essai `NoteResolverBench` et la cible de fuzz `footnotes-sidenotes`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
