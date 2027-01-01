<!-- phil-dev source-sha256=2ab793fca249e4c6278109487a2717fc2aea5d12f8fbeaa1f4cf5a3639cd068c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/incident-mode-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

### Modifié

- Les dépendances de développement acceptent `phil/audit-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

## 0.2.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/audit-bundle` avant la 0.4.2-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les dépendances de développement prennent `phil/audit-bundle` 0.4, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.
- Les pages suivent les nouveaux `Button` et `Alert` de `phil/ux-kit-bundle` : les boutons qui lancent ou lèvent un
  incident et les alertes sont en `danger` ; le refus et les alertes de l'administration, rendus avec la page, ne
  prennent aucun rôle dynamique, et l'avis garde `role="status"`, puisqu'une page peut le charger plus tard.

### Retiré

- Le kit Shadcn n'est plus pris en charge : `phil/ux-kit-shadcn` quitte les suggestions, et les pages sont dessinées
  et testées avec `phil/ux-kit-bundle` seul.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.
- Refuse `symfony/form` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/audit-bundle` 0.3, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` et
  `symfony/serializer` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/serializer` `CVE-2026-149609` (élevé),
  `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-08

### Sécurité

### Modifié

- Les pages qui prolongent et lèvent un incident reçoivent son identifiant tel que le donne `phil/incident-mode` 0.2.1,
  un UUID (`Requirement::UUID` du composant Routing), ainsi que les 32 caractères hexadécimaux d'un incident commencé
  auparavant ; `phil:incident:extend` et `phil:incident:lift` décrivent leur argument comme un UUID.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne de
  requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- L'horaire `incident_mode` est avec état par défaut : le bundle ajoute au début `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.incident_mode` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_incident_mode` de `lock.factory` quand ce service existe. Le propre
  `scheduler.schedules.incident_mode` de l'application l'emporte sur ces options ; la documentation explique comment
  partager le bassin et le verrou entre les hôtes. Les options suivent `lifting.schedule.name` quand l'application
  renomme l'horaire.

### Corrigé

- Le journal des incidents lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une
  valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première page au lieu de répondre 400, une
  page inférieure à 1 la première, et une page au-delà de 100 000 la cent millième, pour que le décalage de la requête
  reste borné.

## 0.1.2-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/translation-contracts` 3.8, …) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `symfony/ux-toolkit` 3.8, `twig/html-extra` 3.31).
- Les dépendances de développement exigent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

### Corrigé

- La passe de compilation qui retire des *handlers* Messenger s'exécute avant celle de
  `symfony/messenger`, que Symfony 8.2 enregistre dans son propre bundle à la priorité par défaut : la construction du
  conteneur n'échoue plus avec un localisateur de *handlers* qui nomme un service retiré.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-20

### Ajouté

- `IncidentModeServices::ADMIN_ROLE_PARAMETER`, le paramètre de conteneur `phil_incident_mode.admin.role`, fixé au
  rôle de l'administration tant qu'elle est activée : un autre bundle offre la page des incidents à ce seul rôle.
- `IncidentModeServices::DEFAULT_SCHEDULE_NAME` et `DEFAULT_SCHEDULE_FREQUENCY`, que répètent maintenant
  `IncidentSchedule::DEFAULT_NAME` et `DEFAULT_FREQUENCY`.

### Corrigé

- Sans `symfony/scheduler`, la construction du conteneur échouait sur l'interface d'`IncidentSchedule`, dont la
  configuration lisait les constantes pour ses valeurs par défaut, même avec `lifting.schedule` désactivé : les valeurs
  par défaut vivent sur `IncidentModeServices`.

## 0.1.0-alpha - 2026-11-18

### Ajouté

- `PhilIncidentModeBundle` et sa configuration `phil_incident_mode` : la connexion, les préréglages — ceux qui sont
  intégrés, ceux de l'application, certains remplacés ou omis, leurs durées écrites `90m`, `2h` ou `1d` et vérifiées à
  la construction du conteneur —, les restrictions dont les membres établis sont épargnés, les services des membres,
  la mise en page, la trousse, le fuseau horaire, le statut d'un refus, l'administration, la levée, l'audit et la vie
  privée.
- Les services de `phil/incident-mode` : `DbalActivationStore` sur la connexion configurée, `IncidentSchemaListener`
  sur le schéma de l'ORM de cette connexion, `Presets`, `IncidentMode` avec l'horloge et le répartiteur d'événements de
  l'application, `IncidentRestrictions` avec le port `EstablishedMembers` aliasé à `NoEstablishedMembers` jusqu'à ce
  que l'application le pointe vers son propre service.
- `DurationInput` : une durée telle qu'une personne l'écrit, `90`, `45m`, `2h`, `3 days`, `1d 12h`, bornée, avec une
  cible de fuzz ; un nombre de minutes, d'heures ou de jours ; une durée dans sa plus grande unité entière.
- `Checkpoint` et le port `CurrentMember`, avec `SecurityCurrentMember` : si une restriction s'applique au membre de
  la requête, les suspensions avec leur fin, et `guard()`, qui lève `SuspendedByIncident` — une erreur HTTP, 503 ou le
  statut configuré, avec `Retry-After` ; un visiteur servi à partir d'une seule lecture des incidents en vigueur, avec
  un banc d'essai.
- `#[SuspendedDuring]` sur un contrôleur ou sa classe, pour toutes les méthodes ou celles qui sont nommées, et la
  valeur par défaut de route `_suspended_during`, vérifiés par `CheckpointListener`, qui rend un refus comme la page de
  la suspension.
- `SuspendedDuringTypeExtension` : l'option `suspended_during` de chaque formulaire, qui rend une soumission invalide
  tant qu'une restriction qu'elle nomme s'applique, avec l'erreur qui dit jusqu'à quand.
- `SuspensionPage` : la page de refus, la page d'état publique et son fragment d'avis, jamais gardés par un cache
  partagé ; la bannière `@PhilIncidentMode/_banner.html.twig` ; `IncidentModeExtension`, les fonctions Twig
  `phil_incident_suspended`, `phil_incident_suspensions`, `phil_incident_sentence`, `phil_incident_moment`,
  `phil_incident_preset`, `phil_incident_restriction`, `phil_incident_duration` et `phil_incident_kit` ;
  `IncidentWording`, ce qui est suspendu et jusqu'à quand dans la langue du visiteur et le fuseau horaire configuré,
  qu'il nomme.
- `IncidentAdminController` et `AdminRequest` : la page d'administration, pour le rôle configuré — les incidents en
  vigueur, prolongés dans les limites de leur préréglage ou levés, les préréglages avec leurs durées proposées et
  maximales, le journal une page à la fois —, chaque formulaire envoyé avec un jeton CSRF sans état, un formulaire
  refusé affiché de nouveau avec ce qui n'allait pas ; construite à partir des recettes de la trousse PHIL UX ou de la
  trousse Shadcn, nommées d'après le sous-répertoire du Toolkit.
- Les commandes `phil:incident:start`, `phil:incident:extend`, `phil:incident:lift` — avec `--expired`, le balayage
  d'une tâche cron — et `phil:incident:list`, avec le journal et les préréglages, les moments en UTC.
- La levée automatique : `MessengerLiftScheduler` sur le bus configuré et les *handlers* de la bibliothèque, et
  `IncidentSchedule`, le balayage récurrent de Symfony Scheduler ; `IncidentModePass` se rabat sur le balayage de la
  commande quand le bus n'est pas là.
- `AuditIncidents`, les incidents écrits dans la piste de phil/audit-bundle quand il est enregistré, sans leur motif ;
  `IncidentPrivacy`, les incidents qu'un membre a commencés ou levés exportés et effacés par phil/privacy-bundle quand
  il est enregistré.
- Des traductions en anglais et en français, dans le domaine `phil_incident_mode`.
- La recette Flex dans `recipe/0.1` : le bundle, sa configuration et les routes de l'administration et de la page
  d'état.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
