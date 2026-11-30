const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
require('../js/qa_required.js');
function node(tag, props = {}, children = []) {
    const el = {tagName:tag, children, ...props};
    children.forEach(child => child.parentElement = el);
    el.getAttribute = key => el[key] || null;
    el.focus = () => el.focused = true;
    el.querySelectorAll = selectors => {
        const tags=selectors.toUpperCase().split(',');
        const found=[];
        const visit=parent => parent.children.forEach(child => {if(tags.includes(child.tagName)) found.push(child);visit(child);});
        visit(el);return found;
    };
    return el;
}
function field(id, value='', props={}) {return node('INPUT',{id,value,type:'text',visible:true,...props});}
function group(label, input) {return node('DIV',{},[node('LABEL',{textContent:label}),input]);}
const source=fs.readFileSync(require('node:path').join(__dirname,'../modul/qa/kalibrasi/cek_alat.php'),'utf8');
const start=source.indexOf('function qaValidateMandatory(scope)');
const end=source.indexOf('function qaRegFieldVisible',start);
function check(scope) {
    const context={qaRequired:globalThis.qaRequired,qaEsc:String,document:{querySelector:()=>scope},
        $:input=>({is:()=>input.visible}),BootstrapDialog:{alert:options=>context.alert=options}};
    vm.runInNewContext(source.slice(start,end)+'\nresult=qaValidateMandatory("#test");',context);
    return context;
}
const definitions=JSON.parse(execFileSync('C:/xampp/php/php.exe',['-r',
    "require 'inc/qa_registration.php'; foreach(array_merge(range('A','Z'),['AA','AB','AC','AD','AE','AF']) as $f) $out[$f]=qaRegistrationFields($f); echo json_encode($out);"
],{cwd:require('node:path').join(__dirname,'..'),encoding:'utf8'}));
let cases=0;
for (const [format,fields] of Object.entries(definitions)) {
    const inputs=Object.entries(fields).map(([key,label])=>field(key==='periode'?'reg_periode':key,key==='periode'?'180':'terisi'));
    const scope=node('DIV',{},inputs.map((input,i)=>group(Object.values(fields)[i]+' *',input)));
    assert.equal(check(scope).result,true,format+' complete input');
    inputs.forEach((input,i)=>{
        input.value='   ';
        const result=check(scope);
        assert.equal(result.result,false,format+' must block '+input.id);
        assert.ok(result.alert.message.includes(Object.values(fields)[i]));
        result.alert.callback();assert.equal(input.focused,true);
        input.value=input.id==='reg_periode'?'180':'terisi';cases++;
    });
}
const period=field('reg_periode','180'), date=field('reg_tgl_manual','');
const scope=node('DIV',{},[
    node('DIV',{},[group('Periode Kalibrasi *',period),group('Input Tanggal (Opsional)',date)]),
    group('Field tersembunyi *',field('hidden','',{visible:false})),
    group('Field disabled *',field('disabled','',{disabled:true})),
    group('Unggah Foto (Opsional)',field('photo','',{type:'file',files:[]})),
    group('Tanpa tanda bintang',field('optional',''))
]);
assert.equal(check(scope).result,true,'Hidden, disabled and neighbouring optional date must pass');
period.value='0';assert.equal(check(scope).result,false,'Invalid period must block');
const actual=field('hasil','',{required:true,'aria-label':'Hasil Pengukuran'});
assert.equal(check(node('DIV',{},[actual])).result,false,'HTML required without a star must block');
const locked=field('reg_nomor_alat','',{disabled:true});
assert.equal(check(node('DIV',{},[group('No. Alat *',locked)])).result,false,'Locked identity cannot be empty');
const selected=field('reg_seksi','tambah');
assert.equal(check(node('DIV',{},[group('Seksi Pemilik *',selected)])).result,false,'Unchosen section must block');
assert.ok(source.includes("if (!qaValidateMandatory('#form-update-kalibrasi')) return;"));
assert.ok(source.includes("if (!qaValidateMandatory('#form-registrasi')) return;"));
console.log(`PASS: 32 formats, ${cases} missing-field warnings, first-field focus, hidden/optional date handling, HTML required and both save hooks.`);
