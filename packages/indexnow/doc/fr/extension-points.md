<!-- phil-dev source-sha256=ce7c6a5c84db87a20bca3917bc795b4de97a2771cf62277b97ae6c6048733403 -->
# Points d'extension

La librairie ne déclare aucun service : une application construit `IndexNow` avec ses sites et un expéditeur, et écoute
les événements de `phil/publishing` — voir [Installation](installation.md).

## `Contract\SubmissionSender`

Envoie une soumission à un point d'accès. `HttpSubmissionSender` l'envoie par les contrats du client HTTP de Symfony.

| Méthode | Contrat |
|---|---|
| `send(Submission $submission): SubmissionResult` | Envoie le corps de `$submission->toArray()` et dit ce que le point d'accès a répondu ; ne lève jamais d'exception pour une réponse ou un point d'accès injoignable, qui sont des issues |

Un expéditeur propre à l'application envoie par un mandataire, à plusieurs points d'accès tour à tour, ou nulle part
dans un test.

## Choix

| Point | Comment |
|---|---|
| Le point d'accès | Le deuxième argument de `HttpSubmissionSender` : une adresse `https`, le point d'accès partagé `https://api.indexnow.org/indexnow` par défaut, ou celui d'un moteur |
| L'attente | Le troisième argument de `HttpSubmissionSender`, dix secondes par défaut |
| Les hôtes et leurs clés | Les `Site` donnés à `IndexNow` ; une `Key` avec un emplacement pour un fichier de clé dans un dossier |
| Quand la file est vidée | Chaque fois que l'application appelle `flush()` — voir [Soumettre](submitting.md#quand-vider-la-file) |
| Le journal | Tout journal PSR-3 donné à `IndexNow` |

## Stabilité

Le paquet est en `0.x` : le contrat de `SubmissionSender` et les champs de `Submission`, `SubmissionResult` et `Outcome` ne changent qu'avec une nouvelle
version mineure.
