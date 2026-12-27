<!-- phil-dev source-sha256=bd01a857db973eb9ec1d15d83d17bc951d1b266a0b0be4d63e777d8fc40df33b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/elearning-packages` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- `ActivityTree` et une nouvelle tentative sur un groupe d'activités prennent un temps proportionnel au nombre
  d'activités : chaque activité lue déplaçait toutes celles qui attendaient, et un gros cours s'ouvrait lentement.

## Non publié

La prochaine version est la 0.3.0-alpha.

### Modifié

- **Rupture** : `Contract\PackageArchive::read()` prend un second argument, `?int $maxBytes = null`, le plus que le
  fichier peut contenir. Une archive de votre cru l'ajoute, et refuse un fichier plus gros avant de le lire.

### Sécurité

- Un manifeste était décompressé jusqu'à `entryBytes`, 256 Mio, avant que `manifestBytes`, 4 Mio, le refuse.
  `PackageReader` donne maintenant cette borne à l'archive, et `ZipPackage` refuse le fichier d'après la taille que son
  entrée annonce, avant d'en décompresser un octet (audit P-41).
- Les fichiers et les dépendances d'un manifeste SCORM n'étaient pas comptés, et son `xml:base` était relu à chaque
  fichier : un manifeste de 108 Ko prenait plus de quatre secondes. `PackageLimits` gagne `references`, 50 000 par
  défaut, et `referenceBytes`, 16 Mio par défaut, comptés avant la résolution de chaque référence (audit P-87).
- Le type de document d'un manifeste écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au contrôle, qui
  cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-26

### Ajouté

- Les réponses des interactions `fill-in`, `long-fill-in` et `performance` de SCORM 2004 vérifiées selon leur format :
  `DataModel::responsePattern()` donne leurs motifs — les langues `{lang=…}` de leurs chaînes, `{case_matters=…}` et
  `{order_matters=…}` au début d'une réponse correcte, les étapes `step_name[.]step_answer` d'une performance et leurs
  plages `min[:]max` —, chacun dans la limite de son plus petit maximum permis : dix chaînes de 250 caractères pour un
  texte à compléter, 125 étapes pour la réponse correcte d'une performance, 250 pour celle d'un apprenant, chaque
  réponse de 250 caractères. Une valeur d'un autre format reçoit `406` ; `other` reste borné en longueur seulement.
- Une cible d'une requête de navigation qui n'a reçu aucune valeur à elle,
  `adl.nav.request_valid.choice.{target=intro}`, lit la valeur de sa requête, `adl.nav.request_valid.choice`, pour
  qu'une plateforme dise `false` pour chaque cible qu'elle ne nomme pas.
- Les questions de `tincan.xml` : `XapiActivity::$correctResponses`, les motifs de réponse correcte tels qu'écrits, et
  `XapiActivity::$components`, les listes `choices`, `scale`, `source`, `target` et `steps` de valeurs
  `Xapi\InteractionComponent` — identifiant et descriptions par langue —, lues par `components()` dans une
  `Xapi\ComponentList`, dont `of()` donne les listes qu'utilise un type d'interaction. Une liste que le type
  d'interaction n'utilise pas, un composant sans identifiant de 1 à 255 octets sans espace, un identifiant utilisé deux
  fois, plus de 100 composants dans une liste ou 32 réponses correctes sont mis de côté, chacun avec son nouveau
  `XapiWarningKind` ; une réponse correcte qui nomme un composant que sa question ne déclare pas est notée et gardée.
  `XapiActivity::definition()` donne la définition d'activité de xAPI.

### Corrigé

- Une valeur correspond au motif de son élément en entier : `true` suivi d'un saut de ligne est refusé, comme
  JavaScript le refuse.

## 0.2.0-alpha - 2026-11-20

Les paquets xAPI lus à partir de `tincan.xml`, le séquencement SCORM 2004 et les prérequis SCORM 1.2
exécutés par un séquenceur, et un manifeste qui contient plus de 500 000 nœuds XML, ou qui imbrique ses éléments sur
plus de 64 niveaux, refusé avant d'être chargé. Une version mineure : `PackageFormat` gagne le cas `Xapi`, qu'un
`match` sur ses cas doit maintenant traiter, `Package::$manifest` peut être un `XapiCourse`, et le paquet exige
`phil/url`.

### Ajouté

- Les paquets xAPI : `Xapi\XapiCourseReader` lit `tincan.xml` dans un `Xapi\XapiCourse` — l'activité du cours, son
  titre dans la langue demandée, chaque activité dans l'ordre — de valeurs `Xapi\XapiActivity` : IRI, type, noms et
  descriptions par étiquette de langue avec `name()` et `description()`, lancement, `Xapi\InteractionType`. Ce qui peut
  être mis de côté est un `Xapi\XapiWarning` d'un `Xapi\XapiWarningKind` ; une activité sans IRI, aucune activité
  lançable, ou un lancement qui sort du paquet lève `PackageRefused`. Un fichier de lancement est résolu par
  `PackagePath` ; une adresse de lancement absolue est lue par `phil/url` et gardée sous sa forme canonique.
- `PackageFormat::Xapi`, dont le `manifest()` est `tincan.xml`. `PackageReader` lit un paquet comme xAPI quand
  `tincan.xml` est à sa racine et que ni `cmi5.xml` ni `imsmanifest.xml` n'y sont, note les problèmes mis de côté et
  les fichiers de lancement que le paquet ne contient pas, et `Package::identifier()` et `title()` donnent l'IRI et le
  titre de l'activité du cours.
- Le modèle de séquencement SCORM dans `Sequencing\` : `SequencingReader` lit une organisation d'`imsmanifest.xml`
  dans un `ActivityTree` de valeurs `Activity`, chacune avec son `Sequencing` — `ControlMode`, des listes de
  `SequencingRule` par `RuleTiming` avec leurs `RuleCondition`, `ConditionType` et `RuleAction`, `LimitConditions`,
  des listes de `RollupRule` avec `RollupAction` et `ChildActivitySet`, `RollupControls` avec le `Requirement` de
  chaque considération de cumul, `Objective` et `ObjectiveMap`, `RandomizationControls` et `RandomizationTiming`,
  `DeliveryControls` —, une entrée de la collection de séquencement complétant ce qu'un élément ne déclare pas. Une
  valeur qu'il ne peut utiliser est notée et sa valeur par défaut gardée ; les règles, conditions, objectifs et
  correspondances d'une activité sont bornés, au-delà de quoi le manifeste est refusé.
- `Sequencing\Prerequisite\Prerequisites`, les prérequis de SCORM 1.2 — `&`, `|`, `~`, parenthèses, statuts comparés
  par `=` et `<>`, ensembles `n*{…}` —, analysés dans la limite de 4 096 octets et de 32 niveaux d'imbrication.
- `Sequencing\Sequencer`, une machine à états déterministe sur l'arbre : `navigate()` reçoit une `NavigationRequest` —
  `Start`, `ResumeAll`, `Continue`, `Previous`, `Choice`, `Exit`, `ExitAll`, `SuspendAll` — et rend un
  `SequencingResult` composé d'un `Outcome`, de l'activité à lancer et du nouvel état ; il applique la terminaison avec
  les règles de sortie et de postcondition, les règles de précondition, les limites, la livraison des tentatives
  nouvelles et reprises, le cumul de la mesure, de la réussite et de l'achèvement avec les règles par défaut et les
  considérations de cumul, les objectifs globaux partagés, la sélection et le réordonnancement des enfants à partir de
  la graine de l'état, et les prérequis de SCORM 1.2. `report()` consigne un `AttemptResult` — construit à partir d'un
  `Runtime\RuntimeStatus` par `fromRuntime()` ou d'un `lesson_status` par `fromLessonStatus()` — et le cumule ;
  `lessonStatus()` donne le statut d'un élément de SCORM 1.2.
- `Sequencing\SequencingState`, l'état que garde une plateforme, avec `begin()`, `toArray()` et `fromArray()`, vérifié
  selon l'arbre ; `ActivityStatus` et `ObjectiveStatus` le lisent.
- `Exception\SequencingRefused`, pour un état stocké qui ne correspond pas à son arbre et pour des résultats signalés
  sans tentative en cours.
- Les cibles de fuzz `xapi-package`, `prerequisites` et `sequencing`, et les bancs d'essai d'un paquet xAPI et du
  séquencement de mille activités, et d'un signalement et d'un « continuer » sur un arbre de mille activités.
- Les pages `doc/reading-xapi.md` et `doc/scorm-sequencing.md`.

- `manifestNodes` et `manifestDepth` sur `PackageLimits`, les nœuds XML d'un manifeste — ses éléments, attributs,
  textes et commentaires — et la profondeur de ses éléments ; `PackageLimits::MANIFEST_NODES`, 500 000, et
  `PackageLimits::MANIFEST_DEPTH`, 64. `Scorm\ScormManifestReader` et `Cmi5\Cmi5CourseReader` lèvent
  `PackageRefused` au premier nœud qui dépasse un budget.
- Les germes `many-nodes.xml` et `deep-elements.xml` de la cible de fuzz `scorm-manifest`, qui lit sous des budgets
  serrés de nœuds et de profondeur.

### Modifié

- Un manifeste est compté par une passe en flux de `XMLReader`, un nœud à la fois et sans garder d'arbre, avant que le
  DOM le charge : un manifeste qui dépasse un budget est refusé avant que quoi que ce soit en soit construit. Le paquet
  exige l'extension `xmlreader`, fournie avec PHP.
- `PackageReader::read()` refuse un paquet qui ne contient ni `cmi5.xml`, ni `imsmanifest.xml`, ni `tincan.xml` à sa
  racine, et le dit. `Runtime\ScormVersion::of()` lève `RuntimeRefused` pour `PackageFormat::Xapi` comme pour cmi5.
- Le paquet exige `phil/url`, et par lui les extensions `intl` et `uri`.

## 0.1.1-alpha - 2026-11-18

### Ajouté

- Le modèle de données d'exécution SCORM dans `Runtime\` : `DataModel`, les éléments de SCORM 1.2 et de SCORM 2004 4e
  édition avec leurs types, vocabulaires, plages, règles de lecture et d'écriture et les bornes de leurs collections,
  et `describe()`, le modèle de données tel que le lit un navigateur ; `CmiData`, qui lit et écrit les données de suivi
  d'une tentative comme répondent `GetValue()` et `SetValue()`, avec les dépendances et les identifiants uniques de
  SCORM 2004 (`CmiRules`) et ses statuts évalués ; `CmiCommit`, qui applique une validation ; `ScormSession`, l'API
  d'exécution avec ses états ; `CmiAttempt`, `LaunchSettings`, `Entry` et `SessionEnd`, le début et la fin d'une
  session ; `RuntimeStatus`, `Score` et `Duration` ; `ScormError` et `Mistake`, les codes d'erreur de chaque version et
  leurs messages ; `RuntimeRefused`.
- `ScormItem::$dataFromLms`, `$maxTimeAllowed`, `$timeLimitAction` et `$scaledPassingScore`, lus dans le manifeste.
- La cible de fuzz `cmi-commit`, et les bancs d'essai d'une validation et de la fin d'une session.

### Corrigé

- Le paquet fournit `tests/Fixture/truncated.zip`, l'archive tronquée que lit un test de `ZipPackage` : elle avait été
  laissée hors de 0.1.0-alpha, et ce test échouait dans une copie du paquet.

## 0.1.0-alpha - 2026-11-17

### Ajouté

- `PackageReader`, qui lit un paquet quel que soit son format — cmi5 quand `cmi5.xml` est à sa racine, sinon SCORM
  quand `imsmanifest.xml` y est —, à partir d'un fichier (`readFile()`), d'une archive déjà ouverte (`read()`), ou
  d'une structure de cours cmi5 seule (`readStructure()`), et note les fichiers de lancement et les fichiers déclarés
  que le paquet ne contient pas et les ressources qu'un élément nomme et que le manifeste ne décrit pas.
- `Package` : le format, le manifeste SCORM ou la structure de cours cmi5, les fichiers du paquet et les notes de la
  lecture ; `identifier()` et `title()`.
- `PackageFormat` : `scorm12`, `scorm2004` et `cmi5`, chacun avec le fichier qui le décrit.
- `PackageLimits` : la taille de l'archive, son nombre d'entrées, la taille d'un fichier et de tous une fois
  décompressés, le taux de compression d'un fichier, la taille d'un manifeste, et la profondeur et le nombre de ses
  éléments.
- `ZipPackage` et `ZipPackageOpener`, qui vérifient une archive ZIP dans son ensemble avant qu'aucun fichier soit lu —
  sa taille et ses entrées, les chemins qui en sortent, les noms qui ne diffèrent que par la casse, les liens
  symboliques, les entrées chiffrées, les tailles annoncées et les bombes de compression — et lisent chaque fichier par
  un flux borné par ce qu'annonçait son entrée, vérifié selon son CRC-32 et compté dans le total ; les contrats
  `PackageArchive` et `PackageOpener`.
- `PackagePath`, qui vérifie un chemin à l'intérieur d'un paquet et résout la référence d'un manifeste par rapport à
  ses valeurs `xml:base`.
- `ScormManifestReader`, qui lit l'`imsmanifest.xml` de SCORM 1.2 et de SCORM 2004 dans `ScormManifest`,
  `ScormOrganization`, `ScormItem` et `ScormResource` : la version d'après la version du schéma, sinon d'après les
  espaces de noms ; les fichiers de lancement résolus et vérifiés ; les notes de maîtrise, les prérequis, les seuils
  d'achèvement et le séquencement gardés.
- `Cmi5CourseReader`, qui lit `cmi5.xml` dans `Cmi5Course`, `Cmi5Block` et `Cmi5Au` dans la langue demandée, avec
  `MoveOn` et `LaunchMethod` ; les identifiants uniques, les valeurs celles que permet cmi5.
- Les manifestes lus sans type de document ni entité et sans accès au réseau.
- `Warnings`, les notes d'une lecture, chacune dite une fois et bornée.
- `ElearningPackagesException`, `PackageRefused` et `InvalidLimits`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- Les cibles de fuzz du manifeste SCORM, de la structure de cours cmi5 et de l'archive ZIP, et les bancs d'essai des
  lecteurs.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
