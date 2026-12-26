<!-- phil-dev source-sha256=bbba1f6c77d5d619c22d29881388fa0070f66dc12736e5fe24dcb53b6af18ad8 -->
# phil/webauthn

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webauthn/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webauthn)

**Vérifier les clés d'accès une seule fois, pour tous les paquets de PHIL : clés, CBOR, données client et
d'authentificateur, signatures et compteurs.**

phil/webauthn porte la vérification des réponses WebAuthn que partagent `phil/identity-provider-bundle` et
`phil/webauthn-step-up`, pour que le code qui décide si une clé d'accès a prouvé quelque chose n'existe qu'une fois. Il
lit ce qu'envoient un navigateur et un authentificateur, avec une borne sur chaque partie, et le vérifie comme le
demande WebAuthn Level 3, sans cadriciel WebAuthn tiers : des clés P-256 avec ES256, des clés RSA d'au moins 2048 bits
avec RS256 et des clés Ed25519 avec EdDSA, lues depuis une clé COSE ou depuis un SubjectPublicKeyInfo.

C'est une bibliothèque pour les paquets qui mènent eux-mêmes les cérémonies : les options, les défis, la recherche
d'une clé d'accès par son identifiant et les déclarations d'attestation restent les leurs. Un site qui veut la
connexion prend `phil/identity-provider-bundle` ; un site qui veut redemander une clé d'accès avant une action
sensible prend `phil/webauthn-step-up`.

## État

| Partie | État |
|---|---|
| `Verifier` : données client, partie de confiance, utilisateur présent et vérifié, indicateurs de sauvegarde, signature et compteur, pour les deux cérémonies | Implémenté et testé |
| `PublicKey` : clés ES256, RS256 et EdDSA lues en COSE ou en SPKI, signatures vérifiées | Implémenté et testé |
| `VerifiedAssertion` : ce qu'une connexion a prouvé, et sa méthode RFC 8176, `hwk` ou `swk` | Implémenté et testé |
| `Cbor`, `AuthenticatorData`, `ClientData`, `Base64Url` : lecteurs bornés | Implémenté et testé |
| Cibles de fuzzing pour le CBOR, les clés, les données client et les données d'authentificateur | Implémenté |
| Déclarations d'attestation, options et défis | Laissés aux paquets qui s'en servent |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Sécurité](doc/fr/security.md) | Ce qui est vérifié, dans quel ordre, les bornes et les limites. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'un paquet peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/webauthn
```

```php
use Phil\Webauthn\Exception\WebauthnException;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Verifier;

$verifier = new Verifier('example.com', ['https://example.com']);

try {
    $assertion = $verifier->verifyAssertion(
        $clientDataJson,           // the bytes the browser sent, base64url-decoded
        $authenticatorData,
        $signature,
        $challenge,                // the challenge issued, as base64url
        PublicKey::fromCose($passkey->coseKey),
        $passkey->signCount,
        $passkey->backupEligible,  // the flag BE of the registration, null when it was not kept
    );
} catch (WebauthnException) {
    // Refuse, with one message whatever failed.
}

$passkey->recordUse($assertion->signCount);
$methods = [$assertion->keyMethod(), 'user'];
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, `ext-openssl` et `ext-sodium` ; aucun autre paquet.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
