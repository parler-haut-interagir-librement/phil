<!-- phil-dev source-sha256=5f57f75d32cd345ad33a75475ca3045da6b688527291f9a32c2143d3c384a9fb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/spam-protection` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- La documentation dit qu'une adresse écrite deux fois compte pour deux liens.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- `TokenCodec` prend une liste ordonnée de secrets, `new TokenCodec($secret, ...$previous)` : le premier signe,
  chacun relit, pour qu'un changement de secret garde les formulaires déjà rendus. Huit secrets au plus
  (`TokenCodec::MAX_SECRETS`), chacun d'au moins 16 octets (`TokenCodec::MIN_SECRET_LENGTH`) et donné une seule fois ;
  `decode()` les essaie tous, en un temps qui ne dit pas lequel a signé le jeton.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- `TokenCodec` signe sous une clé que HKDF-SHA256 dérive du secret avec l'étiquette `TokenCodec::KEY_USAGE`
  (`phil_spam_protection.submission_token`), et non plus sous le secret lui-même : une signature faite pour un autre
  usage du secret de l'application n'est jamais lue comme un jeton. Un jeton émis avant la mise à jour est refusé,
  comme un jeton forgé.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Inspection\Signal` et `Inspection\Inspection`.
- `Token\SubmissionToken` et `Token\TokenCodec` ; l'appelant compare la portée du jeton.
- `Timing\TimingPolicy` et `Proof\ProofOfWork`.
- `Content\ContentRules`, qui lève `Signal::Malformed` pour un texte qui n'est pas de l'UTF-8 valide et le lit avec
  chaque mauvaise séquence remplacée, plutôt que de lancer une exception ; borne le texte qu'il lit (`maximumLength`, 20
  000 caractères par défaut) et lève `Signal::TooLong` au-delà ; compte une adresse `https://www.` comme un seul lien,
  et chacune de plusieurs adresses collées par une virgule ou un guillemet ; et reconnaît un terme interdit de plusieurs
  mots, ou avec de la ponctuation entre ses mots, comme ces mots à la suite.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, dont le démarrage rapide traite un jeton
  manquant ou forgé, compare la portée du jeton et vérifie la preuve.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
