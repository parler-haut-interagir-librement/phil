<!-- phil-dev source-sha256=65d0f96431fa7395c3e8a8f3481dad478e496e1a6b853b823c8e50e7c7493aef -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/route-access-check` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.3.0-alpha - 2026-12-11

### Ajouté

- `ProductionReview` : ce qu'un déploiement de production expose au-delà de ses règles d'accès — le mode débogage, le
  profileur et ses routes, les source maps du répertoire public, les routes d'une documentation d'API, une plage
  `trusted_proxies` de toutes les adresses —, signalé parmi les avertissements de configuration. `ProductionSettings`
  porte ce qu'elle lit ; la [revue de production](doc/fr/production.md) détaille chaque avertissement.
- `RouteCollectionReview` : une revue de l'application d'après ses routes, passée à `RouteAccessChecker` comme quatrième
  argument, `reviews` ; ses avertissements suivent ceux des détecteurs.

### Modifié

- Exige symfony/http-foundation 8.2.1, dont les correspondants de requête ne laissent plus un `$` correspondre devant un
  saut de ligne final : `^/admin$` ne correspond plus à `/admin` suivi d'un saut de ligne, comme le routeur le faisait
  déjà. Un test garde cette lecture.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- Un avertissement quand une configuration de sécurité est donnée et que `access_control` ne se termine pas par un
  refus par défaut : une entrée à laquelle correspond chaque requête, sur `^/`, qui exige un rôle ou une expression.
  `SecurityConfigDetector::NO_DEFAULT_DENY`, `SecurityMap::deniesByDefault()`,
  `RequestConstraints::matchesEveryRequest()`, et le contrat `ConfigurationReview`, dont `Report::$configurationWarnings`
  contient les avertissements et que chaque format écrit ; le rapport JSON les écrit sous `configurationWarnings`. Les
  [règles d'accès](doc/fr/access-rules.md#le-refus-par-défaut) recommandent l'entrée.

## 0.1.1-alpha - 2026-11-20

Un vote sur un argument que Symfony 8.2 valide avant le vote exige une vérification avant lui.

### Ajouté

- `AccessRule::$validatedSubject` : l'argument de l'action sur lequel vote un `#[IsGranted]`, quand
  `#[MapRequestPayload]`, `#[MapQueryString]` ou `#[MapUploadedFile]` le tire de la requête ;
  `SecurityAttributeDetector::MAPPED_ARGUMENTS`. Le rapport JSON l'écrit à côté de `ruleId`.
- Une route dont la vérification vote sur un tel argument, sans vérification de la configuration ni attribut sans sujet
  validé avant lui, est un conflit : depuis Symfony 8.2, l'argument est validé avant le vote, et un visiteur non
  connecté lirait les erreurs de validation.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `#[PublicRoute(reason: …)]` : un contrôleur ou une action publics à dessein, leur raison rognée, requise et d'au plus
  500 caractères.
- `RouteReader`, `AnalysedRoute`, `RouteSample` et `ControllerLocator` : chaque route lue avec ses libellés de méthode
  — `HEAD` à côté de `GET`, les méthodes usuelles et `*` pour une route sans méthodes —, son contrôleur et les attributs
  de sa classe et de son action lus par nom, et des exemples de chemins et d'hôtes qu'acceptent ses exigences : chaque
  littéral d'une alternative, la valeur par défaut et une autre valeur, au plus seize combinaisons, inexact quand une
  valeur peut être manquée.
- `AccessRule`, `AccessEffect` et `RuleScope` : la source d'une règle, son effet — protégée, publique, non sécurisée,
  non vérifiée ou conditionnelle —, sa portée, sa description, ses méthodes et son identifiant déclaré.
- `AccessRuleDetector` et trois détecteurs : `SecurityAttributeDetector` (`#[IsGranted]` et les attributs avec ses
  arguments, ses `methods`, `PUBLIC_ACCESS`), `PublicRouteDetector` (l'attribut et l'option de route `public`),
  `SecurityConfigDetector` (les pare-feu et les entrées `access_control` d'une `SecurityMap`, comparés avec les
  *request matchers* de symfony/http-foundation, la première correspondance par libellé de méthode sur chaque exemple,
  l'exemple le moins gardé décidant, les adresses des clients,
  les ports et les services de correspondance conditionnels).
- `SecurityMap`, `Firewall`, `AccessControlEntry` et `RequestConstraints` : la configuration de sécurité lue de
  tableaux simples, validée, au plus 10 000 règles, chaque expression régulière vérifiée.
- `RuleInventory` : les règles déclarées qu'aucune route n'atteint, signalées comme `UnusedRule`.
- `IgnoreList` : les routes laissées de côté par nom ou par préfixe de chemin, le profileur, la barre d'outils et les
  aperçus d'erreur par défaut.
- `RouteAccessChecker`, `Report`, `RouteVerdict` et `RouteStatus` : un verdict par route — protégée, publique, mixte,
  non couverte, en conflit ou ignorée —, les méthodes non couvertes et les conflits ; les exemples inexacts signalés
  comme des avertissements.
- `Baseline` : les échecs tolérés par nom de route, sous forme d'un document JSON versionné d'au plus 5 Mo, trié, ses
  entrées périmées signalées.
- `ReportFormatter` et quatre formats : `TextFormatter`, `JsonFormatter`, `GitHubFormatter` (des commandes de workflow
  sur le fichier et la ligne du contrôleur) et `JunitFormatter`.
- `RouteAccessCheckException`, implémentée par `InvalidBaseline`, `InvalidSecurityMap` et `InvalidConfiguration`.
- La cible de fuzz du lecteur de référence, et le banc d'essai d'une vérification de 2 000 routes et de son rapport
  JSON.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
