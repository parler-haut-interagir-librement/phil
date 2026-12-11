<!-- phil-dev source-sha256=b3a9d4850a0d5b1c65d5dec89b1265db232bc7e498729ef2e59d851c892512aa -->
# Stockage et vie privée

## Les tables

| Table | Contient | Clé |
|---|---|---|
| `phil_assessment_questions` | chaque version d'une question, comme les champs du format d'échange, avec son type et son instant | identifiant, version |
| `phil_assessment_stimuli` | chaque version d'un stimulus | identifiant, version |
| `phil_assessment_assessments` | chaque évaluation, comme les champs du format d'échange | identifiant |
| `phil_assessment_accommodations` | les secondes et les essais supplémentaires d'une personne à une évaluation | évaluation, personne |
| `phil_assessment_attempts` | chaque tentative comme les champs de la tentative stockée, avec son évaluation, sa personne, son numéro parmi les tentatives de la personne, sa révision, son début, son échéance, sa fin et sa raison de fin | identifiant ; évaluation, personne, numéro uniques |

Les instants sont des colonnes `datetime_utc_immutable`. Sur MySQL et MariaDB, les clés et les identifiants sont stockés
avec l'interclassement `utf8mb4_bin`, de sorte qu'ils se comparent octet par octet, comme PostgreSQL et SQLite les
comparent. La clé des versions refuse une version écrite deux fois : deux corrections enregistrées en même temps ne
s'écrasent jamais.

Avec l'ORM, `AssessmentSchemaListener` ajoute les tables au schéma qu'il génère pour la connexion configurée :
`doctrine:migrations:diff` en écrit la migration et `doctrine:schema:validate` les garde. Sans lui, l'application
ajoute `AssessmentTables::configure($schema, $platform)` à son propre schéma.

## Les révisions d'une tentative

Une tentative est écrite sur la révision lue, `… WHERE id = ? AND revision = ?`, que la base de données exécute de façon
atomique. De deux requêtes qui modifient la même tentative en même temps — deux onglets, un double clic —, la seconde
relit la tentative et lui applique ses réponses ; après trois refus, la page dit que la tentative a changé ailleurs.

Une nouvelle tentative porte son numéro parmi les tentatives de la personne à l'évaluation, le compte lu plus un, et
l'évaluation, la personne et le numéro sont uniques ensemble. De deux requêtes qui commencent une tentative en même
temps, la seconde rencontre la clé, relit les tentatives et reprend celle que la première a ajoutée : la personne n'a
jamais plus de tentatives que l'évaluation n'en permet.

## Renseignements personnels

Une tentative nomme sa personne par l'identifiant que l'application lui donne et contient ses réponses, ses certitudes
et les notes données à la main, avec leurs instants ; une adaptation nomme sa personne aussi. Rien d'autre de la personne
n'est stocké : ni adresse, ni adresse IP.

Avec phil/privacy-bundle, `AssessmentPrivacy` implémente ses contrats `PersonalDataExporter` et `PersonalDataEraser`
comme le module `assessment` : l'export donne chaque tentative comme la tentative stockée et chaque adaptation ;
l'effacement les supprime. Les statistiques des questions ne lisent que les tentatives qui restent.
