document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector("#library-reports-settings-form");

    function initTable() {
        if (Object.keys(JSONdata).length != 0)
            for (const line of JSONdata) {
                addLine(line['id'], line['name'], line['rights'], line['category']);
            }
    }

    function addLine(id = '', name = '', rights = '', category = '') {
        const table = document.querySelector("#libraries_table");
        const tr = document.createElement("tr");

        const tdID = document.createElement("td");
        tdID.append(createInput('id', id));
        tr.append(tdID);

        const tdName = document.createElement("td");
        tdName.append(createInput('name', name));
        tr.append(tdName);

        const tdRights = document.createElement("td");
        const selectUsers = document.createElement("select");
        selectUsers.classList.add('rights');
        selectUsers.multiple = true;
        rights = rights.split(',');
        libraryReportsUsers.forEach((e) => {
            let opt = document.createElement("option");
            opt.value = e.id;
            opt.textContent = e.name;
            if (rights.includes(e.id)) opt.selected = true;
            selectUsers.append(opt);
        });
        tdRights.append(selectUsers);
        tr.append(tdRights);

        const tdCategory = document.createElement("td");
        const selectCategory = document.createElement("select");
        selectCategory.classList.add('category');
        libraryReportsCategories.forEach((e) => {
            let opt = document.createElement("option");
            opt.value = e.id;
            opt.textContent = e.name;
            selectCategory.append(opt);
        });
        selectCategory.value = category;

        tdCategory.append(selectCategory);
        tr.append(tdCategory);

        table.append(tr);
    }

    function createInput(name, val = '') {
        const input = document.createElement("input");
        input.type = "text";
        if (val != '') input.value = val;
        input.classList.add(name);
        return input;
    }

    function createJSON() {
        const lines = document.querySelectorAll("#libraries_table > tr");
        let libraries = [];
        for (const line of lines) {
            let params = {};
            params.id = line.querySelector(".id").value;
            if (params.id.trim() == '') continue;

            params.name = line.querySelector(".name").value;
            let rightsSelector = line.querySelector(".rights");
            let selectedRights = [];
            for (o of rightsSelector) {
                if (o.selected) selectedRights.push(o.value);
            };
            params.rights = selectedRights.join(',');

            params.category = line.querySelector(".category").value;

            libraries.push(params);
        }
        return JSON.stringify(libraries);
    }

    form.addEventListener("submit", () => {
        document.getElementById("libraries").value = createJSON();
        const footer = form.querySelector("textarea.lr-description-editor");
        const editor = window.tinyMCE?.get(footer.id);
        if (editor && !editor.isHidden()) {
            editor.save();
        }
    });

    for (const button of form.querySelectorAll("[data-publication-check]")) {
        const status = button.nextElementSibling;
        const fields = [...form.querySelectorAll(`[data-publication-setting="${button.dataset.action}"]`)];
        for (const field of fields) {
            field.addEventListener("input", () => { status.textContent = ""; });
        }
        button.addEventListener("click", () => checkConnection(button, status, fields));
    }

    async function checkConnection(button, status, fields) {
        const body = new FormData();
        body.set("action", button.dataset.action);
        body.set("_ajax_nonce", button.dataset.nonce);
        for (const field of fields) {
            body.set(field.name, field.value);
        }

        button.disabled = true;
        status.textContent = "Проверяем подключение…";
        const fallback = "Не удалось получить результат проверки. Обновите страницу и попробуйте ещё раз.";
        let message = fallback;
        try {
            const response = await fetch(ajaxurl, { method: "POST", body });
            const result = await response.json();
            if (typeof result?.data === "string") {
                message = result.data;
            }
        } catch {
            message = fallback;
        } finally {
            button.disabled = false;
            status.textContent = fields.every((field) => field.value === body.get(field.name)) ? message : "";
        }
    }

    document.getElementById('library_plus_btn').addEventListener("click", () => addLine());
    initTable();
});
