tinymce.PluginManager.add('library_reports_emoji', function (editor) {
    editor.addButton('library_reports_emoji', {
        text: 'Эмоджи',
        tooltip: 'Вставить эмоджи',
        onclick() {
            document.getElementById('lr-emoji-dialog').dispatchEvent(new Event('library-reports-open-emoji'));
        }
    });
});
