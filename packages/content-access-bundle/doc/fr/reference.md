<!-- phil-dev source-sha256=2ba21e702f50037c40bb68059757c5440be6445c5e8c1f8bbcbf8c66b3db682c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ContentAccessBundle\PhilContentAccessBundle` | Le bundle : sa configuration `phil_content_access` et ses services. |
| `Application\ContentAccess` | La décision pour le visiteur de la requête ou un autre, les blocs visibles, les propriétés schema.org. |
| `Application\RequestEntitlements` | Les droits des sources étiquetées, lus une fois par personne et par requête, réinitialisés entre les requêtes. |
| `Application\Contract\ProtectedContent` | Un contenu de l'application qui porte sa politique d'accès. |
| `Application\Contract\ContentFacts` | Les faits de l'application sur un contenu et un visiteur. |
| `Application\Contract\ViewerProvider` | Qui consulte la requête courante. |
| `Application\Exception\ConflictingFact` | Un fait donné deux fois pour une même décision. |
| `Infrastructure\Security\TokenViewers` | Le visiteur issu d'un jeton de Symfony Security et de la requête principale. |
| `Infrastructure\Security\AccessSubject` | L'identifiant stable et le domaine de courriel vérifié que donne une classe d'utilisateur. |
| `Infrastructure\Security\ContentAccessVoter` | Les attributs `phil_content_access.read` et `phil_content_access.view`. |
| `Infrastructure\Twig\ContentAccessExtension` | Les fonctions `content_access()`, `content_visible_blocks()` et `content_access_structured_data()`. |
| `Infrastructure\Http\DecisionResponses` | Le 404 d'un contenu caché et les en-têtes de cache d'une décision. |
| `Infrastructure\Console\LintPolicyCommand` | `phil:content-access:lint-policy` : les politiques stockées vérifiées, leur empreinte affichée. |
| `Infrastructure\DependencyInjection\ContentAccessServices` | Les services et les étiquettes du bundle. |
| `Integration\CommerceSubscription\SubscriptionEntitlements` | Les fonctionnalités de phil/commerce-subscription-bundle comme droits. |
| `Integration\CommerceSubscription\SubscriptionEntitlementsPass` | Ne garde cette source que lorsque `FeatureAccess` est enregistré. |

## Services

| Service | Public | Rôle |
|---|---|---|
| `Phil\ContentAccessBundle\Application\ContentAccess` | oui | Les décisions, les blocs et les propriétés schema.org |
| `Phil\ContentAccess\AccessDecider` | oui | Le décideur de la bibliothèque, sur les droits de la requête |
| `Phil\ContentAccess\Json\AccessPolicyReader` | oui | Les politiques lues avec chaque type de condition de l'application |
| `Phil\ContentAccess\Json\AccessPolicyWriter` | oui | Les politiques écrites, et leur empreinte |
| `Phil\ContentAccessBundle\Application\RequestEntitlements` | oui | Les droits en cache par requête |
| `Phil\ContentAccessBundle\Application\Contract\ViewerProvider` | oui | Alias de `TokenViewers` |
| `Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses` | oui | L'aide HTTP |
| `phil_content_access.condition_types` | non | Le registre des types de condition |

## Étiquettes

| Étiquette | Ajoutée par | Collectée dans |
|---|---|---|
| `phil_content_access.entitlements` | L'autoconfiguration de `Entitlements` | Les sources de droits |
| `phil_content_access.facts` | L'autoconfiguration de `ContentFacts` | Les fournisseurs de faits |
| `phil_content_access.condition_type` | L'application | Le registre des types de condition |
