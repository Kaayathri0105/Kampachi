document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-kc-faq-add], [data-kc-faq-remove]');
    if (!button) {
        return;
    }

    const editor = button.closest('[data-kc-faq-editor]');
    if (button.hasAttribute('data-kc-faq-remove')) {
        button.closest('[data-kc-faq-row]').remove();
        editor.querySelector('[data-kc-faq-add]').focus();
        return;
    }

    const template = editor.querySelector('[data-kc-faq-template]');
    const row = template.content.firstElementChild.cloneNode(true);
    const index = editor.dataset.nextIndex;
    row.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace('__index__', index);
    });
    editor.dataset.nextIndex = String(Number(index) + 1);
    editor.querySelector('[data-kc-faq-items]').append(row);
    row.querySelector('input').focus();
});
