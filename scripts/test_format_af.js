const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
require('../js/qa_format_af.js');
const q = globalThis.qaAF;
const standards = [100, 200, 300, '90°00′'].map((standar, i) => ({standar, bagian:i === 3 ? 'SIKU' : 'PENGGARIS'}));
assert.deepEqual(['100,05','200,08','300,06','89°55′'].map((value, i) => q.format(q.correction(standards[i], value))), ['-0.05','-0.08','-0.06','-5']);
assert.equal(q.format(q.correction(standards[3], '90°05\'')), '5');
for (const invalid of ['89°60′', '', '-1', '361', 'abc']) assert.ok(Number.isNaN(q.angle(invalid)));
assert.deepEqual(q.limits('±0,3 mm / ±0,1°'), [0.3,6]);
assert.deepEqual(q.limits('±0.3 cm / ±5′'), [0.3,5]);
assert.equal(q.limits(''), null);
// Exercise the actual AF registration renderer with the existing unit input.
const form = fs.readFileSync(path.join(__dirname, '../modul/qa/kalibrasi/cek_alat.php'), 'utf8');
// Execute the production validation path up to the registration review dialog.
const saveStart = form.indexOf('// Simpan registrasi dengan validasi required');
const validationStart = form.indexOf("const format = String($('#reg_pilih_format')", saveStart);
const validationEnd = form.indexOf('const btn = $(this);', validationStart);
assert.ok(validationStart > saveStart && validationEnd > validationStart);
const validateRegistration = (overrides = {}, rows = standards) => {
    const values = Object.fromEntries(q.registrationFields.map(([key,,selector]) => [selector, key === 'periode' ? '180' : 'terisi']));
    Object.assign(values, {'#reg_pilih_format':'AF', '#reg_lokasi':'', '#reg_kalibrator':''}, overrides);
    const context = {
        qaAF:q, qaEsc:String, qaCollectReg:() => rows,
        $:selector => ({val:() => values[selector] ?? '', trigger:() => {context.focused = selector;}}),
        BootstrapDialog:{alert:message => context.alerts.push(message)}, alerts:[], reachedReview:false
    };
    vm.runInNewContext('(function(){' + form.slice(validationStart, validationEnd) + '\nreachedReview = true;})()', context);
    return context;
};
assert.equal(validateRegistration().reachedReview, true, 'Complete input reaches review without optional fields');
for (const [key,label,selector] of q.registrationFields) {
    for (const value of ['', '   ']) {
        const result = validateRegistration({[selector]:value});
        assert.equal(result.reachedReview, false, label + ' must block review');
        assert.ok(result.alerts[0].message.includes(label));
        result.alerts[0].callback();
        assert.equal(result.focused, selector);
    }
}
for (const value of ['0','-1','1.5','abc','2147483648']) assert.equal(validateRegistration({'#reg_periode':value}).reachedReview, false);
assert.equal(validateRegistration({'#reg_seksi':'tambah'}).reachedReview, false);
for (let i=0;i<4;i++) {
    const rows=standards.map(p=>({...p}));rows[i].standar='';
    const result=validateRegistration({},rows);
    assert.equal(result.reachedReview,false,'Each empty standard must block review');
    assert.ok(result.alerts[0].includes('standar Format AF'));
}
console.log('PASS: actual registration validation blocks review for every empty required field/standard and focuses the missing field.');
const renderStart = form.indexOf('qaRenderRegTable = function(format, presetRows)', form.indexOf('const qaRenderRegTableACAD'));
const renderEnd = form.indexOf("if (format === 'AC' || format === 'AD')", renderStart);
const elements = new Map();
const $ = selector => {
    if (!elements.has(selector)) elements.set(selector, {
        content:'', value:selector === '#reg_satuan' ? 'cm' : '',
        html(v) {this.content = v; return this;}, empty() {this.content = ''; return this;},
        val() {return this.value;}, text(v) {this.content = v; return this;},
        off() {return this;}, on() {return this;}, data() {return this;}, hide() {return this;}
    });
    return elements.get(selector);
};
const render = vm.runInNewContext('(' + form.slice(renderStart + 'qaRenderRegTable = '.length, renderEnd) + '})', {
    $, qaRegVisibility() {}, qaEsc:value => String(value)
});
render('AF', standards);
const html = $('#body_reg_standar').content;
assert.ok(html.indexOf('PENGGARIS') < html.indexOf('SIKU'));
assert.equal((html.match(/data-key="standar"/g) || []).length, 4);
assert.ok(!/toleransi|\bmm\b/i.test(html));
assert.equal($('#body_reg_standar .qa-af-reg-unit').content, ' (cm)');
// Print branch must use stored unit and preserve both sections and correction signs.
const printSource = fs.readFileSync(path.join(__dirname, '../modul/qa/kalibrasi/cetak_laporan.php'), 'utf8');
const printStart = printSource.indexOf("if (String(data.format || data.format_laporan || '').toUpperCase() === 'AF')");
const printEnd = printSource.indexOf("if (data.format === 'S' || data.format === 'Z')", printStart);
const report = {innerHTML:''};
vm.runInNewContext('(function(){' + printSource.slice(printStart, printEnd) + '})()', {
    data:{format:'AF', satuan:'cm', hasil_array:standards.map((p,i) => ({...p, hasil:['100,05','200,08','300,06','89°55′'][i]}))},
    qaAF:q, qaEscText:String, qaSignatureName:() => '', qaApprovalDate:() => '', qaHumidityValue:() => '', qaSuhuValue:() => '', qaKeterangan:() => '',
    document:{getElementById:() => report}
});
assert.ok(report.innerHTML.includes('PENGGARIS') && report.innerHTML.includes('SIKU'));
assert.ok(report.innerHTML.includes('<br>cm') && !report.innerHTML.includes('<br>mm'));
for (const expected of ['-0.05','-0.08','-0.06','-5′']) assert.ok(report.innerHTML.includes(expected));
for (const name of ['cek_alat.php', 'cetak_laporan.php']) {
    const source = fs.readFileSync(path.join(__dirname, '../modul/qa/kalibrasi', name), 'utf8');
    let index = 0;
    for (const match of source.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/gi)) {
        const js = match[1].replace(/<\?php if \(isset\(\$qaReportPayload\)\): \?>[\s\S]*?<\?php else: \?>/g, '')
            .replace(/<\?php endif; \?>/g, '').replace(/<\?php[\s\S]*?\?>/g, '').replace(/<\?=[\s\S]*?\?>/g, 'null');
        new vm.Script(js, {filename: name + ':script-' + (++index)});
    }
    assert.ok(index > 0);
}
console.log('PASS: browser calculations, registration sections and selected unit, print sections/signs/unit, inline script syntax.');
