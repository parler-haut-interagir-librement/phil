<!-- phil-dev source-sha256=9c8427f6f486fc13ccc29a88d5145fef79b19750f85a8a98acf366cdd83da7c4 -->
# Référence

## `Phil\ImportWizard\Profile`

| Type | Rôle |
|---|---|
| `ImportProfile` | Un type importable : colonnes, clé naturelle, règles, correspondance, pivot, total ; `withMapping()`, `toJson()`, `fromJson()`. |
| `Column` | Une colonne : nom, type, obligatoire, en-tête, alias, longueur, choix, référence, marques d'inconnu ; `read()` et `parse()` lisent une cellule, `isUnknown()`. |
| `ColumnType` | `Text`, `Integer`, `Decimal`, `Boolean`, `Date`, `Email` ; `parse()`, `text()`. |
| `Reference` | Le type dont une colonne contient la clé naturelle. |
| `ColumnMapping` | Quel en-tête remplit quelle colonne ; `guess()`, `completedFor()`, `with()`, `without()`, `resolve()`. |
| `Pivot` | Les groupes et les champs d'un fichier d'une colonne par groupe et par champ ; `apply()`. |
| `Total` | La colonne de nombres entiers que déclare une ligne de total, et le libellé de cette ligne. |
| `HeaderName` | Interne : un en-tête normalisé pour la comparaison. |
| `ProfileData` | Interne : les champs typés d'un profil sérialisé. |

## `Phil\ImportWizard\Csv`

| Type | Rôle |
|---|---|
| `CsvRowSource` | Les lignes d'un texte ou d'un fichier CSV, lues dans des limites, l'en-tête d'abord. |
| `CsvReader` | Le lecteur de la RFC 4180, chaque enregistrement avec sa ligne physique. |
| `CsvDialect` | Délimiteur, guillemet, encodage, marque d'ordre des octets, protection des formules ; `detect()`. |
| `CsvWriter` | Écrit des lignes en CSV, formules protégées. |

## `Phil\ImportWizard\Source`

| Type | Rôle |
|---|---|
| `SourceRow` | Un enregistrement : sa ligne physique, ses cellules, s'il est mal formé, son origine ; `isBlank()`. |
| `SourceLimits` | Les octets, les lignes et les cellules que peut avoir un fichier. |
| `RowOrigin` | D'où vient une ligne d'une source combinée : ligne, fichier, groupe ; `describe()`. |
| `StackedRowSource` | Plusieurs fichiers lus comme un seul, leurs en-têtes réunis. |
| `SourceFile` | Un fichier d'une source empilée : nom, lignes, les cellules que reçoit chaque ligne. |
| `PivotedRowSource` | Une source d'une colonne par groupe et par champ, lue comme une ligne par groupe. |

## `Phil\ImportWizard\Spreadsheet`

| Type | Rôle |
|---|---|
| `SpreadsheetRowSource` | Une feuille d'un classeur XLSX ou ODS, lue par `phil/spreadsheet`, un paquet suggéré ; `xlsx()`. |

## `Phil\ImportWizard\Plan`

| Type | Rôle |
|---|---|
| `ImportPlanner` | L'essai à blanc : planifie une source avec un profil et une recherche. |
| `ImportPlan` | Les lignes à écrire dans l'ordre, les refus, la correspondance, les en-têtes nouveaux et disparus, le total, l'empreinte ; `preview()`, `unchanged()`, `describe()`. |
| `PlannedRow` | Une ligne à écrire : ligne, action, clé, valeurs, `dependsOn`, cellules, changements, colonnes inconnues, origine ; `has()`, `value()`. |
| `TotalCheck` | Le total qu'annonce un fichier contre la somme des lignes écrites ; `difference()`, `matches()`. |
| `FieldChange` | Un champ que change une mise à jour : colonne, avant, après, en texte. |
| `NewColumn` | Un en-tête que la correspondance rejouée ne nomme pas : en-tête, position, colonne devinée, premières valeurs. |
| `RowRejection` | Une ligne refusée : ligne, cellules, erreurs, origine. |
| `TotalRows` | Interne : les lignes de total d'un essai à blanc. |
| `CellError` | Pourquoi une cellule ou une ligne est refusée : colonne, raison, détail, ligne liée ; `message()`. |
| `Reason` | Les codes des refus ; `message()`. |
| `RowAction` | `Create`, `Update`, `Refuse`. |
| `PreviewLine` | Une ligne de l'aperçu : ligne, action, erreurs, changements, colonnes inconnues, origine. |
| `NaturalKey` | Les valeurs qui identifient un enregistrement, en texte ; `toString()`, `equals()`. |
| `Planning` | Interne : l'état de travail d'un essai à blanc. |

## `Phil\ImportWizard\Import`

| Type | Rôle |
|---|---|
| `Importer` | Écrit un plan par sa cible, par lots, l'empreinte vérifiée. |
| `Batch` | Des lignes écrites ensemble : type, numéro, lignes ; `creates()`, `updates()`. |
| `ImportResult` | Les enregistrements créés et mis à jour, les lots, chaque refus. |

## `Phil\ImportWizard\Output`

| Type | Rôle |
|---|---|
| `RejectedRowsFile` | Les lignes refusées sous forme d'un fichier CSV à corriger puis à importer de nouveau. |
| `TemplateFile` | Le gabarit d'un profil réduit à ses en-têtes, et son nom de fichier. |

## `Phil\ImportWizard\Lms`

| Type | Rôle |
|---|---|
| `LmsProfiles` | Les profils des personnes, des inscriptions et des unités organisationnelles ; `all()`. |

## `Phil\ImportWizard\Rule`

| Type | Rôle |
|---|---|
| `DateOrder` | Une date de fin jamais antérieure à sa date de début. |

## `Phil\ImportWizard\Contract`

| Type | Rôle |
|---|---|
| `ImportTarget` | L'écrivain d'un type : `type()`, `write()`, et la recherche. |
| `KeyLookup` | Quelles clés naturelles d'un type existent. |
| `CurrentValues` | Facultatif, sur la recherche : les valeurs que tiennent les enregistrements, pour montrer les champs que change chaque mise à jour. |
| `RowSource` | L'en-tête et les lignes d'un fichier. |
| `RowRule` | Une vérification portant sur les cellules d'une ligne, sérialisée avec son profil. |

## `Phil\ImportWizard\Exception`

| Type | Rôle |
|---|---|
| `ImportWizardException` | Toute exception de la bibliothèque. |
| `SourceRefused` | Un fichier refusé en entier. |
| `MappingIncomplete` | Des colonnes obligatoires sans en-tête ; `columns`. |
| `InvalidProfile` | Un profil, une colonne, une règle, un dialecte ou une limite inutilisable, ou des données sérialisées de mauvaise forme. |
| `PlanChanged` | Un plan qui n'est pas celui de l'aperçu, ou qui n'est pas du type de la cible. |
