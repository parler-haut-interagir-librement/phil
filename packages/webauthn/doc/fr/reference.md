<!-- phil-dev source-sha256=dc63f0e5685061e998bde74cf345bccedddd248c4930df6ea991f358745cf4a1 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Verifier` | Les vérifications d'une inscription et d'une connexion pour un identifiant de partie de confiance et ses origines. |
| `VerifiedAssertion` | Ce qu'une connexion a prouvé : le compteur, la vérification de l'utilisateur, la sauvegarde, et la méthode RFC 8176 de la clé. |
| `PublicKey` | La clé publique d'une clé d'accès, lue en COSE ou en SPKI ; vérifie les signatures. |
| `Algorithm` | ES256, RS256 et EdDSA, par leurs identifiants COSE. |
| `AuthenticatorData` | Les données d'authentificateur : l'empreinte de l'identifiant de la partie de confiance, les indicateurs, le compteur, le justificatif. |
| `ClientData` | Les données client : la cérémonie, le défi, l'origine, un cadre d'une autre origine. |
| `Cbor` | La part de CBOR dont WebAuthn se sert, lue avec des bornes. |
| `Base64Url` | Le base64url sans remplissage, lu strictement. |
| `Exception\WebauthnException` | Ce que toute exception du paquet implémente. |
| `Exception\MalformedInput` | Des octets qui ne se lisent pas comme ce qu'ils prétendent être. |
| `Exception\VerificationFailed` | Une réponse lue qui ne tient pas. |

`Der` est interne : les quelques encodages DER dont une clé publique a besoin pour atteindre OpenSSL.
