// Presentation only. The server chooses the phase, options, ranking and points.
window.nagSinFiltro = ({esc, button, link, config}) => {
    function settings(s) {
        const modes = Object.entries(config.modes).map(([key, label]) =>
            `<option value="${esc(key)}" ${s?.mode === key ? 'selected' : ''}>${esc(label)} preguntas</option>`).join('');
        return `<form id="${s ? 'again' : 'free'}">
            <label>Ronda<select name="mode">${modes}</select></label>
            <div class="times">
                <label>Responder (s)<input type="number" name="seconds" required min="5" max="180" value="${s?.seconds ?? 40}"></label>
                <label>Votar (s)<input type="number" name="voting" required min="5" max="180" value="${s?.voting ?? 20}"></label>
            </div>
            ${s ? '<label class="keep"><input type="checkbox" name="keep"> Conservar puntos y mejores respuestas</label>' : ''}
            <button class="primary">${s ? 'Volver a la sala con el grupo' : 'Crear sala →'}</button>
        </form>`;
    }
    function setup() {
        return `<h2>Sin Filtro</h2><p>3–20 jugadores · 100 puntos por voto</p>
            ${settings()}${link('Editar banco de preguntas ↗', config.bank)}`;
    }
    function answer(s) {
        if (s.role !== 'player') return '<p>Escriban la respuesta más graciosa desde el celular.</p>';
        if (s.sent) return '<p role="status">¡Respuesta enviada! Espera a que empiece la votación.</p>';
        return `<form id="write">
            <label>Tu respuesta<textarea name="text" rows="3" required placeholder="Escribe algo que nadie se espere…"></textarea></label>
            <div class="write-actions"><output>0 / 150</output><button class="primary">Enviar respuesta →</button></div>
        </form>`;
    }
    function ranking(s, final) {
        let rank = 0;
        const rows = s.ranking.map((p, i) => {
            if (!i || p.points !== s.ranking[i-1].points) rank = i + 1;
            return {...p, rank};
        });
        const podium = final ? `<div class="podium">${[1,2,3].map(place => {
            const group = rows.filter(r => r.rank === place);
            if (!group.length) return '';
            return `<div><b>${place}º</b> ${group.map(r => esc(r.alias)).join(' · ')}<small>${group[0].points} pts</small></div>`;
        }).join('')}</div>` : '';
        return `${podium}<section class="rank"><h2>Clasificación ${final ? 'final' : 'acumulada'}</h2>
            <ol>${rows.map(r => `<li><span>${r.rank}. ${esc(r.alias)}</span><b>${r.points} pts</b></li>`).join('')}</ol></section>`;
    }
    function finished(s) {
        return `<div class="center"><p class="eyebrow">Sin Filtro · ${esc(s.label)}</p>
            <h1>¡Se acabó!</h1>${ranking(s, true)}
            <h2>${s.best.length > 1 ? 'Respuestas más votadas' : 'Respuesta más votada'}</h2>
            ${s.best.map(b => `<blockquote class="punch">“${esc(b.text)}” <small>${esc(b.author)} · ${b.votes} votos</small></blockquote>`).join('') || '<p>No se registraron votos.</p>'}
            ${s.role === 'host' ? `<div class="paper"><h2>Jugar otra ronda</h2>
                <p>Si dejas la casilla sin marcar, el grupo empieza de cero.</p>${settings(s)}</div>` : ''}
            ${link('Regresar al inicio',config.home,'ghost')}</div>`;
    }
    function cards(s, closed) {
        const voting = !closed && s.role === 'player' && !s.voted;
        return `<div class="punches ${s.entries.length > 8 ? 'many' : ''}">${s.entries.map((entry, i) => {
            const selectable = voting && !entry.own;
            const tag = selectable ? 'button' : 'div';
            const details = closed ? `<small>${esc(entry.author)} · ${entry.votes} votos · +${entry.points} pts</small>
                ${entry.voters?.length ? `<small>Votaron · ${entry.voters.map(esc).join(', ')}</small>` : ''}` :
                entry.own ? '<small>Tu respuesta</small>' : '';
            return `<${tag} class="punch ${entry.winner ? 'winner' : ''} ${entry.own ? 'own' : ''}"
                ${selectable ? `type="button" data-action="vote" data-option="${esc(entry.key)}"` : ''}>
                <b>${entry.winner ? '★ ' : ''}${i + 1}</b> ${esc(entry.text)}${details}</${tag}>`;
        }).join('')}</div>`;
    }
    function stage(s) {
        if (s.state === 'finished') return finished(s);
        const closed = s.state === 'results';
        const title = `<div class="center">${closed ? '' : '<div class="counter"><b id="seconds"></b> s</div>'}
            <h1>${esc(s.prompt)}</h1>`;
        if (s.state === 'answering') {
            return title + `<p id="sf-count">${s.count} de ${s.size} respuestas</p>${answer(s)}</div>`;
        }
        if (!closed) {
            const instruction = s.voted ? '¡Voto registrado! Espera los resultados.' : 'Vota por la respuesta más graciosa';
            return title + `<p role="status">${instruction}</p>${cards(s,false)}</div>`;
        }
        const winners = s.entries.filter(e => e.winner);
        const label = s.entries.length < 2 ? 'Sin votación · Se necesitan dos respuestas' :
            !winners.length ? 'Sin votos' : winners.length > 1 ? '¡Empate!' : '¡Respuesta ganadora!';
        const controls = s.role === 'host' ? `<div class="commands">
            ${winners.length ? button(s.revealed ? 'Ocultar votantes' : 'Revelar votantes','reveal','ghost') : ''}
            ${button(s.number === s.total ? 'Ver podio →' : 'Siguiente pregunta →','next')}
        </div>` : '';
        return title + `<h2>${label}</h2>${cards(s,true)}${controls}${ranking(s,false)}</div>`;
    }
    const options = form => ({
        mode: form.get('mode'), seconds: Number(form.get('seconds')), voting: Number(form.get('voting')),
        keep: form.has('keep')
    });
    return {stage, setup, options};
};
