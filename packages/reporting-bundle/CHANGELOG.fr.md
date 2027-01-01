<!-- phil-dev source-sha256=36ce864bdfc8dd676d6c5d9aaf924fac352bfd4fa06e54f8f4cf854b4f6964f7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reporting-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.6-alpha.

### Corrigé

- La feuille de style lisait cinq tailles que `phil/ux-css` ne déclare pas, et ignorait donc l'échelle du site. Elle lit
  celles qui sont déclarées : `--phil-space-lg`, `--phil-space-md`, `--phil-space-xs`, `--phil-radius-md` et
  `--phil-text-sm`.

## 0.4.5-alpha - 2026-12-26

### Sécurité

- Une cellule CSV ou TSV qui commence par un saut de ligne, ou par l'un des signes `=`, `+`, `-` et `@` en pleine
  largeur, que certains tableurs lisent comme ceux de l'ASCII, est écrite après une apostrophe elle aussi : elle
  pouvait s'exécuter comme une formule.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.4.4-alpha - 2026-12-22

### Corrigé

- Le dernier jour d'une période est juste autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a
  un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.4.3-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/http-foundation`, `symfony/mailer`, `symfony/mime` et `symfony/security-core` avant la 8.2.2 quand ils
  sont installés : le paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony
  du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/mailer`
  `CVE-2026-149610` et `CVE-2026-151733` ; `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé),
  `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.4.2-alpha - 2026-12-16

### Sécurité

- `DirectoryScheduledRunLog` n'écrit plus l'exécution d'une planification à travers un lien : `fopen()` suivait un lien
  symbolique, en créant sa cible, et un lien physique partage sa cible, si bien qu'un lien déposé dans le répertoire
  pendant qu'il était ouvert à d'autres utilisateurs faisait écrire l'exécution dans un fichier hors du répertoire. Le
  fichier d'une planification qui est un lien symbolique ou physique, ou autre chose qu'un fichier ordinaire, est
  désormais refusé avant d'être ouvert, par une `RuntimeException`.
- Refuse `symfony/ux-live-component` avant la 3.9.1 quand il est installé : les versions de sécurité de Symfony UX du
  2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`,
  `CVE-2026-152733`, `CVE-2026-152734` et `CVE-2026-153407`.

## 0.4.1-alpha - 2026-12-15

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

## 0.4.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), pour son
  durcissement des requêtes auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées, même
  là où ils sont facultatifs : le conflit monte de 3.8.1 à 3.9.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

### Ajouté

- Une planification met en file le rapport d'une exécution une seule fois, quel que soit le nombre de livraisons de
  l'exécution — deux *workers* sans verrou partagé, un message que Messenger livre de nouveau. `RunScheduledReport`
  porte le moment de l'échéance de l'exécution, que Symfony Scheduler donne. `RunScheduledReportHandler` réserve
  l'exécution — la période de la planification et ce moment — dans `ScheduledRunLog`, le nouveau port, avant de mettre
  la tâche en file, ne fait rien pour une exécution déjà réservée, et la libère quand la tâche ne peut pas être mise en
  file, pour que la nouvelle tentative l'y mette. `DirectoryScheduledRunLog` garde la dernière exécution de chaque
  planification dans un fichier à elle sous `runs/` du stockage `directory`, sous un verrou exclusif ;
  `InMemoryScheduledRunLog` la garde pour le stockage `memory`. Une planification plus fréquente que sa période, comme
  `every: 1 hour` sur `period: today`, livre un rapport par exécution. Voir
  [Rapports](doc/fr/reports.md#un-rapport-par-exécution).

## 0.3.1-alpha - 2026-12-02

### Modifié

- Le format `json` remet ses lignes au flux par morceaux de 8 Kio au lieu d'une écriture par ligne : un rapport de
  100 000 lignes s'écrit dans un fichier trois fois plus vite, avec les mêmes octets, et la mémoire reste bornée par un
  morceau et une ligne. Voir [Rapports](doc/fr/reports.md#les-formats).
- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont les composants `Metric` et `Chart`
  suivent la locale quand on ne leur en donne aucune, est toujours là pour rendre à la page sa locale après une
  sous-requête. La locale par défaut de PHP ne sert qu'à une application qui désactive le traducteur.

### Corrigé

- Les composants `PhilReporting:Metric` et `PhilReporting:Chart` sans `locale` écrivent leurs chiffres dans la locale
  courante du `LocaleSwitcher` de Symfony, et dans la locale par défaut de PHP seulement sans lui : une sous-requête
  dans une autre langue, qui laisse derrière elle la locale par défaut de PHP, ne change plus la langue du reste de la
  page. `symfony/translation-contracts` est exigé.

## 0.3.0-alpha - 2026-12-01

### Ajouté

- `RunReportHandler` gère un transport Mailer qui dépasse la limite de son propre `rate_limiter` : il lève une
  `RecoverableMessageHandlingException` dont le délai est celui du limiteur, pour que Messenger exécute de nouveau la
  tâche une fois que le limiteur le permet, la tâche étant gardée. Voir [Rapports](doc/fr/reports.md).

### Modifié

- `mail.from` est facultatif : sans lui, un rapport envoyé par courriel prend l'en-tête `From` global du Mailer,
  `framework.mailer.headers.From`, pour que le site nomme son expéditeur une seule fois. `GlobalSenderPass` fait
  échouer la construction quand la livraison `mail` est activée sans l'un ni l'autre ; un `mail.from` vide est refusé.
  `MailDelivery` reçoit un expéditeur `?string`.
- L'horaire `phil_reporting` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_reporting` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_reporting` de `lock.factory` quand ce service existe. Le
  `scheduler.schedules.phil_reporting` propre à l'application passe par-dessus ces options ; la doc dit comment
  partager le bassin et le verrou entre les hôtes.

## 0.2.1-alpha - 2026-11-25

### Ajouté

- `LiveRequestsTest` : le composant à travers les requêtes de LiveComponent 3.8.1, qui ne le sert que sous son nom, n'en
  rend rien sur un 422 levé avant son action, et répond à une redirection sans `X-Live-Url`.

### Modifié

- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Entre en conflit avec `symfony/ux-live-component` avant 3.8.1, qui corrige les avis du 2026-11-24 : une requête
  groupée sans action qui rendait un composant malgré son `#[IsGranted]`, et un composant ayant sa propre route encore
  atteint par `/_components`. Les dépendances de développement l'exigent en 3.8.1 et `symfony/ux-twig-component` en
  3.8.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.2.0-alpha - 2026-11-24

Deux rapports pour un système d'apprentissage, les heures et les coûts de formation par période et par
unité organisationnelle, et le gabarit du 1 % de la masse salariale du Québec pour le développement des compétences de
la main-d'œuvre. Une version mineure et non un correctif : trois ports rejoignent ceux de 0.1, et une application qui
branche une `TrainingSource` voit deux rapports de plus parmi les siens. Voir
[Heures et coûts de formation](doc/fr/training.md) et
[Le gabarit du 1 % de la masse salariale (Québec)](doc/fr/quebec-one-percent.md).

### Ajouté

- `TrainingSource`, `UnitDirectory` et `PayrollSource` : les activités d'un système d'apprentissage dans une devise,
  le chemin d'une unité organisationnelle depuis sa racine, la masse salariale d'une période ; `TrainingActivity` — son
  jour, ses heures en centièmes, son coût et son coût admissible en unités mineures, son unité — et `UnitNode`, chacun
  borné.
- `TrainingLedger`, les activités totalisées par période — la période entière, ou ses mois, trimestres ou années — et
  par unité, avec les unités en dessous ou seule, dans l'ordre de l'arbre, au plus 50 000 totaux ; `TrainingTotals`,
  `TrainingStep`, `CurrencyAmounts`.
- Le rapport `training_hours` : les heures, les coûts et les coûts admissibles par période et par unité, avec les
  paramètres `step`, `include_below`, `unit` et `locale`.
- Le rapport `training_quebec_1_percent` : les heures, les coûts, les coûts admissibles, la masse salariale,
  l'investissement exigé de 1 %, les coûts admissibles en proportion de la masse salariale, le manque et le seuil de
  deux millions de dollars, par période, avec les paramètres `step`, `payroll` et `locale`.
- `TrainingHeadings`, les titres et les en-têtes dans le domaine `phil_reporting`, en anglais et en français ;
  `TrainingParameters` ; `TrainingReportsPass`, qui laisse les rapports de formation hors d'une application sans
  `TrainingSource`.

### Modifié

- `Period::split()` déclare une liste qui n'est jamais vide.
- Exige la dernière version mineure de chaque dépendance (`symfony/service-contracts` 3.8) et de chaque dépendance de
  développement (`symfony/ux-live-component` 3.8.1, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8,
  `easycorp/easyadmin-bundle` 5.10, …) : `symfony/ux-live-component` 3.8.1 corrige CVE-2026-133774 et
  CVE-2026-133778.

## 0.1.3-alpha - 2026-11-18

Les tâches et les exportations du magasin `directory` ne sont lisibles que par leur propriétaire dès le
moment où elles existent, et un répertoire de magasin ouvert est restreint à son propriétaire. Voir
[Le répertoire du *claim check*](doc/fr/installation.md#le-répertoire-du-claim-check).

### Ajouté

- L'argument `tightenOpenDirectory` de `DirectoryJobStore` et de `DirectoryExportStore`, et l'option
  `tighten_open_directory`, vrais par défaut : faux refuse un répertoire ouvert à son groupe ou aux autres utilisateurs
  au lieu de le restreindre.

### Modifié

- Le magasin `directory` restreint à `0700` un répertoire existant ouvert à son groupe ou aux autres utilisateurs avant
  d'y garder un fichier, et échoue, en nommant le répertoire et son mode, quand il ne le peut pas.
- Une tâche et une exportation sont écrites comme fichiers temporaires du répertoire créés en `0600`, puis reçoivent
  leur nom en une étape une fois entières ; un échec ne laisse aucun fichier, ni temporaire. Un répertoire atteint par
  un lien symbolique est utilisé là où pointe le lien.

### Sécurité

- Une tâche, qui contient ses destinataires et ses paramètres, était écrite avec le mode par défaut avant d'être
  restreinte à `0600`, tout comme une exportation : dans un répertoire qui leur était ouvert, d'autres utilisateurs de
  la machine pouvaient les lire pendant leur écriture. Ni l'une ni l'autre n'est lisible par un autre utilisateur à
  aucun moment.

## 0.1.2-alpha - 2026-11-15

### Ajouté

- Les graphiques PNG, là où l'extension PHP `resvg` est chargée et où `phil_reporting.png.fonts` liste les polices
  avec lesquelles les dessiner : `ChartDrawing::png()` et `hasPng()`, par le `Rasterizer` de phil/svg-chart ;
  `ChartResponses`, le graphique d'une source de séries en téléchargement PNG ; `ChartedReport` et `ReportChart`, le
  graphique que nomme un rapport, que la livraison `mail` montre comme une image de sa partie HTML. Les options
  `png.scale` et `png.max_pixels`. Sans l'extension ou les polices, `PngUnavailable` dit que les graphiques sont en SVG
  seulement, et un courriel part avec son fichier seul.
- `ExportFailed` : un fichier du magasin de répertoire qui ne peut être créé, ou un flux qui ne peut être vidé et
  fermé, fait échouer l'exportation — le fichier tronqué retiré, la tâche laissée à Messenger pour une nouvelle
  tentative.
- La documentation des ressources du back-office dans EasyAdmin, et de la minute après laquelle Caddy coupe un
  téléchargement en flux que son client cesse de lire.

### Modifié

- Le chemin de la feuille de style est écrit dans l'extension `asset_mapper`, et seulement quand AssetMapperBundle est
  enregistré, au lieu de `framework.asset_mapper`.
- `ReportStream::close()` vérifie que le flux a été vidé et fermé.
- `phil/svg-chart` 0.1.1 est exigé, pour son rastériseur.

## 0.1.1-alpha - 2026-11-14

### Modifié

- La légende des barres de `render="html"` est cachée pour les seuls lecteurs d'écran par la feuille de style du
  bundle, avec la classe `phil-reporting-bars__caption`, au lieu d'une classe de PHIL UX : les gabarits ne portent
  aucune classe d'une trousse et se dessinent de la même façon à côté de Tailwind.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `PhilReportingBundle`, configuré sous `phil_reporting` : le fuseau horaire, la taille des graphiques, le nombre
  maximal de lignes d'un rapport, le magasin et son répertoire, les livraisons, les tableaux de bord et les horaires ;
  la feuille de style mappée pour AssetMapper comme `phil-reporting`.
- `Period`, un intervalle de son début inclus à sa fin exclue, découpé en tranches par `split()` ; `Metric`, avec son
  `MetricFormat` — nombre, pourcentage, devise — ; `Series` et `SeriesSet`, bornés à 500 libellés et 24 séries ;
  `InvalidFigures`.
- `PeriodPreset` — aujourd'hui, hier, les 7 ou 30 derniers jours, ce mois-ci ou le mois dernier, les 12 derniers mois,
  cette année ou l'année dernière — avec la période qui la précède ; `Periods`, comptées en jours entiers du fuseau
  horaire configuré.
- `MetricSource` et `SeriesSource`, le port des sources de données : chaque service qui en implémente une est trouvé
  par sa `key()` statique, par `Sources`.
- `Dashboards`, `Dashboard` et `Widget` à partir de la configuration, une période venue de l'adresse acceptée seulement
  parmi celles qu'offre un tableau de bord, et un tableau de bord réservé à un rôle refusé sans le rôle ou sans
  vérificateur d'autorisation.
- Les composants `PhilReporting:Dashboard`, `PhilReporting:LiveDashboard`, `PhilReporting:Metric` et
  `PhilReporting:Chart` ; `ChartDrawing`, l'image SVG de `phil/svg-chart` et des barres horizontales en HTML et CSS ;
  `MetricReading`, une métrique et sa variation écrites dans une locale ; les traductions en anglais et en français.
- `ReportDefinition` et `ReportFormat`, trouvés par clé par `Reports`, qui écrit un rapport ligne par ligne et l'arrête
  au nombre de lignes configuré avec `ReportTooLarge` ; `CsvFormat`, `TsvFormat` et `JsonFormat`, les cellules qu'un
  tableur lirait comme des formules neutralisées ; `ReportStream`, le flux dans lequel un rapport est écrit ou lu, qui
  n'accepte qu'un flux ouvert.
- `ReportRequest` et `ReportJob`, écrits en JSON et relus sans désérialisation ; `JobStore` et `ExportStore`, le
  *claim check*, gardé dans un répertoire privé ou en mémoire ; `ReportRunner`, qui exporte, livre et oublie, et
  distribue `ReportExported`.
- `ReportQueue` et les messages `RunReport` et `RunScheduledReport`, qui portent des identifiants seulement, avec leurs
  *handlers* ; les échecs du bundle jamais réessayés.
- `ReportSchedule` et `Schedules`, et l'horaire `phil_reporting` de Symfony Scheduler.
- `ReportDelivery`, avec `MailDelivery`, le fichier joint à un courriel envoyé par les transports du mailer, et
  `NotificationDelivery`, le rapport annoncé sur les canaux de Notifier.
- `ReportResponses`, un rapport diffusé en téléchargement ; la commande `phil:reporting:export` ; `ReportingAdmin`, un
  tableau de bord comme page d'EasyAdmin.
