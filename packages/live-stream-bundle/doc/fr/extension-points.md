<!-- phil-dev source-sha256=75017daf696a1ab5857a5709dac78c3824e17c3020d115600d33db225c26abbc -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Demander à une autre plateforme si une chaîne est en ondes | Implémentez `Application\Contract\LiveStatus` et créez-en un alias vers votre service ; renvoyez null quand la plateforme ne peut pas le dire |
| Annoncer une diffusion, préparer sa rediffusion | Écoutez `Domain\Event\StreamWentLive` et `Domain\Event\StreamEnded` |
| Changer les mots du bloc | Passez votre propre `FacadeWording` à `FacadeHtml::render()` |
| Changer à quel point deux questions doivent se ressembler | Réglez `similarity_threshold`, ou construisez `SimilarQuestions` avec le vôtre |
| Mettre le bloc en forme | Ciblez `.phil-live-stream` et son `data-phase` |
| Remplacer le script de la façade | Désactivez le contrôleur `facade` dans `assets/controllers.json` et gérez vous-même le bouton et le `<template>` |
