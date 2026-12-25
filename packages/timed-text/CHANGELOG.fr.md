<!-- phil-dev source-sha256=7df4f0edf57c6fa20242bf8b45ce9b30efbca34ea380965d0766c5968f9f9173 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/timed-text` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Les lignes d'un document WebVTT ou SRT étaient toutes découpées avant qu'une limite sur leur contenu s'applique : 2 Mo
  de sauts de ligne prenaient près de 50 Mo de mémoire. `Limits` gagne `maxLines`, 1 000 000 par défaut, compté avant que
  le document soit découpé ; au-delà, le lecteur lève `LimitExceeded` (audit P-47).

## 0.1.3-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-20

Un fichier WebVTT qui contient plus de 100 000 notes, 1 000 régions ou 1 000 blocs de style est
refusé dès que son budget est épuisé. Une version corrective et non mineure : aucun fichier de sous-titres écrit pour un
lecteur n'en contient autant.

### Ajouté

- `maxNotes`, `maxRegions` et `maxStyles` sur `Limits`, les blocs `NOTE`, les régions et les blocs `STYLE` d'un
  document WebVTT : 100 000, 1 000 et 1 000 par défaut. `WebVtt\WebVttReader` lance `Exception\LimitExceeded` au premier
  bloc au-delà de son budget, avant de le lire, dans `read()` comme dans `inspect()`.
- Les germes `many-notes.vtt` et `many-regions.vtt` de la cible de fuzz `webvtt`, qui lit sous des budgets serrés de
  notes, de régions et de blocs de style.

### Modifié

- Une région est comparée aux régions au-dessus d'elle par son identifiant en temps constant, au lieu d'une par une.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- Le modèle : `Track` de `Cue` avec son en-tête, ses `Region`, ses styles et ses `Note` ancrées à un instant ; `Cue`
  avec son début et sa fin en millisecondes entières, son texte de réplique WebVTT, son identifiant et ses
  `CueSettings` ; chaque valeur immuable et refusant ce qui briserait un bloc WebVTT.
- La modification en millisecondes entières : `Track::shifted()`, `mergedWith()`, `splitAt()` avec ou sans
  réajustement, `sorted()`, `at()` et `between()` ; `Cue::shifted()`, `splitAt()` et `mergedWith()`.
- `Timecode` : WebVTT, SRT, horloge, durée ISO 8601 et secondes JSON, lus et écrits, jusqu'à 9999 heures.
- `CueText` : le texte brut, l'intervenant et les voix d'une réplique ; le texte de réplique tiré de texte brut ou de
  texte SRT ; le texte SRT ; le HTML échappé par construction, avec seulement `b`, `i`, `u`, `ruby`, `rt`, `span` et
  `br`.
- `WebVtt\WebVttReader` et `WebVtt\WebVttWriter` : l'en-tête, les régions, les blocs `STYLE` gardés ou écartés par
  `StylePolicy`, les commentaires `NOTE` à leur place, les identifiants, les minutages, les réglages et le balisage,
  avec des allers-retours qui les gardent.
- `Srt\SrtReader` et `Srt\SrtWriter` : les répliques numérotées, les variantes qu'écrivent les éditeurs, `<b>`, `<i>`
  et `<u>`.
- `Podcast\JsonTranscriptReader` et `Podcast\JsonTranscriptWriter` : les transcriptions JSON de Podcasting 2.0, les
  intervenants comme voix de chaque réplique.
- `Html\HtmlTranscriptReader` et `Html\HtmlTranscriptWriter` : les transcriptions HTML faites de `<cite>`, `<time>` et
  `<p>`, lues avec l'analyseur HTML5 de PHP et écrites échappées par construction.
- `Chapter`, `ChapterLocation` et `ChapterList` ; `Podcast\JsonChapterReader` et `Podcast\JsonChapterWriter` pour les
  chapitres JSON de Podcasting 2.0, les liens et les images lus par `phil/url` ; `WebVtt\WebVttChapterReader` et
  `WebVtt\WebVttChapterWriter` pour les chapitres WebVTT.
- `TranscriptFormat` et `ChapterFormat` : les formats par type de média, avec leur lecteur et leur rédacteur.
- Une lecture stricte qui refuse un document à son premier problème, avec sa ligne, et `inspect()`, qui lit ce qu'elle
  peut et retourne une `Inspection` avec chaque `Issue`.
- `Limits` : les octets d'un document, ses répliques, le texte d'une réplique et les problèmes énumérés, refusés
  au-delà avec `Exception\LimitExceeded`.
- Les contrats `Contract\TrackReader`, `Contract\TrackWriter`, `Contract\ChapterReader` et `Contract\ChapterWriter`, et
  `Exception\TimedTextException` au-dessus de chaque exception.
- Des cibles de fuzz pour chaque analyseur et pour `CueText`, et des bancs d'essai sur une transcription de trois
  heures.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
