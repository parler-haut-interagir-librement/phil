<!-- phil-dev source-sha256=3b2467fe10d2efbe7ee1d63e11654a58d155a343769e9320bf425a54971c73dd -->
# phil/qr-attendance

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/qr-attendance/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/qr-attendance)

**Prenez les présences par code QR sans aucune liste sur les appareils : billets signés en Ed25519 vérifiés hors ligne,
et code tournant affiché dans la salle que les participants lisent.**

phil/qr-attendance est une bibliothèque PHP simple, bâtie sur phil/checkin. Elle ajoute au poste de pointage deux
façons de prendre les présences par code QR, consignées dans le même registre et décidées par la même politique
d'admission que toute autre lecture :

- **billets signés** : le code QR d'un billet porte son titre d'accès — identifiant, points de contrôle, ouverture et
  fermeture, entrées permises — signé en Ed25519. Un appareil qui détient la clé publique l'admet hors ligne dès son
  émission, sans entrée de manifeste, et sans un seul nom sur l'appareil : le libellé reste sur le serveur. Une liste
  de révocation refuse un billet remboursé ou déclaré volé avant sa fermeture ;
- **codes de salle** : un code affiché à l'écran d'une salle où personne ne tient la porte — un cours, un atelier, une
  formation. Il change toutes les 30 secondes et reste lu une fenêtre de plus : une photo de l'écran envoyée à un absent
  ne vaut plus rien en moins d'une minute. Le participant le lit avec son propre téléphone, connecté à l'application,
  et sa présence est consignée au point de contrôle que le code désigne.

Aucun service ne garde d'état entre deux appels : tous sont sûrs dans un worker de longue durée. Les codes ont une
longueur bornée et sont vérifiés en temps constant ; signatures et MAC couvrent le but et la version du code, si bien
qu'une clé faite pour un usage ne signe jamais pour un autre.

## État

| Partie | État |
|---|---|
| `Ticket\SigningKey`, `Ticket\VerifyingKey`, `Ticket\SignedTicketIssuer`, `Ticket\SignedTicketResolver` | Implémenté, testé et fuzzé |
| `Ticket\RevocationList` | Implémenté et testé |
| `Room\RoomKey`, `Room\RoomCodes`, `Room\RoomAttendance` | Implémenté, testé et fuzzé |
| La vérification d'un billet signé dans le script hors ligne du poste de pointage, dans le navigateur | Hors du paquet |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Billets signés](doc/fr/signed-tickets.md) | Les clés, le code d'un billet, le résolveur au poste, la révocation, la rotation des clés. |
| [Codes de salle](doc/fr/room-codes.md) | Le code tournant d'une salle, ses fenêtres, et la lecture du participant consignée. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, ses cibles de fuzz et son banc. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/qr-attendance
```

```php
use Phil\Checkin\CheckInDesk;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialResolvers;
use Phil\Checkin\DeviceId;
use Phil\QrAttendance\Room\RoomAttendance;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomKey;
use Phil\QrAttendance\Ticket\SignedTicketIssuer;
use Phil\QrAttendance\Ticket\SignedTicketResolver;
use Phil\QrAttendance\Ticket\SigningKey;

// A signed ticket, admitted at the door.
$key = SigningKey::fromBase64('k2026', $_SERVER['TICKET_SIGNING_KEY']);
$code = new SignedTicketIssuer($key)->issue(Credential::of('R-1042', checkpoints: [CheckpointId::of('hall')]));
$desk = new CheckInDesk(new CredentialResolvers([new SignedTicketResolver([$key->verifyingKey()])]), $ledger, $clock);
$desk->scan($code, CheckpointId::of('hall'), DeviceId::of('gate-1'))->outcome;   // ScanOutcome::Admitted

// The code of a room, shown on its screen and scanned by an attendee.
$rooms = new RoomCodes([RoomKey::fromBase64('r2026', $_SERVER['ROOM_CODE_KEY'])], $clock);
$shown = $rooms->current(CheckpointId::of('session.42'));          // $shown->value, $shown->refreshAt
$scan = new RoomAttendance($rooms, $ledger, $clock)->attend($scanned, $registration, DeviceId::of('member-7'));
$scan->isAdmitted();
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension sodium, et phil/checkin.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
