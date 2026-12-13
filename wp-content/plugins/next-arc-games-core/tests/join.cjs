// Run from wp root with Node. No external packages or browser credentials.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const assets = 'wp-content/themes/next-arc-games/assets/';
async function test(hash, short, form = 'join') {
    const hooks = {};
    const node = () => ({
        dataset:{}, addEventListener(k,f){hooks[k]=f}, setAttribute(){}, removeAttribute(){}, replaceChildren(){}, focus(){}
    });
    const screen = node(), root = node(), status = node();
    root.querySelector = k => ({'#nag-screen':screen, '#nag-status':status, '#nag-tools':node()}[k]);
    const location = {hash};
    let joined;
    const steps = [];
    const create = async () => { steps.push('create'); return {code:'012345'}; };
    const window = {...node(),nagConfig:{home:'http://localhost:10038/',quizzes:[],host:true,modes:{}},
        dispatchEvent(e){ steps.push(e.type); },
        NextArc:{join:async (...args)=>{joined=args}, create, createFree:create,
            connect(code,role){ steps.push(role + '/' + code); }}};
    const history = {pushState(a,b,url){ location.hash=url; }};
    const document = {...node(),querySelector:()=>root};
    const context = vm.createContext({window,document,location,history,Event,clearTimeout,FormData:class {
        has(){return false;}
        get(key) {return key==='code' ? '012345' : 'Luna';}
    }});
    for (const file of ['sin-filtro.js','game.js']) {
        vm.runInContext(fs.readFileSync(assets+file,'utf8'),context);
    }
    if (form !== 'join') {
        hooks.submit({preventDefault(){},target:{id:form}});
        await new Promise(resolve=>setImmediate(resolve));
        assert.deepEqual(steps, ['nag:host-entry', ...(form === 'resume' ? [] : ['create']), 'host/012345']);
        assert.equal(location.hash, '#host/012345');
        return;
    }
    assert.equal(screen.innerHTML.includes('Código de sala'), !short);
    if (short) assert.match(screen.innerHTML,/hidden" name="code" value="012345"/);
    else assert.match(screen.innerHTML,/Sin Filtro/);
    hooks.submit({preventDefault(){},target:{id:'join'}});
    await new Promise(resolve=>setImmediate(resolve));
    assert.deepEqual(steps,[]);
    assert.deepEqual(joined,['012345','Luna']);
    assert.equal(location.hash,'player/012345');
}
Promise.all([
    test('',false), test('#unirse/012345',true), test('#crear',false,'create'),
    test('#sin-filtro',false,'free'), test('#crear',false,'resume')
]).then(()=>console.log('OK code, invite, host entry before create and resume'));

const sandbox = {window:{}};
vm.runInNewContext(fs.readFileSync(assets+'sin-filtro.js','utf8'),sandbox);
const ui = sandbox.window.nagSinFiltro({
    esc: s=>String(s).replaceAll('<','&lt;'), link:t=>t, button:t=>t,
    config:{modes:{'round-1':'Ronda 1'}}
});
const game = {role:'player',state:'answering',prompt:'Prueba',number:1,total:10,count:1,size:3};
assert.match(ui.stage(game), /textarea/);
assert.doesNotMatch(ui.stage({...game,sent:true}), /textarea/);
const entries = [{own:true,text:'Mía',key:'a'}, {own:false,text:'<script>',key:'b'}];
const vote = ui.stage({...game,entries,state:'voting'});
assert.doesNotMatch(vote,/data-option="a"|<script>/);
assert.match(vote,/data-option="b"/);
const ranking = [{alias:'A',points:100},{alias:'B',points:100},{alias:'C',points:0}];
const host = {...game,role:'host',ranking,entries:entries.map(e=>({...e,winner:true,votes:1,points:100}))};
assert.match(ui.stage({...host,state:'results'}),/Empate/);
const final = ui.stage({...host,state:'finished',best:[{author:'A',text:'Ganador',votes:1}]});
assert.match(final,/Ganador/);
assert.match(final,/A · B/);
assert.match(final,/Conservar puntos/);
console.log('OK write, own vote disabled, escaped text, tie, podium, restart');
