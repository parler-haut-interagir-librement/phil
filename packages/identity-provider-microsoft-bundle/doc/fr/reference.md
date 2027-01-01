<!-- phil-dev source-sha256=b9f5d559ee2e0522b495f1f34378542e132da71db54ecc4b8b716250daa73b88 -->
# Référence

Chaque type public du paquet, sous `Phil\IdentityProviderMicrosoftBundle`. Chaque service porte le nom de sa classe.

| Type | Rôle |
|---|---|
| `Application\MicrosoftSettings` | Le nom, le libellé et les points de terminaison de Microsoft, et les réglages de la connexion. |
| `Application\MicrosoftSignIn` | Le flux du code d'autorisation : `start()` donne l'adresse et l'état, `finish()` l'identité. |
| `Application\MicrosoftRedirect` | L'adresse où la personne est envoyée, et l'état qu'elle porte. |
| `Application\MicrosoftClaims` | Ce que Microsoft dit d'une personne, transposé en l'`ExternalIdentity` du bundle. |
| `Application\SignInAttempts` | Les connexions qui attendent dans la session, cinq au plus, chacune prise une seule fois. |
| `Application\SignInAttempt` | L'une d'elles. |
| `Application\Contract\SigningKeyIssuers` | Le port qui dit pour qui une clé signe. |
| `Infrastructure\Cache\MicrosoftSigningKeys` | Le cache du jeu de clés donné au vérificateur de Symfony, qui répond aussi de l'émetteur de chaque clé. |
| `Infrastructure\Http\SafeHttpTransport` | Le `HttpClientInterface` de Symfony sur phil/safe-http. |
| `Infrastructure\Http\SafeHttpResponse` | Une réponse lue par phil/safe-http. |
| `Infrastructure\Http\ReadChunk` | Ses morceaux, comme le contrat de Symfony les donne. |
| `Infrastructure\Federation\MicrosoftProvider` | L'`ExternalProvider` du bundle, étiqueté `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\MicrosoftServices` | Les services, à partir de la configuration. |
| `PhilIdentityProviderMicrosoftBundle` | Le bundle et son arbre de configuration. |
