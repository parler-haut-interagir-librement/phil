// What the tests need of Stimulus, which the application provides as a peer dependency: a base class. As the real one,
// it sets `context` on the controller itself: a method of that name is hidden by it, and calling it throws.
export class Controller {
    constructor(context) {
        this.context = context;
    }
}
