<!-- phil-dev source-sha256=5e75765c1e9cc361560316b4d5c96bca1ad8b307821f689eee7bab06552dea07 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/transcription` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

### Sécurité

- [Un serveur whisper.cpp](doc/fr/installation.md#un-serveur-whispercpp) demande whisper.cpp 1.9.4 ou plus récent : la
  1.9.3, une préversion, a corrigé une lecture au-delà du tampon sur un enregistrement très court et une écriture
  au-delà du tampon sur un fichier de modèle mal formé.

## 0.1.5-alpha - 2026-12-26

### Sécurité

- Exige au moins `phil/timed-text` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Exige `symfony/mime` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mime` `CVE-2026-149604` (élevé),
  `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608`.

## 0.1.3-alpha - 2026-12-08

### Modifié

- `WhisperCppTranscriber` et `OpenAiTranscriber` écrivent leurs requêtes `multipart/form-data` avec `symfony/mime`,
  désormais requis, au lieu de leur propre encodeur : chaque champ porte maintenant
  `Content-Type: text/plain; charset=utf-8` et chaque partie `Content-Transfer-Encoding: 8bit`, que les lecteurs de
  formulaires ignorent, et la frontière est celle que tire Symfony Mime. L'enregistrement est toujours lu par morceaux
  pendant l'envoi de la requête, jamais en entier en mémoire, sous le même nom réduit. `ext-sodium` n'est plus requis.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/timed-text` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-15

### Ajouté

- Le modèle : un `Transcript` fait de `Segment` dans une `Language` déclarée — `fr-CA` comprise —, avec son moteur et
  son `ReviewState` ; `toTrack()` et `fromTrack()` pour un éditeur, `publish()` dans chaque format de phil/timed-text
  une fois révisé, `NotReviewed` avant.
- Le port `Contract\Transcriber`, son `Processing` — local ou en nuage —, et `TranscriptionRequest` avec le
  `RecordingConsent` des personnes entendues ; `Transcription`, qui demande le consentement avant qu'aucun transcripteur
  voie la demande et laisse chaque transcription à réviser.
- `WhisperCpp\WhisperCppTranscriber` : un serveur whisper.cpp exploité par le site, `verbose_json`.
- `OpenAi\OpenAiTranscriber` et `Deepgram\DeepgramTranscriber` : des services en nuage refusés sans consentement avant
  l'ouverture du fichier, les clés comme paramètres sensibles, les points d'accès fixés par l'exploitant.
- `Reader\VerboseJsonReader` et `Reader\DeepgramReader` : les réponses lues dans les `TranscriptionLimits`, un segment
  qui ne peut pas être minuté ou qui est vide sauté, les locuteurs nommés d'après un motif.
- L'enregistrement envoyé en flux par morceaux, la réponse lue dans ses octets, un échec qui ne cite jamais le corps.
- Les exceptions, toutes des `Exception\TranscriptionException` : `ConsentRequired`, `InvalidTranscription`,
  `TranscriptionFailed`, `LimitExceeded`, `NotReviewed`.
- Les cibles de fuzzing `verbose-json` et `deepgram`.
- Le squelette du paquet, sa documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
