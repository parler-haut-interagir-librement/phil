<!-- phil-dev source-sha256=7a6598ba992f47f7534115e968e4c230ca15b58984ca358b2783adc6e24fbbf8 -->
# Purge

Une mesure ou un filtre de mots qui finit — une sourdine d'une semaine, un filtre d'un jour — cesse d'être lu au moment
où il finit : la librairie compare ce moment avec l'horloge à chaque question, et rien n'attend la purge pour prendre
effet. Sa ligne reste jusqu'à ce que la purge la rende. D'ici là, elle compte dans les 10 000 mesures de son
propriétaire, et l'export de ses données la liste encore.

La purge supprime chaque mesure et chaque filtre dont la fin tombe à ce moment ou avant, dans une transaction de deux
requêtes `DELETE` sur les index `ends_at`, et dit combien elle en a retiré. Elle n'envoie aucun événement : la fin
d'une mesure n'apprend rien à personne.

## Par horaire

```yaml
phil_user_blocks:
    purge:
        schedule:
            enabled: true
            every: '1 day'
            time: '04:00'    # UTC
```

L'horaire `phil_user_blocks` de symfony/scheduler envoie un message `PurgeExpiredRestrictions` à chaque période à
partir de cette heure ; faites tourner son transport dans un worker :

```sh
php bin/console messenger:consume scheduler_phil_user_blocks
```

Le message ne porte rien. Son gestionnaire, `PurgeExpiredRestrictionsHandler`, appelle `UserBlocks::purgeExpired()`.

## Par commande

```sh
php bin/console phil:user-blocks:purge
```

Elle purge une fois et affiche combien de mesures et de filtres elle a retirés : pour une tâche cron quand le
planificateur de Symfony n'est pas employé, ou après un import.

## Par message

Envoyez `Phil\UserBlocksBundle\Application\Message\PurgeExpiredRestrictions` sur votre propre bus, ou appelez
`UserBlocks::purgeExpired()` depuis votre code.
