<!-- phil-dev source-sha256=7558ee45679ecb8064ef566ac08b1080866783bd01f2122013d545b8a4b527d2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/qa-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`qa`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les questions, les réponses et les votes d'un membre font partie de
  ses demandes d'accès et d'effacement ; ils manquaient aux deux, et un effacement déclaré fait les laissait à moins que
  l'application n'appelle elle-même `QaMaintenance::forgetMember()`. Voir [Données
  personnelles](doc/fr/questions-and-answers.md#données-personnelles).

### Ajouté

- Le port `AuthoredPostsInterface`, qui lit toutes les questions et les réponses d'un membre.

## 0.4.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03). Sur PostgreSQL, il n'y
a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Les dépendances de développement acceptent `phil/reputation` 0.2 en plus de la 0.1.

### Sécurité

- Sur MySQL et MariaDB, `ann` vote et répond après `Ann`, et n'enlève plus les votes d'`Ann` ; effacer l'une n'efface
  plus l'autre, et la section `News` n'est plus listée pour `news` : ces colonnes ne fixaient aucune collation, si bien
  qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre n'est jamais lu, compté ni enlevé sous un identifiant qui ne diffère que par des espaces
  finales, que `utf8mb4_bin` ignore : voter pour le second des deux lève la `UniqueConstraintViolationException` de
  Doctrine.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/qa.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `phil_qa.user_blocks` nomme le service de `phil/user-blocks` dont les blocages refusent les réponses et les votes
  entre deux membres. Voyez [Les blocages](doc/fr/questions-and-answers.md#les-blocages).
- Le port `InteractionsInterface`, pour une application qui garde ses blocages ailleurs.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.2.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- Les gabarits Twig `@PhilQa/questions.html.twig` et `question.html.twig`, avec leur propre mise en page et leurs
  messages anglais et français dans le domaine `phil_qa` : la liste avec ses ordres et ses pages, et la page avec la
  réponse acceptée d'abord, les votes du lecteur, le motif d'une fermeture et l'origine d'un doublon. Les corps se
  montrent en texte brut tant que l'application ne remplace pas le bloc `post_body` ; ses formulaires vont dans
  `post_actions` et `answer_form`.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- Des questions dans des sections que l'application nomme — un cours, un groupe, une catégorie —, avec un titre de 10 à
  150 caractères et un corps d'au plus 30 000 dans le format que l'application affiche ; révisées par leur auteur ou un
  modérateur, supprimées par leur auteur tant qu'elles n'ont pas de réponse, ou par un modérateur.
- Des réponses aux questions ouvertes, une par membre par défaut (`one_answer_per_member`) et au plus 1 000 par
  question ; révisées par leur auteur ou un modérateur, supprimées par leur auteur tant qu'elles ne sont pas acceptées,
  ou par un modérateur.
- Une seule réponse acceptée par question, par son auteur ou par un modérateur à sa place ; en accepter une autre
  remplace la première.
- La fermeture par un modérateur avec un motif — `duplicate`, `off_topic`, `needs_details`, `opinion_based` —, un
  doublon qui pointe vers la question canonique de sa section, jamais vers une chaîne ; la réouverture.
- Des votes pour les questions et les réponses, jamais contre et jamais pour son propre message, un par membre et par
  message ; le compte relu à partir des votes après chaque changement.
- `QaPolicyInterface`, qui décide qui pose des questions, répond, vote et modère dans une section ; `OpenQaPolicy` par
  défaut, avec les `moderators` de la configuration.
- Des reconnaissances de l'auteur d'un message plébiscité ou accepté par `RecognitionsInterface`, retirées exactement ;
  aucune par défaut, ou la réputation de `phil/reputation` par `reputation.service` et `reputation.kinds`.
- `QaPages` : les questions d'une section par Newest, Active, Unanswered, Top ou Hot, les égalités départagées par la
  plus récente puis par l'identifiant ; la page d'une question avec sa réponse acceptée d'abord et les autres selon le
  tri Best de `phil/ranking`, les plus récentes ou les plus anciennes ; les messages pour lesquels un membre a voté.
- La clé Hot de `phil/ranking` stockée sur chaque question avec l'instant où elle tombe à zéro, et
  `QaMaintenance::refreshKeys()`, qui rafraîchit par lots bornés les clés qui décroissent encore.
- `QaMaintenance::remindAcceptance()` : un rappel, `AcceptanceReminderDue`, pour une question répondue sans réponse
  acceptée après `reminder_days` ; jamais par défaut.
- `QaMaintenance::forgetMember()` : les votes d'un membre effacé retirés avec ce qu'ils ont donné, ses messages, ses
  acceptations et ses fermetures confiés au membre `stand_in`.
- `QaPageJsonLd` : le `QAPage` de schema.org d'une page, et son encodage échappé pour un élément `<script>`.
- Des magasins Doctrine et mémoire, avec le mapping par attributs de Doctrine ajouté à l'ORM : `phil_qa_question`,
  `phil_qa_answer` et `phil_qa_vote`.
- Des événements PSR-14 qui ne portent que des identifiants : `QuestionAsked`, `QuestionClosed`, `QuestionReopened`,
  `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`, `AnswerUnaccepted`, `AcceptanceReminderDue`.
- La configuration du bundle `phil_qa` : magasin, gestionnaire d'entités, politique, modérateurs, classeur, réputation,
  une réponse par membre, délai de rappel et remplaçant.
- Un banc d'essai de la page la plus remplie d'une question et de la liste Hot.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
