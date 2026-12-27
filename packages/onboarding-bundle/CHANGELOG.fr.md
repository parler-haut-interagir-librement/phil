<!-- phil-dev source-sha256=02f83984048086e421aa45eaa95c32bea5bc07bc019bcb9d0a3ce26e86e1f41a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/onboarding-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- La réponse à un changement, en JSON ou par une redirection selon `Accept`, porte `Vary: Accept`, pour qu'un cache
  garde les deux formes à part.

## 0.3.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_onboarding.kit_subdirectory`, la classe `KitComponents` et
  `phil_onboarding_kit()` disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `phil_onboarding_kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.2.6-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/settings-bundle` 0.4, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les boutons de la liste et de la visite prennent la variante par défaut du nouveau `Button` de
  `phil/ux-kit-bundle`, `primary`, qui n'écrit ni `data-variant` ni `data-size`.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.5-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Corrigé

- La visite guidée donne au traducteur les paramètres de sa progression, `%current%` et `%total%`, tels quels : le
  contrôleur Stimulus les remplit à chaque étape, et Symfony Language Tools ne signale plus un message dont les
  paramètres ne correspondent pas.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.2.4-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/settings-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.2.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.2.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-08

### Sécurité

### Corrigé

- Les moments de début, de mise à jour, de fin et de rejet d'une progression sont stockés en UTC
  (`datetime_utc_immutable`) et relus comme le même instant : avec `datetime_immutable`, l'heure murale était gardée et
  relue dans le fuseau horaire par défaut de PHP, si bien qu'un moment pris en UTC revenait décalé de plusieurs heures
  partout où ce fuseau n'est pas l'UTC. La colonne reste un `DATETIME` ; les lignes écrites auparavant, par une
  application dont le fuseau n'est pas l'UTC, contiennent son heure locale et sont maintenant lues comme de l'UTC.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.2.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déclare obsolète
  (DEP0205).
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3 et `phil/settings-bundle` 0.2, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/service-contracts` 3.8) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2, …).

## 0.2.0-alpha - 2026-11-18

L'utilisateur et le parcours d'une progression se comparent octet par octet sur MySQL et MariaDB. Voir
[Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Ajouté

- `Infrastructure\Doctrine\BinaryKeysListener`, sur l'événement `loadClassMetadata` de l'ORM, et ses `FIELDS` : les
  champs des entités du bundle qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- Sur MySQL et MariaDB, `user_identifier` et `flow` de `phil_onboarding_progress` prennent le jeu de caractères
  `utf8mb4` et la collation `utf8mb4_bin` dans le schéma que génère l'ORM, par
  `Infrastructure\Doctrine\BinaryKeysListener`, enregistré avec le stockage Doctrine. PostgreSQL et SQLite gardent leur
  valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, l'utilisateur `ann` lisait, reprenait et
  rejetait la progression d'accueil d'`Ann`, et la clé primaire refusait la première progression de celui qui arrivait
  en second.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `PhilOnboardingBundle`, configuré sous `phil_onboarding` : le stockage (`doctrine` ou `memory`), le gestionnaire
  d'entités, l'utilisateur courant, la préférence de visite, les octrois des réponses, le sous-répertoire des recettes
  de la trousse et les parcours ; le mappage Doctrine, le jeton CSRF sans état, les ressources et
  le réglage `onboarding.tours` de `phil/settings-bundle` ajoutés au début.
- `FlowDefinition` et `StepDefinition` : d'une à cent étapes, chacune avec son identifiant, les clés de traduction de
  son titre et de sa description, sa route et ses paramètres, le sélecteur CSS de sa cible, son `Completion` —
  manuel, événement, vérificateur ou question —, la possibilité de la sauter, et sa place `before` ou `after` d'autres
  étapes, maintenue par `Ordering`.
- `Question` et `Choice` : de deux à vingt choix, un seul ou plusieurs choisis, chacun accordant jusqu'à vingt rôles et
  vingt abonnements nommés comme l'application les nomme ; `InvalidAnswer` pour une réponse que la question ne peut
  pas prendre.
- `AsOnboardingFlow` et `AsOnboardingStep`, les déclarations par attributs, une question parmi elles ; un vérificateur
  qui déclare sa propre étape la vérifie.
- `FlowCatalog`, construit à partir de la configuration et des attributs, vérifié à la compilation du conteneur : un
  identifiant mal formé, une étape en double, un parcours manquant, un vérificateur qui n'en est pas un, un ordre
  circulaire, un choix qui accorde quelque chose sans `AnswerGrants` de l'application l'arrêtent.
- `Progress`, l'entité de l'endroit où en est un utilisateur dans un parcours, clé par identifiant d'utilisateur et
  parcours, avec le `StepState` et le moment de chaque étape, le début, la fin et le rejet, à la seconde près en UTC ;
  `ProgressRepository`, avec des stockages Doctrine et en mémoire, et `ProgressNotSaved` pour une progression gardée
  d'abord par une autre requête.
- `Onboarding` : `progress()`, qui interroge les vérificateurs, `complete()`, `markDone()`, `answer()`, qui remet les
  octrois des choix à l'application avant de consigner l'étape, `skip()`, `dismiss()`, `reset()` et `forget()` ;
  `FlowProgress` et `StepProgress` ; `Answer`.
- Les ports `CurrentUser`, avec `SecurityCurrentUser` ; `StepChecker` ; `AnswerGrants`, avec `NoAnswerGrants`, par
  lequel l'application accorde des rôles et des abonnements que le bundle n'écrit jamais ; `TourPreference`, avec
  `AlwaysTours` et `SettingsTourPreference` ; `NamesOnboardingUser`, pour un événement qui nomme son utilisateur.
- `EventCompletion`, l'écouteur des événements qui accomplissent des étapes.
- `OnboardingPrivacy` : la progression d'un utilisateur dans l'exportation et l'effacement de `phil/privacy-bundle`.
- Les événements `StepCompleted`, `QuestionAnswered`, `StepSkipped`, `FlowFinished`, `FlowDismissed` et `FlowReset`,
  faits d'identifiants.
- `OnboardingController` et `config/routes.php` : cocher, répondre, sauter, rejeter et réinitialiser, vérifiés par
  `OnboardingRequest` contre le jeton CSRF sans état `phil_onboarding`, avec une réponse en JSON ou par une
  redirection.
- `OnboardingView`, les fonctions Twig `onboarding_progress()`, `onboarding_checklist()`, `onboarding_tour()` et
  `phil_onboarding_kit()`, et les composants `PhilOnboarding:Checklist` et `PhilOnboarding:Tour`, dont les boutons sont
  la recette `Button` de la trousse, nommée par `KitComponents` et `KitSubdirectoryPass` d'après le sous-répertoire des
  composants du Symfony UX Toolkit ou l'option `kit_subdirectory` ; le formulaire d'une question, ses choix dans un
  `<fieldset>`.
- Le contrôleur Stimulus `tour` : les cibles mises en évidence tour à tour, suivant, précédent, sauter et terminer, les
  flèches et Échap, le focus conservé, un état pour les lecteurs d'écran, le mouvement réduit ; sa feuille de style
  `onboarding.css`.
- Les traductions en anglais et en français.
- `OnboardingException`, implémentée par `InvalidFlow`, `InvalidProgress`, `InvalidAnswer`, `ProgressNotSaved`,
  `UnknownFlow` et `StepRefused`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_onboarding.yaml` sans parcours et
  `config/routes/phil_onboarding.yaml` avec les points de terminaison de la liste de contrôle et de la visite.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
