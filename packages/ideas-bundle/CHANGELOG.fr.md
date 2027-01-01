<!-- phil-dev source-sha256=1f894af4b41bce1ab1db7f6a996a704176b00893cfb6dbec32fad3f614b0f191 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ideas-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

### Modifié

- **Rupture** : `IdeaRepositoryInterface` gagne `change()`, `updatesBy()` et `consultationsBy()` : un magasin à vous
  les implémente.
- Les dépendances de développement prennent `phil/poll-bundle` 0.6, sa dernière version de sécurité, et aucune
  antérieure.
- Refuse `phil/poll-bundle` avant la 0.6, sa dernière version de sécurité, quand il est installé.

### Corrigé

- Deux membres qui appuient une idée en même temps sont tous deux dans son compte, et `ResponseThresholdReached` est
  envoyé une seule fois : les appuis sont comptés sur l'idée relue sous un verrou.
- Appuyer une idée, retirer un appui ou fusionner dans une idée qu'une autre requête supprime entre-temps lance
  `IdeaNotFound`, et n'annonce rien.
- Le bouton d'appui dit son compte dans son nom accessible, avant ce qu'il fait : la commande vocale ne le trouvait pas
  par le texte montré, et un lecteur d'écran ne disait jamais le compte. Une copie de `support.html.twig` dans
  l'application reprend le changement.
- L'export d'un membre donne les changements de statut et les réponses qu'il a écrits comme modérateur, sous `updates`,
  les consultations qu'il a ouvertes ou fermées, avec la question, sous `consultations`, et l'identifiant de chaque idée
  écrite ou appuyée.

## 0.4.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03). Sur PostgreSQL, il n'y
a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, l'appui d'`ann` est compté après celui d'`Ann`, et ne l'enlève plus ; effacer l'une n'efface
  plus l'autre, et le tableau `News` n'est plus lu pour `news` : ces colonnes ne fixaient aucune collation, si bien
  qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- **Rupture** : l'identifiant d'un membre qui finit par une espace est refusé, `InvalidIdea` : `utf8mb4_bin` ignore
  l'espace, et MySQL et MariaDB prendraient deux membres pour un seul. Ce qu'une version précédente a écrit sous un tel
  identifiant n'est jamais lu, compté ni enlevé pour le membre sans l'espace ; le guide dit comment le réparer.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/ideas.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Les sauts de ligne d'un texte sont écrits en `<br>` : ils se voient aussi dans une mise en page de l'application.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `IdeasPrivacy` exporte autant qu'il efface : une demande d'accès de `phil/privacy-bundle` 0.6.4 ou plus récent donne
  les idées qu'un membre a écrites et celles qu'il appuie. `IdeasMaintenance::export()` donne les mêmes données à une
  application qui ne l'a pas.

### Modifié

- **Rupture** : `IdeaRepositoryInterface` gagne `ideasBy()` et `supportsAfter()` : votre propre stockage les réalise.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/poll-bundle` 0.5, la version mineure qui sort avec lui, et aucune plus
  ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Les gabarits Twig `@PhilIdeas/ideas.html.twig`, `idea.html.twig` et `support.html.twig`, avec leur propre mise en
  page et leurs messages en anglais et en français dans le domaine `phil_ideas` : les idées d'un tableau avec leurs
  ordres, leurs filtres de statut, leurs appuis et leurs pages ; la page d'une idée avec l'avis d'une idée fusionnée,
  sa réponse officielle ou l'avis du seuil atteint, et son historique ; le bouton d'appui, un simple formulaire avec
  `aria-pressed`, montré seulement tant que l'idée est considérée. Le texte s'affiche en texte brut tant que
  l'application ne remplace pas le bloc `idea_body` ; ses formulaires vont dans `submit_idea`, `idea_actions` et
  `comments`.
- `IdeasPrivacy` : avec phil/privacy-bundle installé, le module `ideas` d'une demande d'effacement, par
  `IdeasMaintenance::forgetMember()`.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `PhilIdeasBundle` et sa configuration `phil_ideas` : le magasin et son gestionnaire d'entités, la politique ou les
  modérateurs de tous les tableaux et de chaque tableau, le classeur, le budget d'appuis et le seuil de réponse de tous
  les tableaux et de chaque tableau, ou un service qui les donne, les consultations et le remplaçant des membres
  effacés.
- `Ideas` : des idées soumises à un tableau, avec un titre de 10 à 150 caractères et un texte d'au plus 20 000 ;
  révisions et suppressions par l'auteur tant que l'idée est ouverte, par un modérateur ensuite ; une idée vers
  laquelle pointent des doublons, ou qu'une consultation ouverte offre, est gardée ; `show()` suit une fusion jusqu'à
  l'idée à montrer.
- `Supports` : un appui par membre et par idée, jamais contre, jamais pour sa propre idée, jamais pour une idée faite,
  refusée ou fusionnée, même quand deux requêtes appuient en même temps ; le compte relu après chaque changement ; un
  budget facultatif d'appuis actifs par membre et par tableau, recompté une fois l'appui ajouté pour que deux requêtes
  simultanées n'en dépensent jamais un de plus ; `supportedAmong()` en une requête pour au plus 200 idées ;
  `remaining()`.
- `Statuses` : les statuts publics ouverte, à l'étude, prévue, en cours, faite et refusée ; le même statut deux fois et
  le statut fusionné refusés ; une raison exigée pour refuser ; la raison d'un statut gardée comme réponse officielle ;
  des réponses qui laissent le statut tel quel ; l'historique d'une idée ; les idées qui attendent une réponse.
- Des appuis qui changent de côté quand une idée cesse d'être considérée, ou l'est de nouveau, en une seule mise à
  jour : ceux d'une idée faite ou refusée ne comptent plus dans les budgets, et comptent de nouveau, même au-delà d'un
  budget dépensé entre-temps, quand elle est reconsidérée.
- Le seuil de réponse : marqué une fois, `ResponseThresholdReached` envoyé une fois, l'idée listée jusqu'à ce qu'on y
  réponde.
- `Merges` : un doublon fusionné dans une idée de son tableau ; ses appuis déplacés une fois par membre, l'auteur de
  l'idée n'en gagnant aucun pour lui-même, actifs seulement tant que l'idée est considérée ; les doublons du doublon
  repointés vers l'idée, toujours à un pas ; ni une idée déjà fusionnée ni une idée d'une consultation ouverte
  fusionnées.
- `IdeaPages` : des listes par Hot — la clé Hot de `phil/ranking`, gardée et rafraîchie par lots —, Top, New et Active,
  filtrées par statut ; la feuille de route, les idées prévues et en cours.
- `Consultations` : un choix parmi 2 à 20 idées considérées d'un tableau, par un sondage à bulletin unique, multiple ou
  classé, ouvert et fermé par un modérateur ou fermé à son échéance ; le résultat gardé une fois par une mise à jour
  conditionnelle, l'autre fermeture le relisant, et `ConsultationClosed` envoyé une fois.
- `ConsultationPollsInterface` et `PollBundleConsultations`, son adaptateur pour phil/poll-bundle : bulletins
  nominatifs, résultats après la clôture, le sujet `phil_ideas.consultation:<id>`, le sondage créé et fermé au nom du
  membre qui a ouvert la consultation.
- `IdeasMaintenance` : le rafraîchissement des clés Hot qui décroissent encore, par lots bornés, et l'oubli d'un membre
  effacé, dont les appuis partent par lots de 500 et dont les idées, mises à jour, réponses et consultations vont au
  remplaçant.
- La commande `phil:ideas:maintain`, avec symfony/console.
- `IdeasPolicyInterface` avec `OpenIdeasPolicy`, `BoardRulesInterface` avec `ConfiguredBoardRules`.
- `IdeaRepositoryInterface`, avec `DoctrineIdeaRepository` — quatre tables mappées par attributs, indexées pour les
  listes, les budgets et les consultations — et `InMemoryIdeaRepository` pour les tests, tous deux tenus aux mêmes
  tests de contrat.
- Les événements `IdeaSubmitted`, `IdeaRevised`, `IdeaDeleted`, `IdeaSupported`, `SupportWithdrawn`,
  `IdeaStatusChanged`, `IdeaResponded`, `ResponseThresholdReached`, `IdeaMerged`, `ConsultationOpened` et
  `ConsultationClosed`, qui ne portent que des identifiants.
- Le squelette du paquet, la documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`,
  chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
