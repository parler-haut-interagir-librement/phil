<!-- phil-dev source-sha256=8ac5bb1a2900423be3c7a19ee173ad7c74116232e88ac8976eead34fef401a8a -->

# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\IndexnowBundle\PhilIndexnowBundle` | Le bundle : sa configuration `phil_indexnow` et ses services ; `FLUSH_EVENTS`. |
| `Phil\IndexnowBundle\Infrastructure\Http\KeyFileController` | Sert le fichier de clé de l'hôte demandé, 404 sinon ; la route `phil_indexnow_key_file`. |
| `Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow` | Envoie la file une fois une réponse, une commande ou un message terminé. |

| Service | Classe | Public |
|---|---|---|
| `Phil\Indexnow\IndexNow` | La file de `phil/indexnow`, avec les sites configurés | oui |
| `Phil\Indexnow\Contract\SubmissionSender` | Alias de `Phil\Indexnow\HttpSubmissionSender` | non |
| `Phil\Indexnow\IndexNowListener` | Met en file la page de chaque `PagePublished` et `PageRetired` | non |
| `Phil\IndexnowBundle\Infrastructure\Http\KeyFileController` | Le contrôleur du fichier de clé | oui |
