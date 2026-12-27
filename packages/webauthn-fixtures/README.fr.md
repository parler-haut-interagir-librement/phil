<!-- phil-dev source-sha256=5ce9bc43cc43d6117caca6c44cbb044932def054680455e32613b79829ebd60a -->
# phil/webauthn-fixtures

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webauthn-fixtures/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webauthn-fixtures)

**Des authentificateurs logiciels et des écrivains CBOR pour tester le code des clés d'accès : clés ES256, RS256 et
EdDSA, inscriptions, connexions et réponses altérées.**

phil/webauthn-fixtures réunit ce dont les tests de `phil/webauthn`, `phil/identity-provider-bundle` et
`phil/webauthn-step-up` ont besoin pour jouer le rôle de l'authentificateur, écrit une fois au lieu d'être copié dans
chacun : des clés qui signent comme une clé d'accès, le JSON qu'un navigateur envoie à chaque cérémonie, et du CBOR bâti
valeur par valeur ou octet par octet. C'est une dépendance de développement ; rien n'y a sa place dans du code de
production.

## État

| Partie | État |
|---|---|
| `Authenticator` : une clé ES256, RS256 ou EdDSA, en COSE et en SPKI, et des connexions dont toute partie peut être changée ou altérée | Implémenté et testé |
| `Device` : une clé d'accès P-256 avec son justificatif et son compteur, des inscriptions avec ou sans déclaration d'attestation, des connexions | Implémenté et testé |
| `CborEncoder` et `CborWriter` : du CBOR à partir de valeurs PHP, et élément par élément pour des entrées malformées | Implémenté et testé |
| `W3cExample` : les quinze exemples de WebAuthn Level 3, écrits par le W3C | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'un test peut changer, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require --dev phil/webauthn-fixtures
```

```php
use Phil\Webauthn\PublicKey;
use Phil\WebauthnFixtures\Device;

$device = new Device('example.com', 'https://example.com');
$registration = $device->register($challenge);       // le JSON de PublicKeyCredential.toJSON()
$signIn = $device->sign($nextChallenge, 'user-1');    // le compteur avance
$key = PublicKey::fromCose($device->coseKey());
```

## Prérequis

PHP 8.5 ou plus récent, avec les extensions `openssl` et `sodium`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

Les exemples de `resources/w3c` viennent du W3C, sous sa licence [Software and Document License](resources/w3c/LICENSE).
