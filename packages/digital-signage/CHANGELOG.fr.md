<!-- phil-dev source-sha256=adb08816675320a5dea7ea3f1cd663722b27b67581633c0dc202bcffb1b719e1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/digital-signage` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Corrigé

- Un écran dont la langue s'écrit `fr_CA`, comme Symfony écrit une locale, n'avait ni horloge ni mise à jour en direct :
  `Intl` ne prend que `fr-CA`. Le contrôleur prend maintenant les deux, et `fr_CA.UTF-8` ; une langue illisible donne une
  horloge en anglais.
- Une horloge qui ne peut pas s'écrire n'empêche plus l'écran de s'abonner à ses mises à jour.

## 0.2.0-alpha - 2026-12-29

### Ajouté

- `ScreenWatch` : garde l'heure de la dernière demande de chaque écran, dit lesquels répondent, se taisent ou n'ont
  jamais été vus, et prévient l'équipe une fois quand un écran n'a rien demandé depuis quinze minutes, ou le temps que
  vous réglez. L'application fournit le stockage, `ScreenContacts`, et le canal, `ScreenAlerts` ;
  `InMemoryScreenContacts` sert aux tests.

## 0.1.3-alpha - 2026-12-26

### Corrigé

- `MercureScreenUpdates::subscribeUrl()` s'abonne par `match` à un hub Mercure 1.0, le réglage par défaut de
  symfony/mercure 0.10, et par `topic` à un hub 0.x seulement. Elle écrivait toujours `topic`, qu'un hub 1.0 ne prend
  pas : les écrans n'apprenaient un changement qu'à leur prochain
  rechargement.

### Sécurité

- Le type de document d'un horaire Frab écrit en UTF-16 ou en UTF-32 est refusé aussi : il échappait au contrôle, qui
  cherche `<!DOCTYPE` dans les octets, et une entité de 100 ko nommée 5 000 fois donnait 500 Mo de texte.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement acceptent `phil/shifts` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.

### Corrigé

- La fenêtre de couverture, le prochain changement d'un écran et la durée d'une conférence durent le temps prévu autour
  d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `phil/pwa-bundle` 0.1.5-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/shifts` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `phil/pwa-bundle` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `FrabReader` lit un horaire frab, `schedule.xml` ou `schedule.json`, en un `Programme` de salles et de
  présentations : dans 8 Mio, 200 salles, 5 000 événements et 50 personnes par événement, un horaire hors bornes
  refusé en entier avec `InvalidProgramme`, une déclaration de type de document XML refusée avant l'analyse ; cible
  de fuzz `digital-signage-frab`.
- `NowAndNext` donne à chaque salle sa présentation en cours et la suivante.
- `Post`, `CoverageBoard` et `Coverage` : les postes en cours et ceux à combler, critiques d'abord, dans une fenêtre
  d'anticipation ; `RosterPosts` lit les listes de phil/shifts comme des postes, avec les noms que `VolunteerNames`
  permet.
- `Announcement` et `AnnouncementBoard` : des messages par écran et par fenêtre horaire, les urgents prenant tout
  l'écran.
- `Screen`, ses `Zone`, et `ScreenComposer`, qui fait un `Snapshot` depuis les sources dont les zones ont besoin, avec
  son heure de rafraîchissement et sa version.
- `ScreenPage` écrit la page d'un écran, chaque texte échappé, ses mots dans `ScreenTexts` ; le contrôleur Stimulus
  `phil--digital-signage--screen` la recharge à l'échéance ou sur avis, fait avancer l'horloge et affiche l'heure de
  la dernière mise à jour hors ligne.
- `MercureScreenUpdates` et `ScreenBroadcaster` ne préviennent un écran que quand sa version a changé, sans donnée
  personnelle dans la mise à jour ; `ScreenPrecache` ajoute les pages des écrans à la liste de précache de
  phil/pwa-bundle.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
