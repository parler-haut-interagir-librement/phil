<!-- phil-dev source-sha256=9e27f710df4ef3a0ff37a8d8e55b5eeebcad265bf2733500a4ed81ff8c6130b4 -->
# Liaison des comptes

Le paquet lit qui s'est connecté chez X ; phil/identity-provider-bundle décide quoi en faire.

## La connexion

1. `/login/with/x` fabrique un état et un vérificateur PKCE de 256 bits chacun, les garde dans la session avec
   l'adresse de rappel, et envoie la personne chez X.
2. X renvoie la personne à la fonction de rappel. Le paquet prend la tentative de l'état, retirée quoi qu'il arrive,
   et refuse une réponse qui a attendu plus que `attempt_lifetime`, une erreur de X et une réponse sans code.
3. Il échange le code au point de terminaison des jetons avec le vérificateur et le secret client (HTTP Basic), puis
   lit le profil avec le jeton d'accès.

Aucun jeton n'est conservé, et aucun jeton de rafraîchissement n'est demandé. Chaque refus est le `external.failed` du
bundle ; sa cause est journalisée au niveau `info`, sans jeton ni donnée de la personne. Cinq connexions attendent à
la fois, une par onglet : une sixième abandonne la plus ancienne.

## L'identité remise

| Champ | Provient de | Règle |
|---|---|---|
| `provider` | — | `x` |
| `subject` | `id` | L'identifiant de l'utilisateur chez X, un nombre de 20 chiffres au plus, le même pour toutes les applications. Le nom d'usager, que la personne change, n'est jamais lu. Tout autre est refusé. |
| `email` | `confirmed_email` | L'adresse quand c'en est une, de 254 octets au plus ; aucune sinon. |
| `emailVerified` | — | Toujours faux : X n'est pas l'autorité de cette adresse, même s'il la nomme `confirmed_email`. |
| `displayName` | `name` | Seulement avec `profile: true` : caractères de contrôle retirés, espaces de bordure supprimées, 200 caractères au plus. |

Comme l'adresse n'est jamais vérifiée, le bundle ne fusionne jamais un compte X dans un compte existant sur elle, quoi
que dise son `external.link_verified_email`. Un compte X dont l'adresse est déjà celle d'un compte est refusé : la
personne se connecte à ce compte et y lie X.

## Lier et dissocier

Une personne connectée lie X depuis la page `/account/identities` du bundle. La même page le dissocie, après une
preuve récente, et ne retire jamais la dernière façon de se connecter.

## Sources

Le flux suit la documentation de X lui-même, lue le 2026-12-31 :

- <https://docs.x.com/fundamentals/authentication/oauth-2-0/authorization-code>
- <https://docs.x.com/fundamentals/authentication/oauth-2-0/user-access-token>
- <https://docs.x.com/x-api/users/user-lookup-me>
