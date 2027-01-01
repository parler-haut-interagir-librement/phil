<!-- phil-dev source-sha256=e9604c55915ee758d8e92f56146c2c441037d4691a8f4d0c0646b7f778823502 -->
# Vérifications de santé

## Les vérifications du bundle

| Vérification | En service | Dégradé | Hors service |
|---|---|---|---|
| `DatabaseCheck` | La connexion répond au `SELECT 1` de la plateforme. | | La connexion ou la requête lance une exception. |
| `CachePoolCheck` | Une sonde est enregistrée, relue puis supprimée. | | Le pool refuse d'enregistrer, perd la valeur ou lance une exception. |
| `MessengerTransportCheck` | Le transport contient au plus son seuil de messages, ou ne peut pas les compter. | Il en contient plus que son seuil. | Le comptage lance une exception. |
| `FilesystemCheck` | Le répertoire existe et est accessible en écriture, avec son espace libre quand un seuil est fixé. | Son disque a moins d'espace libre que le seuil. | Le répertoire est absent ou n'est pas accessible en écriture. |
| `FlysystemCheck` | Un fichier sonde qui lui est propre, `.phil-monitoring-probe-` suivi de 16 chiffres hexadécimaux aléatoires, est écrit, relu puis supprimé à la racine du stockage, supprimé même s'il ne peut être relu : des vérifications simultanées ne se gênent jamais. | | Le stockage perd le fichier ou lance une exception. |
| `QueueWaitCheck` | Aucun message n'est dû, ou le plus en retard l'est d'au plus `max_delay` et le plus ancien a été envoyé il y a au plus `max_age` ; un seuil non fixé n'est pas vérifié. | Le message le plus en retard l'est de plus de `max_delay`, ou le plus ancien a été envoyé il y a plus de `max_age`. | La lecture lance une exception. |
| `HeartbeatsCheck` | Aucune tâche déclarée n'est en retard. | Une tâche est en retard ; le résumé la nomme. | |

Une vérification qui lance une exception compte comme hors service. Son exception est journalisée au niveau erreur,
avec le nom de la vérification, et le résumé ne nomme que la classe de l'exception : son message pourrait contenir un
hôte, un chemin ou un identifiant de connexion. Une vérification qui ne perd aucune donnée mais ralentit le site est
dégradée, pas hors service. La disponibilité ne répond `503` que si une vérification est hors service, car un moniteur
retire alors le site du service.

Les vérifications s'exécutent l'une après l'autre, dans l'ordre de leur enregistrement — celles du bundle, dans l'ordre
de la configuration, puis celles de l'application —, à chaque sonde de disponibilité et à chaque appel de la vue
détaillée. Chacune est chronométrée sur l'horloge de l'application. Une vérification ne peut pas être interrompue une
fois lancée : gardez chacune rapide, et donnez aux clients qu'elle utilise leurs propres délais d'expiration, comme le
délai de connexion d'une base de données ou d'un client Redis.

## Les seuils d'incident

Une vérification qui échoue une fois — une connexion perdue, un redémarrage lent — n'a pas à retirer le site du
service. Deux seuils demandent des rondes consécutives avant que l'état change :

```yaml
phil_monitoring:
    health:
        consecutive_failures: 3     # rounds down in a row that open an incident
        consecutive_successes: 2    # rounds not down in a row that close it
```

| Ronde | Rapportée | Résumé |
|---|---|---|
| hors service, la première | dégradée | `Failing, 1 of 3: connection refused` |
| hors service, la deuxième | dégradée | `Failing, 2 of 3: connection refused` |
| hors service, la troisième | hors service, l'incident s'ouvre | `connection refused` |
| en service pendant l'incident | hors service | `Recovering, 1 of 2: 3 ms` |
| hors service pendant la reprise | hors service, le même incident | `connection refused` |
| en service, puis encore en service | en service à la deuxième, l'incident se ferme | `3 ms` |

Un échec remet les succès à zéro, et un succès les échecs. Une ronde dégradée compte comme un succès : seule une
vérification hors service ouvre un incident. La vue détaillée donne `incident_since`, le moment où l'incident s'est
ouvert, tant qu'il est ouvert.

Les seuils comptent des rondes, pas des minutes : chaque ronde compte, qui que ce soit qui la lance — la sonde de
disponibilité de chaque répartiteur de charge, la vue détaillée, `phil:monitoring:health`. Fixez-les d'après la cadence
des sondes : trois échecs sous une sonde aux dix secondes ouvrent un incident après une trentaine de secondes. Deux
rondes au même moment peuvent compter pour une.

La série de chaque vérification est gardée dans `cache_pool`, sous `CacheCheckStreakStore::KEY_PREFIX` et l'empreinte
de son nom : un pool partagé par chaque serveur, et qui n'évince rien. Une série perdue oublie son incident, qui ne se
rouvre qu'après autant d'échecs que le seuil. Un pool en panne est journalisé, et la ronde rapportée telle qu'elle s'est
exécutée. À 1 et 1, les valeurs par défaut, rien n'est gardé et chaque ronde est rapportée telle qu'elle s'est
exécutée.

Les résumés sont pour les personnes, dans la langue par défaut du site, `kernel.default_locale`, en anglais ou en
français, et en anglais pour une autre : un moniteur lit `status`, jamais `summary`. Une vérification à vous écrit
elle-même son résumé ; seuls `Failing` et `Recovering` devant lui sont traduits.

## Les points de terminaison des moniteurs

| Route | Chemin sous le préfixe | Réponse |
|---|---|---|
| `phil_monitoring_live` | `GET /live` | `200 {"status":"up"}` tant que l'application répond ; aucune vérification ne s'exécute. |
| `phil_monitoring_ready` | `GET /ready` | `{"status":"up"}`, `"degraded"` ou `"down"` ; `503` si hors service, `200` sinon. |
| `phil_monitoring_details` | `GET /details` | Chaque vérification, chaque tâche et la maintenance ; pour le porteur du jeton seulement. |

La vivacité indique à un orchestrateur s'il doit redémarrer le processus. La disponibilité indique à un répartiteur de
charge ou à un moniteur de disponibilité s'il doit envoyer du trafic. Chaque réponse est en JSON, avec
`Cache-Control: no-store` et `X-Robots-Tag: noindex`, pour qu'aucun mandataire ne serve un état périmé.

## La vue détaillée

```sh
curl -H 'Authorization: Bearer <token>' https://example.com/_health/details
```

```json
{
    "status": "degraded",
    "checked_at": "2026-11-08T10:00:00+00:00",
    "checks": [
        {"name": "database.default", "status": "up", "summary": "Answers.", "duration_ms": 2, "incident_since": null},
        {"name": "messenger.failed", "status": "degraded", "summary": "3 messages waiting, over 0.", "duration_ms": 1, "incident_since": null}
    ],
    "heartbeats": [
        {"task": "backup", "state": "on_time", "last_beat_at": "2026-11-08T03:00:00+00:00", "due_by": "2026-11-09T04:00:00+00:00"}
    ],
    "maintenance": null
}
```

Le jeton est `health.token`, comparé en temps constant à l'en-tête `Authorization` entier. Sans jeton configuré, la vue
répond `404` ; avec un mauvais jeton, `401` avec `WWW-Authenticate: Bearer`. Le jeton voyage seulement dans un en-tête,
jamais dans l'adresse, où les journaux et les mandataires le garderaient. Gardez-le dans une variable d'environnement ou
un secret, et donnez le même jeton à chaque moniteur qui a besoin des détails.

Le code d'état de la vue suit la disponibilité : `503` tant qu'une vérification est hors service.

## Une vérification en ligne de commande

```sh
bin/console phil:monitoring:health
```

affiche une ligne par vérification et l'état global, et échoue tant qu'une vérification est hors service. Avec
`--format=json`, elle écrit plutôt le rapport de la vue détaillée — `status`, `checked_at` et `checks` — avec le même
code de sortie.

## Symfony AI Mate

Le bundle est une extension de [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), la ligne de
commande qui donne à un agent de code les outils d'un projet, en développement : l'`extra.ai-mate` de son
`composer.json` dirige Mate vers `src/Integration/Mate/` et `config/mate.php`. Une fois `symfony/ai-mate` installé
(`composer require --dev symfony/ai-mate`, 1.0 bêta ou plus récente) et l'extension activée (`vendor/bin/mate
discover`), l'outil `phil-monitoring-health` exécute `bin/console phil:monitoring:health --format=json` dans le projet et
rend son rapport. Une vérification qui lève une exception est rapportée par la classe de l'exception, jamais par son
message, qui peut contenir un mot de passe.

```sh
vendor/bin/mate tools:call phil-monitoring-health
```
