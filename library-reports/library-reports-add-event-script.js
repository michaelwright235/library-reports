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
            scheduleStatus.textContent = "Отложенная публикация. Запись на сайте и посты в MAX и Telegram будут запланированы на указанное время. ВКонтакте проверяет RSS по своему расписанию.";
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

    const photoCount = document.getElementById("lr-photo-count");
    const photoDialog = document.getElementById("lr-photo-dialog");
    const fullImage = photoDialog.querySelector("img");
    let mainPhoto = null;
    let otherPhotos = [];

    function setupPhotoPicker(button, title, multiple, getPhotos, onSelect) {
        const frame = wp.media({ title, multiple, library: { type: "image" } });
        frame.on("open", () => {
            frame.state().get("selection").reset(getPhotos());
        });
        frame.on("select", () => {
            const selection = frame.state().get("selection");
            if (exceedsImageLimit(selection)) return;
            onSelect(selection.models.filter(photo => photo.id));
            renderPhotos();
        });
        button.addEventListener("click", () => frame.open());
    }

    setupPhotoPicker(mainImageBtn, "Выберите главную фотографию", false,
        () => mainPhoto ? [mainPhoto] : [],
        photos => {
            if (photos.length) {
                mainPhoto = photos[0];
                otherPhotos = otherPhotos.filter(photo => photo.id !== mainPhoto.id);
            }
        }
    );

    setupPhotoPicker(restImagesBtn, "Выберите остальные фотографии", "add",
        () => otherPhotos,
        photos => {
            otherPhotos = photos.filter(photo => photo.id !== mainPhoto?.id);
        }
    );

    function renderPhotos() {
        mainImageId.value = mainPhoto?.id ?? "";
        restImagesIds.value = otherPhotos.map(photo => photo.id).join(",");
        mainImageBtn.value = mainPhoto ? "Заменить фотографию" : "Выбрать изображение";
        photoCount.textContent = "Выбрано: " + otherPhotos.length;
        mainImagePreview.replaceChildren();
        if (mainPhoto) {
            mainImagePreview.append(createPhotoCard(mainPhoto, true));
        }
        restImagesPreview.replaceChildren(...otherPhotos.map(photo => createPhotoCard(photo, false)));
        restImagesPreview.classList.toggle("lr-sortable", otherPhotos.length > 1);
    }

    function createPhotoCard(photo, isMain) {
        const card = document.createElement("div");
        card.className = "lr-photo-card";
        const name = photo.get("alt") || photo.get("filename") || "Фотография №" + photo.id;
        const url = photo.get("url");
        const open = document.createElement("button");
        open.type = "button";
        open.className = "lr-photo-open";
        open.setAttribute("aria-label", "Увеличить: " + name);
        const preview = document.createElement("img");
        preview.alt = name;
        preview.src = photo.get("sizes")?.medium?.url || url;
        open.append(preview);
        open.addEventListener("click", () => {
            fullImage.alt = name;
            fullImage.src = url;
            photoDialog.showModal();
        });

        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "lr-photo-remove";
        remove.textContent = "Убрать";
        remove.setAttribute("aria-label", "Убрать: " + name);
        remove.addEventListener("click", () => {
            if (isMain) {
                mainPhoto = null;
            } else {
                otherPhotos = otherPhotos.filter(item => item.id !== photo.id);
            }
            renderPhotos();
            (isMain ? mainImageBtn : restImagesBtn).focus();
        });
        card.append(open);
        if (!isMain && otherPhotos.length > 1) {
            const handle = document.createElement("button");
            handle.type = "button";
            handle.className = "lr-photo-handle";
            handle.innerHTML = '<span class="dashicons dashicons-move" aria-hidden="true"></span>';
            handle.title = "Перетащите фото или используйте стрелки влево и вправо";
            handle.setAttribute("aria-label", "Переместить: " + name + ". " + handle.title);
            handle.addEventListener("keydown", event => {
                if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
                event.preventDefault();
                const index = otherPhotos.indexOf(photo);
                movePhoto(index, index + (event.key === "ArrowLeft" ? -1 : 1));
            });
            handle.addEventListener("pointerdown", event => startPhotoDrag(event, card));
            open.addEventListener("pointerdown", event => {
                if (event.pointerType === "mouse") startPhotoDrag(event, card);
            });
            preview.draggable = false;
            card.append(handle);
        }
        card.append(remove);
        return card;
    }

    function movePhoto(from, to) {
        if (to < 0 || to >= otherPhotos.length || from === to) return;
        const [photo] = otherPhotos.splice(from, 1);
        otherPhotos.splice(to, 0, photo);
        renderPhotos();
        restImagesPreview.children[to].querySelector(".lr-photo-handle").focus({ preventScroll: true });
        photoCount.textContent += ". Фото перемещено на позицию " + (to + 1);
    }

    function startPhotoDrag(event, card) {
        if (!event.isPrimary || event.button !== 0) return;
        const button = event.currentTarget;
        const cards = Array.from(restImagesPreview.children);
        const from = cards.indexOf(card);
        const startX = event.clientX;
        const startY = event.clientY;
        let target = null;
        let dragging = false;
        let scrollFrame;
        let x = startX;
        let y = startY;
        button.setPointerCapture(event.pointerId);

        function updateTarget() {
            target?.classList.remove("lr-photo-target");
            const hit = document.elementFromPoint(x, y)?.closest(".lr-photo-card");
            target = cards.includes(hit) ? hit : null;
            if (target !== card) target?.classList.add("lr-photo-target");
        }

        function scrollNearEdge() {
            const speed = y < 48 ? -10 : y > window.innerHeight - 48 ? 10 : 0;
            if (speed) {
                window.scrollBy(0, speed);
                updateTarget();
            }
            scrollFrame = requestAnimationFrame(scrollNearEdge);
        }

        function move(event) {
            x = event.clientX;
            y = event.clientY;
            if (!dragging && Math.hypot(x - startX, y - startY) < 6) return;
            if (!dragging) {
                dragging = true;
                card.classList.add("lr-photo-dragging");
                scrollNearEdge();
            }
            updateTarget();
        }

        function finish(event) {
            button.removeEventListener("pointermove", move);
            button.removeEventListener("lostpointercapture", finish);
            button.removeEventListener("pointerup", finish);
            if (!dragging) return;
            cancelAnimationFrame(scrollFrame);
            card.classList.remove("lr-photo-dragging");
            target?.classList.remove("lr-photo-target");
            if (event.type !== "pointerup") return;
            // Перетаскивание за превью не должно открывать увеличенный снимок.
            const preventClick = click => click.stopImmediatePropagation();
            button.addEventListener("click", preventClick, { capture: true, once: true });
            setTimeout(() => button.removeEventListener("click", preventClick, true), 0);
            movePhoto(from, cards.indexOf(target));
        }

        button.addEventListener("pointermove", move);
        button.addEventListener("pointerup", finish);
        button.addEventListener("lostpointercapture", finish);
    }

    photoDialog.addEventListener("close", () => fullImage.removeAttribute("src"));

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
