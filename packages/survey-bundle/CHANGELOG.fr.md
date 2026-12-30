<!-- phil-dev source-sha256=375550afe6da73b59a6e641f083509e769dbb6c76e4ecdd9d13ab5cfd17f453b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/survey-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/forms-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.4 et 0.5.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- `rate_limit`, la limite du formulaire public : 60 réponses par 10 minutes d'un même réseau à un même questionnaire,
  active par défaut. Au-delà, la page répond 429 avec `Retry-After` et garde ce qui a été saisi.
- La recette de la 0.4, dans `recipe/0.4`.

### Modifié

- **Rupture.** Dans l'environnement `prod`, le conteneur ne se construit pas tant que la limite compte dans une réserve de
  cache propre à chaque serveur, ce qu'est `cache.app` par défaut. Nommez une réserve sur un stockage partagé dans
  `rate_limit.cache_pool`, ou mettez `rate_limit.single_server: true` quand l'application tourne sur un seul serveur.
- `questionnaire.html.twig` reçoit `limited`, vrai quand la limite a refusé la réponse. Votre propre version du gabarit
  s'en sert pour afficher `survey.limited`, sinon la page revient sans explication.
- Accepte `phil/forms-bundle` 0.5, la version mineure qu'ouvre sa branche principale, ainsi que la 0.4 dès la 0.4.4.
- Exige `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Un répondant qui envoie le formulaire deux fois apprend que ses réponses ont été reçues et gardées, et que rien n'a été
  ajouté : le deuxième clic montrait les erreurs de ses réponses, ou un questionnaire fermé quand il l'était depuis.

### Sécurité

- Exige `phil/import-wizard` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Le formulaire public d'un questionnaire est limité : n'importe qui pouvait l'envoyer sans fin, et remplir les tables,
  les quotas et les résultats.
- Les noms des colonnes que les dépôts écrivent dans leurs requêtes sont vérifiés : tout ce qui n'est pas un simple nom
  est refusé avant qu'une requête parte. Le bundle ne donne que des constantes : aucune version publiée ne permettait
  d'injection par là.

## 0.3.5-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/forms-bundle` 0.4.4-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.4-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `phil/forms-bundle` 0.4.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Exige `phil/forms-bundle` 0.4 et `phil/import-wizard` 0.3, les versions mineures publiées le 2026-12-11, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/forms-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/import-wizard` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/forms-bundle` 0.3.1-alpha, dont les messages ne copient plus l'adresse d'un destinataire, et montrent
  l'URL d'un webhook par sa seule origine ; les versions antérieures ne sont plus acceptées.
- Exige `phil/import-wizard` 0.2.0-alpha, qui borne les cellules d'un fichier entier et en lit les lignes une à la fois
  ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- `DbalResponseRepository` attend avant de retenter un interblocage par le service `clock`, `ClockInterface::sleep()`,
  et non plus par `usleep()` : il reçoit l'horloge de Symfony en dernier, facultative, `Clock::get()` sans elle.
  `symfony/clock` est exigé.

## 0.3.1-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_survey+intl-icu` (`survey.errors`, `survey.results.responses`) nomme la catégorie
  `one` à côté de son `=1` exact, comme le demandent les règles de pluriel de l'anglais et du français pour les nombres
  entiers et comme le cherche un outil de traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.3.0-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige Symfony 8.2.0 stable.
- L'horaire `phil_survey` est avec état par défaut : le bundle ajoute au début `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_survey` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_survey` de `lock.factory` quand ce service existe. Le propre `scheduler.schedules.phil_survey`
  de l'application l'emporte sur ces options ; la documentation explique comment partager le bassin et le verrou entre
  les hôtes.
- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un compte.

### Retiré

- `schedule.lock_factory` et `schedule.state_pool`, et les arguments correspondants de `SurveySchedule` :
  `scheduler.schedules.phil_survey` fixe le verrou et le bassin de l'horaire. Les dépendances de développement
  abandonnent `symfony/lock` et `symfony/cache-contracts`.

### Corrigé

- Les libellés qui suivent un compte (`survey.errors`, `survey.results.responses`) sont des messages ICU du catalogue
  `phil_survey+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre s'imprime dans le format de la langue (`1,000,000`, `1 000 000`). Une application
  qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_survey+intl-icu`, en ICU MessageFormat.

### Sécurité

- Exige `phil/forms-bundle` 0.3, la version mineure publiée le 2026-12-01 : la 0.2.1-alpha et les versions
  antérieures, qui acceptaient un `twig/twig` dont la 3.31.1 a corrigé le bac à sable, et ce jusqu'à la 0.2.2-alpha, ne
  sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-11-27

### Ajouté

- L'importation CSV des questions d'un questionnaire par `phil/import-wizard` : `QuestionCsvProfile`, une ligne par
  question selon son identifiant, avec son type, son libellé, son aide, ses choix et ses rangées écrits
  `value = label` ou par position, ses bornes, sa section et les en-têtes anglais et français habituels, un fichier de
  1 Mio, 300 lignes et 32 cellules au plus ; `QuestionRowRule`, qui refuse dans l'essai à blanc chaque ligne que le
  questionnaire refuserait, avec la cellule fautive ; `QuestionImportTarget`, qui remplace une question sur place en
  gardant sa condition, la déplace vers la section que nomme une ligne, ajoute les nouvelles, crée un questionnaire qui
  n'existe pas, et ne refuse que les lignes que le questionnaire refuse dans son ensemble ; `QuestionImports`, le
  service public de l'essai à blanc et de l'importation.
- La commande `phil:survey:import-questions` : l'essai à blanc ligne par ligne, et l'importation avec `--write`.
- La cible de fuzz `survey-question-csv`, et la documentation de l'importation dans `doc/csv-import.md`.

## 0.1.1-alpha - 2026-11-25

### Sécurité

- Les marques de participation étaient le HMAC sous `secret` lui-même, `%kernel.secret%` par défaut, avec lequel
  d'autres bundles calculaient leurs propres empreintes. `Participations` dérive sa clé par HKDF-SHA256 sous
  `phil_survey.participation` (`Participations::USAGE`). Les marques gardées changent : un membre qui a répondu avant la
  mise à jour peut répondre une fois de plus, et une demande à son sujet ne trouve plus ses marques antérieures.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La recette Flex, dans `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- Le modèle de questionnaire : des sections, des questions de douze types — texte, texte long, courriel, nombre, date,
  oui ou non, choix unique et multiple, classement, échelle, Net Promoter Score et matrice —, des variables calculées,
  des fins et des quotas, chacun vérifié à sa construction ; les réponses libres vérifiées par `phil/forms-bundle`, les
  choix, les notes, les classements et les rangées de matrice par les règles de `phil/poll`.
- Les conditions stockées comme structures JsonLogic et évaluées par `phil/form-logic` : la condition d'une question et
  celle d'une section lisent les questions qui les précèdent, typées ; les fins et les quotas lisent chaque question,
  chaque rangée de matrice et chaque variable calculée.
- Le format d'échange JSON `phil-survey/1`, borné et strict, avec son schéma JSON dans `schema/`, et les commandes
  `phil:survey:export` et `phil:survey:import`.
- `Submissions` : le serveur juge chaque réponse, abandonne les questions masquées, donne toutes les erreurs à la fois,
  choisit la première fin dont la condition est remplie, et consigne la réponse avec la marque du répondant et les
  comptes des quotas en une seule transaction.
- Des fins avec un profil, et des redirections vérifiées par `phil/url` contre les origines que l'application permet,
  à l'enregistrement et à l'utilisation ; jamais une redirection ouverte.
- Des quotas croisés tenus par des compteurs atomiques — une mise à jour conditionnelle dans la transaction —, testés
  avec des processus concurrents sur MySQL et PostgreSQL ; un quota plein écarte le répondant et ne garde rien.
- Des réponses anonymes par défaut : aucun répondant, aucune adresse IP, un identifiant UUID v4 et seulement le jour
  comme instant ; les marques de participation gardent un condensé à clé, sans heure ni référence à une réponse.
- La rétroaction de séance, ouverte d'un nombre de minutes avant la séance à un nombre de minutes après, les séances
  données par le port `FeedbackSessions`.
- Des addenda ajoutés après l'envoi, par un jeton que seul le répondant détient, son SHA-256 gardé.
- `Results` : les comptes de `phil/poll` à partir des réponses stockées, retenus sous le minimum du questionnaire, en
  entier ou question par question ; les résultats montrés aux répondants après leur réponse, désactivés par défaut.
- Une période de conservation par questionnaire, et la purge `PurgeSurveyResponses`, idempotente, sur l'horaire
  `phil_survey` avec un verrou et un état.
- Les modèles : le port `QuestionnaireTemplates`, les fournisseurs étiquetés `phil_survey.template_provider`, et le
  modèle `session_feedback`.
- Les réponses qui nomment une personne, et leurs marques, dans l'exportation et l'effacement de
  `phil/privacy-bundle`.
- Les pages : le questionnaire sans JavaScript, son anonymat annoncé avant la première question, la fin, les résultats
  et l'addenda, en anglais et en français ; le contrôleur Stimulus `progress` montre une question ou une section à la
  fois avec la progression, à côté du contrôleur `logic` de `phil/form-logic`.
- La documentation dans `doc/` : l'installation, la configuration, les questionnaires, les réponses, les résultats avec
  la conservation et la vie privée, les pages, les points d'extension, les tests et la référence, indexée par le README.
