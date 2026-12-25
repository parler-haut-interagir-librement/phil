<!-- phil-dev source-sha256=0513693830b1c2738234c502aa5e5a7e99a6392f4609d95e62455dd895bfe5bb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/open-badges` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.0-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Refuse `spomky-labs/pki-framework` avant la 1.6.5, que `web-token/jwt-library` installe : les versions antérieures
  ont des avis de sécurité, le dernier `GHSA-p4fv-3wh4-fgcj` du 2026-12-23, par lequel une chaîne de certificats coûte
  des secondes de processeur.
- Un document sécurisé par `eddsa-rdfc-2022` ne se vérifie que si ses clés disent ce que couvre sa signature. La
  signature porte sur le jeu de données RDF, alors que le document est lu par ses clés courtes : le titulaire d'un titre
  authentique pouvait montrer un autre nom, un autre destinataire ou aucun état, et garder la signature :
  - ses contextes sont des URL, Verifiable Credentials 2.0 en premier : un contexte écrit dans le document, dans un de
    ses nœuds ou dans sa preuve est refusé, car il pouvait donner un autre sens à `name` ou à `identityHash` ;
  - un nœud dont deux clés donnent l'identifiant, `@id` à côté d'`id`, est refusé, à la signature aussi, comme un
    `@list` accompagné d'autres clés ;
  - une propriété ou un type pour lequel les contextes ont un terme est écrit avec ce terme : un titre révoqué dont le
    `credentialStatus` était écrit sous son IRI complet se vérifiait sans état à lire.

  Un titre émis par la bibliothèque se vérifie comme avant ; les [notes de mise à niveau](doc/fr/upgrading.md) disent ce
  que doit suivre le document d'un autre émetteur.

## 0.6.0-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Un SVG porte un document intégré en une seule section CDATA, ses `<` et `>` échappés en `\u003C` et `\u003E`, comme
  le fait `JSON_HEX_TAG` : un document qui contenait `]]>` était coupé en sections, dont le validateur de 1EdTech ne lit
  que la première, et un qui contenait `</script>` le gardait tel quel. Le JSON dit la même chose, et une image intégrée
  avant se lit toujours.

### Ajouté

- Les schémas JSON d'Open Badges 3.0 d'`AchievementCredential`, d'`EndorsementCredential` et de `Profile` sont vérifiés
  hors ligne dans les tests face à ce qu'émet la bibliothèque, avec `opis/json-schema` en dépendance de développement
  seulement.
- `tests/Interop/rdf-canonize` compare les formes canoniques à celles de rdf-canonize, lancé à la main avec Node.js ;
  `doc/securing.md` décrit le jeton que lit le validateur de 1EdTech : `RS256`, sans `kid`.

## 0.5.2-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Un document sécurisé par `eddsa-rdfc-2022` ne se vérifie que si la période que son jeu de données signé énonce du
  titre est ses chaînes `validFrom` et `validUntil` : une expiration signée sous l'IRI complet de la propriété, sous un
  alias d'un contexte local ou en objet de valeur échappait à la vérification de la période, si bien qu'un titre expiré
  se vérifiait.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.5.1-alpha - 2026-12-11

### Ajouté

- La suite de tests RDFC-1.0 du W3C tourne avec les tests, lue dans son manifeste : chaque test d'évaluation et de
  correspondance passe, le test négatif est refusé, les deux tests en SHA-384 sont sautés. `doc/conformance.md` confronte
  ce que vérifie le validateur de 1EdTech à ce qu'émet la bibliothèque, et liste les écarts.

### Corrigé

- La canonicalisation compte un quad une seule fois pour un nœud anonyme qui en occupe deux places, son sujet et son
  objet par exemple, comme le fait RDFC-1.0 : un tel jeu de données pouvait recevoir d'autres étiquettes que celles des
  autres implémentations, et donc une preuve `eddsa-rdfc-2022` qu'une autre implémentation ne vérifierait pas.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.5.0-alpha - 2026-12-08

Les attestations Ed25519 sont signées avec l'`alg` `Ed25519`.

### Modifié

- Les clés Ed25519 signent avec l'`alg` `Ed25519` de la RFC 9864, et non plus `EdDSA`, qu'elle rend obsolète :
  `Ed25519Signer::algorithm()` et `Ed25519Key::algorithm()` rendent `Ed25519`, `Ed25519Signer::signatureAlgorithm()`
  est l'`Ed25519` de la bibliothèque, et l'en-tête des jetons dit `Ed25519`. Les octets de la signature, et donc les
  preuves `eddsa-rdfc-2022`, ne changent pas. `JwtVerifier` et `EddsaRdfc2022` vérifient encore une attestation signée
  avec `EdDSA`, et une `VerificationKey` propre à l'application dont l'`algorithm()` est `EdDSA`, comme Ed25519.
- `RsaKey` et `RsaSigner` lisent leur PEM par une instance de `JWKFactory`, et non plus par ses méthodes statiques,
  rendues obsolètes dans `web-token/jwt-library` 4.3.0.
- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- `CredentialVerifier` reçoit une horloge PSR-20, `clock:`, en dernier et facultative : `verify()` sans moment la lit,
  ou le `Clock::get()` de Symfony sans elle, et non plus l'heure du système. `psr/clock` et `symfony/clock` sont
  exigés.

### Sécurité

- Exige `web-token/jwt-library` 4.3.1 ou plus récent, qui corrige trois avis : ECDH-SS ne lit plus une clé privée RSA
  d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512, RSA-OAEP et RSA1_5 ne coûtent plus des
  secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités de nouveau pour chaque destinataire ;
  les versions antérieures, 4.2 comprise, ne sont plus acceptées. `JwtSigner` n'appelle plus `JWSBuilder::create()`,
  rendu obsolète dans 4.3.0.
- `Issuer` refuse une adresse de contact qui n'en est pas une sans la copier dans le message, qui peut atteindre un
  journal : `The issuer's contact address is not an e-mail address.`
- `SafeHttpFetcher` nomme un document DID qu'il n'a pu lire par la seule origine de son adresse, `/…` remplaçant son
  chemin, sa requête et son fragment. Exige `phil/url` 0.1.6-alpha ; les versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-12-01

### Modifié

- Exige la dernière version mineure de chaque dépendance (`phil/safe-http` 0.2, `symfony/service-contracts` 3.8) et
  de chaque dépendance de développement (`symfony/http-client-contracts` 3.8).

### Sécurité

- Exige `web-token/jwt-library` 4.2.6 ou plus récent, qui corrige les avis publiés le 2026-10-30 et le 2026-11-08 : la
  longueur d'une étiquette AES-GCM, les tailles de clés de `dir`, de l'enveloppement de clés AES et de RSA, le temps de
  RSA-OAEP et de RSA1_5, le coût d'un jeton forgé, et les clés de déchiffrement dans les traces de pile ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.4.0-alpha - 2026-11-18

Le vérificateur refuse les jetons dont les revendications enregistrées contredisent leur attestation et
les contextes qui redéfinissent des termes protégés, `JwtSigner` refuse une attestation qui porte ses propres
revendications enregistrées, et `PngBaker` refuse des octets après `IEND`.

### Ajouté

- `JwtSigner::CLAIMS`, les revendications enregistrées qui reflètent les champs d'une attestation.

### Modifié

- Un seul lecteur strict des moments de `validFrom` et `validUntil`, partagé par `JwtSigner` et `CredentialVerifier` :
  RFC 3339 telle que l'écrit un `dateTimeStamp` de XML Schema, chaque partie dans sa plage. Une date que PHP reportait
  sur une autre — le 30 février, l'heure 24, une seconde intercalaire, un décalage au-delà de 23:59 — ou un `t` ou un
  `z` minuscule est refusé.
- `JwtSigner` n'écrit `iss`, `jti` et `sub` qu'à partir d'identifiants en chaîne, refuse une période qui n'est pas
  faite de moments, et refuse une attestation qui porte ses propres `iss`, `jti`, `sub`, `nbf` ou `exp`.
- `CredentialVerifier` applique une seule règle de validité aux deux formes : un jeton est valide du `validFrom` de son
  attestation à son `validUntil`, comme un document, comparé à la microseconde.
- Les tests créent leurs clés RSA pendant leur exécution ; les clés qui doivent rester les mêmes sont marquées comme
  clés de test publiques.

### Sécurité

- `CredentialVerifier` refuse un jeton dont le `jti`, le `sub`, le `nbf` ou l'`exp` contredit l'`id`, le sujet, le
  `validFrom` ou le `validUntil` de l'attestation, ou dont l'`iss` n'est pas une chaîne : un jeton pouvait exposer une
  autre période que celle qui était vérifiée.
- Le processeur JSON-LD applique `@protected` : un terme protégé n'est redéfini qu'à l'identique, sauf par un contexte
  limité à une propriété, et un contexte `null` n'efface pas les termes protégés. Une attestation pouvait donner à
  `id`, `type`, `name`, ou par un second type à `issuer` et `credentialSubject`, un autre sens que celui qu'avait signé
  son émetteur.
- `CredentialVerifier` refuse une entrée de plus de 1 Mio avant de la rogner ou de la décoder.
- `PngBaker` vérifie la structure de l'image à la lecture et à l'incorporation : un seul `IHDR` de 13 octets en
  premier, au plus un `PLTE` avant les données de l'image, des segments `IDAT` qui se suivent, un `IEND` vide après eux
  et rien après lui.

## 0.3.0-alpha - 2026-11-17

`JwtVerifier` refuse un jeton dont le `nbf` ou l'`exp` n'est pas un nombre, ce qu'il acceptait.

### Sécurité

- `JwtVerifier` lit `nbf` et `exp` comme des NumericDate, avec ou sans fraction de seconde, et refuse une valeur d'un
  autre type : une valeur fractionnaire était sautée, si bien qu'une attestation signée passait avant son début ou
  après son expiration.

## 0.2.0-alpha - 2026-11-15

Les deux contrats de clés changent. [Mise à niveau](doc/fr/upgrading.md) liste ce qu'il faut changer.

### Ajouté

- `Signer::signatureAlgorithm()` et `Signer::jwk()` : l'algorithme de `web-token/jwt-library` et la clé avec laquelle
  il signe ; `VerificationKey::jwk()`, la clé publique avec laquelle elle vérifie.
- `RsaKey::toJwk()`, la JSON Web Key publique d'une clé RSA ; `RsaSigner::MAX_BITS` ; `Ed25519Key::BYTES`,
  `Ed25519Signer::SEED_BYTES` et `EddsaRdfc2022::SIGNATURE_BYTES`.
- `JwtVerifier::MAX_DEPTH`, l'imbrication la plus profonde de l'en-tête et des revendications d'un jeton.

### Modifié

- `web-token/jwt-library` signe, sérialise et vérifie les JSON Web Tokens, et crée et vérifie les signatures Ed25519
  des preuves `eddsa-rdfc-2022`.
- `JwtVerifier` refuse un jeton qui marque un paramètre d'en-tête comme critique (`crit`) ou laisse ses revendications
  non encodées (`b64`), et vérifie la signature avec le seul algorithme de la clé, `EdDSA` ou `RS256` ; une clé qui
  nomme un autre algorithme ne vérifie rien.
- `RsaKey::fromPem()` refuse un module de moins de 2048 ou de plus de 8192 bits ; `RsaSigner::fromPem()` refuse un
  module de plus de 8192 bits et une clé qui n'est pas une clé privée RSA.

### Retiré

- `Signer::sign()` et `VerificationKey::verify()`, remplacés par les clés et algorithmes remis à
  `web-token/jwt-library`.
- `RsaKey::details()` et `RsaKey::text()`.

## 0.1.1-alpha - 2026-11-14

### Ajouté

- `RsaKey::fromJwk()` : une clé d'émetteur `RS256` lue à partir d'une JSON Web Key de type `RSA`, son module de 2048 à
  8192 bits et son exposant impair et d'au moins 3 ; `RsaKey::MIN_BITS` et `RsaKey::MAX_BITS`.
- `DidWeb` : un identifiant `did:web` et l'adresse HTTPS de son document DID, un port écrit `%3A`, l'hôte un nom,
  jamais une adresse IP ni `localhost`, et aucun segment `.`, `..` ou contenant une barre oblique.
- `DidWebMethods` : les méthodes de vérification des émetteurs `did:web` lues dans leurs documents DID — l'`id` du
  document étant l'identifiant, la méthode listée ou intégrée, nommée dans `assertionMethod` et contrôlée par
  l'identifiant, sa clé un Multikey Ed25519 ou une JSON Web Key publique Ed25519 ou RSA, le document de 256 Kio et 16
  niveaux au plus —, chaque autre méthode passée aux méthodes données, `DidKeyMethods` par défaut ; rien n'est gardé
  entre deux appels.
- `DocumentFetcher`, le port qui lit un document DID à son adresse, et `SafeHttpFetcher`, son adaptateur sur
  `phil/safe-http` : HTTPS seulement, réseaux privés refusés, redirections vérifiées et gardées en HTTPS, le temps et
  les octets bornés, un document lu seulement quand il répond 200 en entier ; `reset()` entre les messages d'un
  *worker*.
- La cible de fuzz de la résolution d'un `did:web` à partir de son document.

### Modifié

- `phil/safe-http` 0.2 accepté aussi bien que 0.1.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Issuer`, `Achievement` et `Recipient` : le `Profile` de l'émetteur avec son site web, son adresse de contact, son
  image et ses endossements, et son document de profil avec ses clés Ed25519 comme méthodes de vérification Multikey ;
  la réalisation avec ses critères, son image et ses endossements ; le destinataire comme DID ou comme hachage SHA-256
  salé d'une adresse courriel ou d'une URL, et `Recipient::identifies()` pour vérifier qui présente une attestation.
- `CredentialIssuer` : une `OpenBadgeCredential` de Verifiable Credentials 2.0 avec sa période de validité en UTC, son
  entrée d'état et ses endossements, non sécurisée ou sécurisée comme JSON Web Token.
- `EndorsementIssuer` : l'`EndorsementCredential` qu'un tiers signe pour une réalisation, un profil ou une
  attestation ; `Endorsements`, les endossements portés comme documents ou comme jetons.
- `Ed25519Signer`, `Ed25519Key`, `RsaSigner` et `RsaKey` : `EdDSA` par libsodium et `RS256` par OpenSSL, des clés RSA
  d'au moins 2048 bits, des clés Ed25519 lues et écrites comme JSON Web Keys et comme Multikeys.
- `JwtSigner` et `JwtVerifier` : VC-JWT avec le type `vc+jwt`, l'identifiant de la clé et sa JSON Web Key dans
  l'en-tête, les revendications enregistrées reflétant l'attestation, l'algorithme pris de la clé et jamais du jeton.
- `EddsaRdfc2022` : la suite cryptographique Data Integrity `eddsa-rdfc-2022`, la preuve signée sur le SHA-256 des
  formes canoniques de ses options et du document ; le vecteur de test du W3C reproduit.
- Un processeur JSON-LD 1.1 pour le sous-ensemble qu'utilisent les attestations vérifiables, en mode sûr — une
  propriété qu'aucun contexte ne définit est refusée —, qui ne lit les contextes que dans `BundledContexts`
  (Verifiable Credentials 2.0, Open Badges 3.0.3, CLR 2.0.1) ou dans ce que l'application ajoute, l'imbrication et les
  quads bornés.
- La canonicalisation de jeux de données RDF RDFC-1.0, son travail borné contre les jeux de données empoisonnés ;
  chaque test d'évaluation de la suite du W3C passe.
- `DidKeyMethods` : les méthodes de vérification que connaît l'application et chaque `did:key` Ed25519, rien n'étant
  récupéré.
- `StatusList`, `StatusListEntry` et `StatusListIssuer` : la révocation et la suspension par une Bitstring Status List
  d'au moins 131 072 bits, compressée en GZIP et décompressée dans des bornes, et sa `BitstringStatusListCredential`.
- `ClrIssuer` : un Comprehensive Learner Record 2.0 qui intègre des attestations avec leurs preuves, et des jetons comme
  `EnvelopedVerifiableCredential`.
- `PngBaker` et `SvgBaker` : une attestation incorporée dans le segment `iTXt` `openbadgecredential` d'un PNG et lue
  à partir de celui-ci, chaque segment et chaque CRC vérifiés, et l'élément `openbadges:credential` d'un SVG, analysé
  sans réseau ni entités ; la documentation conseille d'assainir un SVG téléversé avant d'y incorporer quoi que ce soit.
- `CredentialVerifier` et `VerifiedCredential` : un jeton ou un document vérifié par les méthodes de vérification de
  l'application, la clé acceptée seulement pour son propre émetteur — l'identifiant de l'émetteur, un fragment de
  celui-ci, ou une méthode listée pour cet émetteur — et l'`iss` d'un jeton correspondant à l'émetteur, puis sa période
  de validité à un moment donné, l'heure courante par défaut, et son entrée d'état.
- `OpenBadgesException`, implémentée par `InvalidBadge`, `InvalidCredential` et `InvalidImage`.
- Les cibles de fuzz du lecteur PNG, du lecteur SVG et du vérificateur, et le banc d'essai de la vérification, de la
  signature et de la lecture d'une image avec attestation incorporée.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
