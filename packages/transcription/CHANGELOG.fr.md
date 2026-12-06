<!-- phil-dev source-sha256=9b57fb61a58b5b9cc2528c5062e27f6f1cd198937260adba8b078c1980e54f32 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/transcription` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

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
