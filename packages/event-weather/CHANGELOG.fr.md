<!-- phil-dev source-sha256=7b40d7e4759d9415cef80b3c560a2e2a631da19b85c571dc6ab8acd6aca82fe5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/event-weather` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.3-alpha.

### Modifié

- Accepte `phil/almanac` 0.3, la version mineure qu'ouvre sa branche principale, en plus de 0.2.

## 0.2.2-alpha - 2026-12-22

### Corrigé

- Un lieu sous le soleil de minuit n'a pas de crépuscule autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.
- Accepte `phil/geo` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.2.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `Darkness::during()` : les minutes d'un événement après le crépuscule civil et avant l'aube suivante, ou après la fin
  d'un autre crépuscule, d'après les heures du Soleil de `phil/almanac`, désormais exigé ; les minutes de l'événement,
  et le moment où la nuit tombe pendant celui-ci. Rien n'est sombre sous le soleil de minuit, tout l'est dans la nuit
  polaire ; un événement est lu sur 31 jours au plus, dans les années 1000 à 3000.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.1.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/geo` 0.1.2-alpha, dont les messages ne nomment plus l'adresse IP cherchée ; les versions antérieures ne
  sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/geo` 0.1.1-alpha, qui borne d'un délai ses adaptateurs HTTP et n'envoie plus d'adresse privée à ipstack ;
  les versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `EventWeather` : les prévisions du lieu et du moment d'un événement, les fournisseurs essayés dans l'ordre donné par
  lieu et par horizon, un fournisseur défaillant journalisé et le suivant essayé, les alertes de la première source
  d'alertes du lieu, chaque instant comparé en UTC sur une horloge PSR-20.
- `EventForecast` avec sa `Availability` — disponible, passée, non prise en charge, trop lointaine, indisponible —, les
  périodes et les alertes de l'événement, les attributions, `mostSevereAlert()` et `maxPrecipitationProbability()`.
- `EventLocation`, `Contact`, `Forecast`, `ForecastPeriod` en UTC et en unités métriques, `Condition`, `WeatherAlert`
  avec ses textes gardés tels que publiés, `AlertSeverity` et `Attribution`.
- Les ports `Contract\ForecastProvider` et `Contract\AlertSource`.
- `EnvironmentCanada\CitypageWeatherProvider` : les prévisions horaires du site de page de ville le plus proche, à
  partir de l'API OGC MSC GeoMet, pour les lieux canadiens.
- `EnvironmentCanada\WeatherAlertsSource` : les alertes météo publiques d'Environnement Canada dont la zone contient
  l'événement, celles terminées laissées de côté, la même alerte pour plusieurs zones gardée une fois.
- `MetNorway\LocationforecastProvider` : Locationforecast 2.0 pour chaque lieu, les coordonnées coupées à quatre
  décimales.
- Chaque requête identifiée par le `Contact` de l'application, bornée en temps, en redirections et en octets ; la mise
  en cache par le `CachingHttpClient` de Symfony, qui respecte `Expires` et `If-Modified-Since`.
- `Cap\CapReader` : les alertes Common Alerting Protocol 1.2 par langue, les alertes réelles seulement, qui refuse les
  types de documents, l'entrée qui n'est pas en UTF-8 et les documents au-delà de ses limites.
- Les attributions et les licences d'Environnement et Changement climatique Canada et de MET Norway, vérifiées d'après
  leurs conditions, et la règle pour les sites qui montrent une alerte : jamais résumée ni traduite par une machine, son
  texte montré tel que publié dans la langue que donne la source.
- Une cible de fuzzing pour le lecteur CAP.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
