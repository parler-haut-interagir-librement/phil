<!-- phil-dev source-sha256=5a2eee8c96555a402a442b56b0d66283df7bac4671d7b3c19599d194f4449b0d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `IndexNow` | Le service : `queue()`, `queueUrl()`, `pending()`, `flush()`, `keyFile()` ; une file pour tous les sites, 100 000 adresses au plus. |
| `IndexNowListener` | Met en file la page de chaque `PagePublished` et `PageRetired`. |
| `Key` | Une clé de 8 à 128 lettres, chiffres et traits d'union, et peut-être l'adresse de son fichier ; `generate()`, `filePath()`, `covers()`. |
| `Site` | Un hôte en minuscules et sa clé. |
| `Submission` | Une requête : un site et 1 à 10 000 adresses, chacune une fois ; `toArray()` donne le corps que nomme le protocole. |
| `SubmissionResult` | Ce qu'il est advenu d'une requête : hôte, nombre d'adresses, issue, code d'état. |
| `Outcome` | La réponse lue d'un code d'état ; `fromStatus()`, `isTaken()`, `isRetryable()`. |
| `Contract\SubmissionSender` | Envoie une soumission à un point d'accès. |
| `HttpSubmissionSender` | L'envoie par les contrats du client HTTP de Symfony, au point d'accès partagé par défaut. |
| `Exception\IndexNowExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidIndexNow` | Une clé, un site, une liste d'adresses ou un point d'accès refusés. |
