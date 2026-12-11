<!-- phil-dev source-sha256=45057ad0744032fd7327ccbb412c2ebaa6552fc2b85e99f4bf37d5c787f02419 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webauthn-fixtures` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public
du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## NEXT - YYYY-MM-DD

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
