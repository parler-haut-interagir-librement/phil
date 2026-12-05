<!-- phil-dev source-sha256=2060bcf297398834651ae68cee27286a91ba8d3ba239441dc9a1e77dab1671d3 -->
# Liaison des comptes

Le paquet lit celui dont Apple répond ; phil/identity-provider-bundle décide quoi en faire. Cette page dit ce que le
paquet remet, et comment les règles du bundle s'appliquent ensuite.

## La connexion

1. `/login/with/apple` appelle `AppleProvider::start()` : le paquet lit le point de terminaison d'autorisation d'Apple
   dans son document de découverte, fabrique un état et un *nonce* de 256 bits chacun, garde la tentative — le
   *nonce*, l'adresse de rappel, son heure de départ et le SHA-256 du cookie du navigateur — dans le pool de cache sous
   le SHA-256 de l'état, pour `attempt_lifetime`, et envoie la personne chez Apple avec `response_mode=form_post`, les
   portées, l'état et le *nonce*. La réponse pose le cookie `__Host-phil_idp_apple` : 256 bits aléatoires, `Secure`,
   `HttpOnly`, `SameSite=None`, pour la durée d'une tentative — celui que le navigateur détient déjà s'il est bien
   formé, pour que deux onglets puissent se connecter à la fois.
2. Apple renvoie la personne par un `POST` à `/login/with/apple/callback`, où l'`ExternalAuthenticator` du bundle
   appelle `AppleProvider::finish()`. Le paquet prend la tentative de l'état — retirée du pool quoi qu'il arrive —,
   refuse une réponse qui a attendu plus que `attempt_lifetime`, qui est venue avec un autre cookie ou sans cookie, une
   erreur d'Apple (dont `user_cancelled_authorize`), et une réponse sans code.
3. Le code est échangé au point de terminaison des jetons d'Apple avec un secret client signé pour l'occasion. Aucun
   vérificateur PKCE n'est envoyé : Apple n'en documente aucun pour le web — son document de découverte n'annonce aucun
   `code_challenge_methods_supported`, et les paramètres de son point d'autorisation n'ont aucun `code_challenge`
   (vérifié le 2026-12-05). La signature du jeton d'identité est vérifiée contre les clés d'Apple — `RS256` seulement,
   un `kid` que le jeu d'Apple contient —, puis son émetteur `https://appleid.apple.com`, son audience, le Services ID,
   son `azp` s'il est donné, ses heures et son *nonce*.
4. Les revendications sont transposées en l'identité que le bundle lie (voir plus bas).

Le jeton d'accès, le jeton de rafraîchissement et le jeton d'identité sont lus puis abandonnés : rien n'en est
conservé. Chaque refus est le `external.failed` du bundle ; sa cause est journalisée au niveau `info`, sans jeton ni
donnée de la personne.

## Pourquoi un cookie à part

Apple répond par un `POST` depuis `appleid.apple.com`. Un navigateur n'envoie pas un cookie `SameSite=Lax` — la valeur
par défaut du cookie de session — avec un `POST` intersite, si bien que la tentative ne peut pas attendre dans la
session. Elle attend dans le pool de cache, que quiconque connaît l'état pourrait atteindre ; le cookie, posé par le
site même de l'application avant le départ de la personne, lie la réponse au navigateur qui a commencé la connexion,
pour qu'un état volé dans une barre d'adresse ou un journal ne serve à rien ailleurs. Le cookie ne contient que des
bits aléatoires, et le pool garde leur SHA-256.

## L'identité remise

| Champ | Vient de | Règle |
|---|---|---|
| `provider` | — | `apple` |
| `subject` | `sub` | L'identifiant stable de l'identifiant Apple pour l'équipe, en ASCII imprimable de 1 à 255 octets ; tout autre est refusé. L'adresse n'est jamais la clé. |
| `email` | `email` du jeton d'identité | L'adresse quand c'en est une, 254 octets au plus ; aucune sinon. L'`email` du champ `user`, que rien ne signe, n'est jamais lu. |
| `emailVerified` | `email_verified`, `email` | Vrai seulement si `email_verified` est vrai — la chaîne `"true"` ou un booléen — et qu'Apple est l'autorité de l'adresse : une adresse du relais privé `@privaterelay.appleid.com`, ou une adresse `icloud.com`, `me.com` ou `mac.com`. |
| `displayName` | le champ `user` | Seulement avec la portée `name`, à la première connexion, quand Apple l'envoie : le prénom et le nom, lus une fois le jeton d'identité vérifié, 4 Kio au plus, caractères de contrôle et de format remplacés par des espaces, 200 caractères au plus. |

Un identifiant Apple peut porter une adresse de n'importe quel domaine, qu'Apple marque vérifiée une fois que la
personne a prouvé qu'elle en lit le courriel. Cela prouve moins qu'une adresse qu'Apple distribue lui-même : le paquet
remet donc une telle adresse comme non vérifiée, et le bundle ne lie jamais l'identifiant Apple à un compte existant
par elle.

### Le relais privé

Une personne peut cacher son adresse : Apple distribue alors une adresse du relais privé, propre à l'équipe, qui fait
suivre vers la sienne. C'est l'adresse de la personne pour l'application — vérifiée, puisqu'Apple en est l'autorité —,
mais elle ne correspond à aucun compte fait avec sa propre adresse : la personne se connecte à ce compte et y lie
Apple. Le courriel envoyé à une adresse du relais n'atteint la personne que si les domaines d'envoi de l'application
sont inscrits chez Apple, sous **Configure Sign in with Apple for Email Communication**.

### Le nom

Apple donne le nom une seule fois, à la première connexion d'un identifiant Apple à l'application, et plus jamais : si
cette connexion échoue — une erreur du bundle, un compte refusé —, le nom est perdu. Le bundle le garde quand il crée
le compte.

## Les règles du bundle

`ExternalIdentities` du bundle décide ensuite, dans l'ordre :

1. un identifiant Apple déjà lié connecte son compte — et est refusé quand quelqu'un d'autre est connecté ;
2. une personne connectée lie l'identifiant Apple à son propre compte ;
3. un identifiant Apple dont un compte a déjà l'adresse est refusé avec `external.email_known` : la personne se
   connecte à ce compte et y lie Apple. Les comptes ne sont fusionnés sur l'adresse que si l'option
   `external.link_verified_email` du bundle est activée, que le paquet a remis l'adresse comme vérifiée, et que le
   compte l'a vérifiée lui aussi ;
4. sinon, avec l'option `external.register` du bundle, un compte sans mot de passe est créé et lié, son adresse
   vérifiée si le paquet l'a remise comme vérifiée.

## Liaison et dissociation

Une personne connectée lie Apple depuis la page `/account/identities` du bundle, dont le bouton « Lier avec Apple »
lance le même flux. La réponse d'Apple est un `POST` intersite, avec lequel le cookie de session ne vient pas quand il
est `SameSite=Lax` : le rappel ne voit alors personne de connecté, et le bundle connecte ou lie par l'adresse, comme le
disent ses règles, au lieu de lier au compte de la personne qui a cliqué. Pour lier un identifiant Apple au compte
connecté quelle que soit son adresse, le cookie de session doit venir avec le `POST` d'Apple :

```yaml
# config/packages/framework.yaml
framework:
    session:
        cookie_samesite: none
        cookie_secure: true
```

`SameSite=None` laisse chaque requête intersite porter la session : la protection CSRF de l'application doit alors
tenir par elle-même, comme le font les formulaires du bundle avec leurs jetons.

La même page dissocie un identifiant Apple, après une preuve récente — jamais la dernière façon de se connecter d'un
compte sans mot de passe ni clé d'accès. Apple garde l'application parmi les applications de la personne jusqu'à ce
qu'elle cesse de l'utiliser dans les réglages de son identifiant Apple, ce qui envoie `consent-revoked` ; voir les
[notifications](notifications.md).
