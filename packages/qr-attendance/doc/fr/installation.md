<!-- phil-dev source-sha256=ca577541e5188d7dba105e234221229644b9d194e6dc91544b16e77a5b1ff4cf -->
# Installation

```sh
composer require phil/qr-attendance
```

Le paquet exige PHP 8.5 ou une version plus récente, l'extension sodium, que PHP livre, phil/checkin, dont il étend le
poste, le registre et la politique d'admission, et l'interface d'horloge PSR-20. Il n'appelle aucun service.

## Les clés

Les billets signés demandent une paire de clés Ed25519, et les codes de salle un secret de 32 à 64 octets. Tirez-les
une fois et gardez-les dans un coffre de secrets ou dans l'environnement, jamais dans le dépôt :

```php
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Ticket\SigningKey;

$ticketKey = SigningKey::generate('k2026');
$ticketKey->toBase64();                    // the secret key, for the vault of the server that issues tickets
$ticketKey->verifyingKey()->toBase64();    // the public key, for every device that checks them

RoomKey::generate('r2026')->toBase64();    // the room secret, for the servers that show and read room codes
```

Le nom d'une clé — de 1 à 16 lettres minuscules ou chiffres — est écrit dans chaque code qu'elle signe, pour qu'une
nouvelle clé en remplace une ancienne sans trou : voir la [rotation des clés](signed-tickets.md#rotation-des-clés).

## Dessiner les codes

Le paquet écrit le texte des codes ; les dessiner revient à l'application. phil/qr-code, que le paquet suggère, les
dessine en SVG ou en PNG :

```php
use Phil\QrCode\QrCode;
use Phil\QrCode\SvgWriter;

$svg = new SvgWriter()->write(QrCode::encode($code->value), 'Your ticket');
```
