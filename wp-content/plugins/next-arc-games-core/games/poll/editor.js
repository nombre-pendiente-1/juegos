(() => {
    const doc = document.querySelector('#nag_doc');
    const fields = document.querySelector('#nag_fields');
    const preview = document.querySelector('#nag_preview');
    const item = () => ({ id: Array.from(crypto.getRandomValues(new Uint32Array(3))).join('-'), text: '' });
    const question = () => ({ ...item(), type: 'poll', options: [item(), item()] });
    let data = doc.value ? JSON.parse(doc.value) : {
        version: 1, seconds: 10, shuffleQuestions: false, shuffleOptions: false, questions: [question()]
    };
    const sync = () => { doc.value = JSON.stringify(data); };
    function add(parent, tag, text = '') {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    }
    function button(parent, title, run) {
        const b = add(parent, 'button', title);
        b.type = 'button';
        b.className = 'button';
        b.onclick = () => { run(); render(); };
    }
    function input(parent, title, obj, key, type = 'text') {
        const el = add(add(parent, 'label', title + ' '), 'input');
        el.type = type;
        const prop = type === 'checkbox' ? 'checked' : 'value';
        el[prop] = obj[key];
        if (type === 'text') el.className = 'regular-text';
        if (type === 'number') { el.min = 5; el.max = 120; }
        el.oninput = () => { obj[key] = type === 'number' ? Number(el.value) : el[prop]; sync(); };
    }
    function controls(parent, list, i) {
        if (i) button(parent, 'Subir', () => list.splice(i - 1, 0, ...list.splice(i, 1)));
        if (list.length > 1) button(parent, 'Quitar', () => list.splice(i, 1));
    }
    function render() {
        fields.replaceChildren();
        input(fields, 'Segundos', data, 'seconds', 'number');
        input(fields, ' Mezclar preguntas', data, 'shuffleQuestions', 'checkbox');
        input(fields, ' Mezclar opciones', data, 'shuffleOptions', 'checkbox');
        data.questions.forEach((q, i) => {
            add(fields, 'hr');
            const row = add(fields, 'p');
            input(row, 'Pregunta ' + (i + 1), q, 'text');
            controls(row, data.questions, i);
            const type = add(add(fields, 'label', 'Tipo '), 'select');
            type.add(new Option('Encuesta', 'poll'));
            type.add(new Option('⚡ Pregunta relámpago', 'flash'));
            type.value = q.type || 'poll';
            type.onchange = () => {
                q.type = type.value;
                if (q.type === 'poll') delete q.correctOptionId;
                render();
            };
            if (!q.options.some(o => o.id === q.correctOptionId)) delete q.correctOptionId;
            if (q.type === 'flash') add(fields, 'p', 'Marca una sola respuesta correcta.');

            button(fields, q.imageId ? 'Imagen #' + q.imageId : 'Elegir imagen', () => {
                const frame = wp.media({ library: { type: 'image' }, multiple: false });
                frame.on('select', () => {
                    q.imageId = frame.state().get('selection').first().id;
                    render();
                });
                frame.open();
            });
            if (q.imageId) button(fields, 'Quitar imagen', () => delete q.imageId);
            q.options.forEach((o, j) => {
                const line = add(fields, 'p');
                input(line, 'ABCDE'[j], o, 'text');
                if (q.type === 'flash') {
                    const radio = add(add(line, 'label', ' Correcta '), 'input');
                    radio.type = 'radio';
                    radio.name = 'nag_correct_' + i;
                    radio.value = o.id;
                    radio.checked = q.correctOptionId === o.id;
                    radio.onchange = () => { q.correctOptionId = o.id; sync(); };
                }
                controls(line, q.options, j);
            });
            if (q.options.length < 5) button(fields, '+ Opción', () => q.options.push(item()));
        });
        add(fields, 'hr');
        if (data.questions.length < 100) button(fields, '+ Pregunta', () => data.questions.push(question()));
        sync();
    }
    document.querySelector('#nag_import').onchange = async ({target}) => {
        preview.replaceChildren();
        const file = target.files[0];
        if (!file) return;
        target.value = '';
        if (file.size > 1048576) return add(preview, 'p', 'Máximo 1 MiB.');
        try {
            const body = new FormData();
            body.set('action', 'nag_preview');
            body.set('nag_nonce', document.querySelector('#nag_nonce').value);
            body.set('nag_doc', await file.text());
            const result = await (await fetch(ajaxurl, {method: 'POST', body})).json();
            if (!result.success) return add(preview, 'p', result.data || 'Importación inválida');
            add(preview, 'strong', result.data.questions.length + ' preguntas · ' + result.data.seconds + ' s');
            const list = add(preview, 'ol');
            result.data.questions.forEach(q => add(list, 'li', (q.type === 'flash' ? '⚡ ' : '') + q.text + ' — ' + q.options.map(o => o.text + (o.id === q.correctOptionId ? ' ✓' : '')).join(' / ')));
            button(preview, 'Reemplazar preguntas del editor', () => {
                data = result.data;
                preview.replaceChildren();
            });
        } catch { add(preview, 'p', 'No se pudo validar el archivo.'); }
    };
    render();
})();
