tinymce.PluginManager.add('library_reports_emoji', function (editor) {
    const dialog = document.getElementById('lr-emoji-dialog');
    function loadFont() {
        editor.dom.loadCSS(dialog.dataset.emojiFont);
    }

    editor.on('init', () => {
        if (dialog.dataset.emojiVersion) {
            loadFont();
        } else {
            dialog.addEventListener('library-reports-emoji-font-ready', loadFont, { once: true });
        }
    });
    editor.on('remove', () => dialog.removeEventListener('library-reports-emoji-font-ready', loadFont));

    editor.addButton('library_reports_emoji', {
        text: '🖐️ Emoji',
        tooltip: 'Вставить эмоджи',
        onclick() {
            dialog.dispatchEvent(new CustomEvent('library-reports-open-emoji', {
                detail: editor.id
            }));
        }
    });
});
