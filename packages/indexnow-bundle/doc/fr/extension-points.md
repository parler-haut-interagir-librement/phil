<!-- phil-dev source-sha256=6b7ca987e9b441b7b388265a98e30a3ee7eaa00fe86c757bcade4d3ca4965ec1 -->

# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Envoyer autrement, ou garder les envois dans les tests | Faites de `Phil\Indexnow\Contract\SubmissionSender` un alias de votre service |
| Mettre en file une adresse qui n'est pas une page de `phil/publishing` | Appelez `IndexNow::queueUrl()` sur le service public `Phil\Indexnow\IndexNow` |
| Envoyer à un autre moment | Appelez `IndexNow::flush()`, qui envoie aussitôt ce que le même processus a mis en file. Une tâche planifiée est un autre processus : elle donne d'abord les pages changées à `queueUrl()` |
| Lire les envois dans leur propre journal | Configurez le canal Monolog `indexnow` |

Le bundle écoute `Phil\Publishing\PagePublished` et `PageRetired`, puis envoie sur `kernel.terminate`,
`console.terminate` et `Symfony\Component\Messenger\Event\WorkerMessageHandledEvent`, à la priorité -1024, après les
écouteurs qui peuvent encore publier une page.

Quand le point d'accès ne prend rien pour l'instant, l'écouteur laisse la file tranquille une minute, puis deux fois
plus longtemps après chaque nouvel échec, jusqu'à une heure ; un succès met fin à l'attente. Ce qui tourne mal est
journalisé et ne fait jamais échouer la commande ni le message.
