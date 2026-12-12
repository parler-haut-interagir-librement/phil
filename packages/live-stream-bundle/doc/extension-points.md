# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Ask another platform whether a channel is on the air | Implement `Application\Contract\LiveStatus` and alias it to your service; return null when the platform cannot say |
| Announce a stream, prepare its replay | Listen to `Domain\Event\StreamWentLive` and `Domain\Event\StreamEnded` |
| Change the words of the block | Pass your own `FacadeWording` to `FacadeHtml::render()` |
| Change how close two questions must be | Set `similarity_threshold`, or build `SimilarQuestions` with your own |
| Style the block | Target `.phil-live-stream` and its `data-phase` |
| Replace the facade's script | Disable the controller `facade` in `assets/controllers.json` and handle the button and the `<template>` yourself |
