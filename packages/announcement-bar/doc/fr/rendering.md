<!-- phil-dev source-sha256=c248b32c06a71dfd72eea9824d6f408cfe6dafb84cdaa6b5dff4179302af4f46 -->
# Rendu

La bibliothèque choisit l'annonce ; l'application en produit le rendu. Cette page donne le balisage dont une barre
accessible a besoin, en Twig.

```twig
{% if announcement %}
    <div class="announcement-bar announcement-bar--{{ announcement.level.value }}"
         role="{{ announcement.level.role }}"
         {% if announcement.level.role == 'region' %}aria-label="{{ 'Announcement'|trans }}"{% endif %}
         data-controller="announcement-bar"
         data-announcement-bar-key-value="{{ announcement.dismissalKey }}">
        <p>
            {{ announcement.message }}
            {% if announcement.link %}
                <a href="{{ announcement.link.target }}">{{ announcement.link.label }}</a>
            {% endif %}
        </p>
        {% if announcement.dismissible %}
            <button type="button" data-action="announcement-bar#close">
                <span class="visually-hidden">{{ 'Close the announcement'|trans }}</span>
            </button>
        {% endif %}
    </div>
{% endif %}
```

- **Rôles** : `region` avec une étiquette pour les nouvelles et les avertissements, un repère qu'un lecteur d'écran peut
  atteindre ; `alert` pour une annonce urgente seulement, qui est lue tout de suite. Une alerte sur chaque page fatigue
  les personnes qui utilisent un lecteur d'écran.
- **Texte** : le message et le libellé sont du texte brut ; l'échappement de Twig s'applique, jamais `|raw`.
- **Fermeture** : le contrôleur Stimulus `announcement-bar` est celui de l'application : à `close`, il ajoute la clé aux
  fermetures conservées, ou la poste au serveur, et retire la barre. Le bouton est un vrai `<button>` avec un nom
  accessible, atteignable au clavier ; après la fermeture, le focus passe au contenu principal au lieu d'être perdu.
- **Contraste** : les couleurs de chaque niveau respectent un contraste de 4,5:1 pour le texte et de 3:1 pour le
  contour du bouton.
- **Mise en page** : la barre réserve sa hauteur dans le flux de la page, en haut, au lieu de couvrir le contenu, et
  apparaît sans déplacer ce que le visiteur lit. Sur une page mise en cache sans la barre, gardez son espace vide avec
  une hauteur minimale pendant que le fragment se charge.
- **Mouvement** : ni texte défilant ni carrousel ; une animation à la fermeture respecte `prefers-reduced-motion`.
