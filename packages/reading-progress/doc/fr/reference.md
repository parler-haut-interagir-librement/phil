<!-- phil-dev source-sha256=fe17e7d0f6e9a55e64b24dfad01561c00c1456869b61661bb7dd87ad5b64c7aa -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Document` | Un texte long en blocs dans l'ordre de lecture : positions, pourcentage lu, temps restant, retrouver une position. |
| `Block` | Un bloc d'un document : son identifiant, son texte et sa longueur en caractères. |
| `Position` | L'endroit où se trouve un lecteur : un bloc, un décalage et une citation. |
| `Location` | Une position stockée retrouvée, ou perdue, et la manière dont elle a été retrouvée. |
| `Anchoring` | Exacte, déplacée, bornée ou perdue. |
| `Progress` | La progression d'un lecteur dans un document : la dernière position, le pourcentage le plus loin, les instants, et leur texte stocké. |
| `ProgressUpdate` | La progression à stocker et les événements d'une position enregistrée. |
| `ReadingStarted` | L'événement de la première position d'un lecteur dans un document, avec des identifiants seulement. |
| `ReadingCompleted` | L'événement d'une lecture achevée, avec des identifiants seulement. |
| `Exception\ReadingProgressExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidDocument` | Un document, un bloc ou une vitesse de lecture hors de ses bornes. |
| `Exception\InvalidPosition` | Une position hors de ses bornes, ou un bloc que le document ne contient pas. |
| `Exception\InvalidProgress` | Un lecteur, un pourcentage d'achèvement ou une progression stockée que la bibliothèque refuse. |
