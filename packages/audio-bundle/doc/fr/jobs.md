<!-- phil-dev source-sha256=e2e0949093daa9d0120dcc35e35ee7f11acbf5c2d1d0e26b5b8971d09371a2a1 -->
# Les tâches

## À partir d'un téléversement

Un fichier audio est téléversé par phil/media-bundle, ou conservé par l'application. Ensuite :

```php
use Phil\Audio\Excerpt;
use Phil\AudioBundle\Application\AudioJobs;

$audioJobs->schedule($mediaId);                                // each rendition, the waveform
$audioJobs->schedule($mediaId, new Excerpt(30_000, 30_000));   // and each rendition of the excerpt
```

`schedule()` distribue, sur le bus par défaut :

| Message | Ce qu'il porte | Son gestionnaire |
|---|---|---|
| `TranscodeAudio` | l'identifiant, le nom de la version, et le début et la durée de l'extrait, en millisecondes, ou aucun | demande une copie locale à `AudioFiles`, la transcode dans un fichier temporaire, le donne à `RenditionStore::save()`, supprime les deux |
| `ComputeWaveform` | l'identifiant | demande une copie locale, calcule les crêtes, les donne à `RenditionStore::savePeaks()`, libère la copie |

Les messages portent des identifiants et des instants : aucun audio, aucun nom, rien de la personne qui l'a téléversé. Un
worker récupère lui-même le fichier, de sorte qu'un message reste de quelques octets sur n'importe quel transport.

Avec `tools: null`, `schedule()` ne distribue rien. Sans bus de messages, `AudioJobs` et les gestionnaires sont retirés.

## Échecs

| Ce qui arrive | La tâche |
|---|---|
| Le fichier a disparu, la version n'est plus configurée, l'extrait est invalide | Échoue définitivement : `UnrecoverableMessageHandlingException` |
| L'outil refuse le fichier, ou une limite est dépassée | Échoue définitivement |
| ffmpeg est introuvable ou inexécutable | Échoue comme toute erreur, selon la stratégie de nouvelle tentative du transport, jusqu'à son installation |

La version est écrite dans un répertoire à elle, `phil-audio-<aléatoire>` dans `temporary_directory`, créé pour cette
tâche et ouvert à son propriétaire seul (mode 0700) : quel que soit le mode que le transcodeur donne au fichier, un autre
compte local ne peut le lire. Un répertoire qui ne peut être créé échoue comme toute erreur, sous la stratégie de
nouvel essai du transport. Quoi qu'il arrive, la copie locale est libérée, et la version temporaire et son répertoire
supprimés.

Un fichier supprimé pendant que sa tâche tourne ne laisse rien derrière lui : une fois la version ou la forme d'onde
conservée, la tâche demande `AudioFiles::exists()`, et quand le fichier n'est plus là, `RenditionStore::delete()`
supprime tout ce qui était conservé pour lui.

## Avec phil/media-bundle

`MediaLibraryAudioFiles` copie l'original d'un média dans un fichier temporaire, `phil-audio-source-<aléatoire>/source`,
jamais nommé d'après ce que la personne a choisi au téléversement, dans `temporary_directory`. Le fichier et son
répertoire sont créés pour cette copie seule — un nom qui existe déjà, fichier ou lien, est refusé —, le répertoire
ouvert à son seul propriétaire (mode 0700) dès qu'il existe, pour qu'aucun autre compte local ne puisse ouvrir le
fichier avant qu'il soit lui aussi resserré à son propriétaire. Une copie qui échoue est supprimée avec son répertoire
avant que l'erreur se propage, et `release()` ne supprime qu'un chemin de cette forme exacte, puis son répertoire.

L'original est lu en flux dans le fichier, par morceaux, par `MediaLibrary::readOriginal()`, que phil/media-bundle a
depuis la 0.1.1 (les versions plus anciennes sont en conflit avec le bundle) : avec un stockage qui lit en flux, comme
les stockages de système de fichiers et Flysystem de phil/media-bundle, la mémoire du worker ne croît pas avec la durée
de l'enregistrement. Un original absent du stockage est un fichier disparu : la tâche échoue définitivement. Un stockage
qui lève une exception, ou un disque qui refuse la copie, est une erreur ordinaire, reprise selon la stratégie de
nouvelle tentative du transport. Le service ne garde rien entre deux tâches : un worker de longue durée le réutilise tel
quel.

`MediaStorageRenditions` écrit, sous `<prefix>/<medium>/` : `<rendition>.<ext>`, `<rendition>-excerpt.<ext>` et
`peaks.json`. Un identifiant ou un nom de version ne contient que des lettres, des chiffres, `_` et `-`, de sorte
qu'aucune clé ne sort de son dossier. `peaks($mediaId)` relit la forme d'onde pour le lecteur, et `delete($mediaId)`
supprime le dossier du média. Avec phil/media-bundle 0.7 ou plus récent, `MediaLibrary::delete()` l'appelle par
`MediaRenditions`, une fois l'enregistrement du média disparu.

## Servir les versions

Les versions sont des fichiers du stockage. L'application les sert — un contrôleur, une adresse signée de son
stockage — et ne sert les fichiers entiers qu'aux auditeurs qui y ont droit : la politique d'écoute décide de ce que
la page offre, pas de ce que renvoie une adresse devinée.
