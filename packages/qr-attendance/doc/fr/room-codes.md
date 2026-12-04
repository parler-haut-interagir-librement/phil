<!-- phil-dev source-sha256=3c60bdbb9d945ebc6c2f08506ab84cd77966b26278fc8db36f7ee82c55fdd2fc -->
# Codes de salle

Dans un cours, un atelier ou une formation, personne ne tient la porte. L'écran de la salle affiche plutôt un code QR,
qui change toutes les quelques secondes ; chaque participant le lit avec son propre téléphone, connecté à l'application,
et sa présence est consignée au point de contrôle de la séance, dans le même registre qu'une lecture à la porte.

## Le code affiché

`RoomCodes` écrit le code d'un point de contrôle pour la fenêtre de temps courante :

```php
use Phil\Checkin\CheckpointId;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomKey;

$rooms = new RoomCodes([RoomKey::fromBase64('r2026', $_SERVER['ROOM_CODE_KEY'])], $clock);
$shown = $rooms->current(CheckpointId::of('session.42'));

$shown->value;       // R1~r2026~session.42~59427560~kc9KNVd3unwGRjM5PwKylg
$shown->refreshAt;   // when the screen draws the next code
```

Le code est `R1~<clé>~<point>~<fenêtre>~<mac>` : le nom de la clé, le point de contrôle, le nombre de fenêtres entières
depuis 1970, et les 16 premiers octets d'un HMAC-SHA256 en base64 sûr pour les URL, sans remplissage. Le MAC couvre
`phil/qr-attendance room v1`, le nom de la clé, le point de contrôle et la fenêtre, séparés par des octets NUL, sous une
clé dérivée du secret des salles par HKDF-SHA256 avec l'étiquette `phil_qr_attendance.room_code`. Un code fait
120 octets au plus, qu'un code QR de version 7 transporte en correction d'erreur M ; l'application le place d'habitude
dans un lien vers sa page de lecture.

L'écran demande le code suivant à `refreshAt`, par exemple avec un contrôleur Stimulus qui recharge un cadre Turbo : le
code est écrit sur le serveur, la clé des salles n'atteint jamais l'écran.

| Réglage | Par défaut | Plage | Sens |
|---|---|---|---|
| `windowSeconds` | 30 | 5 à 300 | Combien de temps un code est affiché |
| `graceWindows` | 1 | 0 à 4 | Combien de fenêtres après la sienne un code reste lu |

Par défaut, un code est lu de 30 à 60 secondes après son apparition : assez pour un téléphone lent, trop peu pour
qu'une photo envoyée à quelqu'un resté chez lui serve à quoi que ce soit.

## La lecture du participant

`RoomAttendance` lit le texte lu et consigne la présence du participant :

```php
use Phil\Checkin\Credential;
use Phil\Checkin\DeviceId;
use Phil\QrAttendance\Room\RoomAttendance;

$attendance = new RoomAttendance($rooms, $ledger, $clock);
$scan = $attendance->attend(
    $request->query->getString('code'),
    Credential::of('session.42:member-7', checkpoints: [CheckpointId::of('session.42')]),
    DeviceId::of('member-7'),
);

$scan->status;        // RoomCodeStatus::Valid, Expired or Invalid
$scan->isAdmitted();  // recorded as present, now or by this same scan sent before
$scan->result;        // the check-in desk's ScanResult when the code is valid
```

Le titre d'accès est celui de l'application pour cette personne et cette séance : une inscription. Le poste en décide
comme à la porte — un titre qui n'ouvre pas le point de contrôle du code est refusé comme
`ScanOutcome::WrongCheckpoint`, une inscription pas encore ouverte comme `NotYetValid`, une seconde lecture comme
`AlreadyAdmitted` — et consigne le pointage. Donnez une `AdmissionPolicy` avec `earlySeconds` pour laisser entrer les
participants avant le début de la séance. La présence se compte par titre : donnez à chaque séance son propre titre
d'inscription, sinon une lecture à la porte plus tôt dans la journée compte comme l'entrée de la séance.

Une lecture envoyée de nouveau sous le même `ScanId` reçoit sa première décision, comme le poste le fait à la porte. Un
code expiré ou invalide ne consigne rien.

## Ce qu'un code de salle prouve

Une lecture valide prouve que le participant connecté a lu un code affiché dans la salle au cours de la dernière
minute ; elle ne prouve pas qu'il est dans la salle. Quelqu'un dans la salle peut envoyer le code à quelqu'un dehors
pendant sa fenêtre. Quand cela compte, combinez-la avec ce que l'application sait déjà — la liste de la séance, un
membre du personnel qui compte les têtes — plutôt que de localiser le téléphone, ce qui est intrusif et peut être
trompé.

## Rotation des clés

La première clé de la liste écrit les codes ; chaque clé de la liste les lit. Pour remplacer la clé des salles, mettez
la nouvelle en tête et gardez l'ancienne une fenêtre :

```php
$rooms = new RoomCodes([$room2027, $room2026], $clock);
```

La liste contient de 1 à 16 clés, chaque nom une seule fois.

## Les horloges

Le serveur qui affiche le code et celui qui le lit partagent la fenêtre par leurs horloges. Un code d'une fenêtre encore
à venir est invalide : gardez les serveurs sur NTP, ou laissez un seul serveur faire les deux.
