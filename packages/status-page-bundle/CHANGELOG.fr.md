<!-- phil-dev source-sha256=8148836886fa2e01b71da32efe0cb5532c186f382c57a98942d16d79cf4f6039 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/status-page-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.3.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Le bundle exige `phil/ux-kit-bundle` 0.11, dont le bundle est à enregistrer, et nomme les recettes par
  son `phil_ux_kit()`. L'option `phil_status_page.kit_subdirectory`, la classe `KitComponents` et
  `phil_status_kit()` disparaissent : écrivez `phil_ux_kit.components.subdirectory` à la place de l'option, et
  `phil_ux_kit()` à la place de `phil_status_kit()` dans un gabarit qui remplace l'un de ceux du bundle.
- Les recettes qu'appellent les gabarits sont déclarées dans `composer.json` : le kit journalise celles que
  l'application n'a pas installées, avec les commandes qui les installent.
- Les styles d'un instantané enregistré sans feuille de style trouvent les cartes par leur `data-slot`, que toute
  version de la recette Card écrit : `phil/ux-kit-bundle` 0.11 n'écrit plus `isCard` ni `isCardTitle`.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.2.0-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/monitoring-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Le noyau de test dessine avec le kit UX de sa propre copie de travail : il lisait d'abord celui du dépôt principal, si
  bien que les tests lancés dans un worktree prouvaient une autre version du kit.

### Retiré

- Le kit Shadcn n'est plus proposé pour les recettes de la page : `phil/ux-kit-shadcn` est abandonné, et la page se
  dessine avec `phil/ux-kit-bundle` seul.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.6-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.

## 0.1.5-alpha - 2026-12-16

### Modifié

- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-01

### Modifié

- La planification `phil_status_page` a un état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_status_page` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et tourne sous le verrou
  `scheduler_phil_status_page` de `lock.factory` quand ce service existe. Le `scheduler.schedules.phil_status_page` de
  l'application passe par-dessus ces options ; la doc dit comment partager le pool et le verrou entre hôtes.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Un test des stockages emploie un *stub* au lieu d'un *mock* qui n'attend rien, ce que PHPUnit signale.
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8), and of each
  development requirement (`league/flysystem` 3.36, `league/flysystem-memory` 3.31, `phil/ux-kit` 0.5,
  `symfony/cache-contracts` 3.8).

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PhilStatusPageBundle` et sa configuration `phil_status_page` : le titre, la source, les composants, les
  enregistrements, l'historique, le cache, la disposition, le sous-dossier du kit et l'instantané.
- Le domaine : `ComponentStatus` et son ordre, `IncidentState`, `Component`, `Incident` avec ses mises à jour,
  `ScheduledMaintenance`, `StatusPage`, et `InvalidStatusRecord` et `UnknownSnapshotTarget` sous `StatusPageException`.
- `StatusPageBuilder`, qui assemble la page au présent de l'horloge à partir d'une source d'états et d'un stockage
  d'enregistrements.
- Les sources d'états : `DeclaredStatuses`, et `MonitoringStatuses`, qui lit les vérifications, les tâches et le mode
  maintenance de `phil/monitoring-bundle`, détecté par `MonitoringPass`, et garde les états dans un pool de cache.
- `RecordsReader` et les stockages d'enregistrements : `ConfiguredRecords` et `JsonFileRecords`, avec la cible de
  fuzzing `status-records`.
- La page à `/status`, son JSON à `/status.json` et son fil Atom à `/status.atom`, servis par `StatusPageController`
  sans script, ni témoin ni session ; `JsonDocument`, `AtomFeed` et `TwigPageRenderer`.
- Les gabarits, dessinés avec les recettes Card et Badge du kit PHIL UX, les fonctions Twig `phil_status_kit()` et
  `phil_status_variant()`, et les traductions en anglais et en français.
- L'instantané — `index.html`, `status.json`, `feed.atom` — écrit par `SnapshotPush` et donné aux cibles par
  `SnapshotPublisher` : `DirectoryPublisher`, `FlysystemPublisher`, ou un éditeur propre à l'application.
- `phil:status-page:push`, le message `PushStatusSnapshot` et son handler, et la planification `phil_status_page`.
- La recette Flex, sous `recipe/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
