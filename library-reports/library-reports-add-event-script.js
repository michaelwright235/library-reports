document.addEventListener("DOMContentLoaded", () => {
    const mainImageBtn = document.querySelector("input#mainImageBtn");
    const mainImageId = document.querySelector("input#mainImageId");
    const mainImagePreview = document.querySelector("div#mainImagePreview");
    const restImagesBtn = document.querySelector("input#restImagesBtn");
    const restImagesIds = document.querySelector("input#restImagesIds");
    const restImagesPreview = document.querySelector("div#restImagesPreview");
    const addEventBtn = document.querySelector("#addEventBtn");
    const form = document.getElementById("library-reports-add-event-form");
    const eventDate = document.getElementById("datepicker");
    const eventTime = document.getElementById("eventTime");
    const scheduleStatus = document.getElementById("lr-schedule-status");
    const messengerDescriptionToggle = document.getElementById("useMessengerDescription");
    const messengerDescriptionContainer = document.getElementById("lr-messenger-description-editor");
    const publicationFooterToggle = document.getElementById("includePublicationFooter");
    const publicationFooter = document.getElementById("lr-publication-footer-editor");
    const descriptionEditors = ["eventDescription", "messengerDescription", "publicationFooter"];
    let messengerVisualEditorStarted = false;

    jQuery(eventDate).datepicker({ dateFormat: "yy-mm-dd", onSelect: syncScheduleStatus });
    eventTime.addEventListener("input", syncScheduleStatus);
    syncScheduleStatus();
    messengerDescriptionToggle.addEventListener("change", syncMessengerDescription);
    syncMessengerDescription();
    publicationFooterToggle.addEventListener("change", syncPublicationFooter);
    syncPublicationFooter();
    for (const checkbox of form.querySelectorAll("[data-publication]")) {
        initializePublicationCheck(checkbox);
    }

    function syncScheduleStatus() {
        const timezone = scheduleStatus.dataset.timezone;
        const offset = /^([+-])(\d{2}):(\d{2})$/.exec(timezone);
        let currentDateTime;
        if (offset) {
            const minutes = (Number(offset[2]) * 60 + Number(offset[3])) * (offset[1] === "-" ? -1 : 1);
            currentDateTime = new Date(Date.now() + minutes * 60000).toISOString().slice(0, 16);
        } else {
            const parts = new Intl.DateTimeFormat("en", {
                timeZone: timezone, year: "numeric", month: "2-digit", day: "2-digit",
                hour: "2-digit", minute: "2-digit", hourCycle: "h23"
            }).formatToParts();
            const date = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
            currentDateTime = `${date.year}-${date.month}-${date.day}T${date.hour}:${date.minute}`;
        }

        const scheduled = eventDate.value && eventTime.value
            && `${eventDate.value}T${eventTime.value}` > currentDateTime;
        addEventBtn.value = scheduled ? "Запланировать мероприятие" : "Добавить мероприятие";
        if (scheduled) {
            scheduleStatus.textContent = "Отложенная публикация. Запись на сайте и посты на выбранных площадках будут запланированы на указанное время.";
        } else if (!eventTime.value && eventDate.value > currentDateTime.slice(0, 10)) {
            scheduleStatus.textContent = "Выберите время отложенной публикации.";
        } else {
            scheduleStatus.textContent = "";
        }
    }

    function initializePublicationCheck(checkbox) {
        const status = document.getElementById(checkbox.getAttribute("aria-describedby"));
        const retryPanel = document.getElementById(checkbox.id + "-retry");
        const retryButton = retryPanel.querySelector("button");
        retryButton.addEventListener("click", () => checkPublication(true));
        checkPublication();

        async function checkPublication(retry = false) {
            retryButton.disabled = true;
            status.textContent = "Проверяем подключение…";

            const body = new FormData();
            body.set("action", form.dataset.publicationCheckAction);
            body.set("_wpnonce", form.elements._wpnonce.value);
            body.set("publication", checkbox.name);
            if (retry) {
                body.set("retry", "1");
            }

            let error = "Не удалось проверить подключение.";
            try {
                const response = await fetch(ajaxurl, { method: "POST", body });
                const result = await response.json();
                if (response.ok && result.success === true) {
                    checkbox.checked = true;
                    checkbox.disabled = false;
                    status.textContent = "";
                    retryPanel.hidden = true;
                    return;
                }
                if (typeof result.data === "string") {
                    error = result.data;
                }
            } catch {
                // Keep the connection error visible so the user can retry.
            } finally {
                retryButton.disabled = false;
            }
            status.textContent = error;
            retryPanel.hidden = false;
        }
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

    const imageLimits = document.getElementById('library-reports-add-event-form').dataset;

    function exceedsImageLimit(selection) {
        const oversized = selection.find(attachment => {
            const width = attachment.get('width');
            const height = attachment.get('height');
            return attachment.get('filesizeInBytes') > Number(imageLimits.maxImageBytes)
                || Math.max(width, height) > Number(imageLimits.maxImageSide)
                || Math.max(width, height) > Number(imageLimits.maxImageRatio) * Math.min(width, height);
        });
        if (!oversized) return false;

        alert('Проверьте файл «' + oversized.get('filename') + '». Допустимо до 5 МБ, '
            + 'до 5000 пикселей по каждой стороне и соотношение сторон до 20:1.');
        return true;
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
        if (exceedsImageLimit(selection)) return;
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
        let ids = mainImageId.value.split(',').filter(Boolean);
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
        if (exceedsImageLimit(selection)) return;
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
        let ids = restImagesIds.value.split(',').filter(Boolean);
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
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (addEventBtn.disabled) return;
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
        let result;
        try {
            const response = await fetch(ajaxurl, { method: "POST", body });
            if (response.ok) {
                result = await response.json();
            }
        } catch {
            // Сбой сети или чтения ответа оставляет результат отправки неизвестным.
        }

        const notice = result?.data?.notice ?? result?.data;
        const validResult = typeof result?.success === "boolean" && typeof notice === "string" && notice.trim() !== "";
        if (!validResult) {
            const warning = document.getElementById("lr-event-unknown-result");
            document.getElementById("lr_notifications").replaceChildren(warning.content.cloneNode(true));
        } else {
            printResult(result);
        }
        if (!validResult || !result.success) {
            addEventBtn.disabled = false;
        }
        window.scroll({ top: 0, left: 0, behavior: "smooth" });
        document.dispatchEvent(new Event("wp-updates-notice-added"));
    });

    function printResult(json) {
        document.querySelector("#lr_notifications").innerHTML = json.data?.notice ?? json.data;
        if (json.data?.publicationRetries) {
            showPublicationRetries(json.data);
        }
        if (json.data?.showMessengerDescription) {
            messengerDescriptionToggle.checked = true;
            syncMessengerDescription();
        }
    }

    function showPublicationRetries({ postId, retryNonce, publicationRetries }) {
        const container = document.getElementById("lr-publication-retries");
        container.replaceChildren();

        for (const { field, channel, error } of publicationRetries) {
            const row = document.createElement("div");
            row.className = "notice notice-warning inline";
            const status = document.createElement("p");
            status.setAttribute("role", "status");
            status.textContent = channel + " — " + error;

            const buttonRow = document.createElement("p");
            const button = document.createElement("button");
            button.type = "button";
            button.className = "button";
            button.textContent = "Попробовать ещё раз";
            button.setAttribute("aria-label", "Попробовать ещё раз — " + channel);
            buttonRow.append(button);
            row.append(status, buttonRow);
            container.append(row);

            button.addEventListener("click", async () => {
                button.disabled = true;
                status.textContent = channel + " — отправляем повторно…";
                const body = new FormData();
                body.set("action", form.dataset.publicationRetryAction);
                body.set("_wpnonce", retryNonce);
                body.set("postId", postId);
                body.set("publication", field);

                let message = "Не удалось получить результат повторной отправки.";
                try {
                    const response = await fetch(ajaxurl, { method: "POST", body });
                    const result = await response.json();
                    if (response.ok && result.success === true) {
                        status.textContent = result.data;
                        row.classList.replace("notice-warning", "notice-success");
                        buttonRow.remove();
                        return;
                    }
                    if (typeof result.data === "string") {
                        message = result.data;
                    }
                } catch {
                    // The server can report the outcome of this attempt on the next request.
                }
                status.textContent = channel + " — " + message;
                button.disabled = false;
            });
        }
    }
});
