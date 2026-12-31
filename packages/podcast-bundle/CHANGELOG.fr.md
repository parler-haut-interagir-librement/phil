<!-- phil-dev source-sha256=7924fe3faf51461154d4ad52ebdbd25a313a5c7b45a757f34ba618530b87806b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/podcast-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau** : exécutez la migration que `doctrine:migrations:diff` écrit avant le nouveau code, qui lit trois
nouvelles colonnes ; chaque ligne est gardée. Voir
[Mettre à niveau depuis la 0.1](doc/fr/installation.md#mettre-à-niveau-depuis-la-01).

### Ajouté

- Les notes riches : `EpisodeDetails` accepte `richNotes`, les notes d'un épisode en HTML, assainies par
  `symfony/html-sanitizer`, désormais requis. Le fil public et les fils privés les portent dans `content:encoded`, et la
  page de l'épisode les montre. Sans elles, le fil est comme avant.
- L'import garde le `content:encoded` d'un épisode, qu'il perdait : ses liens, ses listes et ses images.
- `Downloads::carryOver()` reprend les téléchargements que l'ancien hébergeur a comptés. Donné de nouveau pour le même
  jour, un nombre remplace le précédent.
- `EpisodeTexts::saveTranscript()` accepte `captions`, pour une transcription qui écrit aussi les sons : le fil dit alors
  `rel="captions"`, et l'import le garde.

### Modifié

- **Rupture**, pour un stockage à vous : `EpisodeRepository` a une nouvelle méthode, `captionsByLanguage()`, et
  `DownloadLog` a `carryOver()`.
- **Rupture** : la propriété `language` d'un `RemoteText` est ce que le fil écrit, valide ou non ; elle était nulle quand
  ce n'était pas valide.
- Un code de langue peut avoir des extensions et une partie privée : `fr-CA-x-local`.

### Corrigé

- Sur la page d'un épisode, une réplique de la transcription qui ne nomme aucune voix n'est plus attribuée à la personne
  qui parlait avant.
- L'import ne garde plus une transcription dont il ne peut pas lire la langue comme si elle était dans la langue du
  balado, où elle prenait la place d'une autre ; la commande la nomme, avec la raison `language`.
- L'import essaie tous les fichiers d'une transcription dans le même format, et non le premier seulement, avant de
  prendre un format qui en garde moins.

## 0.1.1-alpha - 2026-12-29

### Corrigé

- Les pages n'ont plus de `<style>` dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  largeur, leurs marges et la coupure d'une longue adresse viennent de `public/podcast.css`, que `assets:install` publie.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `Podcasts` et `Episodes` : des balados dont le `guid` ne change jamais, leurs épisodes, les brouillons, et la
  publication à une date à venir.
- `Episodes::proposedNumber()` : le numéro suivant de la saison, proposé à la première publication et modifiable par
  l'auteur.
- `PodcastImport` et `phil:podcast:import` : un balado importé de son fil chez un autre hébergeur, avec le `guid`, la
  date, la saison et le numéro de chaque épisode, son audio, ses transcriptions et ses chapitres.
- `Podcasts::moveTo()` : une redirection permanente du fil public vers un autre hébergeur ; un balado importé porte
  `itunes:new-feed-url`.
- `EpisodeAudio` : un fichier MP3 ou M4A gardé sur le site, son type lu dans son contenu, ou l'adresse d'un fichier
  ailleurs.
- `PodcastFeed` : du RSS 2.0 avec les balises d'iTunes et celles de Podcasting 2.0 — `guid`, `locked`, `funding`,
  `person`, `transcript`, `chapters` —, sans l'adresse de courriel d'un propriétaire.
- `EpisodeTexts` : des transcriptions et des chapitres lus par `phil/timed-text`, offerts en WebVTT, en SRT et en JSON.
- `EpisodeGate` : un épisode réservé aux abonnés est caché à toute autre personne, avec ses chapitres, ses
  transcriptions et son audio.
- `PrivateFeeds` : un fil par abonné, par un jeton de `phil/access-links` gardé sous forme de hachage à clé et révoqué
  seul.
- `Downloads` : un auditeur compte une fois par épisode et par jour, par une empreinte de `phil/ip-anonymizer` dont le
  sel est oublié quand le jour finit ; `phil:podcast:purge` supprime les empreintes.
- `PodcastPrivacy` : les fils privés dans l'export et l'effacement de `phil/privacy-bundle`.
- `FeedCheck` et `phil:podcast:check` : ce qui manque au fil public avant de le donner aux répertoires.
- Les pages d'un balado et d'un épisode, sans JavaScript, en anglais et en français, et leurs routes dans
  `config/routes.php` ; dessinées avec les recettes Badge, Button, Card, Collapsible et Pagination de
  `phil/ux-kit-bundle`, dans sa mise en page.
- Une recette Flex, avec les routes et la configuration.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
