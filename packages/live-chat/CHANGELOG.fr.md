<!-- phil-dev source-sha256=24a3250a6e5438cae912488f0818ba574449e5180cff4905fa3c82f07c2ff3dc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/live-chat` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/helpdesk-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.1.3-alpha - 2026-12-29

### Sécurité

- Refuse `phil/helpdesk-bundle` avant la 0.5.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/conversation-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont
  plus acceptées.

## 0.1.2-alpha - 2026-12-26

### Modifié

- `phil/conversation-bundle` 0.3 demande les blocages entre membres : installez `phil/user-blocks-bundle`, ou nommez votre
  propre service. Voir
  [sa configuration](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/fr/configuration.md#user_blocks).
- Les dépendances de développement nomment `phil/user-blocks` 0.1.

### Corrigé

- Un message dans un clavardage dont la demande avait été fermée du côté du service d'assistance était gardé, sans que
  personne le lise. `visitorSay()` et `agentSay()` lèvent `ChatNotOpen` quand la conversation ne prend plus de messages,
  et la réponse du visiteur ramène une demande ouverte à ses agents.

### Sécurité

- Refuse `phil/helpdesk-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/conversation-bundle` 0.3.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/helpdesk-bundle` 0.3, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Corrigé

- Un clavardage inactif est fermé après le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `phil/conversation-bundle` 0.2.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `HelpdeskHandoff`, le relais hors ligne vers `phil/helpdesk-bundle` : la conversation d'un clavardage ouvert quand
  personne ne répond devient une demande de la file qu'il nomme, par `Helpdesk::adopt()`, sans rien recopier. Le service
  d'assistance est suggéré, et exigé en développement.
- `LiveChat`, le service, sur le `Conversations` de `phil/conversation-bundle` : `start()`, `isAvailable()`,
  `visitorChat()`, `visitorSay()`, `visitorThread()`, `visitorClose()`, `transcript()`, `sendTranscript()`, `queue()`,
  `chat()`, `activeOf()`, `take()`, `agentSay()`, `transfer()`, `close()`, `closeIdle()` et `purge()`.
- Un visiteur sans compte, nommé `visitor-` suivi d'un ULID, qui revient avec un jeton de 64 caractères hexadécimaux
  gardé en empreinte SHA-256 et comparé en temps constant ; un mauvais jeton se lit comme aucun clavardage.
  `VisitorPass` cache le jeton des vidages.
- `Chat` et `ChatStatus` : en attente, hors ligne, actif, fermé ; chaque changement ajoute une version, gardée par le
  magasin seulement sur la version d'où il part, repris trois fois, puis `Exception\ChatChanged`.
- Les agents : l'agent qui prend un clavardage rejoint sa conversation et seul y écrit, le transfère — l'autre la
  rejoint, le premier la quitte — ou le ferme, en quittant la conversation ; un identifiant qui commence par
  `visitor-` est refusé.
- `LiveChatLimits` : 100 clavardages dans la file, 5 par agent, 3 transcriptions par clavardage, 30 minutes avant qu'un
  clavardage ouvert ne se ferme, 30 jours avant qu'un clavardage fermé ne soit retiré, 500 messages par transcription.
- `Contract\AvailabilityInterface` et `AlwaysAvailable` ; `Contract\OfflineHandoffInterface` et `KeepInQueue`.
- `Transcript`, `TranscriptLine` et `Speaker`, les agents jamais nommés ; `PlainTextTranscript`, chaque message en
  retrait et ses caractères de contrôle retirés ; `Contract\TranscriptMailerInterface`, l'adresse vérifiée et jamais
  gardée.
- `VisitorName`, le nom nettoyé et borné à 80 caractères.
- `Contract\LiveChatStoreInterface` et `InMemoryLiveChatStore`.
- Les événements `ChatRequested`, `ChatTaken`, `ChatTransferred`, `ChatClosed` et `TranscriptSent`, par identifiants
  seulement.
- Les exceptions `ChatNotFound`, `ChatNotOpen`, `ChatAlreadyTaken`, `NotAssigned`, `AgentAtCapacity`, `QueueFull`,
  `TranscriptLimitReached`, `InvalidVisitor`, `InvalidAgent`, `ChatChanged` et `InvalidLimit`, sous
  `Exception\LiveChatExceptionInterface`.
- Les cibles de fuzz `live-chat-visitor-name` et `live-chat-transcript`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Exige `phil/conversation-bundle` 0.2, la version mineure publiée le 2026-12-16, et aucune plus ancienne.
