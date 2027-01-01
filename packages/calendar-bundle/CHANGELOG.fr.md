<!-- phil-dev source-sha256=b830503b041c11edcd6e72c8bfa8aeef0e2eb0a5eae1759f7630b4fac3120e99 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/calendar-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

### Ajouté

- La vue `auto` de `<twig:PhilCalendar:Calendar />` : le mois sur un écran large et, sur un écran étroit, la liste des
  prochaines dates, sans JavaScript ; chaque autre vue reste à un lien. Sans date, la liste va d'aujourd'hui à la fin du
  mois suivant ; avec une date, c'est celle du mois. Elle exige que les vues `month` et `list` soient offertes, et
  demande les événements deux fois. `Period::coming()` et `CalendarViews::coming()` donnent la période de cette liste.
- Dans le mois, un événement nomme ses jours à un lecteur d'écran, qui le rencontrait après les sept jours de sa semaine.

### Modifié

- Accepte `phil/doctrine-behaviours` 0.5, la version mineure qu'ouvre sa branche principale, en plus de 0.4.
- Les exigences de développement acceptent `phil/almanac` 0.3, la version mineure qu'ouvre sa branche principale, en plus
  de 0.2.

### Corrigé

- Dans le mois, les événements ne recouvrent plus les numéros des jours où ils tombent, ni le « de plus » d'une journée
  pleine.
- La feuille de style lit les jetons que PHIL UX déclare : dix des noms qu'elle lisait n'existent pas, si bien que les
  jours des autres mois et aujourd'hui restaient blancs sur une page sombre.
- Sur un écran étroit, les titres de la liste gardent la taille du texte : ils étaient réduits comme ceux du mois.
- Les titres des événements sont alignés au début, dans des barres de 24 pixels de haut dans les grilles, là où les
  boutons de PHIL UX les centraient dans des barres de 44.
- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.
- Le mois, la semaine et le jour gardent leur mise en page sous une Content-Security-Policy sans `unsafe-inline` : les
  places de leurs éléments étaient des styles en ligne, que le navigateur refusait. Ce sont des attributs de données que
  lit la feuille de style ; `TimeGrid::elapsed()` écrit ceux des heures. Une application qui a copié `_month` ou `_time`
  reprend les nouveaux.
- Dans la semaine et le jour partagé, un long titre ou un long libellé ne décale plus sa rangée par rapport aux
  colonnes.

## 0.5.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04). Sur PostgreSQL, il n'y
a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit, ne change ni n'efface plus les participations, les choix, les propositions et le
  flux d'`Ann`, et les hôtes et les fiches de lieux qui diffèrent par la casse sont distingués : ces colonnes ne
  fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne
  `utf8mb4_bin`.
- Le choix d'une étiquette n'est jamais lu pour une étiquette qui ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore.

### Modifié

- **Rupture** : `AttendanceRepository` gagne `countByOccurrence()` : un dépôt écrit par vous l'implémente, et ses
  `count()` et `attendees()` prennent une seule fois un membre inscrit à la fois à une occurrence et à toutes.

### Corrigé

- Un membre ne s'inscrit plus à toutes les occurrences d'un événement quand l'une de celles à venir est complète : la
  capacité n'était comparée qu'aux inscrits à toutes les occurrences, si bien qu'une date prise par ceux qui s'étaient
  inscrits à elle seule dépassait sa capacité. `placesLeft()` d'un événement donne les places de son occurrence à venir
  la plus remplie. Un événement qui ne se répète pas suit la même règle.
- Un membre inscrit à la fois à une occurrence et à toutes y prend une place, et y est listé une fois : il en prenait
  deux, et un autre était refusé alors qu'il restait une place.

## 0.4.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `EventType` s'ouvre pour un événement de n'importe quel fuseau horaire. Avec l'`EventDraft::of()` d'un événement hors
  UTC, il levait une `LogicException` avant d'être affiché ; le début et la fin se montrent maintenant à l'heure locale
  du fuseau de l'événement.
- Un membre inscrit à une seule date d'une série la garde dans son calendrier et dans son flux quand elle est déplacée,
  à ses nouvelles heures. Elle disparaissait des deux, et une date déplacée sur le début d'une autre apparaissait chez
  ceux qui ne s'étaient inscrits qu'à l'autre.

## 0.4.0-alpha - 2026-12-22

### Ajouté

- Reports rendus visibles. `Event::sequence()` compte les révisions d'un événement (chaque changement de ses heures, de
  son fuseau horaire, de sa règle, de ses dates ajoutées ou retirées, de son statut ou de l'une de ses occurrences) et
  les deux flux iCalendar l'écrivent en `SEQUENCE` (RFC 5545 §3.8.7.4), pour qu'un calendrier abonné prenne la
  nouvelle version à la place de celle qu'il garde.
- Une occurrence d'une série déplacée ou annulée seule : `Event::moveOccurrence()`, `cancelOccurrence()`,
  `reinstateOccurrence()`, `changedOccurrences()` et `occurrenceAt()`, les trois premières aussi sur `Calendar`, qui
  enregistre l'événement, et `Event::repeats()` ; 500 au plus, `Event::CHANGED_OCCURRENCES`. Une occurrence annulée
  reste dans les listes, dite annulée sur la page ; une occurrence déplacée est donnée là où elle est maintenant et
  garde son identifiant, sa page et ses participants. Le flux du calendrier écrit chacune après sa série, un `VEVENT`
  avec le même `UID` et un `RECURRENCE-ID` ; le flux d'un membre l'écrit à ses nouvelles heures, ou en
  `STATUS:CANCELLED`.
- `Occurrence` a un statut (`SCHEDULED`, `MOVED` ou `CANCELLED`), `previousStart`, `recurrenceId()`, `isMoved()` et
  `isCancelled()`.
- `Event::previousStart()` : où un événement publié commençait avant le dernier changement de son début. Les données
  schema.org disent `EventRescheduled` avec son `previousStartDate`, pour l'événement et pour une occurrence déplacée
  seule ; `EventSchema::ofOccurrence()`, ainsi que `calendar_event_schema` et `calendar_event_json_ld` pour une
  occurrence, écrivent une occurrence avec son propre statut.
- Trois colonnes sur `phil_calendar_event`, pour les migrations de l'application : `occurrence_changes` (JSON, null
  permis), `sequence` (entier, 0 par défaut) et `previous_starts_at` (`datetime_utc_immutable`, null permis).

### Modifié

- `Occurrence::id()` est fait du début que sa règle donne à l'occurrence, le même une fois celle-ci déplacée ; une
  participation est gardée sous ce début. Une participation à une occurrence annulée est refusée comme `cancelled`.

- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Le bouton de la vue affichée prend la variante `primary` du nouveau Button de `phil/ux-kit-bundle`, qui remplace
  `default`.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Les entités `Attendance`, `EventHost` et `PersonalFeedToken`, qui ne changent jamais une fois écrites, sont en
  lecture seule pour l'ORM : il ne les compare plus à chaque enregistrement.
- Un test tient la page d'une période à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Corrigé

- La fin de la période demandée reste exclue autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a
  un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/recurrence-bundle` 0.2.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/paged-media` 0.2, la version mineure publiée le 2026-12-16, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/doctrine-behaviours` 0.4.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form`, `symfony/http-foundation`, `symfony/validator` et `symfony/workflow` en 8.2.2 ; refuse
  `symfony/ux-live-component` avant la 3.9.1 quand il est installé : les versions de sécurité de Symfony et de Symfony
  UX du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/form` `CVE-2026-151734` et `CVE-2026-149616` ; `symfony/http-foundation` `CVE-2026-149603` (élevé),
  `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`,
  `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et `CVE-2026-153407` ; `symfony/validator`
  `CVE-2026-151738` (élevé) ; `symfony/workflow` `CVE-2026-151742`.
- Exige `phil/recurrence-bundle` 0.2.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-15

### Ajouté

- Des rappels dans les flux iCalendar : l'option `reminders` donne à chaque événement qui n'est pas annulé un `VALARM`
  tant de minutes avant son début ou avant sa fin, `TRIGGER;RELATED=END` (RFC 5545 §3.8.6.3), de 0 à 40 320 minutes ;
  `Reminder::beforeStart()` et `Reminder::beforeEnd()`, et l'argument `$reminders` de `ICalendar::of()`,
  `ICalendar::ofOccurrences()` et `ICalendarResponse`, pour le fichier propre à une application. Les rappels font partie
  de l'étiquette d'entité des deux flux.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.2.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), pour son
  durcissement des requêtes auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées, même
  là où ils sont facultatifs : le conflit monte de 3.8.1 à 3.9.

### Modifié

- Exige `phil/doctrine-behaviours` 0.4.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.2.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/doctrine-behaviours` 0.3.2-alpha, dont `Tree::children()` et `Tree::descendants()` échappent les jokers du
  chemin sous lequel ils lisent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.
- `Event::schedule()` ne lit plus l'heure du système pour le début et la fin qu'il fixe juste après : l'événement est
  construit sur les moments donnés.

## 0.2.1-alpha - 2026-12-02

### Modifié

- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont l'extension Twig suit la locale
  pour les dates et les heures quand on ne lui en donne aucune, est toujours là pour rendre sa locale à la page après
  une sous-requête. La locale par défaut de PHP ne sert qu'à une application qui désactive le traducteur.

### Corrigé

- Les dates et les heures de l'extension Twig — `occurrence_when`, `calendar_days`, `calendar_title`,
  `calendar_format`, `calendar_time`, `calendar_hour` — sans locale sont écrites dans la locale courante du
  `LocaleSwitcher` de Symfony, et dans la locale par défaut de PHP seulement à défaut : une sous-requête dans une autre
  langue, qui laisse derrière elle la locale par défaut de PHP, ne change plus la langue du reste de la page.

## 0.2.0-alpha - 2026-12-01

### Modifié

- Exige `phil/recurrence-bundle` 0.2, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- La colonne `rule` d'un événement ne nomme aucun type : `phil/recurrence-bundle` associe une propriété
  `RecurrenceRule` à `phil_rrule`.
- Le flux de travail `phil_calendar_proposal` ne lève plus `workflow.announce`, qui interrogeait après chaque
  transition chaque garde des transitions permises, celles de l'application comprises, sans que personne n'écoute.
  `phil_calendar.workflow_announce: true` le lève de nouveau ; chaque autre événement de `symfony/workflow` est levé
  comme avant. `Proposals` reçoit l'indicateur après le répartiteur.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Corrigé

- Les mois et les jours de la semaine imprimés n'ont que leur première lettre mise en majuscule, selon les règles de la
  langue du lecteur, par `symfony/string`, désormais exigé : `Segunda-feira` en portugais plutôt que `Segunda-Feira`,
  `İyun 2026` en azerbaïdjanais plutôt que `Iyun 2026`.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `LiveRequestsTest` : le composant à travers les requêtes de LiveComponent 3.8.1, qui ne le sert que sous son nom,
  n'en rend rien sur un 422 levé avant son action, et répond à une redirection sans `X-Live-Url`.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3 et `phil/ux-kit` 0.6, les versions mineures de
  leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces paquets.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `phil/doctrine-behaviours` 0.3, `symfony/event-dispatcher-contracts` 3.8, …) et de chaque dépendance de développement
  (`symfony/ux-live-component` 3.8.1, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component`
  3.8, …) : `symfony/ux-live-component` 3.8.1 corrige CVE-2026-133774 et CVE-2026-133778.
- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Entre en conflit avec `symfony/ux-live-component` avant 3.8.1, qui corrige les avis du 2026-11-24 : une requête
  groupée sans action qui rendait un composant malgré son `#[IsGranted]`, et un composant ayant sa propre route encore
  atteint par `/_components`. Les dépendances de développement le prennent en 3.8.1 et `symfony/ux-twig-component` en
  3.8.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Les entités `Event` et `EventHost`, la valeur `Occurrence`, `InvalidEvent` et le port `EventRepository`. `Event`
  garde sa récurrence et la fin de sa série avec ce dont elles ont été lues, et ne les relit qu'une fois que la règle,
  les heures, le fuseau horaire, les occurrences retirées ou les dates ajoutées changent ; la fin d'une occurrence est
  calculée sans relire les heures de l'événement. `Event::repeat()` garde les occurrences retirées quand la règle est
  la même. `Event::occurrences()` lit la règle à partir de juste avant la période, pour que le coût d'une période ne
  croisse pas avec l'âge de l'événement. `Event::seriesEndsAt()` d'une règle qui finit à une date, sans compte, est
  relu à partir de cette date. Les colonnes `starts_at`, `ends_at` et `series_ends_at` ont le type DBAL
  `datetime_utc_immutable`, écrit et relu en UTC quel que soit le fuseau horaire de PHP ; le SQL est celui d'un
  `DATETIME`, si bien qu'une table créée avant n'a besoin d'aucune migration, mais les lignes écrites pendant que PHP
  tournait dans un autre fuseau horaire que UTC sont converties une fois en UTC. `Event::addDate()`, `removeDate()` et
  `addedDates()` : des occurrences ajoutées comme le fait `RDATE`, 1 000 au plus, après le début, de la durée de
  l'événement, gardées quelle que soit la règle, dans la colonne `added_dates` ; la fin de la série est celle de la
  règle ou de la dernière date ajoutée. L'image d'un événement refuse un chemin qu'un navigateur lit comme celui d'un
  autre hôte, `/\\host/x.png`, et toute barre oblique inverse, dans l'entité et dans `EventDraft`. Sa page et son image
  sont lues par `phil/url` et gardées normalisées ; une adresse sur une IP ou sur `localhost` est refusée.
- `Calendar`, `EventDraft` et `ICalendar`, qui écrit les dates ajoutées d'un événement comme `RDATE`, et des données
  schema.org qui les comptent dans son horaire ; `ICalendar::ofOccurrences()`, des occurrences seules, chacune un
  `VEVENT` avec ses propres heures et son propre `UID`, avec la page de sa date. `Calendar::events()` : les événements
  ayant une occurrence dans une période, chacun lu jusqu'à sa première. Les deux puisent dans `ExpansionBudget`,
  partagé par chaque liste d'une requête — vues, flux, calendrier d'un membre, mois imprimés — et remis à zéro entre
  les requêtes par `kernel.reset` : tant d'occurrences et tant d'événements récurrents lus,
  `phil_calendar.budget.occurrences` (10 000) et `budget.expansions` (500) ; au-delà, les événements restants ne sont
  pas lus, `Calendar::isCut()` le dit, et l'arrêt est journalisé une fois comme avertissement sur le canal
  `phil_calendar`. Une requête de milliers de règles qui ne correspondent jamais est tenue à un temps borné.
  `Calendar::occurrences()` et `ICalendar` rassemblent leurs listes sans les copier pour chaque événement, et
  `ICalendar` garde dans une constante les caractères de contrôle qu'il omet.
- Des vues disposées en PHP, `Application\View` : `CalendarView`, `Period`, `Item` et ses sources `EventItems`,
  `AlmanacItems` et `Items` ; `MonthGrid`, `TimeGrid` avec `Resources`, `Agenda` et `DaySpan` ; pour un membre,
  `CalendarViews` et `Items` prennent les événements de son propre calendrier, `EventItems::itemsOf()`. La grille du
  mois compte les jours de chaque élément une fois et ne donne l'élément qu'aux semaines qu'il couvre ;
  `Period::dayNumber()` compte sans construire de date, `Item::firstDayNumber()` et `lastDayNumber()` donnent les
  jours d'un élément comme des nombres, et `TimeGrid` compte le numéro d'un jour une fois.
- `DoctrineEventRepository` ; `EventRepository::hostsOfEach()` : les organisateurs des événements d'une vue en une
  requête ; les lieux joints aux événements.
- Les lieux : `Venue` sur `phil_calendar_venue` — un lieu propre au calendrier ou une fiche du répertoire —,
  `VenueRepository` et `DoctrineVenueRepository`, `Venues`, `VenueDraft` et `VenueType` ; le `venue` et l'`image` d'un
  événement, dans son brouillon et son formulaire.
- Les étiquettes dans la taxonomie : le port `EventTagging`, son adaptateur `TaxonomyEventTagging` câblé quand
  `phil/taxonomy-bundle` enregistre sa taxonomie, `Calendar::remove()` et `Calendar::refreshTags()`,
  `EventRepository::all()`, et `phil:calendar:refresh-tags` ; une étiquette compte jusqu'à 100 caractères, comme dans
  la taxonomie.
- Les dates de l'almanach parmi les événements, `AlmanacItems`, et des événements créés, `AlmanacImport` et
  `phil:calendar:import-almanac`, avec `phil/almanac-bundle`. Les deux reçoivent l'almanach ou une fermeture qui le
  donne ; le bundle passe une fermeture, pour qu'un processus de longue durée voie les dates enregistrées depuis son
  démarrage. `AlmanacItems` ne donne aucun élément pour une période que l'almanach ne peut calculer.
- `PhilCalendarBundle`, alias d'extension `phil_calendar`, clés `default_timezone`, `name`, `first_weekday`,
  `kit_subdirectory`, `budget` et `privacy_member_kind`. Quand AssetMapperBundle est enregistré, les chemins du
  contrôleur, `@phil/calendar-bundle/`, et de la feuille de style, `phil-calendar/`, sont écrits dans l'extension
  `asset_mapper` ; sans lui, rien ne l'est. L'horloge est exigée : `CalendarComponent` et `CalendarFeedController`
  reçoivent une `ClockInterface` avant leurs arguments facultatifs, et le bundle câble le service `clock` du conteneur,
  sans se rabattre sur l'heure du système.
- `EventType` et `TagsTransformer`, qui garde chaque étiquette une fois ; le champ *Places*, la capacité d'un
  événement.
- Les traductions des événements et des lieux : `EventTranslation` et `VenueTranslation` sur les traductions de
  `phil/doctrine-behaviours`, `EventTexts` et `EventTextSet`, et `phil_calendar.translations.locales` ; les vues, les
  données schema.org et la fonction Twig `calendar_texts` dans la locale du lecteur, une traduction servie entière.
- Les participants : `Attendance`, `AttendanceRepository` et `DoctrineAttendanceRepository`, qui compte et liste avec
  DBAL ; `Attendees`, la capacité d'un événement, `AttendanceRefused` et le port `AttendancePolicy`, où se branche la
  participation payante ; `Member`. `created_at` a le type DBAL `datetime_utc_immutable`, comme les heures de
  l'événement.
- Le calendrier d'un membre, `PersonalCalendar` : les occurrences auxquelles il participe, qu'il organise et qu'il
  suit, moins celles qu'il masque, en une période et une requête d'organisateurs. `CalendarChoices`, `MemberChoices`,
  `CalendarChoice` sur `phil_calendar_choice`, `ChoiceSource`, `InvalidChoice` et le port `CalendarChoiceRepository` :
  les calendriers des organisateurs, les étiquettes, les lieux et les événements qu'un membre suit ou masque, 200 au
  plus, choisis à un moment en UTC ; `CalendarChoiceType`, `CalendarChoiceDraft`, le gabarit
  `calendar/_choices.html.twig` sur les recettes Card, Badge et Button, et la fonction Twig `calendar_choices`.
  `PersonalFeeds`, `PersonalFeedToken` sur `phil_calendar_feed_token` et le port `PersonalFeedTokenRepository` : un
  secret par membre, gardé comme son empreinte SHA-256, révoqué par le suivant ou par `revoke()` ;
  `PersonalFeedController` et la route `phil_calendar_personal_ics`, une réponse privée, `404` pour un secret mal formé,
  inconnu ou révoqué. `CalendarPrivacy`, avec `phil/privacy-bundle` : les choix, le flux, les participations et les
  propositions d'un membre exportés, et effacés ; `EventRepository::proposalsOf()` et `forgetProposer()`,
  `AttendanceRepository::forgetMember()`, `Event::forgetProposer()` ; les propositions des membres, `Proposals`, sur la
  machine à états `phil_calendar_proposal` de `symfony/workflow`, `ProposalWorkflow` ; une proposition reste hors du
  calendrier jusqu'à ce qu'elle soit approuvée.
- Une page propre pour une occurrence, `Event::linkDate()`, suivie par les vues ; le calendrier imprimé un mois par
  page, `PrintableCalendar`, par le gabarit de calendrier de `phil/paged-media`.
- Les fonctions Twig `calendar_personal`, `calendar_attendance`, `calendar_places_left` et `calendar_attends`.
- `CalendarExtension`, qui garde un formateur ICU par langue, style, fuseau horaire et motif, 64 au plus, et les
  fonctions Twig `calendar_event_schema`, des données schema.org pour JSON-LD, et `calendar_event_json_ld`, qui ajoute
  l'événement au graphe de la page de phil/structured-data-bundle quand ce bundle est installé, et imprime sinon son
  propre élément script.
- Le calendrier dans une page : le Live Component `PhilCalendar:Calendar` en cinq vues, ses gabarits dessinés avec les
  recettes Popover, Badge, Card, Button, ButtonGroup et Empty du kit UX PHIL, nommées par `phil_calendar_kit()`,
  `KitComponents` et `KitSubdirectoryPass` d'après le sous-répertoire des composants du Symfony UX Toolkit, le
  contrôleur Stimulus `calendar` et `assets/styles/calendar.css`, avec son propre texte pour les lecteurs d'écran ;
  `CalendarViews` et `HostLabels` ; les filtres et fonctions Twig `calendar_days`, `calendar_title`, `calendar_format`,
  `calendar_time`, `calendar_hour` et `calendar_link`. `CalendarComponent` prend une date à plus de 100 ans
  d'aujourd'hui pour aujourd'hui, pour qu'un `?date=9999-11-01` forgé ne puisse dérouler chaque événement sans fin ; sa
  prop `member`, non modifiable, montre le propre calendrier d'un membre, et une note dit quand le budget de la requête
  a coupé la période. Le contrôleur est chargé à la demande.
- `CalendarFeedController` et `ICalendarResponse`, avec les routes de `config/routes.php`. Le flux rassemble les
  événements, et non leurs occurrences, répond avec un `ETag` des événements et de leurs versions,
  `Cache-Control: public, no-cache`, et `304 Not Modified` à un client qui le renvoie, et écrit le `UNTIL` d'une règle
  du genre du début, comme le demande la RFC 5545 : une heure UTC à côté d'un `DTSTART` horodaté, un jour à côté de
  jours entiers.
- Les libellés en anglais et en français, dans `translations/`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_calendar.yaml` avec le fuseau
  horaire et le premier jour de la semaine d'un nouveau calendrier, et les routes sous `/calendar`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
