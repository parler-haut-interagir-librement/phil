<!-- phil-dev source-sha256=633e9d85786d9c133e94e463753b7acfb1d404f3d1c3332eda39698939d5713a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/audio` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Exige au moins `phil/timed-text` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.0-alpha - 2026-12-16

`FfmpegAudio::transcode()` remplace le fichier de sa cible par un nouveau,
lisible par son propriétaire seul, avant que ffmpeg ne démarre.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- N'exige plus `ext-sodium` : les fichiers temporaires sont nommés par `tempnam()`.

### Sécurité

- `FfmpegAudio::transcode()` place un nouveau fichier vide à la cible, lisible et modifiable par son propriétaire seul
  (mode 0600) quel que soit le masque (*umask*), avant que ffmpeg ne démarre ; ffmpeg y écrit tel quel. Un fichier déjà à
  la cible est remplacé et un lien symbolique n'y est plus suivi. Avant, ffmpeg créait le fichier avec le mode du masque,
  souvent lisible par tous les comptes locaux, qui pouvaient lire un enregistrement privé pendant son encodage dans un
  répertoire temporaire partagé. Une cible qui ne peut être créée donne une `AudioToolFailed` avant que ffmpeg ne tourne,
  et une version vide est supprimée.
- `FfmpegAudio::peaks()` écrit les échantillons décodés d'une forme d'onde dans un fichier que `tempnam()` crée en mode
  0600 dans le répertoire temporaire, avant que ffmpeg ne démarre. Avant, ils allaient dans un fichier au mode du masque.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/timed-text` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- Le modèle d'une piste : `Audio` avec son titre, ses `AudioSource`, sa durée, sa forme d'onde, ses chapitres comme
  `ChapterList` et ses `AudioTranscript` comme `Track` de phil/timed-text.
- La politique d'écoute du créateur : `ListeningPolicy` et `ListeningMode` — la piste entière, un `Excerpt`, ou rien
  avant un achat —, et `Audio::playable()`, les fichiers que le lecteur d'une personne peut récupérer.
- `AudioFormat` (MP3, AAC, Opus, FLAC, WAV) et `Rendition`, qui refuse un débit, des canaux ou une fréquence
  d'échantillonnage qu'aucun encodeur n'accepte.
- Les ports `Contract\Transcoder`, `Contract\MetadataReader` et `Contract\PeaksGenerator`, et leurs adaptateurs :
  `Ffmpeg\FfmpegAudio`, sur ffmpeg et ffprobe exécutés comme programmes externes, et `NullAudio`.
- Les bornes de chaque exécution de ffmpeg, `Ffmpeg\FfmpegLimits` : les octets d'entrée, la durée, les octets de sortie,
  la sortie affichée et le temps ; le protocole `file` seulement, aucune entrée standard, des versions sans les
  étiquettes de la source.
- `Contract\CommandRunner` et `Ffmpeg\ProcessCommandRunner` : un programme exécuté à partir de la liste de ses arguments
  par Symfony Process, arrêté à son délai d'attente ou au-delà de sa sortie.
- `Ffmpeg\FfprobeReader` et `AudioMetadata` : le rapport de ffprobe, borné, avec ses étiquettes.
- La forme d'onde : `Peaks` et son JSON, la forme qu'écrit audiowaveform ; `PeaksReader`, borné ; `PeaksComputer`, à
  partir d'échantillons bruts lus par morceaux ; `Peaks::amplitudes()`, les barres d'un lecteur.
- Les exceptions, toutes des `Exception\AudioException` : `InvalidAudio`, `LimitExceeded`, `AudioToolFailed`,
  `AudioToolUnavailable`.
- Les cibles de fuzzing `peaks` et `ffprobe`, et le banc d'essai de la forme d'onde.
- Le squelette du paquet, sa documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
