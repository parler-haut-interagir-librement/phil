<!-- phil-dev source-sha256=669df88b113c501fa54e2d350d2513f98ef8256a1c31378b19defba1287e6ff8 -->
# Les diffusions et leur page

## Les chaînes

Un `Channel` dit où une diffusion se regarde. Chaque adresse est en HTTPS.

| Chaîne | Construite à partir de | Lien | Lecteur |
|---|---|---|---|
| Owncast | `Channel::owncast(Url)`, la racine de son interface web, qui peut se trouver sous un chemin | le serveur | `/embed/video` |
| YouTube | `Channel::youTube('dQw4w9WgXcQ')`, l'identifiant de la vidéo en direct | `watch?v=` | `youtube-nocookie.com/embed/` |
| Twitch | `Channel::twitch('login')` | la chaîne | `player.twitch.tv`, avec l'hôte de la page comme `parent` |
| HLS | `Channel::hls(Url)`, une liste de lecture que sert le site | la liste de lecture | aucun : le lecteur du navigateur |

## Les phases

Une `LiveStream` est `Upcoming`, `Live`, `Ended`, ou `Replay` une fois son enregistrement publié. Sa phase suit ce
qu'on a vu faire à sa chaîne, jamais l'horloge : une diffusion qui commence en retard reste annoncée jusqu'à ce qu'elle
soit en ondes.

```php
$stream->recordStatus(true, $now);   // StreamWentLive, the first time
$stream->recordStatus(false, $now);  // StreamEnded
$stream->publishReplay(Url::fromString('https://cdn.example.com/session-12/index.m3u8'));
```

Une diffusion de nouveau en ondes après sa fin reprend : elle garde son début, sa fin et sa rediffusion sont oubliées,
et `StreamWentLive` indique `resumed`. Une rediffusion ne se publie qu'une fois la diffusion terminée.

## La vérification de l'état

`StatusRefresher::refresh()` demande au service `LiveStatus` si la chaîne est en ondes, enregistre la réponse avec
l'heure de l'horloge, distribue l'événement du changement, s'il y en a un, et renvoie la phase. Lancez-la par une tâche
planifiée, chaque minute autour du début annoncé, et enregistrez la diffusion après. Une plateforme qui ne répond pas,
ou qui répond quelque chose d'incertain, ne change rien.

Le `LiveStatus` du bundle est `OwncastStatus`, qui lit `online` dans le `/api/status` public du serveur, sans suivre
de redirection. Il ne répond pas pour les autres plateformes.

Écoutez `StreamWentLive` pour annoncer la diffusion à ses abonnés, avec `phil/notifications-bundle` par exemple, et
`StreamEnded` pour préparer sa rediffusion.

## La façade

`FacadeHtml::render($stream, $parentHost, $wording)` écrit le bloc de la page de l'événement selon la phase :

- annoncée : le titre et le début, dans un élément `<time>`, écrit par intl dans la locale des mots et le fuseau du
  début ;
- en direct : l'affiche, un lien vers la plateforme et un bouton caché ; le lecteur attend dans un `<template>`, qui ne
  charge rien. Le contrôleur Stimulus affiche le bouton et, quand on le presse, met le lecteur à la place du bloc. Pour
  une liste de lecture HLS, le bloc ne contient que le lien, pour que l'application joue le flux avec le lecteur du
  navigateur, par `phil/video-bundle` par exemple ;
- terminée : une phrase qui annonce la rediffusion ;
- archivée : un lien vers la rediffusion.

`FacadeWording::english()` et `FacadeWording::french()` donnent les mots ; une application donne les siens par le
constructeur, `{title}` et `{platform}` remplacés là où ils paraissent. Chaque texte est échappé.

## Le JSON-LD

`LiveStreamJsonLd::encode($stream, $pageUrl, $description)` écrit le `VideoObject` schema.org de la diffusion, avec son
`BroadcastEvent` marqué `isLiveBroadcast`, son début et sa fin réels une fois connus, l'affiche comme `thumbnailUrl`
et, une fois archivée, l'enregistrement comme `contentUrl`. Le JSON est échappé pour un élément de script.
