<!-- phil-dev source-sha256=d22bc1ac2e6375d6300fbc015c9f5922544f9b38e6693d326c08814898789588 -->
# phil/reading-progress

**Reprenez un texte long là où le lecteur s'est arrêté, même après une modification du texte, et sachez jusqu'où chaque lecteur est allé.**

phil/reading-progress est une bibliothèque PHP pour la lecture longue : un chapitre de cours, un guide, un livre lu en
ligne, un long article. La page dit où en est le lecteur ; la bibliothèque en tire un pourcentage lu, garde le
pourcentage le plus loin et la dernière position, donne un événement au début de la lecture et un autre à son
achèvement, et retrouve la dernière position une fois le texte modifié. L'application garde le texte, les lecteurs et la
progression stockée.

- **Une position qui survit aux modifications** : un identifiant de bloc, un décalage en caractères et une courte
  citation du texte. Une fois le texte modifié, la citation retrouve l'endroit dans son bloc, ou dans un autre bloc
  quand le bloc a disparu.
- **Un pourcentage lu qui ne recule jamais** : relire un passage garde le pourcentage le plus loin ; une figure sans
  légende compte quand même pour une étape.
- **Un achèvement unique** : à 100 %, ou à un pourcentage plus bas pour une page dont un lecteur atteint rarement les
  derniers blocs ; un seul `ReadingStarted` et un seul `ReadingCompleted`, avec des identifiants seulement, qu'un cours,
  une quête ou un badge peut compter.
- **Deux appareils** : une position enregistrée en retard par un appareil qui se synchronise après un autre compte pour
  le pourcentage le plus loin et ne remplace pas la position plus récente.
- **Aucun historique de lecture** : la dernière position, le pourcentage le plus loin et deux instants, rien minute par
  minute.
- **Le temps restant** : les caractères après une position et les minutes restantes à la vitesse du lecteur.
- **Une barre de progression sans JavaScript** : une recette CSS fondée sur les animations pilotées par le défilement,
  cachée aux technologies d'assistance et arrêtée quand le lecteur demande de réduire les animations.
- **Une progression stockée qui échoue bruyamment** : un court texte JSON dans une limite de taille ; un texte abîmé est
  refusé plutôt que lu comme une lecture non commencée, ce qui annoncerait le début de nouveau.
- **Borné et sûr en mode worker** : des documents d'au plus 20 000 blocs et 4 000 000 de caractères, et des valeurs
  immuables seulement, de sorte qu'un seul worker de longue durée sert autant de lecteurs que nécessaire.

## État

| Partie | État |
|---|---|
| Documents, blocs et positions | Implémenté et testé |
| Pourcentage lu, caractères et minutes restants | Implémenté et testé |
| Enregistrement, événements, positions en retard | Implémenté et testé |
| Retrouver une position après des modifications | Implémenté et testé |
| Progression stockée | Implémenté et testé, soumis au fuzzing |
| Recette de la barre de progression | Documenté |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier document. |
| [Documents et positions](doc/fr/positions.md) | Les blocs, les positions, le pourcentage lu, le temps restant, et retrouver une position. |
| [Progression](doc/fr/progress.md) | Enregistrer une position, les événements, deux appareils, reprendre et stocker. |
| [Barre de progression](doc/fr/progress-bar.md) | Une barre de lecture en CSS, sans JavaScript, et le pourcentage en mots. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/reading-progress
```

```php
use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Progress;

$document = new Document('chapter-3', [
    new Block('intro', 'Fermentation turns sugar into acid, gas or alcohol.'),
    new Block('figure-1'),                       // an image without a caption
    new Block('steps', 'Weigh the vegetables, then add two percent of salt.'),
]);

// The page reports the block in view and the offset in its text.
$position = $document->positionAt($request->blockId, $request->offset);

$update = Progress::fromString($row->progress)->record($document, $readerId, $position, $clock->now());
$row->progress = $update->progress->toString();

foreach ($update->events as $event) {
    $dispatcher->dispatch($event);              // ReadingStarted, ReadingCompleted
}

$update->progress->furthestPercent;              // 0 to 100
$update->progress->resume($document)->position;  // "Continue where you left off"
```

## Prérequis

PHP 8.5 ou une version plus récente, avec l'extension `mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
