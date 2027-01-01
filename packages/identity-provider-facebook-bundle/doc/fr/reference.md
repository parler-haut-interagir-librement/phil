<!-- phil-dev source-sha256=bfdf724e95cc50600ace7176e63a6b8aa798f53bd8784cc5520186375c2535a6 -->
# Référence

Chaque type public du paquet, sous `Phil\IdentityProviderFacebookBundle`. Chaque service porte le nom de sa classe.

| Type | Rôle |
|---|---|
| `Application\FacebookSettings` | Le nom, le libellé et les points de terminaison de Facebook, et les réglages de la connexion. |
| `Application\FacebookSignIn` | Le flux du code d'autorisation : `start()` donne l'adresse et l'état, `finish()` l'identité. |
| `Application\FacebookRedirect` | L'adresse où la personne est envoyée, et l'état qu'elle porte. |
| `Application\FacebookProfile` | Ce que Facebook dit d'une personne, transposé en l'`ExternalIdentity` du bundle. |
| `Application\SignInAttempts` | Les connexions qui attendent dans la session, cinq au plus, chacune prise une seule fois. |
| `Application\SignInAttempt` | L'une d'elles. |
| `Application\Contract\FacebookApi` | Le port des deux appels à Facebook. |
| `Application\Exception\FacebookUnreachable` | Facebook n'a pas pu être lu, ou a refusé un appel. |
| `Infrastructure\Http\SafeFacebookApi` | Les deux appels sur phil/safe-http. |
| `Infrastructure\Federation\FacebookProvider` | L'`ExternalProvider` du bundle, étiqueté `phil_identity_provider.external_provider`. |
| `Infrastructure\DependencyInjection\FacebookServices` | Les services, à partir de la configuration. |
| `PhilIdentityProviderFacebookBundle` | Le bundle et son arbre de configuration. |
