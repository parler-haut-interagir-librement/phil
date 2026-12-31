# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/event-weather` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.3-alpha.

### Changed

- Accepts `phil/almanac` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.2-alpha - 2026-12-22

### Fixed

- A place under the midnight sun has no dusk around a change of time, when the clock runs in a timezone that has one: it
  was an hour off.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.
- Accepts `phil/geo` 0.2, the minor version its main branch opens, as well as 0.1.2.

## 0.2.0-alpha - 2026-12-15

### Added

- `Darkness::during()`: the minutes of an event after the civil dusk and before the next dawn, or after another
  twilight's, from the Sun's times of `phil/almanac`, now required; the event's minutes, and the moment it gets dark
  within it. Nothing is dark under the midnight sun, everything in the polar night; an event is read over 31 days at
  most, in the years 1000 to 3000.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.1.3-alpha - 2026-12-08

### Security

- Requires `phil/geo` 0.1.2-alpha, whose messages no longer name the IP address looked up; earlier versions are no
  longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/geo` 0.1.1-alpha, which puts a timeout on its HTTP adapters and no longer sends a private address to
  ipstack; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Added

- `EventWeather`: the forecast of an event's place and time, the providers tried in the order given by place and
  horizon, a failing provider logged and the next tried, the alerts of the first alert source of the place, every
  instant compared in UTC on a PSR-20 clock.
- `EventForecast` with its `Availability` — available, past, unsupported, too far, unavailable —, the periods and
  alerts of the event, the attributions, `mostSevereAlert()` and `maxPrecipitationProbability()`.
- `EventLocation`, `Contact`, `Forecast`, `ForecastPeriod` in UTC and metric units, `Condition`, `WeatherAlert` with its
  texts kept as issued, `AlertSeverity` and `Attribution`.
- The ports `Contract\ForecastProvider` and `Contract\AlertSource`.
- `EnvironmentCanada\CitypageWeatherProvider`: the hourly forecast of the nearest city page site, from the MSC GeoMet
  OGC API, for Canadian places.
- `EnvironmentCanada\WeatherAlertsSource`: Environment Canada's public weather alerts whose area contains the event,
  ended ones left out, the same alert for several areas kept once.
- `MetNorway\LocationforecastProvider`: Locationforecast 2.0 for every place, coordinates cut to four decimals.
- Each request identified by the application's `Contact`, bounded in time, redirects and bytes; caching through
  Symfony's `CachingHttpClient`, which honours `Expires` and `If-Modified-Since`.
- `Cap\CapReader`: Common Alerting Protocol 1.2 alerts by language, actual alerts only, refusing document types,
  non-UTF-8 input and documents past its limits.
- The attributions and licences of Environment and Climate Change Canada and MET Norway, checked against their terms,
  and the rule for sites that show an alert: never summarized nor machine-translated, its text shown as issued in the
  language the source gives.
- A fuzz target for the CAP reader.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
