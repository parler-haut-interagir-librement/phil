<!-- phil-dev source-sha256=b55c09eb0f5069843dea41f6b8fc001e399c9debcce3967778e9ddffed291979 -->
# Erreurs et limites

Chaque exception du paquet implémente `SearchConsoleException` : un seul `catch` les prend toutes.

| Exception | Quand | Vaut la peine de réessayer |
|---|---|---|
| `InvalidQuery` | Une propriété, une plage, un filtre, une requête ou une adresse refusé avant toute requête | Non : l'appel est faux |
| `InvalidCredentials` | Une clé de compte de service ou un client OAuth refusé avant toute requête | Non |
| `TokenRefused` | Le point de jetons de Google a refusé l'autorisation ; `error` tient le code OAuth, `isGrantRevoked()` dit si le consentement est parti | Pas tant que l'autorisation est retirée |
| `RequestFailed` | Google a répondu une erreur : `status`, `googleStatus`, `reason`, le message de Google coupé à 300 caractères, `retryAfter` | `isRetryable()` : un `429` ou un `5xx`, après `retryAfter` secondes quand elles sont données |
| `Unreachable` | Google n'a pas répondu dans les limites, ou le réseau a failli | Oui, plus tard |
| `UnreadableAnswer` | La réponse de Google n'est pas du JSON, dépasse les limites, ou un champ manque ou n'a pas le bon type | Seulement si Google a changé sa réponse par erreur |

`RequestFailed::isUnauthorized()` est un `401` : le jeton a été refusé, et `GoogleTokens::forget()` en demande un autre
à la requête suivante. `isForbidden()` est un `403` : le compte ne peut pas lire la propriété, ou la propriété n'est pas
l'une des siennes. Le statut et la raison de Google ne sont gardés que s'ils ont la forme que Google leur donne,
majuscules et soulignés, et son message seulement débarrassé des caractères de contrôle.

## Limites

Chaque requête passe par phil/safe-http, vers les propres hôtes de Google, sans suivre de redirection.

| Requête | Silence | Requête entière | Réponse |
|---|---|---|---|
| Search Console (`SearchConsoleClient::limits()`) | 30 s | 60 s | 16 Mio, une page de 25 000 lignes avec de la marge |
| Jeton (`GoogleTokens::limits()`) | 10 s | 20 s | 64 Kio |

Une réponse coupée à sa limite est refusée, jamais lue en partie. Chaque champ d'une réponse est lu avec son type : un
nombre est un nombre ou des chiffres, jamais négatif ; un instant est en RFC 3339 ; une liste est une liste.
