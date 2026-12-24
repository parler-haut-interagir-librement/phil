<!-- phil-dev source-sha256=dc96705ec8d48fcadce1010635e9b1659cf78ecc3d1b4cc3ff4a0b711f91334f -->
# Mise à niveau

## De 0.6 à 0.7

L'API est la même ; ce que le vérificateur accepte d'un document sécurisé par `eddsa-rdfc-2022` est plus strict. Un
titre émis par la bibliothèque se vérifie comme avant, et les jetons ne sont pas touchés.

- Le `@context` du document, de ses nœuds et de sa preuve ne contient que des URL, et le premier du document est
  `https://www.w3.org/ns/credentials/v2`. Une application qui signe ou accepte ses propres termes les publie dans un
  document de contexte, le nomme par son URL et le donne au vérificateur :
  `new BundledContexts(['https://example.org/contexts/v1' => $decodedContext])`, ou l'option `contexts` de
  `phil/open-badges-bundle`.
- Une propriété ou un type est écrit avec son terme quand les contextes en ont un : `credentialStatus`, et non
  `https://www.w3.org/2018/credentials#credentialStatus`, `id` et `type`, et non `@id` et `@type`.
- Un nœud a un seul identifiant, et un `@list` n'a aucune autre clé à côté de lui, à la signature aussi.

## De 0.4 à 0.5

Les clés Ed25519 signent avec l'`alg` `Ed25519` de la RFC 9864, et non plus `EdDSA`, qu'elle déprécie. Les octets de
la signature sont les mêmes, comme les preuves `eddsa-rdfc-2022` ; seul l'en-tête d'un nouveau jeton change.

- `Ed25519Signer::algorithm()` et `Ed25519Key::algorithm()` retournent `Ed25519` ; `Ed25519Signer::signatureAlgorithm()`
  est l'`Ed25519` de la bibliothèque. Le code qui les compare à `EdDSA` les compare à `Ed25519`.
- Les jetons émis avant, et ceux d'autres émetteurs encore signés avec `EdDSA`, se vérifient encore avec une clé
  Ed25519, et une clé de vérification propre à l'application dont `algorithm()` est `EdDSA` vérifie encore les deux.
- `web-token/jwt-library` 4.3.1 ou plus récente est exigée.

## De 0.2 à 0.3

L'API est la même ; ce que la bibliothèque accepte est plus strict. Un titre que la bibliothèque a émis avec la 0.2 se
vérifie avec la 0.3.

- `validFrom` et `validUntil` sont lus comme des moments stricts de la RFC 3339, par les émetteurs comme par le
  vérificateur : un `T` majuscule, des secondes, `Z` ou un décalage, chaque partie dans sa plage. Un titre construit à
  la main avec `2026-02-30T00:00:00Z`, une seconde intercalaire ou un `t` minuscule est refusé, là où il était reporté à
  une autre date.
- `JwtSigner::sign()` refuse un titre qui porte `iss`, `jti`, `sub`, `nbf` ou `exp`, et des identifiants qui ne sont
  pas des chaînes : retirez les revendications, qu'il écrit à partir des champs du titre.
- `CredentialVerifier` refuse un jeton dont les revendications enregistrées contredisent son titre, et vérifie
  `validFrom` et `validUntil` d'un jeton comme ceux d'un document. Un jeton d'un autre émetteur dont l'`exp` diffère de
  son `validUntil` ne se vérifie plus.
- Un contexte qui redéfinit un terme protégé — `id`, `type`, `name` du contexte des Verifiable Credentials, et les
  termes d'un titre par un second type — est refusé avec `InvalidCredential`.
- `PngBaker` refuse une image avec des octets après `IEND`, qu'il abandonnait, et une image dont les blocs sont dans le
  désordre : un `IEND` vide après les données de l'image, un seul `IHDR` de 13 octets en premier.

## De 0.1 à 0.2

Les jetons et les preuves Data Integrity sont signés et vérifiés par `web-token/jwt-library`. Les jetons, les preuves
et les clés qu'un émetteur publie sont les mêmes : un titre sécurisé avec la 0.1 se vérifie avec la 0.2, et
inversement.

### `Contract\Signer`

`sign(string $data): string` est remplacée par deux méthodes, que `JwtSigner` remet à la bibliothèque :

| Méthode | Retourne |
|---|---|
| `signatureAlgorithm(): SignatureAlgorithm` | Le `Jose\Component\Signature\Algorithm\SignatureAlgorithm` que nomme `algorithm()`. |
| `jwk(): JWK` | Le `Jose\Component\Core\JWK` avec lequel cet algorithme signe. |

`Ed25519Signer` et `RsaSigner` les implémentent. Un signataire propre à l'application, au-dessus d'un service de
gestion de clés, retourne un `SignatureAlgorithm` qui signe par le service, et la JSON Web Key publique comme `jwk()`.

### `Contract\VerificationKey`

`verify(string $data, string $signature): bool` est remplacée par `jwk(): JWK`, la clé publique que le vérificateur
remet à la bibliothèque avec l'algorithme que nomme `algorithm()`. Une clé de vérification propre à l'application
retourne sa JSON Web Key publique ; son `algorithm()` est `Ed25519` (ou `EdDSA`, son ancien nom) ou `RS256`, tout autre ne vérifiant rien.

### Clés

- `RsaKey::details()` et `RsaKey::text()` sont retirées ; `RsaKey::toJwk()` donne la JSON Web Key publique.
- `RsaKey::fromPem()` refuse un module de moins de 2048 bits ou de plus de 8192 bits, comme le fait
  `RsaKey::fromJwk()`.
- `RsaSigner::fromPem()` refuse un module de plus de 8192 bits (`RsaSigner::MAX_BITS`) et une clé qui n'est pas une clé
  privée RSA.
