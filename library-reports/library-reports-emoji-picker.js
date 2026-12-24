document.addEventListener("DOMContentLoaded", () => {
    const dialog = document.getElementById('lr-emoji-dialog');
    const status = document.getElementById('lr-emoji-status');
    const container = document.getElementById('lr-emoji-picker');

    const pickerUrl = new URL(dialog.dataset.pickerUrl, document.baseURI);
    const fontSetup = loadEmojiFont();
    let pickerLoad;
    let insertEmoji;

    dialog.addEventListener('library-reports-open-emoji', (event) => openPicker(event.detail));
    for (const description of document.querySelectorAll('textarea.lr-description-editor')) {
        const id = description.id;
        window.QTags?.addButton('library_reports_emoji', '🖐️ Emoji', () => openPicker(id), '', '', 'Вставить эмоджи', 0, id);
    }

    async function loadEmojiFont() {
        if (!dialog.dataset.emojiFont) return;

        try {
            const localFont = new FontFace('LR Native Emoji', 'local("Apple Color Emoji")');
            await localFont.load();
            return;
        } catch {
            // Системный шрифт недоступен. Подключаем веб-версию для редакторов и панели.
        }

        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = dialog.dataset.emojiFont;
        document.head.append(link);
        dialog.dataset.emojiVersion = '17';
        dialog.dispatchEvent(new Event('library-reports-emoji-font-ready'));
    }

    function openPicker(id) {
        const description = document.getElementById(id);
        const editor = window.tinyMCE?.get(id);
        if (editor && !editor.isHidden()) {
            const bookmark = editor.selection.getBookmark(2, true);
            insertEmoji = (emoji) => {
                editor.focus();
                editor.selection.moveToBookmark(bookmark);
                editor.insertContent(emoji);
            };
        } else {
            const { selectionStart, selectionEnd } = description;
            insertEmoji = (emoji) => {
                description.setRangeText(emoji, selectionStart, selectionEnd, 'end');
                description.focus();
                description.dispatchEvent(new Event('input', { bubbles: true }));
            };
        }

        dialog.showModal();
        if (pickerLoad) {
            return;
        }

        status.textContent = 'Загрузка эмоджи…';
        pickerLoad = Promise.all([
            import(pickerUrl.href),
            import(new URL('i18n/ru_RU.js', pickerUrl).href),
            fontSetup
        ]).then(([, { default: translation }]) => {
            const picker = document.createElement('emoji-picker');
            picker.classList.add('light');
            picker.locale = 'ru';
            if (dialog.dataset.emojiVersion) {
                picker.emojiVersion = Number(dialog.dataset.emojiVersion);
            }
            picker.i18n = translation;
            picker.dataSource = new URL('ru.json', pickerUrl).href;
            picker.addEventListener('emoji-click', ({ detail }) => {
                if (dialog.open && detail.unicode) {
                    dialog.close();
                    insertEmoji(detail.unicode);
                }
            });
            container.appendChild(picker);
            status.hidden = true;
        }).catch(() => {
            status.textContent = 'Не удалось загрузить эмоджи. Закройте окно и попробуйте ещё раз.';
            pickerLoad = null;
        });
    }
});
