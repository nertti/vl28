(() => {
    function collectSprintContent(form, propertyId) {
        const content = form.querySelector('.sp-x-result' + propertyId);
        const editor = form.querySelector('.sp-x-editor' + propertyId);
        if (!content || !editor || !window.jQuery) {
            return content?.value;
        }

        // Sprint serializes its blocks in a jQuery submit handler and removes field names.
        const fields = Array.from(editor.querySelectorAll('[name]'), field => [field, field.name]);
        const previousValue = content.value;
        const nativeSubmitHandler = form.onsubmit;
        form.onsubmit = null;
        try {
            window.jQuery(form).triggerHandler('submit');
            return content.value;
        } finally {
            form.onsubmit = nativeSubmitHandler;
            for (const [field, name] of fields) {
                field.name = name;
            }
            content.value = previousValue;
        }
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-news-preview]');
        if (!button?.form) {
            return;
        }

        const form = button.form;
        const value = name => form.elements.namedItem(name)?.value ?? '';
        const textType = value('DETAIL_TEXT_TYPE');
        const editor = window.BXHtmlEditor?.Get?.('DETAIL_TEXT');
        const detailText = textType === 'html' && editor?.inited && editor.dom.cont.style.display !== 'none'
            ? editor.GetContent()
            : value('DETAIL_TEXT');
        const content = collectSprintContent(form, button.dataset.newsPreview);

        const preview = document.createElement('form');
        preview.method = 'post';
        preview.action = '/news/preview.php';
        preview.target = '_blank';
        preview.rel = 'noopener';
        preview.hidden = true;

        const fields = {
            sessid: value('sessid'),
            ID: value('ID'),
            NAME: value('NAME'),
            ACTIVE_FROM: value('ACTIVE_FROM'),
            DETAIL_TEXT_TYPE: textType,
            DETAIL_TEXT: detailText,
            CONTENT: content
        };
        for (const [name, fieldValue] of Object.entries(fields)) {
            if (fieldValue !== undefined) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fieldValue;
                preview.append(input);
            }
        }

        document.body.append(preview);
        preview.submit();
        preview.remove();
    });
})();
