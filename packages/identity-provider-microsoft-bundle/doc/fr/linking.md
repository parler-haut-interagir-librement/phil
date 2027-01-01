<!-- phil-dev source-sha256=c14a2440868c61aa141f187830025d31ec51849ed5a50cdfe798cec4a40c2724 -->
# Liaison des comptes

Le paquet lit qui s'est connecté chez Microsoft ; phil/identity-provider-bundle décide quoi en faire.

## La connexion

1. `/login/with/microsoft` fabrique un état, un *nonce* et un vérificateur PKCE de 256 bits chacun, les garde dans la
   session avec l'adresse de rappel, et envoie la personne chez Microsoft.
2. Microsoft renvoie la personne à la fonction de rappel. Le paquet prend la tentative de l'état, retirée quoi qu'il
   arrive, et refuse une réponse qui a attendu plus que `attempt_lifetime`, une erreur de Microsoft et une réponse
   sans code.
3. Il échange le code au point de terminaison des jetons avec le vérificateur et le secret client (HTTP Basic), puis
   vérifie le jeton d'identité : sa signature, un locataire que la configuration accepte, l'émetteur de ce locataire
   précis, l'émetteur de la clé de signature, l'audience, les heures et le *nonce*.

Aucun jeton n'est conservé, et aucun jeton de rafraîchissement n'est demandé. Chaque refus est le `external.failed` du
bundle ; sa cause est journalisée au niveau `info`, sans jeton ni donnée de la personne. Cinq connexions attendent à
la fois, une par onglet : une sixième abandonne la plus ancienne.

## L'identité remise

| Champ | Provient de | Règle |
|---|---|---|
| `provider` | — | `microsoft` |
| `subject` | `tid`, `oid` | `tid` et `oid`, joints par un deux-points : le locataire et l'objet du compte dans celui-ci, deux GUID en minuscules. La même personne dans deux locataires est deux identités, comme Microsoft les définit. Tout autre est refusé. |
| `email` | `email` | L'adresse quand c'en est une, de 254 octets au plus ; aucune sinon. |
| `emailVerified` | — | Toujours faux : Microsoft documente que cette revendication peut être fausse et changer avec le temps, et l'administrateur de n'importe quel locataire la fixe comme il veut. |
| `displayName` | `name` | Seulement avec `profile: true` : caractères de contrôle retirés, espaces de bordure supprimées, 200 caractères au plus. |

Comme l'adresse n'est jamais vérifiée, le bundle ne fusionne jamais un compte Microsoft dans un compte existant sur
elle, quoi que dise son `external.link_verified_email`. Un compte Microsoft dont l'adresse est déjà celle d'un compte
est refusé : la personne se connecte à ce compte et y lie Microsoft.

## Lier et dissocier

Une personne connectée lie Microsoft depuis la page `/account/identities` du bundle. La même page le dissocie, après
une preuve récente, et ne retire jamais la dernière façon de se connecter.

## Sources

Le flux suit la documentation de Microsoft lui-même, lue le 2026-12-31 :

- <https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-auth-code-flow>
- <https://learn.microsoft.com/en-us/entra/identity-platform/id-token-claims-reference>
- <https://learn.microsoft.com/en-us/entra/identity-platform/access-tokens>
