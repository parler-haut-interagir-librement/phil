<!-- phil-dev source-sha256=bce1ab3b166d83031714fa0b6cf806a7b7956f224ead566c64baaac3647421a4 -->
# Liaison des comptes

Le paquet lit qui s'est connecté chez Discord ; phil/identity-provider-bundle décide quoi en faire.

## La connexion

1. `/login/with/discord` fabrique un état et un vérificateur PKCE de 256 bits chacun, les garde dans la session avec
   l'adresse de rappel, et envoie la personne chez Discord.
2. Discord renvoie la personne à la fonction de rappel. Le paquet prend la tentative de l'état, retirée quoi qu'il
   arrive, et refuse une réponse qui a attendu plus que `attempt_lifetime`, une réponse dont l'`iss` n'est pas celui de
   Discord (RFC 9207), une erreur de Discord et une réponse sans code.
3. Il échange le code au point de terminaison des jetons avec le vérificateur et le secret client (HTTP Basic), puis
   lit le profil avec le jeton d'accès.

Aucun jeton n'est conservé, et aucun jeton de rafraîchissement n'est demandé. Chaque refus est le `external.failed` du
bundle ; sa cause est journalisée au niveau `info`, sans jeton ni donnée de la personne. Cinq connexions attendent à
la fois, une par onglet : une sixième abandonne la plus ancienne.

## L'identité remise

| Champ | Provient de | Règle |
|---|---|---|
| `provider` | — | `discord` |
| `subject` | `id` | L'identifiant de l'utilisateur chez Discord, un nombre de 20 chiffres au plus, le même pour toutes les applications. Tout autre est refusé. |
| `email` | `email` | L'adresse quand c'en est une, de 254 octets au plus ; aucune sinon. |
| `emailVerified` | — | Toujours faux : Discord n'est pas l'autorité de cette adresse, même quand il dit que la personne l'a confirmée. |
| `displayName` | `global_name`, ou `username` sans lui | Seulement avec `profile: true` : caractères de contrôle retirés, espaces de bordure supprimées, 200 caractères au plus. |

Comme l'adresse n'est jamais vérifiée, le bundle ne fusionne jamais un compte Discord dans un compte existant sur
elle, quoi que dise son `external.link_verified_email`. Un compte Discord dont l'adresse est déjà celle d'un compte
est refusé : la personne se connecte à ce compte et y lie Discord.

## Lier et dissocier

Une personne connectée lie Discord depuis la page `/account/identities` du bundle. La même page le dissocie, après une
preuve récente, et ne retire jamais la dernière façon de se connecter.

## Sources

Le flux suit la documentation de Discord lui-même, lue le 2026-12-31 :

- <https://docs.discord.com/developers/topics/oauth2>
- <https://docs.discord.com/developers/resources/user>
