/**
 * Catalog > Import: sends a file in pieces, shows its columns, and goes on with an import step by step
 */
(function() {
    'use strict';

    function $(selector, within) {
        return (within || document).querySelector(selector);
    }

    function all(selector, within) {
        return Array.from((within || document).querySelectorAll(selector));
    }

    function wait(seconds) {
        return new Promise(function(resolve) {
            setTimeout(resolve, seconds * 1000);
        });
    }

    /**
     * Ask the shop. A lost connection is tried again, an answer that says no is not.
     */
    async function send(url, values, tries) {
        for (let turn = 1; ; turn++) {
            try {
                const body = new FormData();

                Object.keys(values || {}).forEach(function(key) {
                    if (values[key] instanceof Blob) {
                        body.append(key, values[key], 'piece');
                    } else {
                        body.append(key, values[key]);
                    }
                });

                const answer = await fetch(url, {method: 'POST', body: body, credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}});

                if (!answer.ok) {
                    throw new Error(answer.status);
                }

                return await answer.json();
            } catch (error) {
                if (turn >= (tries || 1)) {
                    throw error;
                }

                await wait(Math.min(20, turn * 2));
            }
        }
    }

    function show(message) {
        const box = $('#import-error');

        // Some answers have a link to the other import in them
        box.innerHTML = message;
        box.hidden = !message;

        if (message) {
            box.scrollIntoView({block: 'nearest'});
        }
    }

    function part(bar, percent) {
        bar.setAttribute('aria-valuenow', Math.round(percent));
        bar.firstElementChild.style.width = percent + '%';
    }

    function element(name, attributes, children) {
        const node = document.createElement(name);

        Object.keys(attributes || {}).forEach(function(key) {
            if (key == 'text') {
                node.textContent = attributes[key];
            } else if (attributes[key] !== null && attributes[key] !== false) {
                node.setAttribute(key, attributes[key] === true ? '' : attributes[key]);
            }
        });

        (children || []).forEach(function(child) {
            if (child) {
                node.append(child);
            }
        });

        return node;
    }

    /*
     * The list of imports, with a place for a new file
     */
    function list(data) {
        const drop = $('#import-drop');
        const input = $('#input-file');

        all('form[data-ask]').forEach(function(form) {
            form.addEventListener('submit', async function(event) {
                event.preventDefault();

                if (!confirm(form.dataset.ask)) {
                    return;
                }

                try {
                    const json = await send(form.action, Object.fromEntries(new FormData(form)));

                    if (json.error) {
                        show(json.error);
                    } else {
                        location.reload();
                    }
                } catch (error) {
                    show(data.texts.send);
                }
            });
        });

        // The shop fetches a file: that can take a while
        all('[data-fetch]').forEach(function(button) {
            button.addEventListener('click', async function() {
                const words = Array.from(button.childNodes);

                show('');
                button.disabled = true;
                button.textContent = data.texts.fetching;

                try {
                    const json = await send(data.fetch, {import_schedule_id: button.dataset.fetch});

                    if (json.redirect) {
                        location = json.redirect;

                        return;
                    }

                    show(json.error);
                } catch (error) {
                    show(data.texts.send);
                }

                button.replaceChildren.apply(button, words);
                button.disabled = false;
            });
        });

        if (!drop) {
            return;
        }

        async function upload(file) {
            const sending = $('#import-sending');
            const bar = $('.progress', sending);

            show('');

            if (!file.size || file.size > data.most) {
                show(file.size ? data.texts.large : data.texts.empty);

                return;
            }

            drop.hidden = true;
            sending.hidden = false;
            $('p', sending).textContent = data.texts.uploading + ': ' + file.name;
            part(bar, 0);

            try {
                let json = await send(data.start, {name: file.name}, 3);
                const id = json.product_batch_id;
                let offset = 0;

                while (!json.error && !json.redirect) {
                    json = await send(data.upload, {product_batch_id: id, offset: offset, total: file.size, file: file.slice(offset, offset + data.piece)}, 6);
                    offset = json.size || 0;
                    part(bar, 100 * offset / file.size);
                }

                if (json.redirect) {
                    location = json.redirect;

                    return;
                }

                show(json.error);
            } catch (error) {
                show(data.texts.send);
            }

            input.value = '';
            sending.hidden = true;
            drop.hidden = false;
        }

        input.addEventListener('change', function() {
            if (input.files.length) {
                upload(input.files[0]);
            }
        });

        ['dragenter', 'dragover'].forEach(function(name) {
            drop.addEventListener(name, function(event) {
                event.preventDefault();
                drop.classList.add('is-over');
            });
        });

        ['dragleave', 'drop'].forEach(function(name) {
            drop.addEventListener(name, function(event) {
                event.preventDefault();

                if (name == 'drop' || !drop.contains(event.relatedTarget)) {
                    drop.classList.remove('is-over');
                }
            });
        });

        drop.addEventListener('drop', function(event) {
            if (event.dataTransfer.files.length) {
                upload(event.dataTransfer.files[0]);
            }
        });
    }

    /*
     * An import that is working: ask it to go on until it is ready
     */
    async function work(data) {
        const bar = $('#import-work .progress');
        const phase = $('#import-phase');
        const button = $('#button-go-on');

        // Who may only look sees how far it was
        if (!button) {
            return;
        }

        button.hidden = true;

        try {
            for (;;) {
                const json = await send(data.urls.step, {}, 8);

                if (json.error) {
                    show(json.error);
                    button.hidden = false;

                    return;
                }

                if (!json.busy) {
                    location = data.urls.form;

                    return;
                }

                part(bar, json.part);

                // Read out only when it is something else
                if (phase.textContent != json.text) {
                    phase.textContent = json.text;
                }

                await wait(0.05);
            }
        } catch (error) {
            show(data.texts.send);
            button.hidden = false;
        }
    }

    /*
     * Columns and rules
     */
    function columns(data) {
        const form = $('#form-import');
        const texts = data.texts;
        const fields = {};
        const several = Object.keys(data.languages || {}).length > 1;
        let number = 0;

        (data.groups || []).forEach(function(group) {
            group.fields.forEach(function(field) {
                fields[key(field)] = field;
            });
        });

        // Codes such as SKU are one field with the name of the code
        function key(column) {
            return column.field + (column.field == 'code' ? '|' + column.arg : '');
        }

        // Hundreds of columns have the same choices: they are made once
        function choices(fixed) {
            const select = element('select', {'class': 'form-select', 'data-field': true}, [element('option', {value: '', text: fixed ? '' : texts.none})]);

            data.groups.forEach(function(group) {
                const options = group.fields.filter(function(field) {
                    return !fixed || ['id', 'model', 'code', 'variant', 'main'].indexOf(field.field) < 0;
                }).map(function(field) {
                    return element('option', {value: key(field), text: field.name});
                });

                if (options.length) {
                    select.append(element('optgroup', {label: group.name}, options));
                }
            });

            return select;
        }

        const patterns = data.groups ? [choices(false), choices(true)] : [];

        /**
         * What a column or a fixed value is: the field, and its language or attribute where it has one
         */
        function chooser(column, name, fixed) {
            const select = patterns[fixed ? 1 : 0].cloneNode(true);
            const extra = element('div', {'class': 'fc-import-extra'});

            select.setAttribute('aria-label', name + ': ' + texts.field);
            select.value = column ? key(column) : '';

            if (column && select.selectedIndex < 0) {
                select.value = '';
            }

            function more() {
                const field = fields[select.value];
                const nodes = [];

                if (field && field.language && several) {
                    const language = element('select', {'class': 'form-select', 'data-language': true, 'aria-label': name + ': ' + texts.language}, Object.keys(data.languages).map(function(code) {
                        return element('option', {value: code, text: data.languages[code]});
                    }));

                    language.value = column && column.language ? column.language : data.language;
                    nodes.push(language);
                }

                if (field && field.more) {
                    nodes.push(element('input', {'type': 'text', 'class': 'form-control', 'data-arg': true, list: 'import-attributes', value: column && column.field == field.field ? column.arg : '', placeholder: texts.attribute_help, 'aria-label': name + ': ' + texts.attribute}));
                }

                extra.replaceChildren.apply(extra, nodes);
                extra.hidden = !nodes.length;
            }

            select.addEventListener('change', more);
            more();

            return element('div', {'class': 'fc-import-field'}, [select, extra]);
        }

        function read(row) {
            const field = fields[$('[data-field]', row).value];

            if (!field) {
                return null;
            }

            const language = $('[data-language]', row);
            const arg = $('[data-arg]', row);
            const when = $('[data-when]', row);

            return {field: field.field, arg: arg ? arg.value : field.arg, language: language ? language.value : '', when: when && !when.disabled ? when.value : ''};
        }

        function column(entry) {
            const name = entry.name || entry.letters;
            const when = element('select', {'class': 'form-select', 'data-when': true, 'aria-label': name + ': ' + texts.when}, [element('option', {value: '', text: texts.always}), element('option', {value: 'new', text: texts['new']})]);
            const row = element('li', {'data-place': entry.place}, [
                element('div', {'class': 'fc-import-name'}, [
                    element('strong', {text: name}),
                    entry.name ? element('span', {'class': 'text-muted', text: ' ' + entry.letters}) : null,
                    element('p', {text: entry.sample.length ? entry.sample.join(' · ') : texts.empty})
                ]),
                chooser(entry.column, name, false),
                element('div', {'class': 'fc-import-when'}, [when])
            ]);

            function state() {
                const field = fields[$('[data-field]', row).value];

                // A column that finds the product counts for all
                when.disabled = !field || ['id', 'main', 'variant'].indexOf(field.field) >= 0;
                when.parentNode.hidden = when.disabled;
                row.classList.toggle('is-used', !!field);
            }

            when.value = entry.column ? entry.column.when : '';
            row.addEventListener('change', function() {
                state();
                match();
            });
            state();

            return row;
        }

        function fixed(entry) {
            const name = texts.value + ' ' + (++number);
            const button = element('button', {type: 'button', 'class': 'btn btn-light', 'aria-label': texts.remove + ': ' + name}, [element('i', {'class': 'fa-regular fa-trash-can', 'aria-hidden': 'true'})]);
            const row = element('li', {'class': 'is-fixed'}, [
                chooser(entry, name, true),
                element('input', {type: 'text', 'class': 'form-control', 'data-value': true, value: entry ? entry.value : '', placeholder: texts.value, 'aria-label': name}),
                button
            ]);

            button.addEventListener('click', function() {
                const next = row.nextElementSibling || row.previousElementSibling;

                row.remove();
                (next ? $('button', next) : $('#button-fixed')).focus();
            });

            return row;
        }

        /**
         * Products can be found by the columns that say which one it is
         */
        function match() {
            const select = $('#input-match');
            const have = select.options.length ? select.value : data.match;
            const used = all('#import-columns > li').map(read).filter(function(column) {
                return column && ['id', 'model', 'code'].indexOf(column.field) >= 0;
            });
            const options = [element('option', {value: '', text: ''})];

            used.forEach(function(column) {
                options.push(element('option', {value: column.field == 'code' ? column.arg : column.field, text: fields[key(column)].name}));
            });

            select.replaceChildren.apply(select, options);
            select.value = have;

            if (select.selectedIndex < 0) {
                select.value = '';
            }

            if (select.value === '' && used.length == 1) {
                select.selectedIndex = 1;
            }
        }

        function setting() {
            const values = {columns: {}, fixed: [], rules: {match: $('#input-match').value, brands: [], categories: []}};

            all('#import-columns > li').forEach(function(row) {
                const entry = read(row);

                if (entry) {
                    values.columns[row.dataset.place] = entry;
                }
            });

            all('#import-fixed > li').forEach(function(row) {
                const entry = read(row);

                if (entry) {
                    entry.value = $('[data-value]', row).value;
                    values.fixed.push(entry);
                }
            });

            all('[data-rule]').forEach(function(input) {
                values.rules[input.dataset.rule] = input.value;
            });

            all('[data-list]:checked').forEach(function(input) {
                values.rules[input.dataset.list].push(input.value);
            });

            return values;
        }

        async function post(url, values, button) {
            show('');
            button.disabled = true;

            try {
                const json = await send(url, values, 2);

                if (json.redirect) {
                    location = json.redirect;

                    return json;
                }

                show(json.error || '');
                button.disabled = false;

                return json;
            } catch (error) {
                show(texts.send);
                button.disabled = false;

                return {};
            }
        }

        function open(name, focus) {
            all('[data-panel]').forEach(function(panel) {
                panel.hidden = panel.dataset.panel != name;
            });

            all('.fc-steps li').forEach(function(step) {
                step.toggleAttribute('aria-current', false);

                if (step.dataset.step == name) {
                    step.setAttribute('aria-current', 'step');
                }
            });

            if (focus) {
                const heading = $('[data-panel="' + name + '"] h2');

                window.scrollTo(0, 0);
                heading.setAttribute('tabindex', '-1');
                heading.focus({preventScroll: true});
            }
        }

        if ($('#button-again')) {
            $('#button-again').addEventListener('click', function() {
                const reading = {};
                const values = {reading: reading};

                all('[data-reading]').forEach(function(select) {
                    reading[select.dataset.reading] = select.value;
                });

                if ($('[data-header]')) {
                    values.header = $('[data-header]').value;
                }

                post(data.urls.save, {setting: JSON.stringify(values)}, this);
            });
        }

        form.addEventListener('submit', function(event) {
            event.preventDefault();
        });

        if (!data.columns) {
            return;
        }

        $('#import-columns').append.apply($('#import-columns'), data.columns.map(column));
        $('#import-fixed').append.apply($('#import-fixed'), data.fixed.map(fixed));
        match();

        $('#button-fixed').addEventListener('click', function() {
            const row = fixed(null);

            $('#import-fixed').append(row);
            $('[data-field]', row).focus();
        });

        all('[data-open]').forEach(function(button) {
            button.addEventListener('click', function() {
                open(button.dataset.open, true);
            });
        });

        // Where products that are not in the file are changed
        function rest() {
            $('#import-rest').hidden = $('#rule-rest').value == 'nothing';
        }

        $('#rule-rest').addEventListener('change', rest);
        rest();

        all('[data-narrow]').forEach(function(input) {
            input.addEventListener('input', function() {
                const text = input.value.trim().toLocaleLowerCase();

                all('.form-check', input.parentNode).forEach(function(label) {
                    label.hidden = text !== '' && label.textContent.toLocaleLowerCase().indexOf(text) < 0;
                });
            });
        });

        if ($('#button-preview')) {
            $('#button-preview').addEventListener('click', function() {
                post(data.urls.save, {setting: JSON.stringify(Object.assign(setting(), {preview: 1}))}, this);
            });

            $('#button-keep').addEventListener('click', async function() {
                $('#import-kept').textContent = '';

                const json = await post(data.urls.keep, {name: $('#input-name').value, setting: JSON.stringify(setting())}, this);

                $('#import-kept').textContent = json.success || '';
            });
        }

        if ($('#button-use')) {
            $('#button-use').addEventListener('click', function() {
                post(data.urls.use, {import_profile_id: $('#input-profile').value}, this);
            });
        }
    }

    /*
     * An automatic import
     */
    function auto(data) {
        const form = $('#form-auto');
        const cycle = $('#auto-cycle');

        function value(input) {
            return input.type == 'checkbox' ? (input.checked ? 1 : 0) : input.value;
        }

        function when() {
            all('[data-cycle]').forEach(function(part) {
                part.hidden = part.dataset.cycle != cycle.value;
            });
        }

        cycle.addEventListener('change', when);
        when();

        form.addEventListener('submit', async function(event) {
            const button = $('button[type="submit"]', form);
            const values = {setting: {limits: {}, days: []}};

            event.preventDefault();

            all('[data-auto]', form).forEach(function(input) {
                values[input.dataset.auto] = value(input);
            });

            all('[data-setting]', form).forEach(function(input) {
                values.setting[input.dataset.setting] = value(input);
            });

            all('[data-limit]', form).forEach(function(input) {
                values.setting.limits[input.dataset.limit] = value(input);
            });

            all('[data-day]:checked', form).forEach(function(input) {
                values.setting.days.push(input.value);
            });

            // Left empty: the one that is saved stays
            if ($('#auto-password').value !== '') {
                values.password = $('#auto-password').value;
            }

            show('');
            button.disabled = true;

            all('.is-invalid', form).forEach(function(input) {
                input.classList.remove('is-invalid');
                input.removeAttribute('aria-invalid');
            });

            try {
                const json = await send(data.urls.save, {auto: JSON.stringify(values)}, 2);

                if (json.redirect) {
                    location = json.redirect;

                    return;
                }

                Object.keys(json.errors || {}).forEach(function(name, i) {
                    const input = $('#auto-' + name);

                    input.classList.add('is-invalid');
                    input.setAttribute('aria-invalid', 'true');
                    $('#error-auto-' + name).textContent = json.errors[name];

                    if (!i) {
                        input.focus();
                    }
                });

                show(json.error || '');
            } catch (error) {
                show(data.texts.send);
            }

            button.disabled = false;
        });
    }

    /*
     * Preview and result
     */
    function result(data) {
        const rows = $('#import-rows');
        let last = 0;

        async function load(url, focus) {
            const turn = ++last;

            rows.setAttribute('aria-busy', 'true');
            show('');

            try {
                const answer = await fetch(url, {credentials: 'same-origin'});
                const text = await answer.text();

                // Somebody chose something else in the meantime
                if (turn != last) {
                    return;
                }

                // The page to log in
                if (text.indexOf('<html') >= 0) {
                    location.reload();

                    return;
                }

                if (!answer.ok) {
                    throw new Error(answer.status);
                }

                rows.innerHTML = text;

                // The link that was clicked is gone
                if (focus) {
                    rows.setAttribute('tabindex', '-1');
                    rows.focus({preventScroll: true});
                }
            } catch (error) {
                if (turn == last) {
                    rows.replaceChildren();
                    show(data.texts.send);
                }
            } finally {
                if (turn == last) {
                    rows.removeAttribute('aria-busy');
                }
            }
        }

        all('#import-tabs button').forEach(function(button) {
            button.addEventListener('click', function() {
                all('#import-tabs button').forEach(function(other) {
                    other.classList.toggle('active', other === button);
                    other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                });

                all('[data-help]').forEach(function(text) {
                    text.hidden = text.dataset.help != button.dataset.result;
                });

                load(rows.dataset.url + '&result=' + button.dataset.result);
            });
        });

        rows.addEventListener('click', function(event) {
            const link = event.target.closest('.pagination a');

            if (link) {
                event.preventDefault();
                load(link.href, true);
                rows.scrollIntoView({block: 'start'});
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const block = $('#import-data');

        if (!block) {
            return;
        }

        const data = JSON.parse(block.textContent);

        if ($('#fc-imports')) {
            list(data);

            return;
        }

        all('[data-send]').forEach(function(button) {
            button.addEventListener('click', async function() {
                if (button.dataset.ask && !confirm(data.texts[button.dataset.ask])) {
                    return;
                }

                button.disabled = true;

                try {
                    const json = await send(data.urls[button.dataset.send], {}, 3);

                    if (json.redirect) {
                        location = json.redirect;

                        return;
                    }

                    show(json.error);
                } catch (error) {
                    show(data.texts.send);
                }

                button.disabled = false;
            });
        });

        if (data.busy) {
            work(data);

            if ($('#button-go-on')) {
                $('#button-go-on').addEventListener('click', function() {
                    show('');
                    work(data);
                });
            }
        }

        if ($('#form-import')) {
            columns(data);
        }

        if ($('#form-auto')) {
            auto(data);
        }

        if ($('#import-rows')) {
            result(data);
        }
    });
})();
