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
    const publicationFooter = document.getElementById("lr-publication-footer-editor");
    const descriptionEditors = ["eventDescription", "messengerDescription", "publicationFooter"];
    let messengerVisualEditorStarted = false;

    jQuery("#datepicker").datepicker({ dateFormat: "yy-mm-dd", maxDate: 0 });
    messengerDescriptionToggle.addEventListener("change", syncMessengerDescription);
    syncMessengerDescription();
    publicationFooterToggle.addEventListener("change", syncPublicationFooter);
    syncPublicationFooter();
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

    function syncPublicationFooter() {
        publicationFooter.hidden = !publicationFooterToggle.checked;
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
        if (!publicationFooterToggle.checked) {
            body.delete("publicationFooter");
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
