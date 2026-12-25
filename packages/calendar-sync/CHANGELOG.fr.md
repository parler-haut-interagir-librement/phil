<!-- phil-dev source-sha256=26478a837bce330e8f26375ddba8e6c4d3ec853c4d561dc6f0b595e3a4438405 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/calendar-sync` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.8-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Les 10 000 plages occupées qu'un calendrier donne au plus étaient comptées pour chaque `calendar-data` d'une réponse
  CalDAV : une réponse qui en avait beaucoup remplissait la mémoire avant que le tout soit refusé. Elles partagent
  maintenant un seul budget, comme les événements répétés (audit P-50).
- Le type de document d'une réponse CalDAV écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au contrôle,
  qui cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte.

### Corrigé

- Une réponse CalDAV qui donne des événements et échoue pour un autre (un `503` pour une ressource d'un `207`, un `507`
  pour une réponse coupée) était lue comme si elle était complète : `refreshBusy()` remplaçait la fenêtre par elle, et
  une heure occupée paraissait libre. La lecture lève maintenant `ProviderFailed` (`ProviderFailed::partial()`, dont le
  `status` est nul) et le dépôt reste tel qu'il était ; un `404` et un `410` disent toujours que l'événement n'existe
  plus. Une lecture qui réussissait sur une telle réponse lève maintenant une exception que `refreshBusy()` documente
  déjà.
- Une réponse CalDAV dont la racine n'est pas `DAV:multistatus` est refusée par `InvalidCalendarData`, au lieu d'être
  lue comme un calendrier vide.

## 0.1.7-alpha - 2026-12-22

### Corrigé

- Une période occupée donnée par une `DURATION`, ou par une fin dans un autre fuseau, dure le temps prévu autour d'un
  changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.1.6-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.5-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-client` et `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client`
  `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-11

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-24

### Modifié

- Les tests d'une réponse de la plus grande taille permise et des périodes les plus chargées construisent leur entrée
  en une fraction du temps.
- Exige la dernière mineure de chaque dépendance (`phil/safe-http` 0.2, `symfony/http-client-contracts` 3.8).

## 0.1.1-alpha - 2026-11-14

### Modifié

- `phil/safe-http` 0.2 accepté aussi bien que 0.1.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `CalendarSync` : les périodes occupées d'une connexion lues par son adaptateur, coupées à une fenêtre, triées,
  fusionnées et données au magasin de l'application, qui est laissé tel quel quand la lecture échoue ; des événements
  écrits dans une connexion et retirés de celle-ci.
- Les valeurs : `BusyPeriod`, `BusyPeriods` et ses 10 000 périodes au plus, `SyncWindow` de 400 jours au plus,
  `CalendarConnection`, des `Credentials` qui ne sont jamais sérialisés ni affichés par un *dump*, et `OutboundEvent`.
- Les ports `Contract\BusySource`, `Contract\CalendarDestination`, `Contract\ConnectionRepository`,
  `Contract\CredentialStore`, `Contract\BusyStore` et `Contract\OutboundEvents`.
- Le lecteur iCalendar : les périodes occupées seulement, tirées des événements — les règles par `phil/recurrence`, les
  occurrences ajoutées, retirées et modifiées, les événements annulés et transparents écartés, les provisoires
  présentés comme tels — et des plages libres/occupées ; les fuseaux par nom IANA ou Windows ; borné en octets, en
  composants, en profondeur, en longueur de ligne, en événements répétés (1 000, partagés par les textes d'une même
  réponse), en dates et en périodes ; une cible de fuzz.
- Le rédacteur iCalendar, pour les événements stockés sur un serveur CalDAV.
- L'adaptateur `ics` : un flux publié, lu par `phil/safe-http`.
- L'adaptateur `caldav` : le rapport `free-busy-query`, un `calendar-query` pour les heures des événements quand le
  serveur ne l'offre pas, les événements écrits sous un nom haché ; aucun réseau privé, aucune redirection, aucun type
  de document.
- L'adaptateur `google` : `freeBusy`, les événements remplacés ou insérés sous un identifiant dérivé du leur.
- L'adaptateur `microsoft` : la vue du calendrier en UTC, 20 pages au plus, les événements retrouvés par une propriété
  étendue.
- Les messages `RefreshBusyTimes` et `SyncEvent`, des identifiants seulement, et leurs *handlers*.
- Aucun mandataire pour aucun adaptateur, pas même celui de l'environnement.
- Des échecs qui nomment l'adaptateur et le statut, jamais une adresse, un jeton ou un corps.
- Les fichiers du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
