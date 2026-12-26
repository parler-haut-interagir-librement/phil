<!-- phil-dev source-sha256=7564c4067f253f5c10b795178086766918d3f5ca6784e83e65cbf83d36583555 -->
# Mise à niveau

## De 0.1 à 0.2

**Un anneau de 24 clés ou plus ne tourne plus.** `create()`, et `advance()` une fois une rotation due, lèvent
`InvalidStep` : les huit dernières places sont pour les compromissions. Trouvez les définitions dont les rotations
devancent le retrait avec `SecretDefinition::outrunsRetirement()`, puis raccourcissez la fenêtre de retrait ou allongez
l'âge maximal. Le `retire()` ou l'`advance()` suivant sort les clés précédentes que la nouvelle fenêtre laisse partir,
et les rotations reprennent.

Un secret gardé `forever()` n'a pas cette issue : après 23 rotations, il reste sur sa clé courante, et seule une
compromission la remplace. Faites-le tourner rarement, ou seulement sur compromission.

**`compromiseAll()`** essaie chaque secret avant de lever une exception. Pour savoir quels secrets servent encore leurs
clés qui ont fui, appelez `compromiseInventory()` ou `compromiseEach()` et lisez chaque `Compromise`.
