<!-- phil-dev source-sha256=52212bf81bd5635001dd006cb9371c635233d69753e5173f1d33afa74008b6e2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/braille-export` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Corrigé

- Un accent écrit comme un caractère à part après la lettre (forme Unicode NFD) se perdait dans le braille, ou était
  refusé par un traducteur strict. `e` suivi de U+0301 donne maintenant le braille de `é`, en français et en anglais.

### Modifié

- Exige `symfony/polyfill-intl-normalizer`, qui compose les lettres accentuées là où `ext-intl` manque.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Le modèle de document : `Document` avec sa langue et son titre, `Heading`, `Paragraph`, `ListBlock` et `ListItem`,
  `Table`, `PageBreak`, `SectionBreak` et `PrintPage`, chacun un `Contract\Block`.
- `UjoReader` : un document UJO (Universal JSON Output) de `phil/ujo` lu comme un document, les titres, les
  paragraphes, les listes, les tableaux et les sauts de page gardés, tout autre bloc lu comme son texte brut.
- Le port `Contract\Translator` : un lot de textes vers le braille Unicode, par langue et par `Contraction`.
- `UncontractedTranslator` : le français intégral, tel que l'écrit le Code braille français uniformisé, et l'anglais,
  tel que l'écrit le Unified English Braille, en PHP : les lettres, les lettres accentuées, les majuscules et les mots
  en majuscules, les nombres, la ponctuation courante ; les lettres ramenées à leur base ; un mode strict qui refuse un
  caractère sans braille.
- `ChainTranslator` : le premier de plusieurs traducteurs qui prend en charge la langue et la contraction.
- `Braille` : les cellules de points, la vérification et la longueur du braille Unicode.
- `BrailleExporter` et `PageFormat` : des pages braille de 40 cellules sur 25 lignes par défaut, des paragraphes, des
  titres de trois sortes gardés avec leur ligne suivante, des listes en retrait par niveau, des tableaux linéarisés,
  des mots coupés après leur propre trait d'union ou avec un trait ajouté, jamais après une cellule d'annonce, les
  numéros de page braille, les numéros de page imprimée et leurs lignes, les sections, les volumes, le recto verso, une
  borne sur les pages ; un lot par document envoyé au traducteur, sa réponse vérifiée.
- `Book`, `Volume`, `Section` et `Page` : le livre mis en page.
- `BrfWriter` : le braille ASCII nord-américain, les cellules à huit points refusées.
- `PefWriter` et `PefMetadata` : PEF 2008-1 avec ses volumes, ses sections, ses pages et ses rangées et ses métadonnées
  Dublin Core, un identifiant dérivé du contenu en l'absence d'identifiant.
- `UnicodeWriter` : les pages en braille Unicode, pour un aperçu.
- Les exceptions, chacune une `BrailleExportException` : `UnsupportedTranslation`, `UntranslatableCharacter`,
  `InvalidBraille`, `DocumentTooLong`, `UnrepresentableCell` ; `TranslationFailed` pour les traducteurs.
- La cible de fuzz de la mise en page, et le banc d'essai d'un export.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
