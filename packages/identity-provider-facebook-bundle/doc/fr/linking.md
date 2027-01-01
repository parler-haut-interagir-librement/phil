<!-- phil-dev source-sha256=fb9c2b0185e35ba647ec1272c953237b2c0334e2519e1fc11fc80b6650c1d9f5 -->
# Liaison des comptes

Le paquet lit qui s'est connecté chez Facebook ; phil/identity-provider-bundle décide quoi en faire.

## La connexion

1. `/login/with/facebook` fabrique un état et un vérificateur PKCE de 256 bits chacun, les garde dans la session avec
   l'adresse de rappel, et envoie la personne chez Facebook.
2. Facebook renvoie la personne à la fonction de rappel. Le paquet prend la tentative de l'état, retirée quoi qu'il
   arrive, et refuse une réponse qui a attendu plus que `attempt_lifetime`, une erreur de Facebook et une réponse sans
   code.
3. Il échange le code au point de terminaison des jetons avec le vérificateur et le secret client dans son adresse,
   comme Facebook le documente, puis lit le profil avec le jeton d'accès.

Aucun jeton n'est conservé, et aucun jeton de rafraîchissement n'est demandé. Chaque refus est le `external.failed` du
bundle ; sa cause est journalisée au niveau `info`, sans jeton ni donnée de la personne. Cinq connexions attendent à
la fois, une par onglet : une sixième abandonne la plus ancienne.

## L'identité remise

| Champ | Provient de | Règle |
|---|---|---|
| `provider` | — | `facebook` |
| `subject` | `id` | L'identifiant de l'utilisateur chez Facebook **pour cette application**, un nombre de 32 chiffres au plus. Une autre application chez Facebook en reçoit un autre : remplacer l'application détache tous les comptes liés par elle. Tout autre est refusé. |
| `email` | `email` | L'adresse quand c'en est une, de 254 octets au plus ; aucune sinon. |
| `emailVerified` | — | Toujours faux : Facebook ne dit pas comment elle a été vérifiée. |
| `displayName` | `name` | Seulement avec `profile: true` : caractères de contrôle retirés, espaces de bordure supprimées, 200 caractères au plus. |

Comme l'adresse n'est jamais vérifiée, le bundle ne fusionne jamais un compte Facebook dans un compte existant sur
elle, quoi que dise son `external.link_verified_email`. Un compte Facebook dont l'adresse est déjà celle d'un compte
est refusé : la personne se connecte à ce compte et y lie Facebook.

## Lier et dissocier

Une personne connectée lie Facebook depuis la page `/account/identities` du bundle. La même page le dissocie, après
une preuve récente, et ne retire jamais la dernière façon de se connecter.

## Sources

Le flux suit la documentation de Facebook lui-même, lue le 2026-12-31 :

- <https://developers.facebook.com/docs/facebook-login/guides/advanced/manual-flow>
- <https://developers.facebook.com/docs/facebook-login/guides/advanced/oidc-token>
- <https://developers.facebook.com/docs/graph-api/guides/secure-requests>
- <https://developers.facebook.com/docs/graph-api/reference/user>
