<!-- phil-dev source-sha256=e94c6ab1353e4e08a07723dc457f7b5981012a6e1f709a0de939c3c30187aa83 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webauthn-fixtures` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `W3cExample` : les quinze exemples des « Test Vectors » de WebAuthn Level 3, une inscription et une connexion chacun,
  et le certificat auquel remontent leurs attestations. Ils couvrent ES256, ES384, ES512, RS256, Ed25519 et Ed448, un
  cadre d'une autre origine, un `topOrigin`, un identifiant de justificatif de 1023 octets et les formats d'attestation.
  Les données sont sous la licence W3C Software and Document License, dans `resources/w3c`.

### Modifié

- Les dépendances de développement prennent `phil/webauthn` 0.2, la version mineure publiée avec lui, et aucune plus
  ancienne.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Authenticator` : une clé ES256, RS256 ou EdDSA, faite une fois par algorithme et par processus ou la sienne
  (`shared: false`), écrite en COSE et en SPKI, et des connexions comme les écrit `PublicKeyCredential.toJSON()`,
  chaque partie en argument et un appelable pour altérer la réponse ; des aides pour le base64url et le passage de PEM
  à DER.
- `Device` : une clé d'accès P-256 avec l'identifiant de son justificatif et son compteur, des inscriptions avec ou sans
  déclaration d'attestation, des connexions en JSON ou en parties brutes, et un compteur qui avance ou reste à zéro.
- `CborEncoder`, qui écrit des valeurs PHP en CBOR, et `CborWriter`, qui écrit les éléments un à un pour des entrées
  malformées.
- Des tests contre les exemples de la RFC 8949 et contre `phil/webauthn`, qui vérifie chaque réponse.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, et son miroir français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
