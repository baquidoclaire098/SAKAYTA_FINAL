export default class View {

    _parentElement = null;

    // RENDER CONTENT
    render(markup) {

        if (!this._parentElement) return;

        this._parentElement.innerHTML = markup;
    }

    // RENDER ERROR MESSAGE
    renderError(message = 'Something went wrong.') {

        if (!this._parentElement) return;

        this._parentElement.textContent = message;
        this._parentElement.classList.remove('success');
        this._parentElement.classList.add('error');
        this._parentElement.hidden = false;
    }

    // RENDER LOADING STATE
    renderSpinner() {

        if (!this._parentElement) return;

        this._parentElement.innerHTML = `
            <span class="mvc-spinner" role="status">
                Loading...
            </span>
        `;

        this._parentElement.hidden = false;
    }
}
