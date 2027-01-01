<!-- phil-dev source-sha256=70ab293f5fd940294f7cf3bbb85f3be0660e78f0f83e3089f59720a6ad63f166 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/monitoring-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

### Ajouté

- `HeartbeatStatus::$aheadOfClock` signale un dernier battement daté de plus d'une minute en avance sur l'horloge ; la
  vérification `heartbeats` est alors dégradée, car un serveur mal réglé cachait une tâche en retard.

### Modifié

- `Queues::failed()` répond `null` pour un transport qui n'a pas pu être lu, et `QueueSummary` le dit par
  `countFailed` et `waitFailed`. Un gabarit à vous qui remplace `queues.html.twig` est à adapter pour les tester.
- **Rupture.** `HeartbeatStore` garde l'alerte d'un battement : `isAlerted()` et `markAlerted()` prennent le
  battement, et `deliveries()` et `markDelivered()` sont nouvelles. Un stockage à vous est à adapter : voir [Points
  d'extension](doc/fr/extension-points.md#le-stockage-des-battements). Un retard déjà signalé au moment de la mise à
  niveau l'est une fois de plus.
- Les résumés des vérifications de santé, et `Failing` et `Recovering` devant eux, sont écrits dans la langue par
  défaut du site, en anglais ou en français. Un moniteur qui cherche l'un de ces textes est à adapter ; les états ne
  changent pas.

### Corrigé

- La page des files déclare la langue de la requête, `fr-CA` comme `fr`, hors d'EasyAdmin : une page en français se
  disait en anglais, et un lecteur d'écran la lisait avec une voix anglaise.
- La page des files montre combien de fois un message en échec a été réessayé : elle montrait 0 pour chaque message
  que Messenger avait déplacé dans le transport d'échec.
- La page des files montre les secondes d'une attente : 60 et 119 secondes s'affichaient toutes deux `1 min`, de part
  et d'autre d'un seuil.
- La documentation dit ce que le nombre de messages laisse de côté avec Doctrine, ce que demandent les alertes par
  courriel, et comment retirer les messages en échec depuis la console.
- Un transport illisible ne fait plus tomber la page des files : il est montré comme indisponible et journalisé, et
  les autres sont montrés.
- Un canal en panne ne fait plus renvoyer l'alerte d'une tâche en retard aux autres à chaque ronde, et ne les en prive
  plus : chaque canal, et chaque destinataire d'un courriel ou d'un texto, reçoit son propre envoi, et seul ce qui a
  échoué est réessayé.
- Une tâche qui s'est exécutée pendant l'envoi de son alerte est signalée à son retard suivant : elle restait muette.
- Un canal « email » ou « sms » sans destinataire administrateur est journalisé une fois par retard, comme la doc le
  dit : le notificateur de Symfony le refusait, et l'alerte échouait à chaque ronde. Un canal de clavardage reçoit un
  seul message, quel que soit le nombre de destinataires administrateurs.
- Un battement venu d'un serveur en retard d'une minute au plus ne remplace plus un battement plus récent.

## 0.6.1-alpha - 2026-12-29

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/monitoring.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Un tableau large défile dans son propre cadre, que le clavier atteint, au lieu d'élargir la page.
- La réponse de maintenance, en JSON, en page ou en texte brut, porte `Vary: Accept`, pour qu'un cache garde les formes
  à part.

## 0.6.0-alpha - 2026-12-26

### Ajouté

- `queue_wait.<transport>.max_age` : la vérification `messenger_wait.<transport>` est aussi dégradée quand son plus
  ancien message dû a été envoyé il y a plus de `max_age` secondes, à côté de `max_delay` ; `QueueWaitCheck` le reçoit
  en quatrième argument. Voir [Files Messenger](doc/fr/queues.md#lattente).
- `queue_wait.<transport>.redeliver_timeout`, 3600 secondes par défaut comme dans Messenger : donnez-lui la valeur du
  transport quand celle-ci est changée. `DoctrineQueueWaitReader` le reçoit en cinquième argument.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un message laissé par un *worker* arrêté compte de nouveau dans l'attente de son transport une fois
  `redeliver_timeout` écoulé, quand Messenger le livre de nouveau : il était écarté jusqu'à son retrait, et la page
  pouvait montrer un message et `no message due` pour le même transport. Son retard compte à partir de la fin du délai,
  son âge à partir de son envoi.

## 0.5.1-alpha - 2026-12-22

### Corrigé

- Une tâche planifiée est attendue après le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Ajouté

- `phil:monitoring:health --format=json` écrit le rapport de la vue détaillée : l'état, le moment de la vérification
  et chaque vérification ; le code de sortie est inchangé.
- Une extension de Symfony AI Mate, par l'`extra.ai-mate` de `composer.json` : l'outil `phil-monitoring-health`
  donne ce rapport à un agent de code, exécuté par la console de l'application. `symfony/ai-mate` est suggéré, 1.0 bêta
  ou plus récente. Voir `doc/health-checks.md`.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.

## 0.4.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.

## 0.4.0-alpha - 2026-12-15

La page des files d'attente est greffée sur les tableaux de bord d'EasyAdmin.
Voir [Files d'attente Messenger](doc/fr/queues.md#dans-une-interface-dadministration-easyadmin).

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).

### Ajouté

- La page des files d'attente dans une interface d'administration EasyAdmin : quand EasyAdminBundle 5.11 ou plus récent
  est enregistré, `QueuesController` est greffé sur chaque tableau de bord par `#[AdminRoute]` (`admin_queues_index`,
  `admin_queues_retry` et `admin_queues_remove` sous un tableau de bord dont la route est `admin`), avec le même rôle,
  le même jeton et les mêmes formulaires, rendu dans `@PhilMonitoring/easyadmin/layout.html.twig` ; ses formulaires et
  la redirection après une action restent sur le tableau de bord. Les routes propres du bundle fonctionnent comme
  avant, sans EasyAdmin.
- `MonitoringAdmin::menuItem()`, un `MenuItem::linkTo()` vers la page pour le menu d'un tableau de bord, ainsi que
  `MonitoringAdmin::routes()`, `MonitoringAdmin::dashboardRoute()` et `MonitoringAdmin::LAYOUT`.
- La page des files d'attente reçoit `routes`, le nom de route de chaque action pour la requête.
- Le domaine de traduction `phil_monitoring`, en anglais et en français : les textes de la page des files d'attente et
  le libellé de `MonitoringAdmin::menuItem()`, qui prend un libellé traduisible aussi bien qu'une chaîne. Voir
  [Files d'attente Messenger](doc/fr/queues.md#sa-langue).

### Modifié

- `QueuesController::index()` prend la requête.
- La page des files d'attente envoie ses formulaires par `routes` plutôt que par les noms de route du bundle ; une
  application qui remplace la page devrait faire de même, pour que ses formulaires restent sur un tableau de bord
  EasyAdmin.
- La section sur la mise en page de [Files d'attente Messenger](doc/fr/queues.md#sa-mise-en-page) décrit l'interface
  d'administration EasyAdmin.

## 0.3.0-alpha - 2026-12-11

Une vérification n'est confirmée hors service qu'après des échecs consécutifs, et de nouveau en service qu'après des
succès consécutifs. Voir [Vérifications de santé](doc/fr/health-checks.md#les-seuils-dincident).

### Ajouté

- `health.consecutive_failures` et `health.consecutive_successes`, à 1 par défaut : une vérification hors service avant
  son seuil est rapportée dégradée, `Failing, 1 of 3`, et une vérification revenue pendant son incident est rapportée
  hors service, `Recovering, 1 of 2`, jusqu'au seuil. Un échec remet les succès à zéro, et un succès les échecs ; une
  ronde dégradée compte comme un succès. Les séries sont gardées dans `cache_pool`.
- `IncidentThresholds`, `CheckStreak`, `CheckStreakStore` et `CacheCheckStreakStore` ; `HealthChecker` reçoit les
  seuils, `CheckResult` porte `incidentSince`, et la vue détaillée donne `incident_since` pour chaque vérification.

## 0.2.0-alpha - 2026-12-08

L'attente des messages échus dans un transport Doctrine est mesurée. Voir [Les files de Messenger](doc/fr/queues.md#lattente).

### Ajouté

- `queue_wait` mesure, pour chaque transport Doctrine qu'il nomme, l'âge de son plus ancien message échu et le retard
  de son message le plus en retard depuis `available_at` : la page des files montre les deux, et la vérification
  `messenger_wait.<transport>` est dégradée au-delà de `max_delay` secondes. Un seul message en attente suffit, ce
  qu'un compte laisse passer.
- `QueueWaitReader`, `QueueWait`, `QueueWaitCheck` et `DoctrineQueueWaitReader` ; `Queues` reçoit les lecteurs par
  transport, et `QueueSummary` porte `waitMeasured` et `wait`.

## 0.1.2-alpha - 2026-12-01

Une alerte sans destinataire administrateur sur le canal courriel ou SMS est journalisée. Voir
[Les battements](doc/fr/heartbeats.md#les-alertes).

### Corrigé

- `DeadManSwitch` prend les destinataires administrateurs de l'alias `AdminRecipientsProviderInterface`, injecté à
  part du notificateur, et journalise un avertissement quand une alerte sur le canal courriel ou SMS n'a aucun
  destinataire administrateur : un notificateur décoré par une classe qui n'implémente pas l'interface envoyait les
  alertes à personne sur le canal courriel, sans laisser de trace. Le fournisseur est écarté quand le service décoré
  n'implémente pas l'interface.

### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6,
  `twig/twig` 3.31, `league/flysystem` 3.36, `league/flysystem-memory` 3.31).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-18

Le verrou d'une alerte est renouvelé et vérifié avant la notification et avant la
marque. Voir [Les battements](doc/fr/heartbeats.md#durée-de-vie-du-verrou).

### Corrigé

- `DeadManSwitch` renouvelle le verrou d'une tâche et vérifie qu'il est toujours le sien avant de notifier : une ronde
  dont le verrou avait expiré pendant qu'elle lisait la marque d'alerte pouvait notifier le retard qu'une autre ronde
  signalait. Une notification qui a duré plus longtemps que le verrou est journalisée comme pouvant avoir été envoyée
  deux fois, et la tâche est marquée quand même.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilMonitoringBundle` et la configuration `phil_monitoring` : l'horloge, le bassin de cache, les vérifications et
  le jeton de `health`, le stockage et les listes d'autorisation de `maintenance`, les tâches, le stockage et les
  alertes de `heartbeats`, et le rôle, la limite et la mise en page de `queues`.
- `HealthStatus`, `CheckOutcome`, `CheckResult` et `HealthReport` : l'état d'une vérification — en service, dégradé ou
  hors service —, son résumé sur une ligne de 200 caractères, sa durée, et une ronde de vérifications aussi saine que
  sa pire.
- `HealthCheck`, étiqueté `phil_monitoring.health_check` par autoconfiguration, et `HealthChecker`, qui exécute les
  vérifications dans l'ordre, les chronomètre sur l'horloge, et compte une vérification qui lève une exception comme
  hors service, en ne nommant que la classe de son exception.
- Les vérifications de la configuration : `DatabaseCheck` pour les connexions DBAL, `CachePoolCheck` pour les bassins
  PSR-6, Valkey ou Redis parmi eux, `MessengerTransportCheck` avec un seuil de messages, `FilesystemCheck` avec un
  seuil d'espace libre, `FlysystemCheck` pour les stockages, par un fichier sonde à lui supprimé quoi qu'il arrive, et
  `HeartbeatsCheck`, dégradée tant qu'une tâche est en retard.
- `HealthController` et les routes de `config/routes/health.php` : la vivacité sans vérification, la disponibilité qui
  répond `503` quand une vérification est hors service, et la vue détaillée pour le porteur du jeton, `404` sans lui ;
  en JSON, jamais mises en cache.
- Le mode maintenance : `MaintenanceState`, `MaintenanceStore`, `FileMaintenanceStore` pour un fichier drapeau — un
  fichier vide comptant —, `CacheMaintenanceStore` pour une clé d'un bassin, `Maintenance`, et `MaintenanceListener`,
  qui répond `503` avec `Retry-After` en JSON, à partir du gabarit `@PhilMonitoring/maintenance.html.twig` ou en texte
  brut, sauf aux routes, aux adresses, aux réseaux et aux rôles autorisés ; les points de terminaison de santé sont
  toujours servis.
- Les battements : `ExpectedTask`, `HeartbeatState`, `HeartbeatStatus`, `HeartbeatStore`, `CacheHeartbeatStore`, et
  `Heartbeats`, qui consigne les battements des tâches déclarées seulement ; `HeartbeatStatus::lateSince()`, le moment
  où une tâche en retard était attendue.
- `HeartbeatTask` et `HeartbeatOnScheduledRun` : un message de Symfony Scheduler fait battre sa tâche une fois que son
  *handler* a terminé.
- `DeadManSwitch`, `WatchHeartbeats` et `WatchHeartbeatsHandler` : une tâche en retard est signalée une seule fois par
  Symfony Notifier, aux destinataires administrateurs quand le notificateur en a, jusqu'à ce qu'elle batte de nouveau ;
  une alerte qui ne peut pas être envoyée est journalisée et retentée. Chaque tâche est signalée sous un verrou de
  Symfony Lock, tiré de la `LockFactory` de `heartbeats.lock`, détenu un temps borné et libéré une fois la ronde
  terminée : deux *workers* ou deux serveurs ne signalent jamais deux fois le même retard.
- `Queues`, `QueueSummary`, `FailedMessage`, `QueuesController`, les routes de `config/routes/queues.php` et le gabarit
  `@PhilMonitoring/queues.html.twig` : les messages de chaque transport, les messages en échec de chaque transport
  d'échec sans leur contenu ni le texte de leurs erreurs, et leur nouvelle tentative ou leur retrait, envoyés avec un
  jeton CSRF, pour un rôle.
- `MonitoringPass` : les transports des files lus dans les récepteurs de Messenger, les files retirées sans bus, et
  leur page retirée sans Twig, le routeur, le vérificateur d'autorisation ou le gestionnaire de jetons CSRF.
- Les commandes `phil:monitoring:health`, `phil:monitoring:heartbeat`, `phil:monitoring:watch` et
  `phil:monitoring:maintenance`.
- `MonitoringStatus` et `Monitoring` : le modèle de lecture des vérifications, des tâches et de la maintenance, qu'un
  autre bundle peut afficher.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
