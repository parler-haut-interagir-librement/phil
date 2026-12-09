<!-- phil-dev source-sha256=ab8f9ce8b44b2cde4f2ed9ae2c3a1d9816b1d619cbbd36934e8ce30e89a56478 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `Phil\RouteAccessCheck\Attribute\PublicRoute` | attribut | Un contrôleur ou une action publique exprès : `reason`, `MAX_REASON_LENGTH` |
| `Phil\RouteAccessCheck\RouteAccessChecker` | `final readonly class` | La vérification, ses détecteurs et ses revues : `check(RouteCollection, Baseline)` |
| `Phil\RouteAccessCheck\RouteReader` | `final readonly class` | Une route lue en `AnalysedRoute` : `read()` |
| `Phil\RouteAccessCheck\AnalysedRoute` | `final readonly class` | Une route telle que la voient les détecteurs : `methods`, `controller`, `samplePath`, `sampleHost`, `exactSample`, `otherSamples`, `path()`, `host()`, `acceptsAnyMethod()`, `USUAL_METHODS`, `ANY_OTHER_METHOD` |
| `Phil\RouteAccessCheck\RouteSample` | `final readonly class` | Les chemins et les hôtes d'exemple d'une route : `all()`, `of()` (le premier), `MAX_SAMPLES` |
| `Phil\RouteAccessCheck\ControllerLocator` | `final readonly class` | Le contrôleur d'une valeur par défaut `_controller` : `locate()` |
| `Phil\RouteAccessCheck\Controller` | `final readonly class` | La classe, l'action, le fichier, la ligne et les attributs d'un contrôleur : `attributesNamed()`, `label()` |
| `Phil\RouteAccessCheck\AccessRule` | `final readonly class` | Une règle trouvée pour une route : `source`, `effect`, `scope`, `description`, `methods`, `ruleId`, `validatedSubject`, `appliesTo()` |
| `Phil\RouteAccessCheck\AccessEffect` | enum | `protected`, `public`, `unsecured`, `unchecked`, `conditional` ; `covers()` |
| `Phil\RouteAccessCheck\RuleScope` | enum | `route`, `configuration` |
| `Phil\RouteAccessCheck\IgnoreList` | `final readonly class` | Les routes mises de côté par préfixe : `ignores()`, `FRAMEWORK_ROUTE_NAMES`, `FRAMEWORK_PATHS` |
| `Phil\RouteAccessCheck\Baseline` | `final readonly class` | Les échecs tolérés : `fromJson()`, `fromReport()`, `tolerates()`, `toJson()`, `VERSION`, `MAX_BYTES` |
| `Phil\RouteAccessCheck\Detector\SecurityAttributeDetector` | `final readonly class` | `#[IsGranted]` et les attributs qui ont ses arguments : `IS_GRANTED`, `PUBLIC_ACCESS` |
| `Phil\RouteAccessCheck\Detector\PublicRouteDetector` | `final readonly class` | `#[PublicRoute]` et l'option de route : `DEFAULT_OPTION` |
| `Phil\RouteAccessCheck\Detector\SecurityConfigDetector` | `final readonly class` | Pare-feu et entrées `access_control` : `UNNAMED_HOST`, `UNLISTED_METHOD`, `NO_DEFAULT_DENY` |
| `Phil\RouteAccessCheck\Security\SecurityMap` | `final readonly class` | Les pare-feu et les entrées : `fromArray()`, `isEmpty()`, `deniesByDefault()`, `MAX_RULES` |
| `Phil\RouteAccessCheck\Security\Firewall` | `final readonly class` | Un pare-feu : `name`, `constraints`, `security` |
| `Phil\RouteAccessCheck\Security\AccessControlEntry` | `final readonly class` | Une entrée : `position`, `constraints`, `roles`, `allowIf`, `requiresChannel`, `id()`, `effect()`, `describe()` |
| `Phil\RouteAccessCheck\Security\RequestConstraints` | `final readonly class` | Ce à quoi une règle correspond : `matches()`, `allowsMethod()`, `matchesEveryRequest()`, `isConditional()`, `describe()` |
| `Phil\RouteAccessCheck\Report\Report` | `final readonly class` | Le résultat : `verdicts`, `unusedRules`, `staleBaselineEntries`, `configurationWarnings`, `failures()`, `hasFailures()`, `inexactSamples()`, `hasWarnings()`, `counts()`, `baselinedCount()` |
| `Phil\RouteAccessCheck\Report\RouteVerdict` | `final readonly class` | La conclusion pour une route : `status`, `rules`, `uncoveredMethods`, `conflicts`, `baselined`, `fails()`, `problem()`, `withBaselined()` |
| `Phil\RouteAccessCheck\Report\RouteStatus` | enum | `protected`, `public`, `mixed`, `uncovered`, `conflict`, `ignored` ; `isFailure()` |
| `Phil\RouteAccessCheck\Report\UnusedRule` | `final readonly class` | Une règle déclarée qu'aucune route n'atteint : `id`, `description` |
| `Phil\RouteAccessCheck\Format\TextFormatter` | `final readonly class` | Le format `text` |
| `Phil\RouteAccessCheck\Format\JsonFormatter` | `final readonly class` | Le format `json` |
| `Phil\RouteAccessCheck\Format\GitHubFormatter` | `final readonly class` | Le format `github`, fichiers relatifs au répertoire du projet |
| `Phil\RouteAccessCheck\Format\JunitFormatter` | `final readonly class` | Le format `junit` |
| `Phil\RouteAccessCheck\Format\Describe` | `final class`, interne | Les formulations que partagent les formats |
| `Phil\RouteAccessCheck\Contract\AccessRuleDetector` | interface | Une source de règles : `detect()` |
| `Phil\RouteAccessCheck\Contract\RuleInventory` | interface | Les règles déclarées avant les routes : `declaredRules()` |
| `Phil\RouteAccessCheck\Contract\ConfigurationReview` | interface | Les faiblesses de la configuration dans son ensemble : `configurationWarnings()` |
| `Phil\RouteAccessCheck\Contract\RouteCollectionReview` | interface | Une revue de l'application d'après ses routes : `configurationWarnings(RouteCollection)` |
| `Phil\RouteAccessCheck\Production\ProductionReview` | `final readonly class` | Ce qu'expose la production : `DEBUG`, `PROFILER`, `PROFILER_ROUTES`, `API_DOCUMENTATION`, `TRUSTED_PROXIES`, `SOURCE_MAPS`, `SOURCE_MAP_SCAN_STOPPED`, `UNREADABLE_PUBLIC_DIRECTORY`, `PROFILER_PATHS`, `API_DOCUMENTATION_PATHS`, `MAX_SCANNED_ENTRIES`, `LISTED_SOURCE_MAPS` |
| `Phil\RouteAccessCheck\Production\ProductionSettings` | `final readonly class` | Ce que lit la revue : `debug`, `profiler`, `trustedProxies`, `publicDirectory` |
| `Phil\RouteAccessCheck\Contract\ReportFormatter` | interface | Un format : `name()`, `format()` |
| `Phil\RouteAccessCheck\Exception\RouteAccessCheckException` | interface | Toutes les exceptions de la bibliothèque |
| `Phil\RouteAccessCheck\Exception\InvalidBaseline` | `final class` | Une ligne de base que la bibliothèque ne peut pas lire |
| `Phil\RouteAccessCheck\Exception\InvalidSecurityMap` | `final class` | Une table de sécurité que la bibliothèque ne peut pas lire |
| `Phil\RouteAccessCheck\Exception\InvalidConfiguration` | `final class` | Une déclaration ou une option avec laquelle la bibliothèque ne peut pas travailler |
