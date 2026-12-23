<!-- phil-dev source-sha256=ccebb643af473e75772c7567aa0f75b578dbcfbee9961674ef3d6042dd7d8b51 -->
# Vie privée

Quand phil/privacy-bundle est installé, `NotificationsPrivacy` participe aux demandes d'accès et d'effacement d'un membre
comme module `notifications`, par les contrats `PersonalDataExporter` et `PersonalDataEraser`, sans rien configurer.

## L'export

| Clé | Ce qu'elle liste |
|---|---|
| `notifications` | Chaque notification qu'il a reçue, y compris les archivées : type, sujet, auteur, données, origine, état, nombre et dates |
| `push_subscriptions` | Le service de poussée de chaque navigateur abonné, avec `web_push` activé ; le point de terminaison et les clés sont des secrets du navigateur, et sont laissés de côté |
| `preferences` | Ce qu'il a choisi, avec `preferences: dbal` ; rien pour un membre qui garde les valeurs par défaut du site |

Une clé qui n'a rien à lister est omise.

## L'effacement

L'effacement supprime les notifications que le membre a reçues, ses préférences et ses abonnements de poussée. Dans ce
que les autres ont reçu, il supprime les notifications à son sujet et le retire de celles qu'il a causées, qui restent
sans auteur.

Une notification est au sujet du membre quand sa `SubjectReference` a le type `member_subject_type`, `member` par défaut,
et son identifiant :

```yaml
# config/packages/phil_notifications.yaml
phil_notifications:
    member_subject_type: user
```

## Ce qui reste à l'application

- Les préférences que garde son propre service `NotificationPreferences`.
- Les identifiants qu'elle met dans les données des notifications des autres : le bundle ne distingue pas celui d'un
  membre d'une autre valeur. Nommez plutôt le membre comme auteur ou comme sujet.
- Son propre `NotificationRepository` : il implémente `MemberNotifications` dans le service qu'elle donne à
  `NotificationsPrivacy`.
- Les messages déjà en file, qui portent des identifiants jusqu'à ce qu'un *worker* les prenne.
