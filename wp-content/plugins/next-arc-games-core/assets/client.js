window.NextArc = (() => {
    const config = window.nagConfig;
    let timer, session, state, pending, failures = 0, offset = 0;
    const emit = (name, detail) => window.dispatchEvent(new CustomEvent('nag:' + name, {detail}));
    async function request(path, data, role) {
        const headers = {'X-Next-Arc': '1'};
        if (role === 'host') headers['X-WP-Nonce'] = config.nonce;
        if (data) headers['Content-Type'] = 'application/json';
        const uri = new URL(config.api);
        const [suffix, query] = path.split('?');
        if (uri.searchParams.has('rest_route')) {
            uri.searchParams.set('rest_route', uri.searchParams.get('rest_route') + suffix);
        } else uri.pathname += suffix;
        new URLSearchParams(query).forEach((v, k) => uri.searchParams.set(k, v));
        const res = await fetch(uri, {
            method: data ? 'POST' : 'GET', headers, body: JSON.stringify(data),
            cache: 'no-store', credentials: 'same-origin', signal: AbortSignal.timeout(12000)
        });
        const json = await res.json();
        if (!res.ok) throw Object.assign(new Error(json.message), {status: res.status});
        return json;
    }
    function schedule(delay) {
        clearTimeout(timer);
        if (!document.hidden) timer = setTimeout(poll, delay);
    }
    async function poll() {
        if (!session || pending || document.hidden) return;
        pending = true;
        const {code, role} = session;
        const start = Date.now();
        try {
            const rev = encodeURIComponent(state?.revision || '');
            const data = await request('/' + code + '/state?role=' + role + '&revision=' + rev, undefined, role);
            offset = data.server_now - (start + Date.now()) / 2;
            if (failures) emit('status', '');
            failures = 0;
            if (data.state) {
                state = data;
                emit('state', data);
            }
            const delay = ['open','answering','voting'].includes(state.state) ? Math.min(2000, Math.max(200, remaining())) : 4000;
            schedule(delay + Math.random() * 150);
        } catch (error) {
            if ([401, 403, 404, 410].includes(error.status)) {
                session = null;
                emit('lost', error.message);
            } else {
                failures++;
                emit('status', 'Reconectando…');
                schedule(error.status === 429 ? 60000 : Math.min(15000, 1000 * 2 ** failures));
            }
        } finally { pending = false; }
    }
    function remaining() { return Math.max(0, (state?.deadline || 0) - Date.now() - offset); }
    function connect(code, role) {
        session = {code, role};
        state = null;
        poll();
    }
    async function command(action, option, visible, extra = {}) {
        const {code, role} = session;
        const {round_id, run_no, state: phase} = state;
        try {
            await request('/' + code + '/' + action, {...extra, round_id, run_no, state: phase, option_id: option, visible}, role);
        } finally {
            if (pending) {
                const refresh = setInterval(() => {
                    if (!pending) { clearInterval(refresh); schedule(0); }
                }, 100);
            } else schedule(0);
        }
    }
    document.addEventListener('visibilitychange', () => schedule(0));
    return {
        connect, remaining, command,
        createFree: args => request('', {...args, game: 'sin-filtro'}, 'host'),
        create: quiz_id => request('', {quiz_id}, 'host'),
        join: (code, alias) => request('/' + code + '/join', {alias}, 'player')
    };
})();
