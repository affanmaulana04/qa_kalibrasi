function qaRenderAGReport(data, signatureName, approvalDate) {
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const date = value => {
        const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]} - ${m[2]} - ${m[1]}` : esc(value);
    };
    let standards = [];
    try { standards = JSON.parse(data.titik_standar_json || '[]'); } catch (_) {}
    const results = Array.isArray(data.hasil_array) ? data.hasil_array : [];
    const rows = (results.length ? results : standards).map((r,i) => Object.assign({},standards[i] || {},r));
    const chunks = [];
    // Reserve two section headers and enough writing space on each sheet.
    for (let i=0;i<rows.length;i+=14) chunks.push(rows.slice(i,i+14));
    if (!chunks.length) chunks.push([]);
    const numeric = value => {
        const s = String(value ?? '').trim().replace(',','.');
        return /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/.test(s) ? Number(s) : NaN;
    };
    const environment = (value, unit) => {
        const s = String(value ?? '').trim();
        return Number.isFinite(numeric(s)) ? s + ' ' + unit : s;
    };
    const cell = value => String(value ?? '').trim() === '-' ? '<td class="ag-strike"></td>' : '<td>' + esc(value) + '</td>';
    const info = (a,b,c,d) => '<tr><td>'+a+'</td>'+cell(b)+'<td>'+c+'</td>'+cell(d)+'</tr>';
    const counts = {'INJECT TIME':0,'COOLING TIME':0};
    return `<style>
        #report .ag-sheet{width:184mm;margin:3mm auto;color:#000;background:#fff;font:10pt 'Times New Roman',serif;break-after:page;page-break-after:always}
        #report .ag-sheet:last-child{break-after:auto;page-break-after:auto}
        #report .ag-frame{border:.3mm solid #000;padding:0 1.5mm 2mm;box-sizing:border-box}
        #report .ag-company{text-align:center;font-size:9pt;height:6mm;font-weight:normal}
        #report .ag-title{text-align:center;font-size:19pt;height:17mm;padding-top:3mm;box-sizing:border-box;font-weight:bold}
        #report .ag-sheet table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:9pt}
        #report .ag-sheet td,#report .ag-sheet th{border:.2mm solid #000;padding:.6mm .7mm;vertical-align:middle;font-weight:normal;overflow-wrap:anywhere}
        #report .ag-header td{height:6.2mm}
        #report .ag-header td:nth-child(4){text-align:center}
        #report .ag-results{text-align:center}
        #report .ag-results tbody td{height:5.4mm;border-top:0;border-bottom:.2mm dotted #000;box-sizing:border-box}
        #report .ag-results .ag-part td{text-align:left;height:5mm;border-bottom:.2mm solid #000}
        #report .ag-results thead td{height:17mm}
        #report .ag-result-title{text-align:center;border:.2mm solid #000;border-top:0;height:6mm;line-height:6mm;font-size:10pt}
        #report .ag-detail td{height:5.5mm;font-size:9pt}
        #report .ag-detail td:nth-child(4){text-align:center}
        #report .ag-note{border:.2mm solid #000;border-top:0;height:20mm;padding:1mm .7mm;box-sizing:border-box;white-space:pre-wrap;font-size:9pt}
        #report .ag-city{width:60%;margin:1mm 0 0 auto;font-size:9pt}
        #report .ag-sheet .ag-sign{width:60%;margin-left:auto;text-align:center}
        #report .ag-sign .ag-sign-space td{height:31mm;vertical-align:bottom;font-style:italic}
        #report .ag-code{text-align:right;font-size:8pt;margin-top:1mm}
        #report .ag-strike{background:linear-gradient(to top left,transparent calc(50% - .35px),black 50%,transparent calc(50% + .35px))!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}
        #report .ag-bold{font-weight:bold!important}
        #report .ag-page{text-align:right;font-size:8pt}
        @media print{@page{size:A4 portrait;margin:6mm}#report .ag-sheet{margin:0 auto}#report .ag-frame{break-inside:avoid}}
    </style>` + chunks.map((page,pi) => {
        let body = '', last = '';
        page.forEach(r => {
            const part = String(r.bagian || 'INJECT TIME').toUpperCase();
            if (part !== last) { last=part; body += '<tr class="ag-part"><td colspan="5">'+(part === 'COOLING TIME' ? 'Cooling Time' : 'Inject Time')+'</td></tr>'; }
            const standard = numeric(r.standar), actual = numeric(r.hasil);
            const valid = Number.isFinite(actual) && Number.isFinite(standard);
            const difference = actual-standard;
            const tolerance = numeric(String(data.toleransi_global || data.toleransi || '').replace(/^(?:±|\+\/-)\s*/,'').split(/\s+/)[0]);
            const status = valid && Number.isFinite(tolerance) ? (Math.abs(difference) <= tolerance+1e-9 ? 'Lulus' : 'Tidak Lulus') : '';
            body += '<tr><td>'+(++counts[part])+'</td><td>'+esc(r.standar)+'</td><td>'+(valid ? esc(r.hasil) : '')+'</td><td>'+(valid ? (Math.abs(difference)<1e-9 ? 0 : difference).toFixed(2) : '')+'</td><td>'+status+'</td></tr>';
        });
        for(let i=page.length;i<14;i++) body+='<tr><td></td><td></td><td></td><td></td><td></td></tr>';
        const unit = esc(data.satuan || '');
        const sign = (name,role) => signatureName(name) + (role ? '<br>'+approvalDate(role) : '');
        return `<section class="ag-sheet"><div class="ag-frame">
            <div class="ag-company">PT.SURYA TOTO INDONESIA Tbk.</div><div class="ag-title">LAPORAN PEMERIKSAAN</div>
            <table class="ag-header"><colgroup><col style="width:22%"><col style="width:28%"><col style="width:30%"><col style="width:20%"></colgroup>
            <tr><td>NO. LAPORAN</td><td>${esc(data.no_laporan)}</td><td>SEKSI</td><td class="ag-bold">${esc(data.seksi_pemilik || data.seksi)}</td></tr>
            <tr><td>NAMA ALAT</td><td>${esc(data.nama_alat || data.nama_part)}</td><td rowspan="2">PETUGAS PERIKSA</td><td rowspan="2">${signatureName(data.operator || data.petugas)}</td></tr>
            <tr><td>NO. ALAT</td><td>${esc(data.no_part || data.no_alat)}</td></tr>
            <tr><td>SPESIFIKASI</td><td>${esc(data.spesifikasi)}</td><td>TANGGAL PERIKSA</td><td>${date(data.tanggal_periksa || data.tanggal_pengecekan)}</td></tr>
            <tr><td>RESOLUSI</td><td>${esc(data.resolusi)}</td><td></td><td></td></tr></table>
            <div class="ag-result-title">HASIL PEMERIKSAAN</div>
            <table class="ag-results"><colgroup><col style="width:11%"><col style="width:22%"><col style="width:17%"><col style="width:20%"><col style="width:30%"></colgroup><thead><tr><td>NO</td><td>NILAI YANG<br>DITENTUKAN<br>( ${unit} )</td><td>NILAI<br>PENGUKURAN<br>( ${unit} )</td><td>SELISIH<br><br>( ${unit} )</td><td>PERTIMBANGAN<br>KELULUSAN<br>( ${unit} )</td></tr></thead><tbody>${body}</tbody></table>
            <table class="ag-detail"><colgroup><col style="width:22%"><col style="width:28%"><col style="width:30%"><col style="width:20%"></colgroup>
            ${info('METODE',data.metode_uji || data.metode,'KELEMBABAN RUANGAN',environment(data.kelembapan,'%'))}
            ${info('STANDAR UJI',data.standar_uji,'STANDAR TOLERANSI',data.toleransi_global || data.toleransi)}
            <tr><td>TRACEABILITY</td>${cell(data.traceability)}<td class="ag-bold">KEPUTUSAN</td><td class="ag-bold" style="text-align:center">${esc(data.status_final || data.keputusan)}</td></tr>
            ${info('SUHU RUANGAN',environment(data.suhu,'°C'),'TGL PERIKSA BERIKUTNYA',date(data.jadwal_berikutnya || data.periode_berikutnya))}</table>
            <div class="ag-note">KETERANGAN :<br>${esc(data.keterangan || '')}</div>
            <div class="ag-city">TANGERANG, ${date(data.tanggal_periksa || data.tanggal_pengecekan)}</div>
            <table class="ag-sign"><tr><td>DIBUAT</td><td>DIPERIKSA</td><td>DISETUJUI</td></tr><tr class="ag-sign-space"><td>${sign(data.operator || data.petugas)}</td><td>${sign(data.pemeriksa || data.foreman,'pemeriksa')}</td><td>${sign(data.penyetuju || data.supervisor,'penyetuju')}</td></tr><tr><td>PETUGAS</td><td>FOREMAN</td><td>SUPERVISOR</td></tr></table>
            ${chunks.length>1 ? '<div class="ag-page">Halaman '+(pi+1)+'/'+chunks.length+'</div>' : ''}
            </div><div class="ag-code">STIS-CMFG4-05/R4</div></section>`;
    }).join('');
}
