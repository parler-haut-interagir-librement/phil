# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ContentAccessBundle\PhilContentAccessBundle` | The bundle: its configuration `phil_content_access` and its services. |
| `Application\ContentAccess` | The decision for the viewer of the request or another, the visible blocks, the schema.org properties. |
| `Application\RequestEntitlements` | The grants of the tagged sources, read once per person and request, reset between requests. |
| `Application\Contract\ProtectedContent` | A content of the application that carries its access policy. |
| `Application\Contract\ContentFacts` | The application's facts about a content and a viewer. |
| `Application\Contract\ViewerProvider` | Who views the current request. |
| `Application\Exception\ConflictingFact` | A fact given twice for one decision. |
| `Infrastructure\Security\TokenViewers` | The viewer from a token of Symfony Security and the main request. |
| `Infrastructure\Security\AccessSubject` | The stable identifier and verified email domain a user class gives. |
| `Infrastructure\Security\ContentAccessVoter` | The attributes `phil_content_access.read` and `phil_content_access.view`. |
| `Infrastructure\Twig\ContentAccessExtension` | The functions `content_access()`, `content_visible_blocks()` and `content_access_structured_data()`. |
| `Infrastructure\Http\DecisionResponses` | The 404 of a hidden content and the cache headers of a decision. |
| `Infrastructure\Console\LintPolicyCommand` | `phil:content-access:lint-policy`: stored policies checked, their fingerprint printed. |
| `Infrastructure\DependencyInjection\ContentAccessServices` | The services and the tags of the bundle. |
| `Integration\CommerceSubscription\SubscriptionEntitlements` | The features of phil/commerce-subscription-bundle as grants. |
| `Integration\CommerceSubscription\SubscriptionEntitlementsPass` | Keeps that source only when `FeatureAccess` is registered. |

## Services

| Service | Public | Role |
|---|---|---|
| `Phil\ContentAccessBundle\Application\ContentAccess` | yes | Decisions, blocks and schema.org properties |
| `Phil\ContentAccess\AccessDecider` | yes | The decider of the library, on the grants of the request |
| `Phil\ContentAccess\Json\AccessPolicyReader` | yes | Policies read with every condition type of the application |
| `Phil\ContentAccess\Json\AccessPolicyWriter` | yes | Policies written, and their fingerprint |
| `Phil\ContentAccessBundle\Application\RequestEntitlements` | yes | The grants cached per request |
| `Phil\ContentAccessBundle\Application\Contract\ViewerProvider` | yes | Alias of `TokenViewers` |
| `Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses` | yes | The HTTP helper |
| `phil_content_access.condition_types` | no | The registry of condition types |

## Tags

| Tag | Added by | Collected into |
|---|---|---|
| `phil_content_access.entitlements` | Autoconfiguration of `Entitlements` | The sources of grants |
| `phil_content_access.facts` | Autoconfiguration of `ContentFacts` | The providers of facts |
| `phil_content_access.condition_type` | The application | The registry of condition types |
