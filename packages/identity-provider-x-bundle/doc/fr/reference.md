<!-- phil-dev source-sha256=45f255c91486823564842eb7f1add651b0d18eec19780aecdc9413e7ec6857b6 -->
# Référence

Chaque type public du paquet, sous `Phil\IdentityProviderXBundle`. Chaque service porte le nom de sa classe.

| Type | Rôle |
|---|---|
| `Application\XSettings` | Le nom, le libellé et les points de terminaison de X, et les réglages de la connexion. |
| `Application\XSignIn` | Le flux du code d'autorisation : `start()` donne l'adresse et l'état, `finish()` l'identité. |
| `Application\XRedirect` | L'adresse où la personne est envoyée, et l'état qu'elle porte. |
| `Application\XProfile` | Ce que X dit d'une personne, transposé en l'`ExternalIdentity` du bundle. |
| `Application\SignInAttempts` | Les connexions qui attendent dans la session, cinq au plus, chacune prise une seule fois. |
| `Application\SignInAttempt` | L'une d'elles. |
| `Application\Contract\XApi` | Le port des deux appels à X. |
| `Application\Exception\XUnreachable` | X n'a pas pu être lu, ou a refusé un appel. |
| `Infrastructure\Http\SafeXApi` | Les deux appels sur phil/safe-http. |
| `Infrastructure\Federation\XProvider` | L'`ExternalProvider` du bundle, étiqueté `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\XServices` | Les services, à partir de la configuration. |
| `PhilIdentityProviderXBundle` | Le bundle et son arbre de configuration. |
