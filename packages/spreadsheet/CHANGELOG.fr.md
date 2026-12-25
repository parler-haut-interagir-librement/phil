<!-- phil-dev source-sha256=253251d62686d3ad85d07fa1a52262eec9a0891ca9ec0d85e862309b0330692d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/spreadsheet` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- La protection des formules garde aussi comme texte une cellule qui commence par un saut de ligne ou par un `＝`, `＋`,
  `－` ou `＠` pleine largeur, que certains tableurs lisent comme les signes ASCII : elle allait sans apostrophe dans un
  fichier CSV (OWASP, injection CSV).

## 0.3.0-alpha - 2026-12-18

Trois nouvelles limites de lecture, avec leurs défauts, refusent des
fichiers que les lecteurs lisaient, et le lecteur CSV découpe lui-même les enregistrements.

### Sécurité

- Une ligne d'une feuille ODS est bornée par `ReadLimits::$maxRowBytes`, 64 Mio par défaut : le texte d'une cellule est
  pesé contre ce qui reste à sa ligne avant de grandir, une suite d'espaces à sa longueur avant d'être faite. Quelques
  octets de `<text:s text:c="32767"/>` valaient 32 767 espaces : un contenu d'un mégaoctet pouvait demander des
  gigaoctets dans une seule cellule. Une cellule répétée compte chaque fois ; les valeurs et les textes en ligne d'une
  ligne XLSX comptent aussi.
- Le lecteur CSV découpe lui-même un enregistrement, par `CsvRecords`, et en dépense les octets et en compte les champs
  à mesure qu'il les lit : un enregistrement au-delà de `maxRowBytes` ou de `maxColumns` est refusé avant de remplir la
  mémoire. `fgetcsv()` construisait d'abord tous les champs de l'enregistrement : une ligne de 256 Mio de séparateurs
  faisait des centaines de millions de chaînes avant que la limite de colonnes soit vérifiée. Les enregistrements sont
  ceux que lit `fgetcsv()`, champs entre guillemets sur plusieurs lignes compris.
- Les formats de nombre et les formats de cellule d'un classeur XLSX sont bornés ensemble par `ReadLimits::$maxStyles`,
  100 000 par défaut, et un format de nombre de plus de 1 024 octets est refusé ; chaque format est classé une seule
  fois. Chaque format de cellule classait de nouveau son format : un long format employé par tous les styles occupait
  le processus.
- Les textes partagés d'un classeur XLSX sont pesés fragment par fragment à la lecture, contre ce qui reste à
  `maxSharedStringsBytes` : un texte était rassemblé en entier avant d'être pesé.
- Ce qu'une lecture garde d'un classeur XLSX, ses feuilles, les relations dont elle a besoin et ses noms, est borné par
  `ReadLimits::$maxMetadataBytes`, 32 Mio par défaut ; les feuilles et les relations gardées ne dépassent pas les
  entrées de l'archive, et la référence d'un nom est pesée à la lecture. Elles étaient gardées sans borne.

### Ajouté

- `ReadLimits::$maxRowBytes`, `$maxStyles` et `$maxMetadataBytes`.

### Modifié

- `rows()`, `sheetNames()` et `mergedCells()` de `XlsxReader` ne lisent plus les noms du classeur et ne gardent plus
  les relations dont elles n'ont pas besoin : un nom qui donne une feuille que le classeur n'a pas ne fait plus refuser
  que `definedNames()`.
- Un champ CSV qui n'est pas en UTF-8 après un `\r` est refusé : `fgetcsv()` en retirait un octet, selon la locale.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Les blocs de cellules fusionnées d'une feuille et les noms d'un classeur XLSX, chacun gardé en mémoire une fois lu,
  sont bornés par `ReadLimits::$maxMergedBlocks` et `$maxDefinedNames`, 100 000 chacun par défaut : un classeur forgé
  dans les autres limites pouvait demander des gigaoctets. Les blocs fusionnés comptent toujours aussi dans `maxCells`.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `CellType::Time` et `Cell::time()` : une heure du jour sans jour, comme une heure limite de livraison. XLSX l'écrit
  comme la fraction d'une journée formatée `hh:mm:ss`, ODS comme une cellule d'heure, CSV comme `15:00:00` ; le lecteur
  XLSX lit ainsi un nombre sous un format qui montre une heure et pas de jour — `0.625` vaut 15 h, `0` minuit — et le
  lecteur ODS une cellule d'heure de moins d'une journée.
- Les cellules fusionnées en XLSX : `CellRange`, un rectangle de cellules lu ou écrit comme `A2:A4` ;
  `Sheet::$mergedCells`, écrites après les lignes d'une feuille XLSX, une cellule seule ou deux blocs qui se
  chevauchent refusés ; `XlsxReader::mergedCells()`, les blocs d'une feuille, comptés dans `maxCells`.
- Les noms définis en XLSX : `XlsxReader::definedNames()` donne un `DefinedNames` de `DefinedName`, chacun avec la
  feuille à laquelle il appartient ; `DefinedNames::find()` cherche un nom depuis une feuille comme un tableur, le nom
  propre à la feuille d'abord, puis celui du classeur ; `DefinedName::range()` et `referencedSheet()` donnent les
  cellules qu'il désigne.
- La cible de fuzzing `spreadsheet-references`, sur les références des plages et des noms.

### Modifié

- Un nombre sous un format d'heure sans jour, intégré ou déclaré, est une heure du jour, et non plus une date et heure
  au 1899-12-30 ; seul le format intégré 22 est une date et heure.
- Un nombre sous un format de durée écoulée comme `[h]:mm`, ou l'intégré 46, est un nombre de jours, et non plus une
  date.
- Une cellule d'heure ODS de moins d'une journée est une heure du jour, et non plus le texte qu'elle montre ; une plus
  longue reste son texte.
- La partie des styles XLSX a un septième style, pour les heures du jour.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- Le modèle d'un classeur : `Cell` et `CellType` — texte, nombre, booléen, date, date et heure, vide — énoncé par le
  code et jamais deviné, `Cell::from()` typant une valeur PHP par son seul type PHP ; `Column` avec son code, son
  libellé et sa largeur ; `Sheet` avec un nom que permet un tableur et `Sheet::nameFrom()` ; `Workbook` de feuilles aux
  noms distincts.
- `WriteOptions` : la ligne d'en-tête par libellés, par codes ou aucune (`Headings`), la plage de lignes écrites
  (`RowRange`), dont les lignes après la dernière ne sont jamais lues, et la protection des formules, active par défaut.
- `CsvWriter` et `CsvDialect` : la RFC 4180 écrite ligne par ligne dans le flux, la marque d'ordre des octets UTF-8, le
  dialecte au point-virgule, les dates ISO, `TRUE` et `FALSE`, et une apostrophe devant un texte qui commence par `=`,
  `+`, `-`, `@`, une tabulation ou un retour de chariot.
- `XlsxWriter` : un classeur Office Open XML d'une feuille ou de plusieurs, écrit par morceaux dans des fichiers
  temporaires et compressé avec ext-zip ; des chaînes en ligne avec les échappements `_xHHHH_`, des nombres et des
  booléens typés, les dates en numéros de série à partir du 1900-03-01 formatés `yyyy-mm-dd` ou
  `yyyy-mm-dd hh:mm:ss`, le préfixe apostrophe sur un texte qui s'exécuterait comme une formule, une ligne d'en-tête en
  gras et figée, les largeurs de colonnes, les limites du format — le nombre maximal de lignes abaissé sur demande —,
  et les mêmes octets pour le même classeur.
- `OdsWriter` : un tableur OpenDocument, version 1.3, écrit de la même façon, son `mimetype` en premier et stocké sans
  compression ; les cellules de chaîne en paragraphes avec leurs tabulations et leurs espaces gardées, les cellules
  décimales, booléennes et de date, une ligne d'en-tête en gras, les largeurs de colonnes.
- `CsvReader` : les enregistrements UTF-8 lus comme des textes, la marque d'ordre des octets sautée, un enregistrement
  qui n'est pas en UTF-8 refusé.
- `XlsxReader` : les lignes d'un classeur du schéma transitionnel ou strict, lues nœud par nœud dans l'archive ; les
  textes partagés et en ligne sans leurs séquences phonétiques, les nombres, les booléens, les erreurs, les valeurs
  qu'ont enregistrées les formules, et les nombres sous un format de date lus comme des dates dans le système 1900 ou
  1904, à la milliseconde.
- `OdsReader` : les lignes d'un tableur ou d'un modèle ; les cellules de chaîne, décimales, de pourcentage, monétaires,
  de date, booléennes et d'heure, les paragraphes joints par des sauts de ligne, les annotations et les dessins écartés,
  et les lignes et les cellules répétées lues sans remplir la mémoire.
- `ReadLimits` et les défenses des lecteurs : la taille du fichier, les entrées d'une archive, les octets de chaque
  partie comptés à mesure qu'ils sont décompressés, les lignes, les colonnes, les cellules et la mémoire des textes
  partagés bornées ; les entrées hors de la racine de l'archive, les cibles au-dessus d'elle, les déclarations de type
  de document et les parties chiffrées refusées ; aucun réseau, aucun avertissement levé, rien d'extrait sur le disque.
- `Spreadsheets` et `Format` : le rédacteur ou le lecteur d'un format, d'une extension, d'un nom de fichier ou d'un
  type de média, avec les limites, le dialecte CSV et le répertoire temporaire donnés ; `writeFile()`.
- Les contrats `SpreadsheetWriter` et `SpreadsheetReader`, et `InvalidSpreadsheet`, `WriteFailed` et `ReadRefused`
  sous `SpreadsheetException`.
- Les cibles de fuzz `spreadsheet-csv`, `spreadsheet-xlsx-sheet` et `spreadsheet-ods-content`, le banc d'essai
  `SpreadsheetBench` de 100 000 lignes, et la documentation dans `doc/` : l'installation, l'écriture, la lecture, la
  sécurité, les points d'extension, les tests et la référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
