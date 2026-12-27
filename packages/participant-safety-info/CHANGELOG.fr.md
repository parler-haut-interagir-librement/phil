<!-- phil-dev source-sha256=e52d250f50df0fa4d75f6d1ce7f944bb982cf301e86b84bf72bf60483c433235 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/participant-safety-info` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

Voir [Mise à niveau](UPGRADE.fr.md).

### Ajouté

- `SafetyInfoVault::awaitingAgreement()` donne les participants à qui redemander leur accord quand un événement est
  reporté, et `SafetyInfoVault::renew()` garde l'information jusqu'à la date que le participant a acceptée.

### Modifié

- **Rupture** : `Contract\SafetyInfoStore` a quatre méthodes de plus : `keepUntil()`, `participantsKeptUntilBefore()`,
  `events()` et `deleteOfEvent()`.

### Corrigé

- L'information d'un événement reporté était purgée à son ancienne date, sans que personne n'en soit avisé. L'accord du
  participant peut maintenant être redemandé pour la nouvelle date ; sans sa réponse, l'information part toujours à
  l'ancienne.

### Sécurité

- `purge()` lit la fenêtre actuelle de chaque événement. L'information d'un événement avancé était gardée jusqu'à la date
  connue à la soumission, après la fin de l'événement.
- `read()` et `breakGlass()` n'ouvrent plus une information au-delà de la date que son participant a acceptée. Après un
  report, elle restait lisible tant que la purge n'était pas passée.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `SafetyInfo` et `EmergencyContact` : jusqu'à trois contacts, des allergies, des besoins et des notes de 2000
  caractères au plus, jamais affichés par un *dump*, chaque champ `#[SensitiveParameter]` ; aucun champ de diagnostic,
  aucune liste de médicaments.
- `SafetyInfoCodec` : le texte en clair en JSON de version 1, décodé strictement en deçà de 32 Kio et d'une profondeur
  de 4.
- `SafetyInfoVault` : le participant soumet, lit, copie vers un autre événement et efface les siennes, et voit qui les a
  lues ; une personne responsable de l'événement les lit pendant sa fenêtre d'accès ; un membre de l'équipe brise la
  vitre avec une raison de 10 à 500 caractères ; chaque lecture par quelqu'un d'autre est journalisée avant
  l'ouverture, un refus étant le même quelle que soit sa raison ; `purge()` une fois la fenêtre fermée, par lots de 1 à
  10 000.
- `AccessWindow`, `Role`, `AccessReason`, `AccessRecord` et `SealedSafetyInfo`.
- Les ports `Contract\SafetyInfoStore`, `Contract\EventRoles`, `Contract\AccessWindows`, `Contract\AccessJournal` et
  `Contract\SafetyInfoSealer`, avec le magasin et le journal en mémoire sous `Memory\`.
- `KeyManagement\KeyManagementSealer` : le chiffrement d'enveloppe du composant KeyManagement de Symfony, l'événement et
  le participant authentifiés avec le texte.
- Les événements `SafetyInfoSubmitted`, `SafetyInfoRead` et `SafetyInfoErased`, des identifiants seulement.
- `Exception\InvalidSafetyInfo`, `Exception\AccessDenied` et `Exception\UnreadableSafetyInfo`, sous
  `Exception\ParticipantSafetyInfoException`.
- La cible de fuzz `participant-safety-info-codec`, avec ses germes.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
