<!-- phil-dev source-sha256=ab49916bc2fb04c5482254f13003188128f0f292152df6a33d5880ae8fb9e394 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/courses-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.11.0-alpha.

**À la mise à niveau** : exécutez la migration que le prochain `doctrine:migrations:diff` écrit, ou les instructions de
`CourseTables::upgrade()`, avant le nouveau code, qui lit deux nouvelles colonnes et une nouvelle table ; chaque ligne
est gardée. Refaites ensuite l'effacement des personnes déjà effacées : leurs inscriptions sont encore là. Une
application qui a son propre entrepôt, un `CourseCheckout` ou un gabarit par-dessus le relevé a d'autres étapes à suivre.
Voir [Mise à niveau depuis 0.10](doc/fr/installation.md#mise-à-niveau-depuis-010).

### Sécurité

- Avec `phil/privacy-bundle`, le module `courses_enrollments` donne les inscriptions, la progression et les demandes de
  seconde chance d'un apprenant dans une demande d'accès, et les supprime à l'effacement, qui les laissait. Le nom de qui
  a décidé une demande en part aussi. Voir [Vie privée](doc/fr/course-model.md#vie-privée).
- Un avis de formation encore en file est abandonné à sa livraison si l'apprenant a été effacé, a terminé le cours ou a
  commencé un autre cycle : il réécrivait son identifiant après un effacement. Exige `phil/notifications-bundle` 0.10
  quand il est installé.
- Une activité SCORM ne donne aucun essai au-delà de sa limite : fermer la page du dernier avant sa fin, puis relancer
  l'activité, comptait l'échec et commençait quand même une autre tentative.

### Ajouté

- `content`, `cmi5` et `scorm` acceptent `previous_secrets` : après un changement de secret, les adresses et les jetons
  signés sous un ancien tiennent jusqu'à leur expiration, au lieu de couper les sessions en cours. Voir
  [Changer un secret](doc/fr/security.md#changer-un-secret).
- `phil_courses_amount()`, la fonction Twig qui écrit un montant de crédits selon la langue.

### Corrigé

- La fin d'une session SCORM qui n'a pas pu être envoyée est renvoyée, comme la page le dit : toute seule, au retour du
  réseau et quand l'apprenant quitte la page. Le résultat était perdu. Une réponse qui n'est pas celle du point de
  terminaison, comme une page de connexion, ne passe plus pour une progression enregistrée, et une validation de plus de
  60 000 octets avec des accents est envoyée.
- Deux requêtes qui mettent fin en même temps à la même session SCORM comptent un seul échec, et une validation en
  retard ne la rouvre plus : la seconde est refusée. Un `ScormAttemptRepository` propre à l'application fait de même
  avec `ScormAttempt::follows()`.
- Un cours terminé pendant l'exécution de la formation reste terminé : le rappel de cette exécution effaçait
  l'achèvement et sa date de renouvellement, puis annonçait un retard.
- Un renouvellement n'oublie plus le travail qu'un apprenant a recommencé sous une autre assignation du même cours, et un
  achèvement plus récent que celui qui échoit remplit le nouveau cycle.
- Un avis de formation dont l'envoi échoue part à l'exécution suivante, et n'arrête plus l'exécution pour les apprenants
  d'après ; d'ici là, l'exécution finit en échec.
- Le rappel du dernier jour suit le jour du fuseau du site, aussi quand l'heure change.
- Un cours terminé de nouveau après son renouvellement est un autre achèvement pour `phil/certificates-bundle` : il
  reçoit son propre certificat, au lieu de l'ancien avec son ancienne date.
- Un fichier de résultats importé de nouveau ne compte plus ses échecs deux fois : chaque ligne déjà importée est
  laissée, et la commande dit combien. Les fichiers importés avant cette version ne sont pas connus.
- `phil:courses:import-results` refuse un fichier dont la première ligne n'a pas `learner`, `item` ou `status`, ou nomme
  une colonne deux fois, avant d'inscrire qui que ce soit.
- Un cours se vend une unité à la fois : une commande en facturait plusieurs, et inscrivait son acheteur une seule fois.
  Exige `phil/commerce-bundle` 0.9 quand il est installé.
- La page du relevé montre le jour de chaque achèvement dans le fuseau du site, le même dans son `datetime`, et écrit les
  crédits selon la langue.
- La documentation dit ce qu'un groupe dissous et un changement de `ceu_hours` font à ce qui précède.
- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.
- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

### Modifié

- **Rupture** : `EnrollmentRepository` gagne `restart()`, `removeOf()`, `claimImport()` et `releaseImport()`, et perd
  `removeProgresses()` ; `RetryRequestRepository` gagne `ofEnrollments()` et `forgetDecider()` ; `AssignmentRepository`
  gagne `claimNotices()` et `returnNotices()`, et son `replaceObligation()` refuse un rappel sur une obligation terminée,
  et un renouvellement sur une qui ne l'est pas.
- **Rupture** : `Enrollments::renew()` dit s'il a rouvert l'inscription, et laisse telle quelle celle qui n'est pas
  terminée.
- `phil:courses:training` échoue, et `RunTrainingHandler` lève une exception, quand un avis n'a pas pu partir.
- Les dépendances de développement prennent `phil/certificates-bundle` 0.5, sa dernière version de sécurité, et aucune
  antérieure.
- Refuse `phil/certificates-bundle` avant la 0.5, sa dernière version de sécurité, quand il est installé.
- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

## 0.10.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
ou les instructions de `CourseTables::upgrade()`, qui amènent les identifiants à `utf8mb4_bin` et gardent chaque ligne ;
elle s'arrête si deux documents d'état d'une activité ne diffèrent que par des espaces finales. Ce que la collation
avait confondu reste à réparer. Voir [Mise à niveau depuis 0.9](doc/fr/installation.md#mise-à-niveau-depuis-09). Sur
PostgreSQL, il n'y a rien à exécuter.

Les ports des entrepôts ont changé, ce qui touche une application qui a le sien : `LearningRecordStore::store()` et
`saveState()` reçoivent la session de lancement qui écrit, et `LaunchSessionRepository::add()`,
`ScormAttemptRepository::add()` et `LearningPathRepository::addEnrollment()` gardent ce qui est nouveau, `save()` et
`saveEnrollment()` ne changeant que ce qui est là.

Les index uniques sont déjà là sous les mêmes noms sur MySQL et PostgreSQL. Si une migration qui les retirait a été
exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les rajoute. Sur SQLite, le prochain diff, ou `CourseTables::upgrade()`, écrit une migration qui reconstruit les tables avec
leurs lignes ; d'ici là, les anciennes contraintes refusent toujours les doublons.

### Sécurité

- Une requête en cours pendant l'effacement des données d'un apprenant ne les réécrit plus : un énoncé, un document
  d'état ou une validation SCORM verrouille sa session ou sa tentative, attend l'effacement ou le fait attendre, et est
  refusé une fois sa session ou sa tentative supprimée ; un lancement ne ramène plus la session qu'il ferme, ni la fin
  d'un parcours une inscription effacée. Relancez l'effacement des apprenants déjà effacés dont une session a pu être
  ouverte à ce moment.
- Sur MySQL et MariaDB, `ann` ne reçoit plus les inscriptions, la progression, les obligations et le relevé d'`Ann`, et
  exporter ou effacer les données de l'une n'atteint plus celles de l'autre : ces colonnes ne fixaient aucune collation
  et confondaient la casse et les accents. `CourseTables` donne la collation `utf8mb4_bin` aux apprenants, aux personnes
  et aux groupes à qui un cours est assigné, à qui l'a assigné et à qui a décidé d'une nouvelle chance, et
  `CourseTables::upgrade()` modifie les tables déjà là.
- Sur MySQL et MariaDB, le catalogue de l'unité `Sales` n'est plus montré aux membres d'une unité `sales`, et le document
  d'état `bookmark` d'une activité ne remplace plus son document `Bookmark` : même cause, même collation.
- Les assignations, les unités et les documents d'état ne sont jamais lus sous un identifiant qui ne diffère que par des
  espaces finales, que `utf8mb4_bin` ignore : garder le second de deux documents d'état pareils lance `InvalidCourse`,
  répondu par `400`, et laisse le premier tel quel.
- La documentation montrait comment créer les tables sans l'ORM sans donner la plateforme à `CourseTables::configure()`,
  ce qui laissait chaque identifiant dans la collation du serveur, ceux des tentatives SCORM compris.
  `CourseTables::upgrade()` corrige aussi ces tables.
- Refuse `phil/commerce-bundle` avant la 0.8 : sur MySQL et MariaDB, ces versions prenaient l'une pour l'autre deux
  commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/organizations-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Corrigé

- Deux requêtes qui écrivent en même temps le même nouveau document d'état n'échouent plus : le dernier est gardé.
- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui empêchent d'écrire deux fois une
  inscription à un cours ou à un parcours, un enregistrement cmi5, une tentative SCORM ou la langue d'un cours
  équivalent, `uniq_phil_course_*` : chaque diff après le premier le faisait, et cette migration les enlevait sur MySQL
  et échouait sur PostgreSQL. Les tables les déclarent maintenant comme des index uniques, ce que Doctrine relit.

## 0.9.0-alpha - 2026-12-26

### Modifié

- **Rupture.** L'apprenant est l'acteur de `courses.training.overdue_manager`, et non plus l'entrée `learner` de ses
  données : un gabarit de l'application qui écrivait `%learner%`, un identifiant, écrit `%actor%`, son nom dans
  l'annuaire. Sans nom, le titre dit « dans votre équipe ». C'est un message ICU, qui demande `ext-intl`.
- **Rupture** : exige `phil/elearning-packages` 0.3, dont `PackageArchive::read()` prend un second argument,
  `?int $maxBytes = null` : l'archive d'un `PackageOpener` de votre cru l'ajoute.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/organizations-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Refuse `phil/certificates-bundle` avant la 0.4, sa version de sécurité, par un `conflict`.

- `NotificationsTrainingNotifier` et `TrainingController` prennent le fuseau horaire du site comme dernier argument.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- La date d'échéance d'un cours assigné était montrée un jour trop tard dans les avis, sur la page de l'apprenant et sur
  celle du gestionnaire, pour un site en UTC ou à l'ouest : un cours à terminer le 20 janvier affichait `2027-01-21`, et
  qui s'y fiait était en retard. Les trois montrent maintenant le dernier jour pour terminer le cours, dans
  `phil_courses.timezone`, que donne `Obligation::lastDay()`. Le moment où un cours passe en retard ne change pas. Une
  application qui a remplacé `training.html.twig` ou `training_admin.html.twig` affiche
  `status.obligation.lastDay(zone)` au lieu de `status.obligation.dueAt`.
- `phil:courses:assign` répond avec ce dernier jour et le fuseau horaire du site, et non plus avec le minuit suivant en
  UTC.

### Sécurité

- L'identifiant d'un apprenant effacé ne reste plus dans les avis de retard de la personne qui lui a assigné un cours.
  Ceux qui étaient déjà gardés partent avec la purge des notifications.
- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige au moins `phil/elearning-packages` 0.3.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées. Un manifeste trop gros est refusé avant d'être décompressé, `tincan.xml` compris (audit P-41).
- Les fichiers qu'un manifeste SCORM nomme sont bornés par `import.limits.references`, 50 000 par défaut, et ce que leur
  résolution lit par `import.limits.reference_bytes`, 16 Mio par défaut (audit P-87).
- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Une cellule CSV qui commence par un saut de ligne, ou par l'un des signes `=`, `+`, `-` et `@` en pleine largeur,
  que certains tableurs lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle pouvait
  s'exécuter comme une formule.
- Refuse `phil/reporting-bundle` avant la 0.4.5-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.8.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les dépendances de développement prennent `phil/audit-bundle` 0.4, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.
- Les boutons du plan et des secondes chances prennent les variantes `primary` et `danger` du nouveau Button de
  `phil/ux-kit-bundle`, qui remplacent `default` et `destructive`.
- Les dépendances de développement prennent `phil/organizations-bundle` 0.4, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- La page d'un catalogue lit ensemble les inscriptions et les achèvements de l'apprenant : elle les lisait pour chaque
  cours. `Completions::completed()` répond pour une liste de cours, et le port `EquivalenceRepository` gagne
  `memberships()`.
- Un test tient la page d'un catalogue à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.7.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- L'effacement d'un apprenant par `TrainingPrivacy` supprime les assignations faites à lui seul : leur colonne
  `assignee` le nommait encore, et la tâche suivante de la formation lui redonnait une obligation. Un test lit les
  lignes brutes des parcours et de la formation après un effacement, avec `AssertsRawErasure` de `phil/privacy-bundle`.
- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Les fichiers d'un paquet nommés `.wasm`, `.mov`, `.csv` ou `.srt` restent des téléchargements, en
  `application/octet-stream` avec `Content-Disposition: attachment`, chacun épinglé par un test : ils sont laissés hors
  de la table des types servis en ligne à dessein.

## 0.7.1-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/audit-bundle` 0.3 et `phil/money` 0.2, les versions mineures publiées
  le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, `phil/reporting-bundle` 0.4 et `phil/ux-kit` 0.9,
  les versions mineures publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/serializer` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.7.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- `AssignmentRepository::replaceObligation()` enregistre une obligation seulement si sa ligne porte encore le cycle et
  les rappels avec lesquels elle a été lue, et dit si elle l'a fait. Une implémentation propre à l'application l'ajoute.

### Modifié

- Une exécution de la formation obligatoire note chaque rappel et chaque renouvellement par `replaceObligation()` avant
  d'envoyer quoi que ce soit : quand deux exécutions agissent sur la même obligation en même temps — deux *workers* sans
  verrou partagé, une exécution que Messenger livre de nouveau —, seule celle dont l'écriture aboutit envoie le rappel,
  avertit la personne qui a assigné le cours, distribue `ObligationOverdue` ou `ObligationRenewed`, et renouvelle
  l'inscription. L'inscription est renouvelée après l'enregistrement de l'obligation, et non plus avant.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.6.1-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.
- La route de l'origine du contenu prend le cours en tête du chemin d'un fichier avec `Requirement::UUID` de
  symfony/routing au lieu de sa propre expression : un fichier n'est désormais routé que sous un identifiant de cours
  qui est un UUID de version 1 ou 3 à 8 avec sa variante RFC 9562, en minuscules, comme le tire `CourseId::generate()`.

### Sécurité

- Les points de terminaison xAPI de `Cmi5Controller`, hors du pare-feu de l'application, lisaient le corps entier avant
  sa borne : les déclarations avant `StatementBatch::MAX_BYTES` (1 Mio), un document d'état avant `STATE_BYTES`
  (64 Kio). Les deux sont lus avec `RequestBody::read()` de phil/safe-http, jusqu'à un octet au-delà de la borne et pas
  plus loin, un `Content-Length` qui déclare davantage étant refusé avant qu'un octet soit lu ; les réponses sont
  inchangées, un `403` pour les déclarations et un `413` pour un document d'état.
- `ScormController::commit()` lit l'envoi avec `RequestBody::read()` : un `Content-Length` au-delà de `MAX_BYTES` est
  lu comme texte, si bien qu'une longueur trop grande pour un entier est refusée aussi.
- Exige `phil/safe-http` 0.3.0-alpha, jusqu'ici une dépendance de développement et une suggestion.

## 0.6.0-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5 et `phil/reporting-bundle` 0.3, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté
  de ces bundles.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages des catalogues
  lisent leur chaîne de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.
- La page d'un catalogue lit sa chaîne de requête dans `Infrastructure\Http\CatalogueQueryString` avec
  `#[MapQueryString]` et `skip_invalid_attributes`, puis `CatalogueQuery::of()` : une valeur du mauvais type ou qui
  n'est pas une des valeurs se lit encore comme la valeur par défaut, et une page au-delà de 1 000 se lit désormais
  comme la 1 000e au lieu de la première.
- L'horaire `phil_courses_training` est avec état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_courses_training` de Symfony 8.2, pour qu'un
  processus qui redémarre reprenne là où le dernier s'est arrêté, envoie une fois une exécution manquée, et s'exécute
  sous le verrou `scheduler_phil_courses_training` de `lock.factory` quand ce service existe. Le propre
  `scheduler.schedules.phil_courses_training` de l'application l'emporte sur ces options ; la doc dit comment partager
  le pool et le verrou entre les hôtes.

### Retiré

- `CatalogueQuery::fromQuery()`, dont `CatalogueQueryString` fait la lecture de la chaîne de requête.

### Sécurité

- Exige `phil/elearning-packages` 0.2.2-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.5.0-alpha - 2026-11-29

### Sécurité

- Les fichiers des paquets SCORM, cmi5 et xAPI importés étaient servis sur l'origine du contenu à quiconque
  connaissait l'identifiant d'un cours. Ils ne sont servis que sous un préfixe signé,
  `<base URL>/<expiry>.<signature>.<launch>/<course>/`, que donne chaque lancement : un HMAC-SHA256 du cours, du
  lancement — la tentative SCORM, la session cmi5 ou xAPI, ou l'inscription sans l'environnement d'exécution — et de
  l'expiration, sous une clé dérivée par HKDF-SHA256 de `content.secret`, qui vaut par défaut `kernel.secret`, comparé
  en temps constant. Un préfixe tient `content.url_ttl` secondes, deux heures par défaut. Les adresses relatives d'un
  paquet en héritent ; un préfixe forgé, modifié ou expiré, ou celui d'un autre cours, reçoit la réponse 404 comme un
  fichier manquant. La politique de sécurité du contenu des fichiers nomme leur répertoire signé au lieu de `'self'`.
- `ScormController::commit()` vérifiait sa limite de 2 Mio après avoir lu le corps entier quand aucun
  `Content-Length` n'était envoyé, avant les jetons CSRF et de tentative. Il lit le flux jusqu'à un octet au-delà de
  `MAX_BYTES` et pas plus loin.

### Modifié

- Les URL de lancement des fichiers d'un paquet changent : la route `phil_courses_content` est `/{prefix}/{path}`, et
  une adresse sans préfixe signé est introuvable. `ContentUrls` reçoit un `ContentSignatures` après son URL de base, et
  `ContentUrls::url()` l'identifiant du lancement après le cours. Un serveur web qui servait lui-même le répertoire de
  stockage ne convient plus : l'origine du contenu est routée vers l'application.

## 0.4.0-alpha - 2026-11-26

### Ajouté

- L'environnement d'exécution SCORM répond si un choix ou un saut vers une cible est valide :
  `adl.nav.request_valid.choice.{target=…}` et `adl.nav.request_valid.jump.{target=…}` se lisent `true` pour un
  élément d'où une activité du cours a été importée, et `false` pour toute autre cible. La page remet au contenu les
  cibles des 500 premières de ces activités, `ScormRuntime::MAX_TARGETS`, avec la session ; elles ne sont jamais
  gardées avec la tentative.
- Les réponses des interactions `fill-in`, `long-fill-in` et `performance` sont vérifiées selon leur format, dans le
  navigateur et sur le serveur, par le modèle de données de phil/elearning-packages.
- Une déclaration d'un autre verbe que `completed`, `passed` et `failed` sur l'activité xAPI lancée — `mastered`,
  `experienced`, un verbe de l'outil auteur — fait avancer la progression de l'apprenant par son résultat :
  `result.completion` vrai complète l'activité, un `result.success` booléen la réussit ou l'échoue, et un
  `mastery_score` décide du succès à partir de son pointage normalisé ; sans l'un ni l'autre, rien ne bouge.
- Un document d'état envoyé au point de terminaison xAPI est fusionné comme xAPI le demande des documents JSON :
  l'objet envoyé est gardé tel qu'écrit quand il n'y en a pas encore, sinon ses propriétés sont ajoutées à l'objet JSON
  gardé, ou remplacent celles du même nom, au premier niveau ; un `POST` de quoi que ce soit d'autre qu'un objet JSON,
  ou par-dessus un document qui n'en est pas un, répond `400`, et le document fusionné est borné à 64 Kio. Un `PUT`
  remplace encore le document en entier.
- L'importation d'un paquet xAPI note les bonnes réponses de ses questions qui nomment un composant que la question ne
  déclare pas, à partir du lecteur de phil/elearning-packages.
- Les catalogues de cours : `Catalogues`, un catalogue public montré à tous, visiteurs déconnectés compris, et les
  catalogues des unités d'une organisation, chacun montré aux apprenants que le port `LearnerUnits` nomme pour cette
  unité ; des cours offerts à la fin ou avant un autre — 1 000 par catalogue au plus —, déplacés et retirés, chacun
  ouvert à l'auto-inscription ou non, gratuit ou à un `CoursePrice`, avec 10 étiquettes au plus ; `browse()`, une page
  de 20 cours filtrés par mots, étiquette et prix, triés selon leur place, par titre, le plus récent d'abord ou par
  prix, un groupe de cours équivalents listé une fois dans la langue de l'apprenant, avec où en est l'apprenant dans
  chacun — inscrit, terminé ou un cours équivalent terminé, obligatoire pour lui — ; `enroll()`, l'auto-inscription à
  un cours gratuit, `EnrollmentRefused` sinon ; `grantPurchase()`, l'inscription à un cours payé. `Catalogue`,
  `CatalogueEntry`, `CatalogueId`, `CatalogueAudience`, `CatalogueSort`, `PriceFilter`, `OfferedCourse`,
  `CatalogueQuery`, `CataloguePage`, `CatalogueItem`, le port `CatalogueRepository` et `DbalCatalogueRepository`, avec
  les tables `phil_course_catalogue` et `phil_course_catalogue_entry` ; retirer un cours retire ses entrées dans les
  catalogues.
- `OrganizationsLearnerUnits` : avec phil/organizations-bundle enregistré, les unités d'un apprenant et les unités
  au-dessus d'elles tirées de son arbre d'unités, dans chaque organisation dont l'apprenant est membre ; l'option
  `phil_courses.catalogues.units_below`, vraie par défaut, fausse pour garder le catalogue d'une unité à ses propres
  membres ; l'option `phil_courses.catalogues.learner_units` nomme un autre `LearnerUnits`.
- Les cours vendus par phil/commerce-bundle, quand il est enregistré : `CourseSellables`, le `SellableResolver` des
  références de type `course`, `<catalogue>/<course>`, au prix du cours dans ce catalogue sous la catégorie de taxe
  `phil_courses.catalogues.tax_category` ; `CoursePurchases`, qui inscrit le client d'une commande à ses cours à chaque
  `OrderPurchased` ; le port `CourseCheckout`, nommé dans `phil_courses.catalogues.checkout`, qui envoie l'apprenant au
  panier de l'application, à une adresse du site lui-même.
- Les pages des catalogues, `phil_courses_catalogues`, `phil_courses_catalogue` et `phil_courses_catalogue_enroll`,
  avec les recettes `Button`, `Badge`, `Input` et `NativeSelect` du kit, leurs textes `catalogue.*` en anglais et en
  français, et la fonction Twig `phil_courses_price()`.
- La cible de fuzzing `catalogue-query`, sur la chaîne de requête d'une page de catalogue, et le banc d'essai d'une
  page d'un catalogue de 500 cours.
- La page de documentation des catalogues.
- Les achèvements des relevés comme source de formation de phil/reporting-bundle, quand il est enregistré et que la
  formation obligatoire est activée : `CoursesTrainingSource`, une activité pour chaque achèvement de la période, ses
  heures tirées des crédits qu'il a accordés — des unités d'éducation continue à `phil_courses.reporting.ceu_hours`
  heures chacune, 10 par défaut —, son coût tiré du port `TrainingCosts` et de `TrainingCost`, son unité du port
  `TrainingUnits` ; les options `phil_courses.reporting.enabled`, `currency`, `ceu_hours`, `costs` et `units` ;
  `OrganizationsTrainingUnits`, l'unité de l'apprenant tirée de l'arbre d'unités de phil/organizations-bundle quand il
  est enregistré ; `TranscriptRepository::completedBetween()`, les achèvements d'une période lus ligne par ligne, et
  l'index `idx_phil_course_transcript_completed` qu'ajoute `CourseTables::upgrade()` ; la constante
  `Credits::CEU_HOURS` ; la page de documentation des rapports de formation.

## 0.3.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement acceptent `phil/certificates-bundle` 0.3, `phil/notifications-bundle` 0.4 et
  `phil/ux-kit` 0.6, les versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet
  s'installe seul à côté de ces paquets.

### Corrigé

- La page du relevé : la cellule d'en-tête de chaque rangée de totaux, « Total », ne couvre que la première colonne, la
  deuxième cellule est vide, pour qu'aucune cellule d'en-tête du tableau ne s'étende sur deux colonnes.

## 0.3.0-alpha - 2026-11-24

Les paquets xAPI sont importés par le lecteur de phil/elearning-packages, les cours se suivent dans des parcours
d'apprentissage, et une même formation donnée en plusieurs langues forme un groupe de cours équivalents. Une version
mineure et non un correctif : cinq tables sont ajoutées, et `Completions` répond l'achèvement d'un cours équivalent et
reçoit `Equivalences` comme deuxième argument.

### Ajouté

- `ElearningXapiPackageReader`, le lecteur de paquets xAPI sur le `XapiCourseReader` de phil/elearning-packages : le
  `tincan.xml` de l'archive lu dans les limites de l'importation, l'IRI, le titre et la description de l'activité du
  cours dans la langue de l'importation, les activités lançables dans l'ordre du paquet, les notes de la lecture comme
  avertissements de l'importation, ses refus comme `PackageRefused`.
- Les parcours d'apprentissage : `LearningPaths`, une suite ordonnée de cours, chaque étape obligatoire ou non et
  attendant des cours placés avant elle — 100 étapes et 50 préalables par étape au plus —, ajoutée à la fin ou avant
  une autre étape, retirée du parcours et des préalables des autres ; `enroll()`, qui inscrit l'apprenant au parcours
  une fois, puis à chaque cours dont il a terminé les préalables ; `progress()`, avec `PathProgress`, `StepStatus` et
  `StepState` ; `advance()` et `completion()`. `PathCompletions` fait avancer les inscriptions ouvertes de l'apprenant
  dans les parcours qui contiennent un cours à chaque `CourseCompleted`, et termine un parcours une fois ses étapes
  obligatoires terminées.
- `LearningPath`, `PathStep`, `PathEnrollment`, `LearningPathId`, `PathEnrollmentId`, les événements
  `LearnerEnrolledInPath` et `PathCompleted`, le port `LearningPathRepository` et `DbalLearningPathRepository`, avec
  les tables `phil_course_path`, `phil_course_path_step` et `phil_course_path_enrollment`.
- `CertificatesCourseCompletions` répond à une source d'achèvement `path:<identifier>` avec l'inscription de
  l'apprenant au parcours terminé.
- `PathsPrivacy` : les inscriptions d'un apprenant aux parcours dans les demandes d'accès et d'effacement de
  phil/privacy-bundle, sous le module `courses_paths`.
- Les groupes de cours équivalents : `Equivalences`, un cours par langue dans un groupe — 50 cours au plus, un cours
  dans un groupe au plus —, `equivalents()` et `courseFor()`, le cours de la langue de l'apprenant par son étiquette,
  puis par sa langue principale ; `EquivalenceGroup`, `EquivalentCourse`, `EquivalenceGroupId`, `LanguageTag`, le port
  `EquivalenceRepository` et `DbalEquivalenceRepository`, avec les tables `phil_course_equivalence` et
  `phil_course_equivalent`.
- Le plan liste les autres cours du groupe du cours, et la route `phil_courses_language`, `GET /{course}/language`,
  redirige vers le cours de la locale de la requête ; la traduction `outline.equivalents` en anglais et en français.
- Les pages de documentation des parcours d'apprentissage et des cours équivalents.

### Modifié

- Un paquet xAPI est importé par `ElearningXapiPackageReader` quand `phil_courses.import.xapi_reader` est nul ; un
  service nommé là le remplace.
- `Completions::completion()` répond, pour un apprenant qui n'a pas terminé le cours lui-même, le plus ancien
  achèvement d'un cours équivalent ; `Completion::$course` nomme le cours terminé. `Completions` reçoit `Equivalences`
  comme deuxième argument.
- L'achèvement d'un cours remplit aussi les obligations portant sur ses cours équivalents, et un membre atteint par une
  affectation qui a terminé un cours équivalent commence terminé ; `Assignments` reçoit `Equivalences` comme dernier
  argument.
- Un cours sans crédits à lui accorde ceux du premier cours de son groupe, et un achèvement qui ne remplit aucune
  obligation alors que le relevé contient un cours équivalent l'y inscrit sans crédits ; `Transcripts` reçoit
  `Equivalences` comme dernier argument.
- Retirer un cours retire ses étapes dans les parcours d'apprentissage et sa place dans un groupe de cours
  équivalents.
- Le bundle est testé avec phil/notifications-bundle 0.2 et 0.3.
- `CertificatesCourseCompletions` et `CourseController` reçoivent `LearningPaths` et `Equivalences` comme dernier
  argument.
- Mise à niveau : `CourseTables::upgrade()` crée les cinq tables des parcours d'apprentissage et des cours
  équivalents ; avec l'ORM, `doctrine:migrations:diff` écrit la même migration. Une application qui implémente
  `CourseRepository` retire les étapes et l'appartenance au groupe d'un cours retiré.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.3, `phil/privacy-bundle` 0.3 et
  `phil/safe-http` 0.2, les versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet
  s'installe seul à côté de ces paquets.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `phil/elearning-packages` 0.2) et de
  chaque dépendance de développement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …). Les dates d'une ligne sont lues par le fournisseur de types de la connexion,
  comme le demande DBAL 4.6, au lieu du `Type::getType()` statique.

### Corrigé

- `phil/elearning-packages` 0.2 est accepté à côté de 0.1 : le paquet ne s'installait pas à côté de la version publiée
  le 2026-11-20.

### Sécurité

- Les jetons de tentative SCORM et les jetons de session cmi5 étaient le HMAC sous `scorm.secret` et `cmi5.secret`
  eux-mêmes, `%kernel.secret%` par défaut, avec lequel d'autres bundles calculaient leurs propres empreintes.
  `ScormTokens` et `Cmi5Tokens` dérivent leurs clés par HKDF-SHA256 sous `phil_courses.scorm_token` et
  `phil_courses.cmi5_token` (`ScormTokens::USAGE`, `Cmi5Tokens::USAGE`). Une session ouverte à la mise à jour perd son
  jeton : l'apprenant lance l'unité de nouveau.

## 0.2.0-alpha - 2026-11-20

Une tentative SCORM terminée s'ouvre pour révision, le temps permis est appliqué sur le serveur,
les enregistrements cmi5 d'un apprenant rejoignent les demandes d'accès et d'effacement, les paquets xAPI s'exécutent
comme activités, et les cours peuvent être affectés pour une échéance, rappelés, renouvelés pour une recertification,
et crédités dans un relevé. Une version mineure et non un correctif : un envoi qui atteint l'échéance d'une tentative
dont la limite de temps fait sortir la termine désormais, et un envoi plus tardif n'est plus gardé ;
`LaunchSessionRepository` a deux méthodes de plus et `EnrollmentRepository` une ; `phil_course_scorm_attempt` a deux
colonnes de plus et quatre tables sont ajoutées ; le format d'une importation est une `CourseOrigin` ; et le bundle
exige phil/recurrence. Les deux nouveaux budgets d'un manifeste sont des options du bundle, avec les valeurs par défaut
de phil/elearning-packages 0.1.2.

### Ajouté

- La recette Flex dans `recipe/0.2`, dont la configuration nomme `training.manager_role` ; `recipe/0.1` continue de
  servir les versions 0.1.
- `phil_courses.import.limits.manifest_nodes` et `phil_courses.import.limits.manifest_depth`, les nœuds XML d'un
  manifeste et la profondeur de ses éléments, passés à `PackageLimits`.
- La révision d'une tentative SCORM terminée : `POST /{course}/activities/{activity}/review`, la route
  `phil_courses_review`, le formulaire **Revoir la dernière tentative** du plan à côté d'une activité SCORM atteinte
  ayant une tentative terminée, `Learning::review()` et `reviewable()`, `ScormActivity::review()` et `reviewable()`,
  `ScormRuntime::review()` et `reviewable()`. Le contenu lit les données de la dernière tentative terminée de
  l'apprenant dans le mode `review`, sans crédit ; aucune session n'est ouverte, la page reçoit un jeton vide et
  n'envoie rien, la page de l'activité le dit avec un badge et sa région annoncée, et rien n'est enregistré.
- `ScormLaunch::$review` et `$remaining`, et les clés `review` et `remaining` de l'état remis au cadre.
- `AttemptRefused::ended()` : un envoi à une tentative terminée est refusé avec `409`, quel que soit son jeton.
- Les limites de temps des tentatives SCORM : `TimeLimit`, le temps du manifeste avec son action, le réglage propre à
  l'activité `time_limit` en secondes — de 1 à 35 999 999, vérifié par `ScormActivity::settings()` —, ou le plus
  court, le contenu recevant ce temps et son action. La plateforme compte les secondes que durent les sessions d'une
  tentative selon sa propre horloge, et termine la tentative à l'échéance avec la sortie `time-out` ; un envoi plus de
  `ScormRuntime::GRACE` secondes après elle n'est pas gardé ; une session laissée ouverte, ou une tentative suspendue,
  au-delà de son échéance se termine au lancement suivant ; une tentative terminée par son temps et ni terminée ni
  réussie compte comme échouée.
- `ScormAttempt::$elapsed`, `$sessionOpenedAt`, `spent()` et `expire()`, gardés dans les colonnes `elapsed` et
  `session_opened_at` de `phil_course_scorm_attempt`.
- `CommitAnswer::$remaining` et `$timeUp`, et les clés `remaining` et `time_up` des réponses de
  `POST /courses/scorm/commit` ; le contrôleur Stimulus `scorm-runtime` envoie à l'échéance et s'arrête une fois le
  temps écoulé.
- `Cmi5Privacy` : les sessions de lancement, les déclarations, les documents d'état et les notes des déclarations
  `satisfied` cmi5 des inscriptions d'un apprenant dans les demandes d'accès et d'effacement de phil/privacy-bundle,
  sous le module `courses_cmi5` ; avec un magasin d'enregistrements d'apprentissage distant ou celui de l'application,
  l'exportation nomme le magasin, les enregistrements qu'il garde et les inscriptions, et l'effacement le rapporte
  comme survivant.
- `LaunchSessionRepository::ofEnrollments()` et `removeOfEnrollments()` ; `DbalLearningRecordStore::statementsOf()`,
  `statesOf()` et `erase()` ; `HttpLearningRecordStore::$endpoint`, sans les identifiants.
- Les vecteurs de `tests/js/fixture/review.json`, exécutés par le serveur comme par le navigateur, et les traductions
  de la révision et du temps écoulé en anglais et en français.
- Le type d'activité `xapi`, `XapiActivity`, pour les activités des paquets xAPI : ses réglages `activity_id`, `url`
  ou `path` et `query`, `launch_method` et `mastery_score`. `XapiLauncher` la lance avec les paramètres `endpoint`,
  `auth`, `actor`, `registration` et `activity_id`, le jeton d'une session à elle donné tout de suite ; la session
  encore ouverte est abandonnée.
- `XapiStatements`, qui reçoit les déclarations d'une activité xAPI au point de terminaison xAPI de cmi5, `XapiRules`,
  qui les vérifie — l'acteur étant l'apprenant de la session, un verbe nommé par une IRI et jamais `voided`, un objet
  qui est une activité ou une référence de déclaration, l'inscription du lancement, un identifiant UUID, un pointage
  normalisé de -1 à 1 —, `XapiOutcomes`, qui lit l'achèvement, le succès et le pointage de `completed`, `passed` et
  `failed` sur l'activité lancée, avec son seuil de maîtrise, `XapiContext` et `XapiVerb`. Les documents d'état d'une
  activité xAPI appartiennent à son `activity_id`.
- `StatementBatch`, les bornes du corps d'une requête à la ressource des déclarations, partagées par cmi5 et xAPI.
- `LaunchUrl`, les paramètres d'un lancement ajoutés à l'URL de son contenu, avant son fragment.
- L'importation des paquets xAPI : une archive contenant `tincan.xml` et ni `cmi5.xml` ni `imsmanifest.xml` est lue
  par le port `XapiPackageReader`, nommé dans `phil_courses.import.xapi_reader`, en un `XapiPackage` d'activités
  `XapiLaunchable`, que `XapiPlanner` change en un cours d'un module ; sans lecteur, elle est refusée.
  `CourseOrigin::Xapi`.
- La formation obligatoire : `Assignments` affecte un cours à un apprenant, un groupe ou une unité pour un moment
  d'échéance, atteint les membres que nomme un adaptateur `AssigneeMembers` — au plus
  `phil_courses.training.max_members` —, les inscrit, donne à chacun une `Obligation` et le leur dit ; un membre qui a
  déjà terminé le cours commence terminé. `Assignment`, `AssigneeKind`, `ObligationState`, `TrainingStatus`, les cours
  de l'apprenant avec `of()` et ceux en retard ou bientôt dus avec `attention()`.
- `TrainingRun`, avec `TrainingReport` et `TrainingSettings` : les nouveaux membres des groupes et des unités, les
  rappels avant, au et après le moment d'échéance une fois par cycle, la personne qui a affecté le cours avisée une fois
  qu'il est en retard, et le renouvellement des recertifications ; les obligations lues un lot à la fois.
  `ReminderStage`, `TrainingNotice`.
- La recertification : une affectation renouvelée après 1 à 120 mois, son renouvellement lu par phil/recurrence par
  `Recertification`, le cycle suivant dû `phil_courses.training.renewal_grace_days` après lui, l'inscription de
  l'apprenant recommençant avec `Enrollments::renew()`, `Enrollment::reopen()` et
  `EnrollmentRepository::removeProgresses()`.
- `RunTraining`, son gestionnaire, et l'horaire `phil_courses_training` de Symfony Scheduler, chaque jour à
  `phil_courses.training.run_at` dans le fuseau horaire du site ; `phil:courses:training` l'exécute depuis la console.
- Le port `TrainingNotifier` et `NotificationsTrainingNotifier`, qui envoie les types `courses.training.assigned`,
  `due_soon`, `due`, `overdue`, `overdue_manager` et `renewed` par phil/notifications-bundle, des identifiants
  seulement ; le bundle les déclare, avec leurs gabarits en anglais et en français.
- Les crédits en unités d'éducation continue ou en heures, `Credits` et `CreditUnit`, fixés avec
  `Transcripts::credit()` ou `phil:courses:credits` ; `TrainingCompletions`, qui remplit les obligations puis inscrit
  chaque achèvement dans le relevé de l'apprenant, `TranscriptEntry` ; `Transcript`, ses totaux, son tableau et son
  CSV, dont les cellules qui se liraient comme des formules sont mises entre guillemets.
- Les pages `phil_courses_training` et `phil_courses_transcript` — comme page, `.json` et `.csv` — pour l'apprenant,
  et `phil_courses_admin_training` et `phil_courses_admin_transcript` pour les gestionnaires qui ont
  `phil_courses.training.manager_role` ; `TrainingController` et les gabarits `training`, `training_admin` et
  `transcript`.
- `phil:courses:assign`, qui affecte un cours pour le dernier jour où le terminer dans le fuseau horaire du site.
- `TrainingPrivacy` : les obligations et le relevé d'un apprenant dans les demandes d'accès et d'effacement de
  phil/privacy-bundle, sous le module `courses_training` ; les relevés survivent à un effacement avec
  `phil_courses.training.keep_transcripts`.
- Les événements `TrainingAssigned`, `ObligationOverdue`, `ObligationRenewed`, `EnrollmentRenewed` et
  `CreditsGranted`.
- Les tables `phil_course_assignment`, `phil_course_obligation`, `phil_course_transcript` et `phil_course_credits` ;
  `AssignmentRepository`, `TranscriptRepository`, `DbalAssignmentRepository` et `DbalTranscriptRepository`.
- La configuration `phil_courses.training`, et les pages de documentation des activités xAPI, de la formation
  obligatoire, et des crédits et relevés.

### Modifié

- Un envoi qui atteint l'échéance d'une tentative — le `time_limit` propre à son activité, ou un temps du manifeste
  dont l'action fait sortir — termine la session et la tentative, et un envoi plus de 30 secondes après elle n'est pas
  gardé.
- L'envoi d'une tentative terminée est refusé avec le message d'`AttemptRefused::ended()`, toujours `409`.
- Le contenu reçoit le temps permis tel que le lit la plateforme : le plus court de celui du manifeste et de celui de
  l'activité, écrit comme sa version écrit un temps.
- Mise à niveau : `CourseTables::upgrade()` ajoute les colonnes nullables `elapsed` et `session_opened_at` à
  `phil_course_scorm_attempt` ; avec l'ORM, `doctrine:migrations:diff` écrit la même migration. Les tentatives gardées
  avant comptent leur temps à partir de leur prochaine session.
- Mise à niveau : une application qui implémente `LaunchSessionRepository` ajoute `ofEnrollments()` et
  `removeOfEnrollments()`.
- Le point de terminaison xAPI reçoit les déclarations des sessions des activités xAPI par `XapiStatements`, et celles
  de cmi5 par les règles de cmi5 ; `Cmi5Controller` reçoit `XapiStatements` comme dernier argument.
- `Cmi5Privacy` donne et efface les sessions de lancement et les déclarations des activités xAPI avec celles de cmi5.
- `ImportPlan::$format` et `ImportReport::$format` sont une `CourseOrigin`, des mêmes valeurs que le format du paquet ;
  `CourseOrigin::of()` nomme l'origine d'un format par sa valeur.
- Le bundle exige phil/recurrence.
- Mise à niveau : une application qui implémente `EnrollmentRepository` ajoute `removeProgresses()` ;
  `CourseTables::upgrade()` ajoute les quatre tables de la formation obligatoire, et avec l'ORM
  `doctrine:migrations:diff` écrit la même migration.

## 0.1.0-alpha - 2026-11-18

### Ajouté

- Les cours, les modules et les activités, gardés par DBAL, avec les types d'activité `page`, `link`, `scorm` et `cmi5`
  comme adaptateurs du port `ActivityType`, rassemblés par l'étiquette `phil_courses.activity_type`.
- Les inscriptions, la progression par activité, l'exigence de chaque activité dans les valeurs du `moveOn` de cmi5,
  l'achèvement par cours, et les événements `LearnerEnrolled`, `ActivityProgressed`, `ActivitySatisfied`,
  `CourseCompleted`, `CourseImported` et `StatementRecorded`.
- `Completions`, qui répond si un apprenant a terminé un cours, avec l'inscription et le moment, selon la règle qui lève
  `CourseCompleted` ; `CertificatesCourseCompletions`, l'adaptateur du port `CourseCompletions` de
  phil/certificates-bundle 0.2, enregistré quand ce port est installé.
- Les ouvertures à une date ou un nombre de jours après l'inscription, à partir de minuit dans le fuseau horaire du
  site, et les cours à ordre imposé.
- Les reprises demandées, accordées, refusées ou réglées par une dispense de l'activité, chaque décision avec la note de
  l'enseignant ; `SecondChances::review()` et `RetryReview` ; les événements `RetryRequested`, `RetryGranted`,
  `RetryRefused` et `RetryWaived`, la trace de phil/audit-bundle, et `phil:courses:retries` avec `--grant`,
  `--refuse`, `--waive` et `--note`.
- La page d'administration des reprises, aux routes de `config/admin_routes.php` : les demandes en attente d'une
  décision et le formulaire qui accorde, refuse ou dispense avec une note, pour le rôle de `phil_courses.admin.role`,
  avec un jeton CSRF, dessinée avec les recettes du kit en anglais et en français.
- L'importation des paquets SCORM 1.2 et SCORM 2004, le séquencement, les préalables et les seuils de maîtrise gardés
  à titre d'information, et l'importation de résultats à partir d'une exportation CSV avec
  `phil:courses:import-results`.
- L'importation des paquets cmi5 et des structures de cours, avec `phil:courses:import` : l'arbre des blocs gardé comme
  `Block` — les blocs imbriqués, leur ordre parmi les enfants de leur parent et leurs identifiants —, chaque unité
  nommant son bloc le plus intérieur, une unité dont le `moveOn` est `NotApplicable` n'étant pas obligatoire.
- Les paquets lus par phil/elearning-packages dans les limites de `phil_courses.import.limits`, ses refus donnés comme
  `PackageRefused`, et son `PackageReader` enregistré comme service avec ces limites.
- Les lancements cmi5 avec leurs paramètres, l'URL de récupération, le point de terminaison xAPI qui vérifie les
  déclarations contre les règles de cmi5, les `LMS.LaunchData` et les documents d'état, les déclarations `launched`,
  `abandoned` et `waived` de la plateforme, ses déclarations `satisfied` de chaque bloc, le plus intérieur d'abord, puis
  du cours, une fois par inscription, nommées par les identifiants de la structure de cours et émises à la prochaine
  issue pour une inscription à laquelle elles manquent, avec l'événement `BlockSatisfied`, et le port
  `LearningRecordStore` avec un magasin sur DBAL.
- `HttpLearningRecordStore`, qui envoie les déclarations à un magasin d'enregistrements d'apprentissage xAPI distant
  par le client gardé de phil/safe-http, configuré sous `phil_courses.cmi5.remote_lrs`, ses échecs donnés comme
  `RecordStoreUnavailable` et répondus `503` par le point de terminaison xAPI, les documents d'état gardés localement
  dans `DbalLearningRecordStore`.
- `CourseTables::upgrade()`, les instructions qui mettent à jour les tables d'un schéma antérieur.
- Le contenu des paquets, stocké à part et servi depuis l'origine du contenu avec sa politique de sécurité du contenu.
- Les pages — plan, activité, inscription, reprise — dessinées avec les recettes `Button`, `Badge`, `Progress` et
  `Textarea` du kit, en anglais et en français.
- La configuration `phil_courses`, la recette Flex, la cible de fuzzing des déclarations, et les bancs d'essai des
  chemins critiques.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- L'environnement d'exécution SCORM : le contrôleur Stimulus `scorm-runtime`, servi par AssetMapper, encadre le cadre
  de l'environnement d'exécution sur l'origine du contenu, qui contient l'API d'exécution de SCORM 1.2 (`API`) ou de
  SCORM 2004 (`API_1484_11`), vérifie chaque appel par le modèle de données de phil/elearning-packages et encadre le
  SCO ; les envois vont à `POST /courses/scorm/commit`, avec `navigator.sendBeacon()` quand l'apprenant s'en va,
  authentifiés par un jeton de tentative signé et de courte durée et le jeton CSRF sans état des cours, et vérifiés de
  nouveau sur le serveur.
- `ScormRuntime`, `ScormTokens`, `ScormLaunch` et `CommitAnswer` : les tentatives SCORM reprises après une suspension,
  tentées de nouveau après une tentative terminée, chaque lancement ouvrant la session suivante ; la progression
  enregistrée une fois que le contenu rapporte un achèvement ou une réussite, l'issue entière à la fin d'une session,
  un échec compté une fois la tentative terminée ; le seuil de maîtrise, le seuil de réussite normalisé, le seuil
  d'achèvement, les données de lancement et le temps permis du manifeste remis au contenu ; les demandes de navigation
  de SCORM 2004 suivies vers l'activité suivante, précédente ou choisie, ou le plan.
- `ScormAttempt`, `AttemptState`, `ScormAttemptId`, le port `ScormAttemptRepository` et `DbalScormAttemptRepository`,
  avec les tables `phil_course_scorm_attempt` et `phil_course_scorm_data`, leurs clés en `utf8mb4_bin` sur MySQL et
  MariaDB.
- `ScormController`, `ScormCommitPayload` et `ScormFrameController`, les routes du point de terminaison des envois et du
  cadre, l'événement `ScormSessionEnded` et l'exception `AttemptRefused`.
- `ScormPrivacy` : les tentatives SCORM et leurs données de suivi dans les demandes d'accès et d'effacement de
  phil/privacy-bundle, quand il est installé.
- La configuration `phil_courses.scorm` — `enabled`, `token_ttl`, `secret` — et
  `phil_courses.content.application_origin`.
- `ContentUrls::runtime()` et `CourseRequest::isTrustedToken()`.
- La page d'activité d'une session SCORM avec les recettes `Badge` et `Button` du kit, en anglais et en français.
- La cible de fuzzing `scorm-commit`, le banc d'essai d'un envoi, les tests des scripts, et la documentation
  [Environnement d'exécution SCORM](doc/fr/scorm-runtime.md).
- Une activité SCORM rapporte sa propre progression par l'environnement d'exécution ; l'apprenant ne la marque faite
  que lorsque `phil_courses.scorm.enabled` est faux.
- Une activité SCORM importée est satisfaite une fois réussie quand son élément a un seuil de maîtrise ou un seuil de
  réussite normalisé, une fois terminée ou réussie sinon.
- `CourseTables::configure()` reçoit la plateforme, que lui donne l'écouteur de schéma.
- Le contenu est encadré par l'origine de l'application et par l'origine du contenu elle-même, qui encadre les SCO sous
  l'API d'exécution ; `phil_courses.content.application_origin`, sinon l'origine de `cmi5.actor_home_page`, nomme
  l'origine de l'application.
