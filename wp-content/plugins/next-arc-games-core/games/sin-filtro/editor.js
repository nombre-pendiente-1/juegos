(() => {
    const byId = id => document.getElementById('nag-' + id);
    const doc = byId('bank');
    const rows = byId('rounds');
    const message = byId('bank-message');
    function add(round) {
        const block = document.createElement('fieldset');
        block.className = 'card';
        block.style.maxWidth = '900px';
        block.innerHTML = '<label>Título <input class="regular-text" required maxlength="60"></label>' +
            ' <button type="button" class="button">Subir ronda</button> <button type="button" class="button">Quitar ronda</button>' +
            '<p><label>Preguntas<textarea required class="large-text" rows="10"></textarea></label></p>';
        block.querySelector('input').value = round.title;
        block.querySelector('textarea').value = round.questions.join('\n');
        const [up, remove] = block.querySelectorAll('button');
        up.onclick = () => {
            if (block.previousElementSibling) rows.insertBefore(block, block.previousElementSibling);
        };
        remove.onclick = () => {
            if (confirm('¿Quitar esta ronda del editor?')) block.remove();
        };
        rows.append(block);
    }
    function prepare() {
        const rounds = [...rows.children].map(row => ({
            title: row.querySelector('input').value.trim(),
            questions: row.querySelector('textarea').value.split('\n').map(s => s.trim()).filter(Boolean)
        }));
        const questions = rounds.flatMap(r => r.questions);
        if (!rounds.length || rounds.length > 50 || rounds.some(r => !r.title || !r.questions.length || r.questions.length > 100)
            || questions.some(q => [...q].length > 300 || /<[^>]+>/.test(q))
            || new Set(questions.map(q => q.toLowerCase())).size < questions.length) {
            message.textContent = 'Revisa los títulos, rondas vacías, etiquetas y preguntas repetidas o de más de 300 caracteres.';
            message.scrollIntoView();
            return false;
        }
        doc.value = JSON.stringify({version: 1, rounds}, null, 2);
        return true;
    }
    byId('bank-form').onsubmit = prepare;
    byId('add').onclick = () => add({title:'Ronda ' + (rows.children.length + 1), questions:[]});
    byId('export').onclick = () => {
        if (!prepare()) return;
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([doc.value], {type:'application/json'}));
        a.download = 'sin-filtro-questions.json';
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    };
    byId('import').onchange = async e => {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) return;
        try {
            if (file.size > 1048576) throw Error();
            const data = JSON.parse(await file.text());
            if (data.version !== 1 || !Array.isArray(data.rounds) || !data.rounds.length || data.rounds.length > 50 ||
                data.rounds.some(r => typeof r.title !== 'string' || !Array.isArray(r.questions) ||
                    r.questions.some(q => typeof q !== 'string' || /[\r\n]/.test(q)))) throw Error();
            if (!confirm('¿Reemplazar el contenido del editor con ' + data.rounds.length + ' rondas?')) return;
            rows.replaceChildren();
            data.rounds.forEach(add);
            if (prepare()) message.textContent = 'Revisa las preguntas antes de guardar.';
        } catch { message.textContent = 'Archivo inválido. Usa el esquema de la exportación (máximo 1 MiB).'; }
    };
    JSON.parse(doc.value).rounds.forEach(add);
})();
