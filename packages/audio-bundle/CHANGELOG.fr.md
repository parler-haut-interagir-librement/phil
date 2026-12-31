<!-- phil-dev source-sha256=6d3a43da0a151132521a4c94f293870022c1005734863c455065d9dfb31c1fb5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/audio-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Corrigé

- Une tâche est reprise quand le stockage des médias est en panne : elle était abandonnée comme si l'enregistrement
  était absent. Les dépendances de développement prennent `phil/media-bundle` 0.9, dont les stockages distinguent une
  panne d'un fichier absent.

## 0.3.1-alpha - 2026-12-26

### Modifié

- Exige `phil/audio` 0.2.2-alpha ; les versions antérieures ne sont plus acceptées.

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- Exige au moins `phil/timed-text` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/media-bundle` 0.7, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

### Retiré

- Le kit Shadcn n'est plus proposé pour le Button du lecteur : `phil/ux-kit-shadcn` est abandonné, et le lecteur se
  dessine avec `phil/ux-kit-bundle` seul.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- `MediaRenditions`, étiqueté `phil_media.derived_files` quand phil/media-bundle 0.7 ou plus récent est installé :
  supprimer un média supprime ses versions et sa forme d'onde par le `RenditionStore`, celui de l'application compris.

### Sécurité

- Les versions et la forme d'onde d'un fichier audio ne lui survivent plus : phil/media-bundle 0.7 les supprime avec le
  média, et une tâche qui en a conservé une pendant la suppression du fichier supprime tout ce qui était conservé pour
  lui dès qu'elle voit le fichier disparu. Avant, elles restaient dans le stockage sous `audio/<medium>/`,
  enregistrements privés compris.
- `MediaLibraryAudioFiles::localCopy()` crée la copie locale d'un média dans un répertoire à elle, créé pour la copie
  dans `temporary_directory` et ouvert à son seul propriétaire (mode 0700), supprimé avec la copie à sa libération ou
  quand la copie échoue. Avant, la copie était un fichier de `temporary_directory` même, né au mode du masque (*umask*)
  un instant avant son `chmod()` en 0600 : un autre compte local pouvait l'ouvrir à ce moment et lire l'enregistrement
  privé à mesure qu'il était écrit. Le chemin d'une copie est maintenant `phil-audio-source-<aléatoire>/source`, et
  `release()` ne supprime qu'un chemin de cette forme exacte.

### Modifié

- `RenditionStore` a `delete(string $mediaId)`, qui supprime chaque version, extrait et forme d'onde conservés pour un
  fichier, et `AudioFiles` a `exists(string $mediaId)`, qui dit si le fichier est toujours là : un stockage ou une
  source de fichiers propre à l'application les implémente.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

## 0.1.5-alpha - 2026-12-16

### Sécurité

- `TranscodeAudioHandler` écrit chaque version dans un répertoire à elle, créé pour la tâche dans `temporary_directory`
  et ouvert à son propriétaire seul (mode 0700), supprimé avec la version quoi qu'il arrive. Avant, la version était un
  fichier de `temporary_directory` même, créé par ffmpeg avec le mode du masque (*umask*), et un autre compte local
  pouvait lire un enregistrement privé pendant son transcodage. Cela vaut quelle que soit la version de `phil/audio` ;
  avec `phil/audio` 0.2.0-alpha, le fichier est en outre lisible par son propriétaire seul, comme les échantillons d'une
  forme d'onde. Un répertoire qui ne peut être créé échoue comme toute erreur, sous la stratégie de nouvel essai du
  transport.
- Exige `phil/audio` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4 et de la 0.5.
- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

## 0.1.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les prérequis de développement prennent `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions
  antérieures ne sont plus acceptées.
- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Les prérequis de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Exige `phil/audio` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/timed-text` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Corrigé

- La passe de compilation qui retire des handlers de Messenger s'exécute avant celle de `symfony/messenger`, que Symfony
  8.2 enregistre dans son propre bundle à la priorité par défaut : la construction du conteneur n'échoue plus sur
  un localisateur de handlers qui nomme un service retiré.

## 0.1.1-alpha - 2026-11-18

### Modifié

- `phil/media-bundle` 0.2 est accepté à côté de 0.1.1.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- La configuration `phil_audio` : les outils, `null` ou `ffmpeg`, les programmes et les limites de ffmpeg, les versions
  par nom — refusées quand aucun encodeur ne les accepte —, la forme d'onde, la politique d'écoute par défaut, le
  stockage et le sous-dossier des recettes du kit.
- Les tâches : `AudioJobs::schedule()` et les messages `TranscodeAudio` et `ComputeWaveform`, des identifiants et des
  instants seulement ; leurs handlers, qui suppriment leurs fichiers temporaires quoi qu'il arrive et échouent pour de
  bon sur un fichier disparu, une version inconnue ou un fichier refusé ; aucune tâche sans outil ou sans bus de
  messages.
- Les ports `AudioFiles` et `RenditionStore`, et leurs adaptateurs sur phil/media-bundle : des copies locales aux noms
  aléatoires, créées pour la seule copie, lisibles par leur propriétaire seulement, envoyées en flux depuis le stockage
  par `MediaLibrary::readOriginal()` de phil/media-bundle 0.1.1 ou plus récent (un conflit avec les versions plus
  anciennes), supprimées quand la copie échoue, un original manquant étant un fichier disparu et un stockage ou un
  disque défaillant une erreur que la tâche peut réessayer ; les résultats sous `<prefix>/<medium>/`, des clés qui ne
  quittent jamais leur dossier.
- Le lecteur `PhilAudio:Player` : l'élément audio du navigateur, les fichiers que la personne peut entendre, une phrase
  avant un achat, les chapitres et les transcriptions comme liens vers leurs instants, dessiné avec la recette Button du
  kit.
- Le contrôleur Stimulus `player` et sa feuille de style : la forme d'onde en SVG, la recherche depuis un chapitre, une
  réplique ou la forme d'onde, le chapitre et la réplique courants marqués.
- Les textes du lecteur en anglais, en français, en espagnol, en allemand, en italien et en portugais.
- La recette Flex `recipe/0.1` : le bundle et sa configuration.
- Le squelette du paquet, sa documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
