<!-- phil-dev source-sha256=0db2296e7fb14fcd5eb7916c980428f856a0b71e04c2cebe9bbed39e5bed4a39 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/virtual-classroom` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- La documentation demande BigBlueButton 3.0.41 ou 4.0.3 au moins, qui corrigent une fuite de présentations entre
  salles, et dit que ces versions n'envoient plus l'assiduité ni les enregistrements prêts à une adresse interne.

## 0.1.3-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Contract\VirtualClassroom`, le port d'un serveur de conférence : `capabilities()`, `open()` — idempotent pour une
  salle en cours —, `joinUrl()` — sans appel au serveur —, `end()`, `presences()`, `recordings()` et `receive()`.
- `RoomId` — de 2 à 64 lettres minuscules, chiffres, `-` ou `_`, ou 32 chiffres hexadécimaux tirés au hasard —,
  `ParticipantId` — de 1 à 190 lettres, chiffres, `.`, `_`, `:` ou `-`, jamais une adresse courriel —, `Participant`
  avec le nom que montre la salle, `Role` (modérateur, participant), `RoomSpec` — un titre de 2 à 64 caractères,
  l'enregistrement, de 1 à 1440 minutes, les adresses de la fin et des événements signés —, `OpenedRoom` avec la clé de
  sa session, `Capabilities`, `Presences` et `RoomState`, `Recording`, et `Webhook`, une notification telle qu'elle a
  atteint l'application avec son canal.
- `Contract\RoomEvent` et les événements `ParticipantJoined`, `ParticipantLeft`, `RoomEnded` et `RecordingReady`, en
  UTC.
- Les exceptions `InvalidValue`, `ProviderUnavailable`, `ProviderRefused`, `InvalidResponse`, `InvalidWebhook` et
  `Unsupported`, toutes des `VirtualClassroomException`, leurs messages exempts de participants et d'adresses d'appel.
- `Attendance\AttendanceSheet` et `Attendance\Interval` : les secondes d'une séance suivies, les séjours coupés à la
  séance et leurs chevauchements comptés une seule fois, et la part en pourcentages entiers arrondis vers le bas.
- `Http\HttpBudget` : les secondes de silence, les secondes au total et la plus grande réponse d'un appel ; un appel
  ne suit aucune redirection et est coupé au-delà de son plafond.
- `BigBlueButton\BigBlueButton` et `ChecksumAlgorithm` (SHA-256, SHA-384, SHA-512) : `create` avec `meetingEndedURL`,
  les rappels de l'enregistrement prêt et de l'analytique d'apprentissage, une salle déjà en cours avec d'autres
  réglages trouvée par `getMeetingInfo` ; des liens pour rejoindre signés pour `MODERATOR` ou `VIEWER` et liés au moment
  de création ; `end`, une salle disparue n'étant pas une erreur ; `getMeetingInfo` pour savoir qui est dans une salle ;
  `getRecordings`, un `Recording` par format de lecture ; la fin d'une salle, le jeton de l'enregistrement prêt vérifié
  avec HS256, et la présence du rappel d'analytique d'apprentissage lue avec son jeton porteur, au plus 1000
  participants de 200 séjours chacun. Les réponses sont lues comme du XML sans type de document, rien n'étant chargé du
  réseau.
- `Jitsi\Jitsi` : `selfHosted()` — des jetons HS256 avec l'identifiant et le secret de l'application, `aud` et `sub`
  configurables, modérateur par `moderator` et `affiliation` — et `jaas()` — des jetons RS256 sous la clé privée d'une
  clé d'API nommée dans `kid`, l'enregistrement permis à un modérateur d'une salle enregistrée — ; des liens valides de
  60 secondes à un jour ; les notifications signées dans `X-Jaas-Signature`, dans les cinq minutes : les participants
  qui arrivent et qui partent, les salles de sous-groupes écartées, la salle détruite, un enregistrement téléversé avec
  son lien de téléchargement valide un jour. `end()`, `presences()` et `recordings()` lancent `Unsupported`.
- La cible de fuzz `responses` — les réponses de BigBlueButton, sa présence, les notifications de Jitsi — et le banc
  d'essai `ClassroomBench`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
