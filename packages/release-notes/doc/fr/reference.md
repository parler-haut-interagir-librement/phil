<!-- phil-dev source-sha256=282cafb6f66507944494e492aacad6384732f4dd17b673edb7597d934e4ede50 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `RecordingPublisher` | L'éditeur de `phil/migration` qui garde les notes de ses transports enregistrés et transmet les autres transports. |
| `WhatsNew` | Le service du panneau : `latest()`, `unread()`, `markAllRead()`. |
| `NoteLine` | Une note telle qu'écrite : son texte, sa catégorie et son public ; `parse()`, `toLine()`. |
| `ReleaseNote` | Une note gardée : son identifiant, sa ligne, sa langue et son moment. |
| `Category` | Nouveau, amélioré ou corrigé. |
| `Audience` | Membres ou administrateurs ; `reads()`. |
| `Changelog` | Une section à la manière de Keep a Changelog tirée des notes ; `section()`. |
| `Feed\ReleaseNotesFeed` | Les notes d'une langue pour les membres, comme `FeedSource` de `phil/feed-bundle`. |
| `Contract\ReleaseNotesStore`, `InMemoryReleaseNotesStore` | Où les notes sont gardées. |
| `Contract\ReadMarkers`, `InMemoryReadMarkers` | Le moment où chaque membre a lu les notes pour la dernière fois. |
| `Exception\ReleaseNotesExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidReleaseNote` | Une note, une langue, un membre, un transport ou une taille de page refusés. |
