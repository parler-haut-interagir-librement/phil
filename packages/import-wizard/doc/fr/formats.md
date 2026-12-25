<!-- phil-dev source-sha256=79897c9e4e0e5133a0efdb2a721d6f5250dd39caf26d6a66954989220e61b411 -->
# Formats

## Le CSV lu

`CsvRowSource::fromString()` et `CsvRowSource::fromFile()` lisent le CSV tel que le décrit la RFC 4180 :

- cellules entre guillemets ou non, un guillemet doublé dans une cellule entre guillemets, des sauts de ligne à
  l'intérieur ;
- enregistrements terminés par CRLF, LF ou CR, un dernier enregistrement avec ou sans fin de ligne ;
- la marque d'ordre des octets retirée ;
- le premier enregistrement qui n'est pas vide pris pour l'en-tête, ses cellules débarrassées de leurs espaces de
  bordure ;
- chaque enregistrement gardant la **ligne physique** où il commence, la ligne de l'en-tête et les lignes vides
  comptées, afin qu'une ligne refusée se retrouve dans un tableur par son numéro ;
- une cellule suivie de texte après son guillemet fermant, conservée telle qu'écrite, sa ligne refusée comme mal
  formée.

Le `CsvDialect` fixe le délimiteur — une virgule, un point-virgule, une tabulation ou une barre —, le guillemet, `"` ou
`'`, et l'encodage : UTF-8, Windows-1252 ou ISO-8859-1, converti en UTF-8. Sans dialecte, le délimiteur est celui dont
la première ligne contient le plus, une virgule s'il n'y en a aucun, et l'encodage est UTF-8. Un fichier doté d'une
marque d'ordre des octets est en UTF-8 quoi que dise le dialecte ; un fichier qui n'est pas de l'UTF-8 valide est
refusé, avec le conseil de l'enregistrer en CSV UTF-8 ou de déclarer son encodage.

`SourceLimits` borne ce qui est lu : par défaut 8 Mio, 20 000 lignes après l'en-tête, 256 cellules par ligne et
500 000 cellules dans tout le fichier, l'en-tête et les lignes vides comptés. Un fichier qui les dépasse, un guillemet
resté ouvert ou un fichier sans en-tête est refusé en entier avec `SourceRefused`, avant qu'aucune ligne soit
planifiée ; `fromFile()` ne lit jamais plus que la limite et un octet.

### La mémoire d'un import

`CsvRowSource` lit tout le texte une fois à sa création, pour le refuser avant qu'aucune ligne soit planifiée, et garde
le texte, pas ses enregistrements : `rows()` les relit, un à la fois. L'essai à blanc garde chaque ligne qu'il
planifie, ses cellules et ses valeurs ; sa mémoire suit donc les lignes et les cellules du fichier plutôt que ses
octets : un fichier de cellules courtes coûte bien plus que sa taille, environ 70 octets par cellule et 2 Kio par
ligne valide sous PHP 8.5. La limite de cellules sert à cela : les lignes et la limite de cellules bornent ce que garde
l'essai à blanc, la limite d'octets borne le texte.

Mesuré sous PHP 8.5 pour des fichiers aux limites par défaut, l'essai à blanc de `LmsProfiles::people()` culmine vers
80 Mio : 19 990 lignes de 25 cellules, 76 Mio pour 1,9 Mio de texte et 79 Mio pour 6,9 Mio ; 20 000 lignes de trois
cellules, 50 Mio ; 8 Mio de Windows-1252 convertis en UTF-8, 55 Mio. Jusqu'à la 0.1.0-alpha, un texte de 4 Mio de cellules
courtes atteignait 137 Mio, au-delà des 128 Mio qu'a souvent un processus PHP. Donnez au processus qui lit les imports
au moins 128 Mio avec les limites par défaut, ou resserrez-les aux fichiers attendus, comme le font les profils
des [fichiers de questions](question-files.md) : un questionnaire lit 1 Mio, 300 lignes et 32 cellules par ligne.

## Classeurs

`SpreadsheetRowSource` lit une feuille d'un classeur XLSX ou ODS par `phil/spreadsheet`, un paquet suggéré à exiger à
côté : `SpreadsheetRowSource::xlsx($path, $sheet)` lit la première feuille, ou celle nommée, d'un fichier XLSX ; le
constructeur prend tout `SpreadsheetReader`. Chaque cellule est lue comme le texte que lit un profil : un nombre entier
par ses chiffres, une date en `YYYY-MM-DD`, une date et une heure en `YYYY-MM-DD HH:MM:SS`, oui et non en `1` et `0`.
La ligne d'une rangée est son numéro dans la feuille, et l'en-tête est la première rangée qui n'est pas vide.

La feuille est lue en entier une fois quand la source est créée, dans les mêmes `SourceLimits` qu'un fichier CSV — ses
octets, ses lignes, ses colonnes et ses cellules —, puis de nouveau par `rows()`, une rangée à la fois : le fichier ne
doit pas changer entre les deux. Les `ReadLimits` du lecteur bornent l'archive. Un fichier illisible, une feuille
absente ou une feuille sans en-tête est refusé avec `SourceRefused`.

## Plusieurs fichiers

`StackedRowSource` lit plusieurs fichiers comme un seul, jusqu'à 32 : le stock de deux dépôts, chacun dans son
fichier. Chaque `SourceFile` a un nom et peut donner à chacune de ses lignes les mêmes cellules — le dépôt dont parle
un fichier, quand le fichier ne le dit pas :

```php
use Phil\ImportWizard\Source\SourceFile;
use Phil\ImportWizard\Source\StackedRowSource;

$source = new StackedRowSource([
    new SourceFile('stock-quebec.csv', CsvRowSource::fromFile($quebec), ['Dépôt' => 'Québec']),
    new SourceFile('stock-levis.csv', CsvRowSource::fromFile($levis), ['Dépôt' => 'Lévis']),
]);
```

Les en-têtes sont réunis : deux en-têtes qui se replient pareil sont une seule colonne, quel que soit leur ordre dans
chaque fichier. Les lignes de chaque fichier suivent celles du fichier d'avant, numérotées de nouveau ; l'`origin` de
chaque ligne, une `RowOrigin`, garde le nom de son fichier et sa ligne dans celui-ci, pour que l'aperçu et le fichier
des lignes refusées pointent vers le fichier à corriger — `stock-levis.csv:3`. Un fichier qui a déjà un en-tête que
nomment ses cellules données, deux fichiers du même nom, ou plus de colonnes réunies que `SourceLimits::$maxColumns`
sont refusés avec `SourceRefused`.

## Le CSV écrit

`CsvWriter` écrit de l'UTF-8 avec CRLF, une marque d'ordre des octets en premier pour qu'un tableur lise les accents, et
met entre guillemets une cellule qui contient le délimiteur, le guillemet, un saut de ligne ou une espace à l'une de ses
extrémités. Une cellule qu'un tableur exécuterait comme une formule — commençant par `=`, `+`, `-`, `@`, aussi en
pleine largeur, une tabulation, un retour chariot ou un saut de ligne, et qui n'est pas un nombre — est écrite après une apostrophe, et `CsvRowSource` retire cette
apostrophe quand le fichier revient. `guardFormulas: false` désactive les deux.

`TemplateFile::csv()` écrit l'en-tête de chaque colonne d'un profil, et `TemplateFile::filename()` le nom sous lequel
l'offrir, `<type>-template.csv`. `RejectedRowsFile` est décrit dans
[L'essai à blanc](dry-run.md#le-fichier-des-lignes-refusées).

## Les formats d'une plateforme d'apprentissage

`LmsProfiles` contient trois profils. Leurs gabarits écrivent les noms de colonnes ci-dessous ; les autres en-têtes
listés sont reconnus eux aussi, normalisés comme l'explique [Profils](profiles.md#la-correspondance).
`LmsProfiles::all()` les liste dans l'ordre où on les importe : les unités, les personnes, puis les inscriptions.

### Personnes

Type `person`, clé naturelle `email`.

| Colonne | Type | Vérifications | Aussi reconnu |
|---|---|---|---|
| `email` | email | obligatoire, 254 | e-mail, email address, mail, courriel, adresse courriel |
| `given_name` | texte | obligatoire, 100 | first name, firstname, given name, prénom |
| `family_name` | texte | obligatoire, 100 | last name, lastname, surname, family name, nom, nom de famille |
| `external_id` | texte | 64 | id, identifier, employee number, student number, matricule, identifiant |
| `locale` | texte | 35 | language, langue |
| `unit_code` | texte | 64, une référence à `organisational-unit` | unit, department, unité, service, code unité |

### Inscriptions

Type `enrolment`, clé naturelle `person_email` et `course_code` ; `ends_on` n'est jamais antérieur à `starts_on`.

| Colonne | Type | Vérifications | Aussi reconnu |
|---|---|---|---|
| `person_email` | email | obligatoire, 254, une référence à `person` | email, e-mail, courriel, learner email |
| `course_code` | texte | obligatoire, 64, une référence à `course` | course, cours, code cours, code du cours |
| `role` | texte | `learner`, `instructor` ou `observer` | rôle |
| `starts_on` | date | | start, start date, début, date de début |
| `ends_on` | date | | end, end date, fin, date de fin |

Ces formats n'importent pas les cours : la cible répond à la question de savoir si un code de cours existe.

### Unités organisationnelles

Type `organisational-unit`, clé naturelle `code`.

| Colonne | Type | Vérifications | Aussi reconnu |
|---|---|---|---|
| `code` | texte | obligatoire, 64 | unit code, code unité, id |
| `name` | texte | obligatoire, 200 | unit name, unit, nom, unité |
| `parent_code` | texte | 64, une référence à `organisational-unit` | parent, parent unit, code parent, unité parente |

Une unité sans parent est à la racine. Un parent se trouve dans le même fichier, plus haut ou plus bas, ou parmi les
unités déjà connues ; le plan écrit chaque parent avant ses enfants.

```csv
code,name,parent_code
sci-math,Mathematics,sci
sci,Sciences,
sci-math-alg,Algebra,sci-math
```

### Questions

Les questions d'un quiz et d'un sondage ont chacune un profil, dans les paquets qui les possèdent, et partagent les
conventions de [Fichiers de questions](question-files.md).
