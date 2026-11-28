<!-- phil-dev source-sha256=ce66919b361bcd97fad5320ab4f815a61b7fd2a1fe4ce8b9afbb92bba94c5c8e -->
# Import

## Le format CSV

```csv
id,parent,code,name,description,url,rule
info,,1,Information literacy,,,at-least:1
browse,info,1.1,Browse the web,"Opens pages, follows links",https://frameworks.example/c/browse,
search,info,1.2,Search for information,,,
```

Une compétence par ligne, sous un en-tête qui nomme ses colonnes :

| Colonne | En-têtes acceptés | Contenu |
|---|---|---|
| `id` (obligatoire) | `id`, `identifier`, `identifiant` | l'identifiant stable |
| `name` (obligatoire) | `name`, `nom`, `statement`, `énoncé`, `title`, `titre` | le nom |
| `parent` | `parent`, `parent id`, `parent identifier`, `parent identifiant` | l'identifiant du parent ; vide pour une racine |
| `code` | `code`, `human coding scheme` | le code que les gens lisent |
| `description` | `description`, `full statement` | la description |
| `url` | `url`, `uri`, `adresse` | une adresse web absolue |
| `rule` | `rule`, `aggregation`, `règle`, `cumul` | `all`, `at-least:N` ou `manual` ; `all` si vide |

Les en-têtes se lisent sans égard à la casse, avec des espaces, des `_` ou des `-` indifféremment. Une ligne peut
précéder son parent ; les sœurs gardent l'ordre du fichier ; une ligne vide est sautée ; les cellules sont rognées.

```php
use Phil\Competencies\Import\CsvFrameworkReader;

$framework = new CsvFrameworkReader()->fromString($csv, 'digital-skills', 'Digital skills', $scale, '2026');
```

Le fichier est lu par phil/import-wizard : marque d'ordre des octets retirée, encodage vérifié, délimiteur détecté —
virgule, point-virgule, tabulation —, cellules entre guillemets sur plusieurs lignes. Les bornes par défaut sont 8 Mio,
10 000 lignes et 16 colonnes ; passez d'autres `SourceLimits` au constructeur. `fromRows()` lit n'importe quelle
`RowSource`, la source CSV de phil/import-wizard ou l'adaptateur d'un autre format.

La lecture est stricte : `InvalidImport` refuse le fichier entier, avec la ligne fautive, pour un en-tête manquant, une
colonne inconnue ou répétée, une colonne `id` ou `name` absente, une ligne qui a plus de cellules que l'en-tête, une
cellule dont du texte suit le guillemet fermant, une valeur refusée, et un arbre qui n'en est pas un.

## Le paquet CASE

```php
use Phil\Competencies\Import\CaseFrameworkReader;

$result = new CaseFrameworkReader()->read($json, $scale);

$result->framework;   // the framework, of origin Origin::Case
$result->skipped;     // ['association type "exemplar"' => 12, …]
```

Le lecteur prend le JSON qu'un serveur CASE donne pour un `CFPackage`, seul ou sous une clé `CFPackage` :

| CASE | Référentiel |
|---|---|
| `CFDocument` `identifier`, `title`, `version`, `uri` | l'identifiant, le titre, la version et l'adresse du référentiel |
| `CFItem` `identifier` | l'identifiant de la compétence |
| `CFItem` `abbreviatedStatement`, ou `fullStatement` à défaut | le nom |
| `CFItem` `fullStatement`, quand un énoncé abrégé nomme l'élément | la description |
| `CFItem` `humanCodingScheme`, `uri` | le code et l'adresse |
| association `isChildOf` | le parent ; le document comme destination donne une racine |
| `sequenceNumber` de l'association `isChildOf` | l'ordre des sœurs, puis l'ordre du paquet |
| `isRelatedTo`, `precedes`, `isPeerOf`, `isPartOf`, `exactMatchOf`, `replacedBy` | une association |

Ce que le modèle ne contient pas est mis de côté et compté par raison, jamais deviné : un autre type d'association, une
association vers un nœud hors des éléments du paquet, un second parent d'un élément, une adresse qui n'est pas une
adresse web absolue. Chaque compétence reçoit la règle `all` ; l'échelle est celle que l'application donne.

`InvalidImport` refuse le paquet entier, avec le pointeur JSON du membre fautif, quand il dépasse sa borne — 32 Mio par
défaut, un argument du constructeur —, n'est pas du JSON, dépasse 32 niveaux de profondeur, n'a pas son document, a plus
de 10 000 éléments ou de 200 000 associations, a un membre du mauvais type, a un élément donné deux fois, ou a un arbre
qui n'en est pas un.
