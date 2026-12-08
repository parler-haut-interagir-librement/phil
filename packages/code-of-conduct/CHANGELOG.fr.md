<!-- phil-dev source-sha256=1ff97cbc1750169d4cbfbcf2da8d387eba5330419bfa2e164b937a2ddffb51ae -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/code-of-conduct` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `CodeVersion` et `ChangeKind` : les versions du code d'une portée, numérotées à partir de 1, majeures ou mineures, la
  première majeure, un titre de 200 caractères et un texte de 100 000 au plus, haché par SHA-256.
- `CodeOfConduct` : publie la version suivante, inscrit l'acceptation de la version en vigueur seulement, et répond le
  `AcceptanceStatus` d'un membre — aucun code, non accepté, périmé après une version majeure, accepté — avec
  `mayTakePart()`.
- `Acceptance`, avec le hachage du texte montré au membre.
- `Reports` : dépose un signalement, nominatif ou anonyme, qui nomme 20 membres au plus, refusé quand aucune personne
  responsable en dehors des personnes nommées ne pourrait le recevoir ; le reçu de la personne qui signale ; la file,
  la lecture, les notes, l'examen, la résolution avec un `Outcome`, le rejet et le retrait des personnes responsables de
  la portée qui ne sont pas nommées ; le même refus qu'un signalement n'existe pas ou ne puisse pas être vu.
- `Report`, `ReportStatus` et ses transitions, `Outcome`, `ReportNote`, `ReportView`, `NoteView`, `ReportReceipt` et
  `ReportPage` ; les textes ne sont jamais affichés par un *dump*.
- Les ports `Contract\CodeVersionStore`, `Contract\AcceptanceStore`, `Contract\ReportStore`,
  `Contract\ResponsiblePeople` et `Contract\TextSealer`, avec les magasins en mémoire sous `Memory\`.
- `KeyManagement\KeyManagementTextSealer` : le chiffrement d'enveloppe du composant KeyManagement de Symfony pour le
  texte d'un signalement et ses notes, lié au signalement et à la note.
- Les événements `CodeVersionPublished`, `CodeAccepted`, `ReportFiled`, `ReportViewed`, `ReportNoteAdded`,
  `ReportStatusChanged` et `ReportRecused`, des identifiants seulement.
- `Exception\InvalidCodeOfConduct`, `Exception\ActionRefused`, `Exception\ReportUnavailable` et
  `Exception\UnreadableText`, sous `Exception\CodeOfConductException`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
