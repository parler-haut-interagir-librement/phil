<!-- phil-dev source-sha256=e9a38dd25a6ad10a5d4a8700155dc9cbc7712aff1a5ea213eac714c86b8d25d5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/qr-attendance` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- Exige `phil/checkin` 0.4, la version mineure publiée avec lui, et aucune plus ancienne.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.2-alpha - 2026-12-18

### Sécurité

- La documentation ne dit plus qu'un appareil hors ligne admet un billet signé dès son émission : le poste dans le
  navigateur de `phil/checkin-bundle` ne vérifie pas les codes signés, et refuse hors ligne ceux que son manifeste ne
  contient pas. Un poste de `phil/checkin` qui tourne là où le réseau ne se rend pas les vérifie avec une
  `RevocationList` copiée avant que le réseau tombe. Testé d'après la CVE-2026-127138 de pretix, une révocation
  contournée hors ligne : un billet révoqué, le réseau coupé, la lecture refusée d'après la copie ; et une liste de
  révocation illisible n'admet personne.
- Exige `phil/checkin` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/checkin` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- `KeyId` : le nom d'une clé, écrit dans chaque code qu'elle signe, de 1 à 16 lettres minuscules ou chiffres.
- Billets signés : `Ticket\SigningKey` et `Ticket\VerifyingKey`, clés Ed25519 tirées par libsodium et transportées en
  base64 sûr pour les URL, le secret tenu hors des vidages ; `Ticket\SignedTicketIssuer`, le code
  `T1~<clé>~<charge>~<signature>` de l'identifiant d'un titre d'accès, de ses points de contrôle, de son ouverture, de
  sa fermeture et de ses entrées permises, jamais de son libellé, 512 octets au plus ; `Ticket\SignedTicketResolver`,
  le `CredentialResolver` de phil/checkin qui ne lit un code que si sa signature tient sous l'une de 1 à 16 clés de
  vérification, et rend un titre révoqué quand `Ticket\RevocationList` ou une autre `Ticket\RevocationListInterface`
  le contient.
- Codes de salle : `Room\RoomKey`, un secret de 32 à 64 octets dont la clé du MAC est dérivée par HKDF-SHA256 ;
  `Room\RoomCodes`, le code `R1~<clé>~<point>~<fenêtre>~<mac>` d'un point de contrôle, qui change toutes les 5 à
  300 secondes et reste lu de 0 à 4 fenêtres après la sienne, son MAC vérifié en temps constant avant sa fenêtre ;
  `Room\RoomCode`, `Room\RoomCodeCheck` et `Room\RoomCodeStatus`.
- `Room\RoomAttendance` et `Room\RoomScan` : la lecture d'un code de salle par un participant, consignée par le poste
  de pointage au point de contrôle du code, sous la politique d'admission et dans le registre de phil/checkin.
- `Exception\QrAttendanceExceptionInterface` et `Exception\InvalidQrAttendance`.
- Les cibles de fuzz `ticket` et `room-code`, et le banc `QrAttendanceBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
