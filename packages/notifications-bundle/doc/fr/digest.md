<!-- phil-dev source-sha256=064a1fb7335910c797120dc7908e980a6201ac66525b63fd0bfcc67182063b3f -->
# Résumé et conservation

## Les résumés

Un destinataire qui a choisi un résumé quotidien ou hebdomadaire reçoit, au lieu d'un courriel pour chaque notification
d'un type qui le permet, un seul courriel qui contient ses notifications non lues que le dernier résumé ne contenait
pas, changées dans la journée ou la semaine, la plus ancienne en premier, jusqu'à `digest.limit`. Au-delà de cette
limite, il dit combien d'autres attendent dans le centre ; le résumé suivant contient celles qui sont encore dans sa
fenêtre. Une notification dans laquelle une autre est regroupée après son résumé revient dans le suivant. Un résumé ne
contient que ce que garde le centre : un type sans le canal `site` est envoyé par courriel sur-le-champ.

Il laisse de côté ce dont le destinataire ne reçoit pas de courriel : les types sans le canal `email`, et ceux dont il a
refusé le courriel, `type:email` ou `*:email` dans ses refus. Il laisse aussi de côté les types réglés `digest: false`,
envoyés par courriel sur-le-champ. Le centre les montre tous.

`Digests::sweep()` trouve les destinataires qui ont de telles notifications, une page à la fois, et envoie à chacun de
ceux qui ont choisi cette fréquence son résumé, par un message `SendDigest` chacun quand un bus les porte, les messages
d'une page envoyés au transport en un seul lot par le `BatchDispatcher` de Messenger. `MailerDigestSender` le rédige
avec `@PhilNotifications/email/digest.html.twig`, le rend avec le moteur de rendu du corps de Twig et l'envoie
sur-le-champ par les transports de Symfony Mailer — jamais par `MailerInterface`, qui mettrait sur le bus un
`SendEmailMessage` contenant l'adresse et chaque ligne du résumé quand il est acheminé ; un refus du transport remonte,
pour que le *worker* retente le message `SendDigest`. Un transport qui a dépassé la limite de son propre limiteur de
débit, le `rate_limiter` d'un transport de Mailer, fait lever à `DigestHandler` une
`RecoverableMessageHandlingException` dont le délai est celui du limiteur : Messenger retente le message `SendDigest` ou
`SendDigests` dès que le limiteur le permet, et un résumé déjà envoyé ne l'est pas deux fois. Le contexte du gabarit est
`frequency`, `notifications`, chacune avec ses `id`, `type`, `title`, `body`, `url` et `count`, et `left`, combien
d'autres le résumé n'a pas pu contenir ; son objet est la traduction de `digest.subject.daily` ou de
`digest.subject.weekly`, dans le catalogue `phil_notifications+intl-icu`, où `{count}` est le nombre de notifications.
La partie texte est `@PhilNotifications/email/digest.txt.twig`, qui écrit l'adresse de chaque notification après son
titre. Une application qui envoie autrement implémente `DigestSender`.

### Une notification dans un seul résumé, quel que soit le nombre d'exécutions

Un résumé marque ses notifications avant le départ du courriel, chacune par une écriture qui n'aboutit que si aucun
résumé ne la tient encore, et les rend au résumé suivant quand l'expéditeur lève une exception ou dit
que rien n'est parti, comme pour un destinataire sans adresse courriel. Quand deux résumés du
même destinataire sont construits en même temps — deux *workers* sans verrou partagé, un `SendDigest` que Messenger
livre de nouveau —, chaque notification va dans celui dont la marque aboutit : l'autre tient le reste, ou n'est pas
envoyé. Celle qu'on lit, archive ou regroupe pendant que le résumé se construit est laissée de côté ; la dernière
revient dans le suivant. Un *worker* arrêté entre la marque et le courriel perd ces notifications pour le résumé ; le
centre les montre toujours.

### Un résumé retenté

`SendDigests` et `SendDigest` portent dans `since` jusqu'où ils regardent en arrière. Un message que Messenger retente
des heures plus tard contient encore les notifications qu'aurait eues son premier essai, sauf celles lues entre-temps, et
le choix du destinataire est relu : qui a désactivé le résumé n'en reçoit pas. Le calendrier compte `since` depuis
l'exécution prévue, pour qu'une exécution que le *worker* atteint en retard ne laisse aucun trou après la précédente. Un
message sans `since` — envoyé par l'application, ou mis en file par une version antérieure à la 0.8.0 — regarde en
arrière depuis le moment où il est traité.

### Après une panne

Avec `store: dbal`, le bundle garde jusqu'où il a balayé chaque fréquence dans `phil_notification_digest_run`, sans
donnée personnelle. Le premier balayage après une panne — un calendrier arrêté pendant des jours, un balayage qui a
échoué — regarde jusqu'au dernier au lieu d'un jour ou d'une semaine, et ses résumés contiennent les jours manqués. Un
balayage compte une fois chaque page envoyée ou mise en file, depuis le moment où il a commencé ; celui qui lève une
exception ne compte pas. Le premier balayage d'une fréquence regarde sa fenêtre habituelle, et la conservation borne la
panne la plus longue. Une application qui a son propre magasin nomme son `DigestRuns` sous cet alias ; `store: memory`
ne garde rien.

## Les liens d'un résumé

Le pied d'un résumé renvoie à la page de préférences de notifications de l'application quand `digest.preferences_route`
nomme sa route, et à un lien signé qui arrête le résumé quand un `DigestUnsubscriber` l'enregistre — les préférences
`dbal`, ou le service de `digest.unsubscriber`. Les gabarits les lisent sous les noms `preferences_url` et
`unsubscribe_url`, chacun nul quand il n'y en a pas, et la partie texte écrit les deux adresses en entier.

Le lien signé est aussi la désinscription en un clic de la RFC 8058 : chaque résumé porte
`List-Unsubscribe: <link>` et `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, que les grands fournisseurs de
courriel exigent d'un courriel récurrent. Le lien est signé par le `uri_signer` de Symfony, avec le secret de
l'application, désigne le destinataire par son identifiant et expire après un an ; chaque résumé en porte un nouveau.

- Un `POST` sur ce lien — ce qu'envoie un client de courriel depuis son propre bouton de désinscription, ou le bouton de
  la page — met aussitôt le résumé du destinataire à `never`, sans jeton CSRF ni confirmation, et garde le reste de ses
  réglages. Le destinataire reçoit alors un courriel pour chaque notification d'un type qui en permet un, comme avant
  qu'il choisisse un résumé. Avec les préférences `dbal`, le lien d'un membre effacé — aucun réglage gardé, aucun
  contact dans l'annuaire — répond la même chose et n'écrit rien.
- Un `GET` ne change rien, car un analyseur de liens ou un aperçu peut le suivre : il affiche
  `@PhilNotifications/digest/unsubscribe.html.twig`, avec un bouton qui envoie un `POST` au même lien ; sans Twig, le
  même formulaire en HTML simple.
- Un lien non signé, modifié ou expiré reçoit un `403`.

La route vient de `digest_routes.php`, importé hors du pare-feu de connexion
([Installation](installation.md#les-routes)). Les liens sont écrits dans un *worker*, où le routeur ne connaît aucune
requête : `framework.router.default_uri` donne leur schéma et leur hôte. Sans la route, un résumé part sans son lien
signé et une erreur est journalisée. Avec une adresse en HTTP, le résumé garde son lien et `List-Unsubscribe`, mais pas
`List-Unsubscribe-Post`, et un avertissement est journalisé : la RFC 8058 demande HTTPS, et un site qui redirige vers
HTTPS refuse un lien signé pour HTTP. `digest.unsubscribe: false` désactive le lien. Avec les préférences `config` et un
résumé autre que `never` par défaut, le conteneur refuse de se construire à moins que `digest.unsubscriber` nomme un
service ou que le lien soit désactivé : personne ne pourrait arrêter un résumé envoyé à tout le monde.

## Suivi des ouvertures et des clics

Certains fournisseurs de courriel comptent les ouvertures d'un courriel avec une image invisible et suivent ses clics
par des liens redirigés. Chaque résumé porte le `TrackingHeader` (`X-Track`) de Symfony Mailer, que les transports des
fournisseurs associent à leurs propres réglages ; l'en-tête d'un message l'emporte sur la valeur par défaut de toute
l'application, `framework.mailer.tracking` (l'option `tracking` de MailerBundle, `mailer.tracking`). Le résumé
désactive les deux, quelle que soit cette valeur par défaut.

Une application qui a demandé le consentement de ses membres implémente `EmailTrackingConsent` et la nomme dans
`digest.tracking_consent` : chaque résumé suit alors les ouvertures et les clics que le destinataire a acceptés.

```php
final readonly class MemberTracking implements EmailTrackingConsent
{
    public function __construct(private Members $members) {}

    public function opens(string $recipient): bool
    {
        return $this->members->consents($recipient, 'email.opens');
    }

    public function clicks(string $recipient): bool
    {
        return $this->members->consents($recipient, 'email.clicks');
    }
}
```

Un transport qui ne connaît aucun réglage de ce genre — SMTP simple, entre autres — envoie l'en-tête tel quel, sans
effet.

## Le calendrier

Avec Symfony Scheduler, le calendrier `phil_notifications` répartit `SendDigests` chaque jour à `digest.at` et chaque
semaine le `digest.weekday` à cette heure, et `PurgeNotifications` chaque jour à `retention.purge_at`, dans
`schedule.timezone`. Un *worker* l'exécute :

```sh
bin/console messenger:consume scheduler_phil_notifications
```

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à
`scheduler.schedules.phil_notifications`. La planification garde sa dernière exécution dans le pool `cache.scheduler`,
bâti sur `cache.app`, pour qu'un *worker* qui redémarre reprenne où le précédent s'est arrêté, et, quand le service
`lock.factory` existe, elle tourne sous le verrou `scheduler_phil_notifications`, dans un seul *worker* à la fois. Après
un arrêt, chaque message manqué entre-temps part une fois : chaque exécution lit les notifications telles qu'elles sont
quand elle tourne, et rejouer chaque exécution manquée ne referait que le même travail.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_notifications:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## La conservation

`Retention::purge()` supprime les notifications lues et archivées datées d'il y a plus de `retention.read_days` jours,
et les non lues d'il y a plus de `retention.unread_days` jours, mille à la fois, jusqu'à cent mille par exécution.
`bin/console phil:notifications:purge` l'exécute sur-le-champ.

La date qui compte est celle de la notification, ou de la dernière qui s'y est regroupée : la lire ou l'archiver ne la
fait pas repartir. Lue à son 100e jour, elle est supprimée au passage suivant, avec `read_days: 90`.
