<!-- phil-dev source-sha256=bfec467b0c1e5046e0fca97e3cb251b634d0090532f5efd0f3dee3ec2e31148d -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/browser-security-bundle` à la suivante, et ce qu'une application en fait.
Le [journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.2 à la 0.3

### Fetch Metadata imposée par défaut

`fetch_metadata.mode` vaut `enforce` par défaut : une requête qu'envoie un autre site, hors d'une navigation par `GET`
ou `HEAD`, reçoit un `403` avant le pare-feu au lieu d'être journalisée et servie. Un formulaire posté, un fetch, une
image ou un script chargé depuis un autre site s'arrête là. Les clients sans `Sec-Fetch-Site`, les liens suivis et les
pages tapées ou mises en favori passent toujours, comme en 0.2.

Une application qui tournait en 0.2 avec le mode `observe` par défaut :

1. Lit les avertissements que la politique a journalisés, chacun avec la route, la méthode et les trois en-têtes
   `Sec-Fetch-*`.
2. Met dans `exclude_paths` les préfixes que d'autres sites atteignent à bon droit (une API qui répond aux requêtes
   CORS, un fournisseur de paiement qui répond par POST), ou retire la protection sur leur route :

   ```yaml
   oidc_callback:
       path: /login/oidc
       defaults:
           _browser_security:
               remove: [fetch-metadata]
   ```

3. Déploie la 0.3. Pour observer encore un temps, elle remet l'ancienne valeur par défaut jusqu'à ce que les
   avertissements cessent :

   ```yaml
   phil_browser_security:
       fetch_metadata:
           mode: observe
   ```

Une application qui réglait déjà `mode: enforce`, ou qui avait désactivé la politique avec `fetch_metadata: false`, n'a
rien à changer. Voir [Fetch Metadata](doc/fr/fetch-metadata.md).
