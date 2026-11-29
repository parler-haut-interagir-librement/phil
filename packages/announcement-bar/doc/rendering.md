# Rendering

The library chooses the announcement; the application renders it. This page gives the markup an accessible bar
needs, in Twig.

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

- **Roles**: `region` with a label for news and warnings, a landmark a screen reader can reach; `alert` for an urgent
  announcement only, which is spoken at once. An alert on every page tires people who use a screen reader.
- **Text**: the message and the label are plain text; Twig's escaping applies, never `|raw`.
- **Closing**: the `announcement-bar` Stimulus controller is the application's own: on `close`, it adds the key to
  the stored dismissals, or posts it to the server, and removes the bar. The button is a real `<button>` with an
  accessible name, reachable with the keyboard; after closing, the focus moves to the main content rather than being
  lost.
- **Contrast**: each level's colours meet a contrast of 4.5:1 for the text and 3:1 for the button's outline.
- **Layout**: the bar reserves its height in the flow of the page, at the top, instead of covering the content, and
  appears without shifting what the visitor is reading. On a page cached without the bar, keep its space empty with
  a minimum height while the fragment loads.
- **Motion**: no scrolling text or carousel; an animation on closing respects `prefers-reduced-motion`.
