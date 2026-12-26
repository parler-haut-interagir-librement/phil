import { Application } from '@hotwired/stimulus';
import Editor from '/assets/editor_controller.js';

window.stimulus = Application.start();
window.stimulus.register('phil--menu-builder-ui--editor', Editor);
document.documentElement.dataset.stimulus = 'started';
