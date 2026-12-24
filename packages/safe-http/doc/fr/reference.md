<!-- phil-dev source-sha256=5a842f8c2f2122be13699bf7dab233a80b18f41414d1b94fa195a13a3ff0d361 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Genre | Rôle |
|---|---|---|
| `Phil\SafeHttp\SafeHttpClient` | `final readonly class`, réinitialisable | Lit une adresse dans ses limites, derrière la garde : `get()`, `head()`, et `send()` d'une méthode quelconque avec des en-têtes et un corps |
| `Phil\SafeHttp\Limits` | `final readonly class` | Le silence, la durée totale, les octets, les redirections, le `User-Agent` et les en-têtes d'une lecture |
| `Phil\SafeHttp\Retries` | `final readonly class` | Quand une requête qui a échoué repart, et combien de temps attendre |
| `Phil\SafeHttp\ReadRule` | `final readonly class` | L'en-tête `Accept`, les types de média lus, la marque d'arrêt |
| `Phil\SafeHttp\SafeResponse` | `final readonly class` | La réponse : adresse, redirections, statut, en-têtes, corps |
| `Phil\SafeHttp\HostResolver` | interface | Résout un hôte dans le temps qui reste : `resolve()` |
| `Phil\SafeHttp\SystemResolver` | `final readonly class` | Le résolveur du système, par défaut |
| `Phil\SafeHttp\AddressGuard` | `final class` | La vérification d'une première adresse et d'une redirection |
| `Phil\SafeHttp\RequestBody` | `final class` | Le corps d'une requête reçue, lu jusqu'à un plafond : `read()` |
| `Phil\SafeHttp\HtmlGuard` | `final readonly class` | Si l'arbre d'une page peut être bâti dans ses budgets : `accepts()` |
| `Phil\SafeHttp\Exception\SafeHttpException` | interface | Toute exception du paquet |
| `Phil\SafeHttp\Exception\RefusedAddress` | `final class` | Une adresse, une redirection, une redirection de HTTPS vers HTTP ou un hôte refusés |
| `Phil\SafeHttp\Exception\TooManyRedirects` | `final class` | Une chaîne de redirections trop longue |
| `Phil\SafeHttp\Exception\FetchFailed` | `final class` | Aucune réponse dans les limites, ou des en-têtes qui les dépassent |
| `Phil\SafeHttp\Exception\RefusedRedirect` | `final class` | Une redirection répondue à une requête qui n'en suit aucune |
| `Phil\SafeHttp\Exception\InvalidRequest` | `final class` | Une méthode, un en-tête ou un corps que `send()` refuse |
| `Phil\SafeHttp\Exception\InvalidLimits` | `final class` | Des limites, un plafond ou un en-tête hors bornes |
| `Phil\SafeHttp\Exception\RequestBodyTooLarge` | `final class` | Un corps de requête annoncé ou trouvé au-delà de son plafond |
