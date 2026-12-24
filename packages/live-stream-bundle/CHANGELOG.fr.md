<!-- phil-dev source-sha256=35bb89ea06148ec65a68f995e5f87d31e3b822d3893e01848f389bdd818ceb1a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/live-stream-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Exige au moins `phil/timed-text` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `LiveStream` : une diffusion annoncée pour une heure, puis en direct, terminée, et archivée une fois sa rediffusion
  publiée ; sa phase suit ce qu'on a vu faire à sa chaîne, jamais l'horloge, et une diffusion de nouveau en ondes
  reprend.
- `StreamWentLive` et `StreamEnded`, les événements de chaque changement.
- `Channel` : Owncast, YouTube, Twitch ou une liste de lecture HLS, en HTTPS seulement, avec le lien vers la
  plateforme, le lecteur à intégrer — YouTube depuis son domaine qui n'écrit aucun témoin, Twitch avec l'hôte de la
  page — et l'adresse d'état d'Owncast.
- `LiveStatus`, le port qui demande à une plateforme si une chaîne est en ondes ; `OwncastStatus`, son adaptateur pour
  Owncast ; `StatusRefresher`, qui enregistre la réponse et distribue l'événement.
- `FacadeHtml` et `FacadeWording` : le bloc de chaque phase sur la page de l'événement, en anglais, en français ou
  dans les mots de l'application ; en direct, le lecteur tiers attend dans un gabarit inerte jusqu'à ce que la
  personne le demande.
- Le contrôleur Stimulus `facade`, qui affiche le bouton et met le lecteur en place.
- `LiveStreamJsonLd` : le `VideoObject` schema.org d'une diffusion en direct, échappé pour son élément de script.
- `MediaPlaylistReader` et `Recording` : la chronologie d'un enregistrement HLS, ses trous (`EXT-X-GAP`) comme des
  interruptions, l'endroit d'où reprendre, la place d'un instant de l'horloge et son fragment de média.
- `CaptionSegmenter` : les segments WebVTT d'un rendu de sous-titres HLS, une réplique qui chevauche une frontière
  répétée dans chaque segment où elle s'affiche, et la liste de lecture du rendu.
- `QuestionBoard`, `Question`, `SimilarPair` et `SimilarQuestions` : les questions de la scène, les semblables
  proposées par paires telles qu'écrites, répondues ensemble ou gardées séparées par la modératrice.
- `LiveStreamException`, `InvalidLiveStream`, `InvalidPlaylist`, qui nomme la ligne, et `InvalidQuestion`.
- Les clés de configuration `similarity_threshold` et `owncast_timeout`.
- La cible de fuzz `live-stream-playlist`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_live_stream.yaml` avec ses deux
  options.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.
