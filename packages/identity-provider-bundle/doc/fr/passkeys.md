<!-- phil-dev source-sha256=d9cd81db7e33436ae6f2676c158e1cc9a35a226b160bac260b51fea67d6cff63 -->
# Clés d'accès

Le module `passkeys` permet à un compte d'enregistrer des clés d'accès — des identifiants WebAuthn détectables — et de
se connecter avec elles, sans mot de passe. Une clé d'accès ne peut pas être hameçonnée : le navigateur ne signe que
pour la partie de confiance pour laquelle elle a été créée.

## Configuration

```yaml
phil_identity_provider:
    modules: { passkeys: true }
    passkeys:
        rp_id: example.com
        origins: ['https://example.com', 'https://www.example.com']
        require_user_verification: false
```

`rp_id` est le domaine enregistrable auquel appartiennent les clés d'accès ; chaque origine d'où les pages sont servies
est listée. Avec `require_user_verification`, un authentificateur doit vérifier la personne par un NIP ou une donnée
biométrique.

## Les cérémonies

| Étape | Route | Ce qui se passe |
|---|---|---|
| Options d'enregistrement | `POST /account/passkeys/options` | Connecté, après une preuve récente : un défi gardé dans la session pour une seule réponse, les options de `navigator.credentials.create()`. |
| Enregistrement | `POST /account/passkeys/register?name=` | Le JSON de `PublicKeyCredential.toJSON()`, vérifié, conservé. |
| Options de connexion | `POST /passkey/options` | Un défi ; déconnecté, aucun identifiant n'est listé, de sorte que le navigateur offre les clés d'accès qu'il détient. |
| Connexion | `POST /passkey/login` | `PasskeyAuthenticator` vérifie la réponse et connecte le compte ou, s'il est connecté, le réauthentifie. |

Les requêtes JSON portent le jeton CSRF dans l'en-tête `X-CSRF-Token`. La réponse d'un enregistrement ou d'une connexion est lue jusqu'à un octet au-delà de
`Passkeys::MAX_RESPONSE`, 32 Kio, et pas plus loin, avec ou sans `Content-Length` : une réponse plus longue est refusée
avec `passkey.refused`, sans être lue quand son `Content-Length` annonce plus.

## Ce qui est vérifié

`RelyingParty` vérifie, à l'enregistrement :

- les données du client : la cérémonie `webauthn.create`, le défi émis, une origine permise, aucun cadre inter-origines,
  ce qu'un `topOrigin` trahit aussi ;
- l'objet d'attestation, lu par un lecteur CBOR borné en profondeur, en éléments et en longueurs, et sa déclaration comme
  l'explique [Attestation](#attestation) ;
- les données de l'authentificateur : le SHA-256 de l'identifiant de la partie de confiance, la présence de
  l'utilisateur, la vérification quand elle est exigée, une clé sauvegardée seulement si elle peut l'être, l'identifiant
  et sa clé COSE — ES256 sur P-256, RS256 de 2048 bits ou plus, ou EdDSA sur Ed25519.

À la connexion, les mêmes vérifications des données du client avec `webauthn.get`, la signature sur les données de
l'authentificateur et l'empreinte des données du client, le descripteur d'utilisateur quand il est donné, la possibilité
d'être sauvegardée, qui ne change jamais après l'enregistrement, et le compteur : quand l'authentificateur en tient un,
une valeur qui n'avance pas est refusée, comme le montrerait un authentificateur cloné. Chaque refus répond
`passkey.refused`, de sorte qu'une page ne révèle rien dont un attaquant pourrait se servir.

Les preuves sont `hwk`, ou `swk` pour une clé d'accès synchronisée entre appareils, et `user` (RFC 8176), et `mfa`
quand l'authentificateur a vérifié la personne ; phil/webauthn-step-up inscrit les mêmes.

## Attestation

Chaque clé d'accès enregistre son AAGUID — la marque et le modèle que nomme son authentificateur —, si elle peut être
synchronisée avec d'autres appareils (éligible à la copie de secours, l'indicateur BE) et si elle l'est (copiée, BS,
rafraîchi à chaque connexion), le format de sa déclaration d'attestation et ce que cette déclaration a prouvé.
`Passkey::aaguid()`, `isBackupEligible()`, `isBackedUp()`, `attestationFormat()` et `attestationType()` les exposent, et
l'événement `identity.passkey.added` porte la clé d'accès, `aaguid`, `backup_eligible`, `synced` et `attestation`.

```yaml
phil_identity_provider:
    passkeys:
        attestation:
            conveyance: direct          # none, indirect, direct or enterprise
            trusted_roots: ['%kernel.project_dir%/config/attestation/vendor-root.pem']
            require_trusted: false
            allowed_aaguids: []         # empty for any
            denied_aaguids: []
            backup: allowed             # allowed, required or forbidden
```

Avec la transmission `none`, la valeur par défaut, aucune attestation n'est demandée et une déclaration qu'un
authentificateur envoie quand même n'est pas lue : la clé d'accès enregistre le type `none`, ou `unverified` pour une
déclaration d'un autre format, et son AAGUID est ce que l'authentificateur prétend. Avec une autre transmission,
`AttestationStatement` lit la déclaration :

| Déclaration | Ce qui est vérifié | Type |
|---|---|---|
| `none` | Une déclaration vide. | `none` |
| `packed` sans certificats | Signée par la clé d'accès elle-même, avec l'algorithme de sa clé. | `self` |
| `packed` avec certificats (`x5c`, cinq au plus) | Signée par le premier, un certificat de version 3 de l'unité `Authenticator Attestation` qui n'est pas une autorité et qui nomme l'AAGUID de la clé d'accès quand il en nomme un ; chaque certificat signé par le suivant, le dernier par l'une des `trusted_roots`, tous valides maintenant. | `trusted`, ou `unverified` quand la chaîne n'atteint aucune racine de confiance |
| Un autre format (`tpm`, `android-key`, `apple`, `fido-u2f`, …) | Non lue. | `unverified` |

Une signature qui ne se vérifie pas, ou un certificat d'attestation qui enfreint les règles de son format, refuse
l'enregistrement avec `passkey.refused`. Seul le type `trusted` garantit l'AAGUID : le fournisseur de la racine dit
quelle marque et quel modèle détiennent la clé.

`AttestationPolicy` décide ensuite ce que le site accepte : `require_trusted` refuse une clé d'accès d'un autre type que
`trusted` ; `allowed_aaguids` et `denied_aaguids` acceptent et refusent des marques et des modèles ; `backup: forbidden`
refuse une clé d'accès qui peut être synchronisée, pour un site qui veut des clés liées à un seul appareil, et
`backup: required` une qui ne peut pas l'être. Une clé d'accès qui enfreint la politique est refusée avec
`passkey.not_accepted`, qui dit à son propriétaire d'essayer un autre authentificateur. Sans `require_trusted`, une
liste d'AAGUID écarte les authentificateurs honnêtes, non un authentificateur falsifié. Les racines sont lues à la
construction du conteneur : videz le cache après en avoir remplacé une.

## La liste

`/account/passkeys` liste les clés d'accès du compte avec leur nom, si elles sont synchronisées entre appareils, le
moment où elles ont été ajoutées et utilisées pour la dernière fois. Une clé d'accès se renomme sur-le-champ ; en
retirer une exige une preuve récente, et la dernière façon de se connecter — la dernière clé d'accès d'un compte sans
mot de passe — ne peut pas être retirée.

## Les contrôleurs Stimulus

Les gabarits `passkey/passkeys.html.twig` et `passkey/_sign_in.html.twig` pilotent le contrôleur `passkey` de
`@phil/identity-provider-bundle`, qui utilise `PublicKeyCredential.parseCreationOptionsFromJSON()`,
`parseRequestOptionsFromJSON()` et `toJSON()` ; un navigateur qui ne les a pas affiche un message. Une page de
l'application inclut `_sign_in.html.twig` à côté de son formulaire de connexion.

`passkey/_invitation.html.twig` dit à tous qu'une clé d'accès connecte sans mot de passe, même quand la connexion par
mot de passe est suspendue, avec le bouton à côté, sans médiation conditionnelle. Aucune page ne dit si un compte est
verrouillé, si bien que l'invitation remplace le message du verrou qui la suggérait : les pages du mot de passe oublié
et du lien de connexion la montrent avec le module `passkeys`, et l'application peut l'inclure à côté de son propre
formulaire de connexion.

## Les clés d'accès dans la saisie automatique

Quand le champ d'identifiant du formulaire de connexion porte `webauthn` dans son `autocomplete`, le navigateur propose
les clés d'accès du site dans la saisie automatique de ce champ, à côté des adresses enregistrées, par la médiation
conditionnelle :

```twig
<input name="_username" type="email" autocomplete="username webauthn">
{{ include('@PhilIdentityProvider/passkey/_sign_in.html.twig') }}
```

À sa connexion, le contrôleur `passkey` de `_sign_in.html.twig` interroge
`PublicKeyCredential.isConditionalMediationAvailable()` ; quand le navigateur l'a et répond oui, il récupère les options
de connexion et appelle `navigator.credentials.get()` avec `mediation: 'conditional'`. La requête attend, sans
dialogue, qu'une clé d'accès soit choisie dans la saisie automatique, puis connecte comme le bouton. Un navigateur sans
médiation conditionnelle ne reçoit aucune requête, et le bouton fonctionne toujours. Le bouton interrompt d'abord la
requête en attente, puisqu'un navigateur ne tient qu'une requête WebAuthn à la fois, et la relance quand sa propre
cérémonie échoue. `{{ include('@PhilIdentityProvider/passkey/_sign_in.html.twig', {conditional: false}) }}` garde le
bouton seul.

Les options de connexion d'un visiteur anonyme ne listent aucune clé : la saisie automatique propose les clés d'accès
que le navigateur tient pour la partie de confiance, et aucune route ne dit si une adresse a une clé d'accès. Le mot de
passe et le lien de connexion restent offerts dans le même formulaire.

## Les signaux au gestionnaire de clés d'accès

L'API Signal de WebAuthn dit au gestionnaire de clés d'accès du navigateur — le gestionnaire de mots de passe qui garde
les clés — ce qui a changé sur le site, pour qu'il ne propose pas une clé que le site n'accepte plus ni un nom périmé.
`passkey/_signals.html.twig` et le contrôleur `passkey-signal` envoient, à leur connexion :

| Signal | Quand | Quoi |
|---|---|---|
| `PublicKeyCredential.signalAllAcceptedCredentials()` | Chaque affichage de `/account/passkeys`, qui suit un retrait | La partie de confiance, l'identifiant d'utilisateur et les identifiants des clés qui restent, tous en base64url. |
| `PublicKeyCredential.signalCurrentUserDetails()` | Chaque affichage de `/account/passkeys` ; de `/account` après un changement du nom, ou après la demande d'une nouvelle adresse, l'adresse encore en usage étant envoyée jusqu'à la confirmation de la nouvelle ; et de la page qui confirme un changement d'adresse, suivie là où le compte est connecté ; quand le compte a une clé d'accès | La partie de confiance, l'identifiant d'utilisateur, l'adresse comme `name` et le nom affiché, ou l'adresse à défaut, comme à l'enregistrement. |

`Passkeys::signals()` donne ces valeurs dans un `PasskeySignals`. Chaque signal n'est envoyé que si le navigateur a sa
méthode : un navigateur sans l'API Signal ne reçoit aucun appel, et un signal que le gestionnaire refuse ne change rien
à la page. Les valeurs sont celles du compte connecté, sur ses propres pages, jamais mises en cache.
