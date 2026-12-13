// Run with node tests/audio.cjs from the child theme. No browser or audio output required.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const code = fs.readFileSync(__dirname + '/../assets/audio-manager.js', 'utf8');

function setup(role, {general = ['a','b','c'], victory = ['win'], lobby = ['l1','l2'], localStorage, denyOnce = false} = {}) {
    const events = {}, ui = {}, plays = [], instances = [];
    const controls = {
        querySelector(key) { return ui[key] = {value:'35'}; },
        setAttribute() {},
        remove() { this.isConnected = false; }
    };
    const root = {querySelector: () => ({append() {controls.isConnected = true;}})};
    let now = 0, interval;
    class Audio {
        constructor() { instances.push(this); this.paused = true; }
        pause() { this.paused = true; }
        async play() {
            if (denyOnce) { denyOnce = false; throw Error('Autoplay restricted'); }
            this.paused = false;
            plays.push(this.src);
        }
    }
    vm.runInNewContext(code, {
        location: {hash:'#' + role + '/012345'},
        localStorage,
        window: {nagConfig:{host:role === 'host'}, nagTracks:{general,victory,lobby}, addEventListener(name, cb) {events[name]=cb;}},
        document: {querySelector:()=>root,createElement:()=>controls},
        Audio, performance:{now:()=>now},
        clearInterval:()=>{interval=null;}, setInterval:f=>{interval=f;return 1;}
    });
    return {
        ui, plays, instances, events,
        state(state, round_id=0, run_no=1, currentRole=role) {
            events['nag:state']?.({detail:{state,round_id,run_no,role:currentRole,code:'012345'}});
        },
        async advance(ms=500) { await new Promise(resolve => setImmediate(resolve)); now += ms; interval?.(); await new Promise(resolve => setImmediate(resolve)); }
    };
}

(async () => {
    for (const role of ['tv','player']) {
        const t=setup(role);
        t.state('lobby');
        assert.equal(t.instances.length,0);
        assert.deepEqual(t.ui,{});
    }
    const store = new Map();
    const localStorage = {
        getItem: k => store.get(k) ?? null,
        setItem: (k,v) => store.set(k,v)
    };
    const t=setup('host', {localStorage});
    const {ui,plays,instances}=t;
    assert.equal(instances.length,0);
    t.events['nag:host-entry']();
    assert.equal(plays.length,1);
    await t.advance();
    assert.equal(instances[0].volume,0);
    t.state('lobby');
    await t.advance(125);
    const audio=instances[0];
    assert.equal(audio.loop,true);
    assert.equal(audio.preload,'none');
    assert.match(plays[0],/^l[12]$/);
    assert.equal(audio.volume,0.175);
    await t.advance();
    assert.equal(audio.volume,0.35);
    t.state('lobby');
    assert.equal(plays.length,1);
    t.state('answering',1);
    await t.advance(125);
    assert.equal(audio.volume,0.175);
    await t.advance();
    await t.advance();
    for (const phase of ['answering','voting','voting','results','results']) t.state(phase,1);
    assert.equal(plays.length,2);
    t.state('open',2);
    await t.advance();
    await t.advance();
    t.state('results',2);
    assert.equal(new Set(plays).size,3);
    ui['[data-next]'].onclick();
    await t.advance();
    await t.advance();
    assert.deepEqual([...plays.slice(1)].sort(),['a','b','c']);
    ui.input.value='65';
    ui.input.oninput();
    assert.equal(audio.volume,0.65);
    ui['[data-mute]'].onclick();
    assert(audio.muted);
    const reload=setup('host',{localStorage});
    reload.state('open',2);
    assert.equal(reload.instances.length,1);
    await reload.advance();
    assert.equal(reload.instances[0].volume,0.65);
    assert.equal(reload.instances[0].muted,true);
    t.state('finished',2);
    t.state('finished',2);
    await t.advance();
    assert.equal(plays.at(-1),'win');
    assert.equal(plays.length,5);
    assert(ui['[data-next]'].disabled);
    ui['[data-mute]'].onclick();
    t.state('lobby',0,2);
    await t.advance();
    assert.match(plays.at(-1),/^l[12]$/);
    assert.notEqual(plays.at(-1),plays[0]);
    await t.advance();
    t.ui['[data-next]'].onclick();
    await t.advance();
    assert.notEqual(plays.at(-1),plays.at(-2));
    t.events['nag:lost']();
    assert(audio.paused);
    assert.equal(instances.length,1);
    const empty=setup('host',{lobby:[], victory:[]});
    empty.state('lobby');
    assert.equal(empty.plays.length,0);
    empty.state('open',1);
    assert.equal(empty.plays.length,1);
    await empty.advance();
    empty.state('finished',1);
    await empty.advance();
    assert.equal(empty.instances[0].paused,true);
    assert.equal(empty.plays.length,1);
    const silent=setup('host',{general:[]});
    silent.state('lobby');
    await silent.advance();
    silent.state('open',1);
    await silent.advance();
    assert(silent.instances[0].paused);
    silent.state('finished',1);
    await silent.advance();
    assert.equal(silent.plays.at(-1),'win');
    const denied=setup('host');
    denied.state('lobby',0,1,'player');
    assert.equal(denied.instances.length,0);
    const retry=setup('host',{denyOnce:true});
    retry.state('open',1);
    await retry.advance();
    assert.equal(retry.plays.length,0);
    retry.events.click();
    await retry.advance();
    assert.equal(retry.plays.length,1);
    retry.events.click();
    assert.equal(retry.plays.length,1);
    const resume=setup('host');
    resume.events['nag:host-entry']();
    resume.state('voting',5);
    await resume.advance();
    assert.equal(resume.instances.length,1);
    assert.match(resume.plays.at(-1),/^[abc]$/);
    const failed=setup('host');
    failed.events['nag:host-entry']();
    failed.events['nag:entry-failed']();
    await failed.advance();
    assert(failed.instances[0].paused);
    console.log('OK: host, autoplay retry, failed entry, lobby, preferences, empty libraries, activation, loop, fades, round changes, polling, shuffle, controls, victory, restart, lost session');
})();
