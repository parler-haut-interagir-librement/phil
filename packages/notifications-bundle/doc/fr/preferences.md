<!-- phil-dev source-sha256=5f9565e4ae9042a9e94057b5bb8a423cd856118ff9ff93f1a1dd1b45dac46c57 -->
# Préférences

`RecipientSettings` est ce qu'a choisi un destinataire :

| Réglage | Effet |
|---|---|
| `digest` | `never` (un courriel à l'arrivée de chaque notification), `daily` ou `weekly` |
| `quietHours` | `QuietHours::of('22:00', '07:00', 'America/Toronto')`, ou aucune |
| `optOuts` | `type:channel` ou `*:channel` ; avec `email`, le résumé les laisse de côté aussi |
| `locale` | La locale dans laquelle ses notifications sont rédigées ; la courante quand elle vaut null |

## Où elles sont gardées

| `preferences` | Source |
|---|---|
| `config` | Les `defaults` de la configuration, pour tout le monde |
| `dbal` | Une ligne par destinataire dans `phil_notification_preferences`, les valeurs par défaut pour les autres |
| un identifiant de service | Le `NotificationPreferences` propre à l'application |

Avec `dbal`, l'application enregistre le choix d'un destinataire depuis sa propre page de réglages :

```php
$preferences->save($member->id, new RecipientSettings(DigestFrequency::Weekly, optOuts: ['*:web_push'], locale: 'fr'));
$preferences->forget($member->id);
```

`save()` remplace tous les réglages. Relisez `chosenBy()`, ou `settingsFor()`, juste avant et ne changez que ce que le
formulaire montre : des réglages lus à l'affichage du formulaire réactiveraient un résumé que son lien a arrêté
entre-temps.

```php
$current = $preferences->settingsFor($member->id);
$preferences->save($member->id, new RecipientSettings($current->digest, $current->quietHours, $optOuts, $current->locale));
```

`forget()` efface tout ce que le destinataire a choisi : son résumé, mais aussi les canaux qu'il a refusés, ses heures
de silence et sa locale. Les valeurs par défaut s'appliquent de nouveau.

## Le port

`NotificationPreferences::settingsFor(string $recipient): RecipientSettings` est lu à la livraison de chaque
notification et à l'envoi de chaque résumé. Une application qui garde les réglages de ses membres ailleurs (un paquet de
réglages, une table de profils) l'implémente et le nomme sous `preferences` ; une implémentation répond vite, depuis un
cache s'il le faut.
