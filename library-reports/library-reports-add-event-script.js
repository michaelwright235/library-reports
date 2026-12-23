document.addEventListener("DOMContentLoaded", () => {
    const mainImageBtn = document.querySelector("input#mainImageBtn");
    const mainImageId = document.querySelector("input#mainImageId");
    const mainImagePreview = document.querySelector("div#mainImagePreview");
    const restImagesBtn = document.querySelector("input#restImagesBtn");
    const restImagesIds = document.querySelector("input#restImagesIds");
    const restImagesPreview = document.querySelector("div#restImagesPreview");
    const addEventBtn = document.querySelector("#addEventBtn");
    const form = document.getElementById("library-reports-add-event-form");
    const messengerDescriptionToggle = document.getElementById("useMessengerDescription");
    const messengerDescriptionContainer = document.getElementById("lr-messenger-description-editor");
    const publicationFooterToggle = document.getElementById("includePublicationFooter");
    const publicationFooter = document.getElementById("publicationFooter");
    const descriptionEditors = ["eventDescription", "messengerDescription"];
    let messengerVisualEditorStarted = false;

    jQuery("#datepicker").datepicker({ dateFormat: "yy-mm-dd", maxDate: 0 });
    initializeEmojiPicker();
    messengerDescriptionToggle.addEventListener("change", syncMessengerDescription);
    syncMessengerDescription();
    publicationFooter.disabled = !publicationFooterToggle.checked;
    publicationFooterToggle.addEventListener("change", () => {
        publicationFooter.disabled = !publicationFooterToggle.checked;
    });
    for (const checkbox of form.querySelectorAll("[data-publication]")) {
        checkPublication(checkbox);
    }

    async function checkPublication(checkbox) {
        const status = document.getElementById(checkbox.getAttribute("aria-describedby"));
        const body = new FormData();
        body.set("action", form.dataset.publicationCheckAction);
        body.set("_wpnonce", form.elements._wpnonce.value);
        body.set("publication", checkbox.name);
        try {
            const response = await fetch(ajaxurl, { method: "POST", body });
            const result = await response.json();
            if (response.ok && result.success === true) {
                checkbox.checked = true;
                checkbox.disabled = false;
                status.textContent = "";
                return;
            }
            if (typeof result.data === "string") {
                status.textContent = result.data;
                return;
            }
        } catch {
            // A failed check leaves publication disabled.
        }
        status.textContent = "Не удалось проверить подключение. Перезагрузите страницу.";
    }

    function syncMessengerDescription() {
        messengerDescriptionContainer.hidden = !messengerDescriptionToggle.checked;
        if (messengerDescriptionContainer.hidden || messengerVisualEditorStarted) {
            return;
        }

        const settings = window.tinyMCEPreInit?.mceInit?.messengerDescription;
        const wrapper = document.getElementById("wp-messengerDescription-wrap");
        if (settings && window.tinyMCE && wrapper.classList.contains("tmce-active")) {
            messengerVisualEditorStarted = true;
            if (!window.tinyMCE.get("messengerDescription")) {
                window.tinyMCE.init(settings);
            }
        }
    }

    function initializeEmojiPicker() {
        const dialog = document.getElementById('lr-emoji-dialog');
        const status = document.getElementById('lr-emoji-status');
        const container = document.getElementById('lr-emoji-picker');

        const pickerUrl = new URL(dialog.dataset.pickerUrl, document.baseURI);
        let pickerLoad;
        let insertEmoji;

        dialog.addEventListener('library-reports-open-emoji', (event) => openPicker(event.detail));
        for (const id of descriptionEditors) {
            window.QTags?.addButton('library_reports_emoji', 'Эмоджи', () => openPicker(id), '', '', 'Вставить эмоджи', 0, id);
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
                import(new URL('i18n/ru_RU.js', pickerUrl).href)
            ]).then(([, { default: translation }]) => {
                const picker = document.createElement('emoji-picker');
                picker.classList.add('light');
                picker.locale = 'ru';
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
    }

    /* Выбор главной фотографии */
    const selectMainImageFrame = wp.media({
        title: 'Выберите главную фотографию',
        multiple: false,
        library: {
            type: 'image',
        }
    });

    const selectRestImagesFrame = wp.media({
        title: 'Выберите остальные фотографии',
        library: {
            type: 'image',
        },
        multiple: 'add',
    });

    selectMainImageFrame.on('select', () => {
        let selection = selectMainImageFrame.state().get('selection');
        let gallery_ids = [];
        selection.each(function (attachment) {
            if (attachment['id'].length != 0)
                gallery_ids[gallery_ids.length] = attachment['id'];
        });
        let ids = gallery_ids.join(",");
        if (ids.length === 0) return; //if closed withput selecting an image
        mainImageId.value = ids;
        refreshImages(gallery_ids, mainImagePreview);
    });

    selectMainImageFrame.on('open', () => {
        let selection = selectMainImageFrame.state().get('selection');
        let ids = mainImageId.value.split(',');
        ids.forEach((id) => {
            let attachment = wp.media.attachment(id);
            attachment.fetch();
            selection.add(attachment ? [attachment] : []);
        });
    });

    mainImageBtn.addEventListener("click", (e) => {
        e.preventDefault();
        selectMainImageFrame.open();
    });

    /* Выбор остальных фотографий */

    selectRestImagesFrame.on('select', () => {
        let selection = selectRestImagesFrame.state().get('selection');
        let gallery_ids = [];
        selection.each(function (attachment) {
            gallery_ids[gallery_ids.length] = attachment['id'];
        });
        let ids = gallery_ids.join(",");
        if (ids.length === 0) {
            restImagesIds.value = "";
            restImagesPreview.innerHTML = "";
            return; //if closed withput selecting an image
        }
        restImagesIds.value = ids;
        refreshImages(gallery_ids, restImagesPreview);
    });

    selectRestImagesFrame.on('open', () => {
        let selection = selectRestImagesFrame.state().get('selection');
        let ids = restImagesIds.value.split(',');
        ids.forEach((id) => {
            let attachment = wp.media.attachment(id);
            attachment.fetch();
            selection.add(attachment ? [attachment] : []);
        });
    });

    restImagesBtn.addEventListener("click", (e) => {
        e.preventDefault();
        selectRestImagesFrame.open();
    });

    function refreshImages(ids, element) {
        element.innerHTML = "";
        ids.forEach((id) => {
            fetch(ajaxurl + '?' + new URLSearchParams({
                action: 'library_reports_get_image_action',
                id: id
            }))
                .then((response) => {
                    if (response.ok)
                        response.json().then(json => element.innerHTML += json.data.image);
                })
        });
    }

    // Нажатие на кнопку Добавить
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        addEventBtn.disabled = true;
        const body = new FormData(e.currentTarget);
        if (!messengerDescriptionToggle.checked) {
            body.delete("messengerDescription");
        }
        for (const id of descriptionEditors) {
            const editor = window.tinyMCE?.get(id);
            if (body.has(id) && editor && !editor.isHidden()) {
                body.set(id, editor.getContent());
            }
        }
        fetch(ajaxurl, {
            method: "POST",
            body: body
        })
            .then((response) => {
                if (response.ok)
                    response.json().then(json => printResult(json));
            })
    });

    function printResult(json) {
        document.querySelector("#lr_notifications").innerHTML = json.data?.notice ?? json.data;
        if (json.data?.showMessengerDescription) {
            messengerDescriptionToggle.checked = true;
            syncMessengerDescription();
        }
        window.scroll({
            top: 0,
            left: 0,
            behavior: 'smooth'
        });
        document.dispatchEvent(new Event("wp-updates-notice-added"));
        if (!json.success)
            addEventBtn.disabled = false;
    }
});
