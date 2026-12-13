(() => {
    const api = window.NextArc;
    const config = window.nagConfig;
    const root = document.querySelector('#nag');
    if (!root) return;
    const screen = root.querySelector('#nag-screen');
    const tools = root.querySelector('#nag-tools');
    const status = root.querySelector('#nag-status');
    const esc = value => String(value).replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
    const link = (text, href, cls = 'link') => `<a class="${cls}" href="${esc(href)}">${text}</a>`;
    const button = (label, action, cls = 'primary') =>
        `<button class="${cls}" type="button" data-action="${action}">${label}</button>`;
    let dismiss;
    const notice = text => {
        clearTimeout(dismiss);
        status.textContent = text;
        if (text && text !== 'Reconectando…') dismiss = setTimeout(() => { status.textContent = ''; }, 4000);
    };
    let busy = false, last, clock;
    const free = window.nagSinFiltro({esc, button, link, config});
    function home(create = false, invite = null, setupFree = false) {
        const selecting = !invite && !create;
        root.dataset.game = setupFree ? 'sin-filtro' : 'poll';
        tools.innerHTML = create ? link('← Volver', config.home) : '<span class="tag">● &nbsp; Multijugador</span>';
        const join = `
            <h2>Únete a la partida</h2>
            <form id="join">
                ${invite ? `<strong>Sala ${invite}</strong><input type="hidden" name="code" value="${invite}">` :
                    `<label>Código de sala<input name="code" required inputmode="numeric" maxlength="6"
                    pattern="[0-9]{6}" placeholder="000000" autocomplete="off"></label>`}
                <label>Tu apodo<input name="alias" required maxlength="24" autocomplete="nickname" placeholder="¿Cómo te llamamos?"></label>
                <small>Al cierre podrán mostrarse tu apodo, tus respuestas y tus votos.</small>
                <button class="primary">Entrar a la sala <span>→</span></button>
            </form>
            ${invite ? link('Usar otro código', config.home) : ''}`;
        const games = `<div class="game-list">
            <article><span class="mark">★</span><h2>La Funa de los 28</h2>
            <p>Voten entre amigos y descubran quién se salva en las preguntas relámpago.</p>
            ${link('Crear partida →', config.host ? '#crear' : config.login, 'primary')}</article>
            <article><span class="mark">“ ”</span><h2>Sin Filtro</h2>
            <p>Escribe tu mejor ocurrencia y vota por la más graciosa. De 3 a 20 jugadores.</p>
            ${link('Crear partida →', config.host ? '#sin-filtro' : config.sfLogin, 'primary')}</article>
        </div>`;
        const host = `
            <h2>La Funa de los 28</h2>
            ${config.quizzes.length ? `<form id="create"><label>Cuestionario<select name="quiz">
                ${config.quizzes.map(q => `<option value="${q.id}">${esc(q.title)}</option>`).join('')}
            </select></label><button class="primary">Crear sala <span>→</span></button></form>` : '<p>Publica un cuestionario para comenzar.</p>'}
            ${config.host ? link('Gestionar cuestionarios ↗', config.editor) : ''}
            `;
        const resume = `<div class="or">o</div>
            <form id="resume"><label>Recupera tu sala<input name="code" inputmode="numeric" required maxlength="6" pattern="[0-9]{6}" placeholder="000000"></label>
            <button class="secondary">Volver a mi sala</button></form>`;
        screen.innerHTML = `<div class="landing ${selecting ? 'catalog' : ''}">
            <div class="poster"><h1>¿Quién se<br><em>apunta?</em></h1><div class="crew" aria-hidden="true"></div>${selecting ? games : ''}</div>
            <div class="paper">${create && config.host ? (setupFree ? free.setup() : host) + resume : join}</div>
        </div>`;
    }
    function enter(code, role) {
        if (role === 'player') {
            location.hash = role + '/' + code;
            return;
        }
        // Keep the audio element unlocked by the form submission alive.
        history.pushState(null, '', '#host/' + code);
        tools.replaceChildren();
        screen.innerHTML = '<p>Entrando a la sala…</p>';
        route();
    }
    function route() {
        const invite = location.hash.match(/^#unirse\/([0-9]{6})$/);
        if (invite) return home(false, invite[1]);
        const [, role, code] = location.hash.match(/^#(host|player)\/(\d{6})$/) || [];
        if (!role) {
            const sf = location.hash === '#sin-filtro';
            if (sf && !config.host) {
                screen.innerHTML = link('Iniciar sesión para crear una partida', config.sfLogin, 'primary');
                return;
            }
            return home(sf || location.hash === '#crear', null, sf);
        }
        if (role === 'host' && !config.host) {
            screen.innerHTML = link('Iniciar sesión', config.login, 'primary');
            return;
        }
        root.dataset.role = role;
        api.connect(code, role);
    }
    window.addEventListener('hashchange', () => location.reload());
    async function run(fn) {
        if (busy) return;
        busy = true;
        notice('');
        root.setAttribute('aria-busy', 'true');
        try { await fn(); }
        catch (e) { notice(e.status ? e.message : 'No se pudo conectar. Vuelve a intentarlo.'); }
        finally { busy = false; root.removeAttribute('aria-busy'); }
    }
    screen.addEventListener('input', e => {
        if (!e.target.matches('#write textarea')) return;
        const length = [...e.target.value].length;
        e.target.form.querySelector('output').textContent = length + ' / 150';
        e.target.setCustomValidity(length > 150 ? 'Máximo 150 caracteres.' : '');
    });
    screen.addEventListener('submit', e => {
        e.preventDefault();
        const form = new FormData(e.target);
        run(async () => {
            const code = form.get('code');
            if (['free', 'create', 'resume'].includes(e.target.id)) {
                window.dispatchEvent(new Event('nag:host-entry'));
                try {
                    const room = e.target.id === 'resume' ? {code} : e.target.id === 'free'
                        ? await api.createFree(free.options(form))
                        : await api.create(Number(form.get('quiz')));
                    return enter(room.code, 'host');
                } catch (error) {
                    window.dispatchEvent(new Event('nag:entry-failed'));
                    throw error;
                }
            }
            if (e.target.id === 'again') return api.command('restart', undefined, undefined, free.options(form));
            if (e.target.id === 'write') {
                const text = form.get('text').trim().replace(/[\r\n]+/g, ' ');
                if (!text) return notice('Escribe una respuesta antes de enviar.');
                await api.command('answer', undefined, undefined, {text});
                e.target.querySelector('textarea')?.blur();
                return;
            }
            await api.join(code, form.get('alias'));
            enter(code, 'player');
        });
    });
    root.addEventListener('click', e => {
        const target = e.target.closest('[data-action]');
        if (!target || busy) return;
        const action = target.dataset.action;
        if (action === 'fullscreen') return run(async () => {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await root.requestFullscreen();
        });
        if (action === 'invite') return run(async () => {
            const field = root.querySelector('#nag-invite');
            try {
                await navigator.clipboard.writeText(field.value);
                notice('Invitación copiada.');
            } catch {
                field.select();
                notice('Enlace seleccionado. Usa la opción Copiar del navegador.');
            }
        });
        if (action === 'finish' && !confirm('¿Terminar la partida y ver el resumen?')) return;
        run(async () => {
            const visible = action === 'reveal' ? !(last.revealed ?? last.questions?.[0].options[0].names) : undefined;
            await api.command(action, target.dataset.option, visible);
            if (action === 'vote') notice('¡Voto recibido!');
        });
    });
    const fullLabel = () => document.fullscreenElement ? 'Salir de pantalla completa' : 'Pantalla completa';
    document.addEventListener('fullscreenchange', () => {
        const control = tools.querySelector('[data-action="fullscreen"]');
        if (control) control.textContent = fullLabel();
    });
    function lobby(s) {
        const url = config.home + '#unirse/' + s.code;
        const names = s.players.map(n => `<li class="${s.online.includes(n) ? '' : 'offline'}">${esc(n)}${s.online.includes(n) ? '' : ' · ausente'}</li>`).join('');
        return `<div class="center">
            <p class="eyebrow">${esc(s.title)}</p>
            <h1>${s.game === 'sin-filtro' ? esc(s.label) + ' preguntas' : 'Sala de espera'}</h1>
            ${s.game === 'sin-filtro' ? `<p>Responder · ${s.seconds} s &nbsp; Votar · ${s.voting} s</p>` : ''}
            <p>Entra en <strong>${esc(new URL(config.home).host)}</strong> con el código</p>
            <div class="invite-row">
            <strong class="code">${s.code.slice(0,3)} ${s.code.slice(3)}</strong>
            ${s.role === 'host' ? window.nagQr(url) : ''}
            </div>
            ${s.role === 'host' ? `<div class="invitation">
                <input readonly id="nag-invite" aria-label="Enlace de invitación" value="${esc(url)}">
                ${button('Copiar invitación','invite','ghost')}
            </div>` : ''}
            <h2>${s.online.length} en línea · ${s.size}/20 plazas</h2>
            <ul class="people">${names || '<li>Esperando al primer jugador…</li>'}</ul>
            ${s.role === 'host' && s.game === 'sin-filtro' && s.size < 3 ?
                '<button class="primary" disabled>Esperando a 3 jugadores</button>' :
                s.role === 'host' && names ? button('Empezar partida →', 'start') : ''}
            ${s.role === 'player' ? '<p>Todo listo. Espera a que empiece la partida.</p>' : ''}
        </div>`;
    }
    function option(o, i, canVote, mine, results) {
        const tag = canVote ? 'button' : 'div';
        const attrs = canVote ? `data-action="vote" data-option="${esc(o.id)}"` : '';
        const info = results ? `<b>${o.votes} · ${o.percent}%</b>
            <div class="track"><div style="width:${o.percent}%"></div></div>
            ${o.names?.length ? `<small>${o.names.map(esc).join(' · ')}</small>` : ''}` : '';
        return `<${tag} class="choice c${i} ${mine === o.id ? 'picked' : ''}" ${attrs}>
            <span class="letter">${'ABCDE'[i]}</span><span aria-hidden="true" class="shape">${'▲◆●■★'[i]}</span>
            <strong>${esc(o.text)}${mine === o.id ? ' ✓' : ''}${o.winner ? ' ★' : ''}</strong>
            ${info}</${tag}>`;
    }
    const flashBadge = '<strong class="flash-tag">⚡ Pregunta relámpago</strong>';
    function flashResult(q) {
        const correct = q.options.find(o => o.id === q.correctOptionId);
        const feedback = {right: '¡Acertaste!', wrong: 'Fallaste', absent: 'No respondiste'};
        const labels = {right: 'Se salvaron', wrong: 'Les toca reto', absent: 'Sin respuesta'};
        return `${q.outcome ? `<h2 role="status">${feedback[q.outcome]}</h2>` : ''}
            <p class="correct">Respuesta correcta · ${esc(correct.text)}</p>
            ${q.groups ? `<div class="groups">${Object.entries(labels).map(([key, label]) =>
                `<section class="${key}"><h3>${label} (${q.groups[key].length})</h3>
                <p>${q.groups[key].map(esc).join(' · ') || 'Nadie'}</p></section>`).join('')}</div>` : ''}`;
    }
    function pollResult(q) {
        const winners = q.options.filter(o => o.winner);
        const text = winners.length > 1 ? 'Empate' : winners.length ? 'Más votada' : 'Sin votos';
        return `<p><strong>${text}${winners.length ? ' · ' + winners.map(o => esc(o.text)).join(' / ') : ''}</strong></p>
            <div class="answers results">${q.options.map((o,i) => option(o,i,false,q.mine,true)).join('')}</div>`;
    }
    function results(q, s, summary) {
        const flash = q.type === 'flash';
        return `<article class="result">${flash ? flashBadge : ''}<h2>${esc(q.text)}</h2>
            <p>${q.count} de ${s.size} respuestas · ${s.size - q.count} sin responder</p>
            ${flash ? flashResult(q) : pollResult(q)}
            ${!summary && s.role === 'host' ? `<div class="commands">
                ${flash || !q.count ? '' : button(q.options[0].names ? 'Ocultar nombres' : 'Revelar votos', 'reveal', 'ghost')}
                ${button(s.number === s.total ? 'Ver resumen →' : 'Siguiente pregunta →', 'next')}
            </div>` : ''}</article>`;
    }
    function playing(q,s) {
        const canVote = s.role === 'player' && q.mine === null;
        return `<div class="center"><div class="counter"><b id="seconds"></b> s</div>
            ${q.type === 'flash' ? flashBadge : ''}
            <h1>${esc(q.text)}</h1>
            ${q.image ? `<img class="question-image" src="${esc(q.image)}" alt="${esc(q.alt)}">` : ''}
            <p>${q.mine !== null ? 'Tu voto está registrado · ' : ''}${q.count} de ${s.size} votos</p>
            <div class="answers">${q.options.map((o,i) => option(o,i,canVote,q.mine,false)).join('')}</div>
        </div>`;
    }
    function tick() {
        const el = root.querySelector('#seconds');
        if (!el) return;
        const seconds = Math.ceil(api.remaining() / 1000);
        el.textContent = seconds;
        if (!seconds) screen.querySelectorAll('[data-action="vote"], #write button').forEach(b => b.disabled = true);
    }
    function render(s) {
        const phase = s.state;
        const change = !last || last.state !== phase || last.round_id !== s.round_id;
        root.dataset.game = s.game;
        root.dataset.phase = phase;
        if (!change && phase === 'answering' && s.sent === last.sent) {
            root.querySelector('#sf-count').textContent = s.count + ' de ' + s.size + ' respuestas';
            last = s;
            return;
        }
        if (!change && phase === 'voting' && s.voted === last.voted) {
            last = s;
            return;
        }
        const focused = document.activeElement?.dataset;
        last = s;
        clearInterval(clock);
        if (change) notice('');
        tools.innerHTML = s.role === 'host' ? `
            ${document.fullscreenEnabled ? button(fullLabel(),'fullscreen','link') : ''}
            ${['open','results'].includes(phase) ? button('Terminar','finish','link') : ''}`
            : s.role === 'player' ? esc(s.alias) : '';
        const q = s.questions?.[0];
        const progress = `<p class="eyebrow">Sala ${s.code} &nbsp; / &nbsp; Pregunta ${s.number} de ${s.total}</p>`;
        if (phase === 'lobby') screen.innerHTML = lobby(s);
        else if (s.game === 'sin-filtro') {
            screen.innerHTML = (phase === 'finished' ? '' : progress) + free.stage(s);
            if (phase === 'answering' || phase === 'voting') {
                tick();
                clock = setInterval(tick, 200);
            }
        } else if (phase === 'open') {
            screen.innerHTML = progress + playing(q,s);
            tick();
            clock = setInterval(tick, 200);
        }
        else if (phase === 'results') screen.innerHTML = progress + results(q,s,false);
        else if (phase === 'finished') screen.innerHTML = `<div class="center">
            <p class="eyebrow">${esc(s.title)}</p><h1>Resumen final</h1>
            ${s.role === 'host' ? button('Volver a jugar', 'restart') : ''}
            ${s.questions.map(item => results(item,s,true)).join('')}</div>`;
        if (change) {
            root.scrollTop = 0;
            window.scrollTo(0, 0);
            screen.focus({preventScroll:true});
        }
        else if (focused?.action) {
            [...root.querySelectorAll('[data-action]')].find(b => b.dataset.action === focused.action &&
                b.dataset.option === focused.option)?.focus({preventScroll:true});
        }
    }
    window.addEventListener('nag:state', e => render(e.detail));
    window.addEventListener('nag:status', e => notice(e.detail));
    window.addEventListener('nag:lost', e => {
        clearInterval(clock);
        tools.replaceChildren();
        screen.innerHTML = `<div class="center"><h2>${esc(e.detail)}</h2>${link('Volver al inicio', config.home,'primary')}</div>`;
    });
    route();
})();
