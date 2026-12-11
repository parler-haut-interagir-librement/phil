<!-- phil-dev source-sha256=481fd7de2884eae0e43ffca6dda719b6d81261b95da7b8ed1c704760810d231c -->
# Notation et administration

## Les pages des correcteurs

| Route | Chemin | Qui | Quoi |
|---|---|---|---|
| `phil_assessment_grading` | `GET /grading/{assessment}` | `phil_assessment.grade` | Les tentatives terminées avec leurs totaux et ce qui attend une note, et les statistiques des questions |
| `phil_assessment_grading_attempt` | `GET /grading/attempt/{id}` | `phil_assessment.grade` | Une tentative, chaque dissertation avec ses consignes et un formulaire pour sa note et son commentaire |
| `phil_assessment_grading_mark` | `POST /grading/attempt/{id}` | `phil_assessment.grade` | Donne une note à une dissertation, de 0 à ses points, une fois la tentative terminée |

Les statistiques sont lues dans les 500 dernières tentatives terminées sans réponse en attente : la facilité et la
discrimination de chaque version d'une question, et un badge sur les questions qui distinguent trop peu. Une note
s'écrit comme un décimal, avec un point ou une virgule ; une note hors de la plage est signalée et refusée.

## L'administration de la banque

| Route | Chemin | Qui | Quoi |
|---|---|---|---|
| `phil_assessment_bank` | `GET /admin` | `phil_assessment.manage` | La dernière version de chaque question, 100 par page, les évaluations et le formulaire d'import |
| `phil_assessment_bank_question` | `GET /admin/question/{id}` | `phil_assessment.manage` | Chaque version d'une question, la dernière d'abord, chacune signalant quand sa réserve de choix est plus petite que son tirage |
| `phil_assessment_bank_assessment` | `GET /admin/assessment/{id}` | `phil_assessment.manage` | Une évaluation, ses questions et les adaptations de ses personnes |
| `phil_assessment_bank_accommodation` | `POST /admin/assessment/{id}/accommodation` | `phil_assessment.manage` | Donne à une personne des minutes supplémentaires et des essais supplémentaires |
| `phil_assessment_bank_import` | `POST /admin/import` | `phil_assessment.manage` | Importe un document, ou simule un fichier CSV |
| `phil_assessment_bank_confirm` | `POST /admin/import/confirm` | `phil_assessment.manage` | Importe le fichier CSV simulé |

### Importer un document

Un document du format d'échange `phil-assessment/1` est importé en entier : chaque stimulus et chaque question est
enregistré comme une nouvelle version quand il diffère de la dernière, chaque évaluation est remplacée. Un document qui
ne peut pas être lu, ou une question qui changerait le type de l'une de la banque, est refusé avec le chemin de sa
faute, et rien n'en est gardé sauf ce qui a été enregistré avant la faute. La commande `phil:assessment:import <file>`
fait de même.

### Importer un fichier CSV

Un fichier CSV de questions, de 1 Mio, 500 lignes et 32 cellules par ligne au plus, est d'abord simulé : les nouvelles
questions, les nouvelles versions et les lignes refusées, chacune avec sa ligne et la cellule fautive. Un fichier envoyé
de plus de 1 Mio est refusé en 413 avant d'être lu, et un fichier n'est jamais lu au-delà de 1 Mio et un octet ; un
fichier qui n'est pas arrivé en entier est refusé en 422 avant d'être lu. Une requête plus grosse que le `post_max_size`
de PHP, qui arrive sans ses champs, est aussi refusée en 413. Chaque refus est dit dans la langue de la page. L'import écrit le fichier tel
qu'il a été simulé, et le refuse quand la banque a changé depuis. Les lignes refusées reviennent sous forme de fichier
CSV à corriger et à importer de nouveau. Les colonnes sont celles de l'import CSV de phil/assessment.

### Adaptations

Une adaptation donne à une personne des minutes supplémentaires, jusqu'à un jour, et des essais supplémentaires par
question en mode interactif, jusqu'à dix. Elle compte pour les tentatives démarrées après elle.
