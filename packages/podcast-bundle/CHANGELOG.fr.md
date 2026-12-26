<!-- phil-dev source-sha256=782a83823261fc3d7b688242e4d8a3826f28c86eb8bbe6efd1ae42bba62d0e0d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/podcast-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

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
