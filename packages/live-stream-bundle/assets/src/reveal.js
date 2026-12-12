// The steps of the facade, apart from Stimulus so that Node tests them on plain objects.

// The button is hidden in the HTML: without JavaScript, only the link to the platform shows.
export function offer(button) {
    button.hidden = false;
}

// The player leaves its inert template, which loaded nothing, and takes the facade's place.
export function reveal(element, template) {
    element.replaceChildren(template.content.cloneNode(true));
}
