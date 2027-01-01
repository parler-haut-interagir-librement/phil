<!-- phil-dev source-sha256=bbb7cc2458dde9176ed543cce9b6282a0a9475dbc16adbd78e49d0cf26de89ad -->
# Référence

Chaque type public du paquet, sous `Phil\IdentityProviderDiscordBundle`. Chaque service porte le nom de sa classe.

| Type | Rôle |
|---|---|
| `Application\DiscordSettings` | Le nom, le libellé et les points de terminaison de Discord, et les réglages de la connexion. |
| `Application\DiscordSignIn` | Le flux du code d'autorisation : `start()` donne l'adresse et l'état, `finish()` l'identité. |
| `Application\DiscordRedirect` | L'adresse où la personne est envoyée, et l'état qu'elle porte. |
| `Application\DiscordProfile` | Ce que Discord dit d'une personne, transposé en l'`ExternalIdentity` du bundle. |
| `Application\SignInAttempts` | Les connexions qui attendent dans la session, cinq au plus, chacune prise une seule fois. |
| `Application\SignInAttempt` | L'une d'elles. |
| `Application\Contract\DiscordApi` | Le port des deux appels à Discord. |
| `Application\Exception\DiscordUnreachable` | Discord n'a pas pu être lu, ou a refusé un appel. |
| `Infrastructure\Http\SafeDiscordApi` | Les deux appels sur phil/safe-http. |
| `Infrastructure\Federation\DiscordProvider` | L'`ExternalProvider` du bundle, étiqueté `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\DiscordServices` | Les services, à partir de la configuration. |
| `PhilIdentityProviderDiscordBundle` | Le bundle et son arbre de configuration. |
