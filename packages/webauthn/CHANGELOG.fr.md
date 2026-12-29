<!-- phil-dev source-sha256=031e2618583da44d4dafc99e9aeb3e92d49ce2821d16f355eb4a1fbdd8adea87 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/webauthn` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Modifié

- Les dépendances de développement prennent `phil/webauthn-fixtures` 0.2, la version mineure publiée avec lui, et aucune
  plus ancienne.

### Sécurité

- `Verifier` refuse une clé d'accès qui se dit sauvegardée sans pouvoir l'être, à l'inscription et à la connexion,
  comme le demande WebAuthn Level 3. Elle était acceptée, et sa `keyMethod()` était `swk`.
- `Verifier::verifyAssertion()` refuse une clé d'accès dont la possibilité d'être sauvegardée n'est plus celle de son
  inscription, quand l'appelant la donne : la norme dit qu'elle ne change jamais.
- Des données client avec un `topOrigin`, quelle que soit sa valeur, comptent comme venant d'un cadre d'une autre
  origine et sont refusées, même quand `crossOrigin` est absent ou faux.

### Ajouté

- `Verifier::verifyAssertion()` reçoit, en dernier et facultatif, si la clé d'accès a été inscrite comme pouvant être
  sauvegardée.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Verifier`, les vérifications de WebAuthn Level 3 que partageaient `phil/identity-provider-bundle` et
  `phil/webauthn-step-up`, écrites une seule fois : `verifyRegistration()` donne les données d'authentificateur d'une
  inscription dont les données client de type `webauthn.create` répondent au défi depuis une origine permise, pour
  l'identifiant de la partie de confiance, avec l'utilisateur présent et vérifié quand c'est exigé, et dont la clé du
  justificatif se lit ; `verifyAssertion()` vérifie la même chose d'un `webauthn.get`, puis la signature sur les données
  d'authentificateur et l'empreinte des données client, et un compteur qui avance quand l'authentificateur en tient un.
  La vérification de l'utilisateur est exigée sauf si l'appelant dit autrement.
- `VerifiedAssertion` : le compteur, la vérification de l'utilisateur, l'admissibilité à la sauvegarde et l'état de
  sauvegarde d'une connexion, et `keyMethod()`, sa méthode RFC 8176 : `swk` pour une clé d'accès sauvegardée, `hwk`
  sinon.
- `PublicKey` : des clés P-256 avec ES256, des clés RSA d'au moins 2048 bits avec RS256 et des clés Ed25519 avec EdDSA,
  lues depuis une clé COSE ou depuis un SubjectPublicKeyInfo d'au plus 2048 octets ; signatures ECDSA en DER, comme
  WebAuthn les écrit. `Algorithm` nomme les trois par leurs identifiants COSE.
- `Cbor` : longueurs définies, huit niveaux et 1024 éléments au plus, aucune étiquette, aucun flottant, des clés entières
  ou textes distinctes une fois lues par PHP, `undefined` lu comme null, aucune longueur crue au-delà des octets
  restants.
- `AuthenticatorData` de 37 à 4096 octets, avec les données de justificatif attesté et les extensions ; `ClientData`
  d'au plus 4096 octets et quatre niveaux, où un `crossOrigin` autre que `false` compte comme un cadre d'une autre
  origine ; `Base64Url` lu strictement, une seule écriture pour chaque valeur.
- `Exception\MalformedInput` et `Exception\VerificationFailed`, toutes deux `Exception\WebauthnException`.
- Les cibles de fuzzing `webauthn-cbor`, `webauthn-cose`, `webauthn-authenticator-data` et `webauthn-client-data`.
