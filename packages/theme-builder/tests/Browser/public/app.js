import { Application } from '@hotwired/stimulus';
import ColorInput from '/assets/color-input_controller.js';
import Preview from '/assets/preview_controller.js';

const application = Application.start();
application.register('phil--theme-builder--color-input', ColorInput);
application.register('phil--theme-builder--preview', Preview);
window.stimulus = application;
document.documentElement.dataset.stimulus = 'started';
