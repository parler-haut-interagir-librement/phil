<!-- phil-dev source-sha256=237d53b1a0e210ed5d7d7276fd43407e65e311b4ee04e90bd6f0244a9bcbd903 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/import-wizard` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Sécurité

- Refuse `phil/spreadsheet` avant la 0.3.1-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- `CsvWriter` met aussi une apostrophe devant une cellule qui commence par un saut de ligne ou par un `＝`, `＋`, `－` ou
  `＠` pleine largeur, que certains tableurs lisent comme les signes ASCII (OWASP, injection CSV) ; `CsvReader` la retire
  quand le fichier revient.
- `Importer` comparait les références de chaque ligne à tout le lot en attente : avec un grand `batchSize`, la durée d'une
  importation grandissait comme le carré de ses lignes. Chaque référence est maintenant cherchée directement.

### Modifié

- Les dépendances de développement prennent `phil/spreadsheet` 0.3, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

## 0.3.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/spreadsheet` 0.2, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-11

Les ajouts ci-dessous changent les constructeurs et l'empreinte.

### Ajouté

- `Column::$missing` : les cellules qui disent que la valeur de cette colonne est inconnue, `ND` pour une quantité
  alors qu'un code de collection garde `ND`. Une cellule marquée inconnue est laissée hors des valeurs, pour qu'une mise
  à jour garde la valeur de l'enregistrement, et nommée dans `PlannedRow::$unknown` et `PreviewLine::$unknown` ; dans
  une colonne obligatoire, elle est refusée avec `Reason::Unknown`. `Column::read()` lit une cellule, vide ou inconnue
  comprise, et `Column::isUnknown()` reconnaît une marque.
- `Pivot`, gardé dans `ImportProfile::$pivot`, et `PivotedRowSource` : un fichier d'une ligne par livre et d'une
  colonne par dépôt et par champ, `Québec_stock`, `Lévis_reserved`, lu comme une ligne par livre et par dépôt, quel que
  soit l'ordre des colonnes. Un fichier déjà d'une ligne par groupe, un fichier de lignes refusées, est lu tel quel.
- `Total`, gardé dans `ImportProfile::$total`, et `ImportPlan::$total`, un `TotalCheck` : la ligne de total d'un
  bordereau n'est ni écrite ni refusée, et son nombre est comparé à la somme de la colonne sur les lignes écrites —
  `difference()`, `matches()`. Une deuxième ligne de total est refusée avec `Reason::SecondTotal`.
- `SpreadsheetRowSource` : une feuille d'un classeur XLSX ou ODS lue par `phil/spreadsheet`, suggéré et exigé en
  développement seulement, dans les mêmes `SourceLimits` qu'un fichier CSV.
- `StackedRowSource` et `SourceFile` : jusqu'à 32 fichiers lus comme un seul, leurs en-têtes réunis, chaque fichier
  donnant à ses lignes les cellules qu'il déclare, le dépôt d'un fichier de stock.
- `RowOrigin` dans `SourceRow::$origin`, `PlannedRow::$origin`, `RowRejection::$origin` et `PreviewLine::$origin` :
  le fichier, la ligne et le groupe d'où vient une ligne d'une source combinée. Le fichier des lignes refusées l'écrit
  dans `import_line`.

### Modifié

- L'empreinte d'un plan couvre les colonnes inconnues et l'origine de chaque ligne, l'origine de chaque refus et la
  vérification du total : un plan prévisualisé avec la 0.2 et écrit avec cette version est refusé comme changé, pour
  le prévisualiser de nouveau.
- `ImportProfile::toArray()` écrit `pivot` et `total`, null quand le profil n'en a pas, et `Column::toArray()` écrit
  `missing`. Un profil écrit par la 0.2 se relit pareil.

- `doc/extension-points.md` dit comment le *handler* d'une importation se garde d'un message traité deux fois : un
  `redeliver_timeout` au-dessus de la plus longue importation, un verrou de `symfony/lock` nommé d'après l'importation,
  et une marque des importations faites.
- `doc/extension-points.md` explique comment confier une longue importation à un *worker* Messenger : un message par
  importation, les messages qu'une cible met en file pour ses enregistrements distribués par lots par
  `BatchDispatcher`, et plusieurs *workers* sur un transport à eux plutôt que `messenger:consume --concurrency`.

## 0.2.0-alpha - 2026-12-08

### Sécurité

- `CsvRowSource` ne garde plus les enregistrements d'un fichier : il lit le texte une fois pour le refuser avant qu'une
  ligne soit planifiée, puis `rows()` relit les enregistrements un à la fois, par le nouveau `CsvReader::read()`. Un
  texte de 4 Mio de cellules courtes n'atteint plus 137 Mio.
- `SourceLimits` borne les cellules du fichier entier, `maxCells`, 500 000 par défaut, l'en-tête et les lignes vides
  comptés : un fichier au-delà est refusé en entier avec `SourceRefused`.
- Une cellule `email` est lue par `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de PHP, comme dans les autres
  paquets PHIL : les lettres de toute écriture avant le @ sont toujours lues, et un domaine dans une autre écriture,
  `andré@exemple.québec`, l'est maintenant aussi ; une partie entre guillemets avant le @ et une adresse IP comme
  domaine, que le filtre laissait passer, sont refusées. Exige `phil/email-address` 0.1.

### Modifié

- L'empreinte d'un plan couvre les changements de ses mises à jour, pour qu'un enregistrement modifié depuis l'aperçu
  rende le plan différent : un plan prévisualisé avec une version antérieure est refusé une fois avec `PlanChanged`,
  puis prévisualisé de nouveau.
- Les valeurs par défaut de `SourceLimits` sont 8 Mio, 20 000 lignes après l'en-tête, 256 cellules par ligne et 500 000
  cellules, au lieu de 20 Mio, 100 000 lignes et 256 cellules par ligne, pour que l'essai à blanc d'un fichier aux
  valeurs par défaut culmine à environ 80 Mio sur PHP 8.5. `doc/formats.md` donne la mémoire mesurée et la façon de les
  resserrer ou de les élargir ; une application qui lit des fichiers plus gros passe ses propres limites.

### Ajouté

- L'essai à blanc montre ce qui a changé depuis le dernier fichier. `ImportPlan::$newColumns` liste, comme `NewColumn`,
  les en-têtes que la correspondance rejouée ne nomme pas — une colonne que le fournisseur a ajoutée —, chacun avec la
  colonne devinée pour lui ou null quand il est ignoré, et ses trois premières cellules distinctes non vides ;
  `ImportPlan::$goneHeaders` liste les en-têtes que nomme la correspondance rejouée et qui manquent au fichier, lus par
  le nouveau `ColumnMapping::absentFrom()`.
- `Contract\CurrentValues`, un port facultatif de la recherche : une cible qui l'implémente donne les valeurs des
  enregistrements que le fichier met à jour, demandées par tranches de 500 clés, et chaque mise à jour porte ses
  `FieldChange` — la colonne, la valeur avant et après, en texte — dans `PlannedRow::$changes` et
  `PreviewLine::$changes` ; `ImportPlan::unchanged()` compte les mises à jour qui ne changent rien.
- `doc/question-files.md` : les conventions que partagent les fichiers CSV des questions des jeux-questionnaires et des
  sondages — une ligne par question par `question_id`, son type, des listes séparées par `|`, des choix par position ou
  `value = label`, la vérification de chaque ligne dans l'essai à blanc, les bornes de chaque profil —, et les profils
  des paquets qui les possèdent.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `ImportProfile`, `Column`, `ColumnType` et `Reference` : les colonnes d'un type importable — texte, entier, décimal
  gardé en texte, oui ou non en anglais et en français, date `YYYY-MM-DD`, courriel en minuscules —, obligatoires,
  longueur, choix et références, la clé naturelle d'une ou de plusieurs colonnes obligatoires, les règles qui portent
  sur une ligne ; sérialisés en tableau ou en JSON et relus, en refusant champ par champ des données de mauvaise forme,
  le JSON dans la limite de 1 Mio et de 16 niveaux.
- `ColumnMapping` : la correspondance des en-têtes, devinée d'après le nom, l'en-tête et les alias de chaque colonne,
  sans égard à la casse, aux accents et à la ponctuation, ajustée en-tête par en-tête et gardée dans le profil pour être
  rejouée au fichier suivant.
- `CsvRowSource`, `CsvReader`, `CsvDialect` et `SourceLimits` : le CSV lu comme l'écrit la RFC 4180, le séparateur
  détecté, UTF-8 ou Windows-1252 ou ISO-8859-1, l'indicateur d'ordre des octets écarté, chaque enregistrement avec sa
  ligne physique ; 20 Mio, 100 000 lignes et 256 cellules par ligne par défaut, un fichier au-delà ou avec un guillemet
  resté ouvert refusé en entier.
- `ImportPlanner` et `ImportPlan` : l'essai à blanc — créer, mettre à jour ou refuser, ligne par ligne, par clé
  naturelle —, chaque cellule refusée avec sa `Reason`, les clés en double, les références résolues dans le fichier,
  plus haut ou plus bas, ou par la recherche par tranches de 500, les cycles et les références à des lignes refusées
  refusés, les lignes ordonnées parents d'abord ; `preview()` dans l'ordre du fichier et une empreinte du plan.
- `Importer`, `Batch` et `ImportResult` : le plan écrit par la cible par lots de 500 par défaut, jamais une ligne et la
  ligne à laquelle elle renvoie dans un même lot, une ligne dont l'enregistrement du fichier a été refusé jamais écrite,
  un plan qui diffère de celui prévisualisé refusé avec `PlanChanged`.
- `RejectedRowsFile`, `TemplateFile` et `CsvWriter` : les lignes refusées comme fichier CSV avec leur ligne et leurs
  erreurs, à corriger et à importer de nouveau ; le modèle d'un profil réduit à l'en-tête ; les cellules qu'un tableur
  exécuterait comme formules écrites après une apostrophe, retirée à la relecture.
- `LmsProfiles` : les formats CSV des personnes, de leurs inscriptions aux cours et de l'arbre des unités
  organisationnelles, avec leurs en-têtes anglais et français.
- `DateOrder` et les ports `ImportTarget`, `KeyLookup`, `RowSource` et `RowRule`.
- La cible de fuzz du lecteur CSV et de l'essai à blanc, et le banc d'essai de la lecture, de la planification et de
  l'écriture.
- La documentation dans `doc/` : l'installation, les profils, les formats, l'essai à blanc, les points d'extension, les
  tests et la référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
