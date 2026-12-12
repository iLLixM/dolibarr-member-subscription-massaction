/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
const {spawn,execFileSync} = require('child_process');
const fs = require('fs');
const {join,resolve} = require('path');
const {pathToFileURL} = require('url');
const assert = require('assert').strict;
const [coreRepo,output] = process.argv.slice(2);
if (!coreRepo || !output) throw new Error('Pass the Core Git repository and a new output directory');
const root = resolve(output);
fs.mkdirSync(root, {mode:0o700});
const pins = {
    '22.0.5':'88ad132763be45e9620128c1830e41493e1cdd05',
    '23.0.4':'cb82037066c1c71f7c867482e9e92975222dfc14',
    '24.0.3':'5c6c7ff6a5112413b1c27221c8d11750afad56f8'
};
const files = ['htdocs/core/class/commonhookactions.class.php','htdocs/core/class/html.form.class.php',
    'htdocs/core/lib/functions.lib.php','htdocs/core/lib/ajax.lib.php','htdocs/core/js/lib_head.js.php',
    'htdocs/includes/jquery/js/jquery.min.js',
    'htdocs/includes/jquery/plugins/select2/dist/js/select2.full.min.js',
    'htdocs/includes/jquery/plugins/select2/dist/css/select2.min.css',
    'htdocs/theme/common/fontawesome-5/css/all.min.css',
    'htdocs/theme/common/fontawesome-5/webfonts/fa-solid-900.woff2'];
for (const [version,pin] of Object.entries(pins)) {
    const core = join(root,'core-'+version);
    fs.mkdirSync(core);
    const archive = execFileSync('git',['-C',coreRepo,'archive',pin,...files],{maxBuffer:4*1024*1024});
    execFileSync('tar',['-xf','-','-C',core],{input:archive});
    console.log(JSON.stringify({version,core:pin}));
}
const chrome = process.env.MSM_CHROME || 'google-chrome';
console.log(execFileSync(chrome,['--version'],{encoding:'utf8'}).trim());
const options = ['--headless','--disable-background-networking','--no-first-run',
    '--remote-debugging-pipe','--user-data-dir='+join(root,'profile'),'about:blank'];
if (process.env.MSM_CHROME_NO_SANDBOX === '1') options.unshift('--no-sandbox');
const child = spawn(chrome,options,{stdio:['ignore','ignore','ignore','pipe','pipe']});
let id=0;
let buffer='';
const pending = new Map(), errors = new Map(), waitLoad = new Map();
child.stdio[4].setEncoding('utf8');
child.stdio[4].on('data', chunk => {
    buffer += chunk;
    let end;
    while ((end=buffer.indexOf('\0')) !== -1) {
        const msg=JSON.parse(buffer.slice(0,end));
        buffer=buffer.slice(end+1);
        if (msg.id !== undefined) {
            const job=pending.get(msg.id);
            pending.delete(msg.id);
            if (msg.error) job.reject(new Error(JSON.stringify(msg.error)));
            else job.resolve(msg.result);
        } else if (msg.method==='Runtime.exceptionThrown') {
            if (errors.has(msg.sessionId)) errors.get(msg.sessionId).push(msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text);
        } else if (msg.method==='Page.loadEventFired' && waitLoad.has(msg.sessionId)) {
            waitLoad.get(msg.sessionId)();
        }
    }
});
function send(method, params={}, sessionId) {
    return new Promise((resolve,reject)=>{
        const request={id:++id,method,params,sessionId};
        pending.set(id,{resolve,reject});
        child.stdio[3].write(JSON.stringify(request)+'\0');
    });
}
async function run(){
    const labels={en_US:'Bulk process subscriptions',fr_FR:'Traitement groupé des cotisations',de_DE:'Beiträge gesammelt verarbeiten'};
    for(const version of ['22.0.5','23.0.4','24.0.3']){
        for(const [mode,setting,who,locale,scriptless] of [['native','1','eligible','en_US',false],['select2','1','eligible','fr_FR',false],
            ['select2','0','eligible','de_DE',false],['select2','1','ineligible','en_US',false],['nojscss','1','eligible','en_US',true],
            ['select2','1','eligible','fr_FR',true]]){
            const name=[version,mode,setting,who].join('-');
            const view = join(root,name+'.html');
            if (!fs.existsSync(view)) {
                const rendered = execFileSync('php',[join(__dirname,'massaction-browser.php'),version,mode,setting,who,locale,root]);
                fs.writeFileSync(view,rendered);
            }
            const {targetId}=await send('Target.createTarget',{url:'about:blank'});
            const {sessionId:s}=await send('Target.attachToTarget',{targetId,flatten:true});
            const call=(m,a)=>send(m,a,s);
            errors.set(s,[]);
            await call('Page.enable');
            await call('Runtime.enable');
            if(scriptless) await call('Emulation.setScriptExecutionDisabled',{value:true});
            const loaded = new Promise(resolve=>waitLoad.set(s,resolve));
            await call('Page.navigate',{url:pathToFileURL(join(root,name+'.html')).href});
            await loaded;
            await new Promise(resolve=>setTimeout(resolve, scriptless ? 10 : 500));
            const {root:dom}=await call('DOM.getDocument');
            const {outerHTML:markup}=await call('DOM.getOuterHTML',{nodeId:dom.nodeId});
            fs.writeFileSync(join(root,name+(scriptless?'-js-disabled':'')+'.cdp.html'),markup);
            const select=markup.match(/<select[^>]*id="massaction"[^>]*>(.*?)<\/select>/s)[1];
            const options=[...select.matchAll(/<option value="([^"]+)"[^>]*>(.*?)<\/option>/gs)].map(x=>[x[1],x[2].replace(/<[^>]+>/g,'')]);
            const effective=setting==='1'&&who==='eligible';
            const expected=['0','close',...(effective?[]:['createsubscription']),'thirdparty',...(who==='eligible'?['memberSubscriptionMassactionStart']:[])];
            assert.deepEqual(options.map(x=>x[0]),expected,name);
            if (who==='eligible') {
                assert.equal(options.at(-1)[1],labels[locale]);
                assert.match(select,/<option value="memberSubscriptionMassactionStart" data-html="[^"]+"[^>]*>[^<]+<\/option>/,name);
            }
            assert(markup.includes('<select name="other" id="other"><option value="createsubscription">Other selector</option></select>'),name);
            const result=markup.match(/<pre id="result">(.*?)<\/pre>/s)[1];
            let appearance=null;
            if(scriptless) {
                assert.equal(result,'script did not execute',name);
                assert(!markup.includes('role="combobox"'),name);
            } else {
                assert.deepEqual(errors.get(s),[],name+': '+errors.get(s).join(' | '));
                const state=JSON.parse(result);
                assert.equal(state.select2,mode==='select2',name);
                assert.deepEqual([state.before,state.after,state.cleared,state.canSubmit],[false,true,true,true],name);
                if(state.select2) {
                    assert.deepEqual(state.dropdown.map(item=>item.text),options.map(x=>x[1]),name);
                    assert.equal(state.fontLoaded,true,name);
                    const module = state.dropdown[expected.indexOf('memberSubscriptionMassactionStart')];
                    const native = state.dropdown[expected.indexOf('createsubscription')];
                    for (const item of [module,native].filter(Boolean)) {
                        assert.match(item.markup,/class="[^"]*\bfa-money-check-alt\b[^"]*\bpictofixedwidth\b/,name);
                        assert.equal(item.glyph,'"\uf53d"',name);
                        assert.equal(item.visible,true,name);
                    }
                    if (module && native) {
                        assert.equal(module.markup,native.markup,name);
                        assert.equal(module.glyph,native.glyph,name);
                    }
                    assert.deepEqual(state.selected,{text:module?labels[locale]:'Native subscription',icon:false},name);
                    appearance={module:module??null,native:native??null,selected:state.selected,fontLoaded:state.fontLoaded};
                }
            }
            console.log(JSON.stringify({version,mode,setting,eligible:who==='eligible',scriptless,options:expected,appearance,status:'PASS'}));
            await send('Target.closeTarget',{targetId});
        }
    }
}
const timer=setTimeout(()=>{child.kill();throw new Error('Chrome witness timed out');},45000);
run().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{clearTimeout(timer);child.kill();});
