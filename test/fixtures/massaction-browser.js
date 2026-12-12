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
    'htdocs/core/class/translate.class.php','htdocs/core/lib/functions.lib.php','htdocs/core/lib/ajax.lib.php','htdocs/core/js/lib_head.js.php',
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
function attribute(node,name) {
    return node.attributes?.find((value,index) => index % 2 === 1 && node.attributes[index-1] === name);
}
function textContent(node) {
    return node.nodeType === 3 ? node.nodeValue : (node.children ?? []).map(textContent).join('');
}
async function run(){
    const labels={de_DE:'Beiträge gesammelt verarbeiten',en_US:'Bulk process subscriptions',fr_FR:'Traitement groupé des cotisations'};
    const specialLabel='Cotisations "A" & \'B\' < 5 > 1';
    const cases=Object.keys(labels).flatMap(locale=>[
        ['native','1','eligible',locale,false],
        ['select2','1','eligible',locale,false],
        ['nojscss','1','eligible',locale,true]
    ]);
    cases.push(['select2','0','eligible','de_DE',false],['select2','1','ineligible','en_US',false],
        ['select2','1','eligible','fr_FR',true],['select2','1','eligible','en_US',false,'special-characters']);
    let failures=0;
    for(const version of Object.keys(pins)){
        for(const [mode,setting,who,locale,scriptless,variant] of cases){
            const name=[version,mode,setting,who,locale,scriptless?'js-disabled':null,variant].filter(Boolean).join('-');
            const view=join(root,name+'.html');
            const args=[join(__dirname,'massaction-browser.php'),version,mode,setting,who,locale,root];
            if (variant) args.push(variant);
            fs.writeFileSync(view,execFileSync('php',args));
            const {targetId}=await send('Target.createTarget',{url:'about:blank'});
            const {sessionId:s}=await send('Target.attachToTarget',{targetId,flatten:true});
            const call=(m,a)=>send(m,a,s);
            errors.set(s,[]);
            await call('Page.enable');
            await call('Runtime.enable');
            if(scriptless) await call('Emulation.setScriptExecutionDisabled',{value:true});
            const loaded=new Promise(resolve=>waitLoad.set(s,resolve));
            await call('Page.navigate',{url:pathToFileURL(view).href});
            await loaded;
            await new Promise(resolve=>setTimeout(resolve,scriptless ? 10 : 500));
            const {root:dom}=await call('DOM.getDocument');
            const {outerHTML:markup}=await call('DOM.getOuterHTML',{nodeId:dom.nodeId});
            fs.writeFileSync(join(root,name+'.cdp.html'),markup);
            async function node(selector,depth) {
                const {nodeId}=await call('DOM.querySelector',{nodeId:dom.nodeId,selector});
                return (await call('DOM.describeNode',{nodeId,depth})).node;
            }
            const select=await node('#massaction',-1);
            const options=select.children.filter(child=>child.nodeName==='OPTION');
            const values=options.map(option=>attribute(option,'value'));
            const translation=await node('#translation-contract',0);
            const plain=attribute(translation,'data-plain');
            const encoded=attribute(translation,'data-encoded');
            const moduleValue='memberSubscriptionMassactionStart';
            const moduleIndex=values.indexOf(moduleValue);
            const nativeIndex=values.indexOf('createsubscription');
            const label=variant ? specialLabel : labels[locale];
            const result=textContent(await node('#result',1));
            const state=scriptless ? null : JSON.parse(result);
            const button=state?.dropdown?.[moduleIndex] ?? null;
            const native=state?.dropdown?.[nativeIndex] ?? null;
            const report={version,mode,setting,locale,eligible:who==='eligible',scriptless,variant:variant??null,
                plain,encoded,option:moduleIndex < 0 ? null : textContent(options[moduleIndex]),values,
                dropdown:button,native,selected:state?.selected??null,fontLoaded:state?.fontLoaded??false};
            try {
                assert.equal(plain,label,'Core transnoentities');
                assert.equal(encoded===plain,locale==='en_US' && !variant,'Core trans entity encoding');
                const effective=setting==='1'&&who==='eligible';
                const expected=['0','close',...(effective?[]:['createsubscription']),'thirdparty',...(who==='eligible'?[moduleValue]:[])];
                assert.deepEqual(values,expected,'option order and replacement');
                if (moduleIndex >= 0) {
                    assert.equal(report.option,label,'native option text');
                    assert(attribute(options[moduleIndex],'data-html'),'module data-html');
                    assert(options[moduleIndex].children.every(child=>child.nodeType===3),'plain native option');
                }
                assert(markup.includes('<select name="other" id="other"><option value="createsubscription">Other selector</option></select>'),'unrelated selector');
                if(scriptless) {
                    assert.equal(result,'script did not execute');
                    assert(!markup.includes('role="combobox"'));
                } else {
                    assert.deepEqual(errors.get(s),[]);
                    assert.equal(state.select2,mode==='select2');
                    assert.deepEqual([state.before,state.after,state.cleared,state.canSubmit],[false,true,true,true]);
                    assert.deepEqual(state.choices,options.map(option=>[attribute(option,'value'),textContent(option)]));
                    if(state.select2) {
                        assert.deepEqual(state.dropdown.map(item=>item.text),options.map(textContent),'dropdown labels');
                        assert.equal(state.fontLoaded,true);
                        for (const item of [button,native].filter(Boolean)) {
                            assert.match(item.markup,/class="[^"]*\bfa-money-check-alt\b[^"]*\bpictofixedwidth\b/);
                            assert.equal(item.glyph,'"\uf53d"');
                            assert.equal(item.visible,true);
                            assert.equal(item.childElements,1);
                        }
                        if (button && native) assert.equal(button.markup,native.markup,'native payment pictogram');
                        assert.deepEqual(state.selected,{text:button?label:'Native subscription',icon:false},'selected value');
                    }
                }
                console.log(JSON.stringify({...report,status:'PASS'}));
            } catch (error) {
                failures++;
                console.log(JSON.stringify({...report,status:'FAIL',reason:error.message}));
            } finally {
                await send('Target.closeTarget',{targetId});
            }
        }
    }
    if (failures) throw new Error(failures+' display case(s) failed');
}
const timer=setTimeout(()=>{child.kill();throw new Error('Chrome witness timed out');},45000);
run().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{clearTimeout(timer);child.kill();});
