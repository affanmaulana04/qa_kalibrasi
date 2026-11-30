(function(root) {
    'use strict';
    const number = value => {
        const text = String(value ?? '').trim().replace(',', '.');
        const n = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/.test(text) ? Number(text) : NaN;
        return Number.isFinite(n) && Math.abs(n) <= 1000000 ? n : NaN;
    };
    const angle = value => {
        const match = String(value ?? '').trim().match(/^(\d{1,3})\s*°\s*(?:(\d{1,2}(?:[.,]\d+)?)\s*[′’'])?$/u);
        const minutes = match ? number(match[2] ?? 0) : 0;
        const n = match ? number(match[1]) + minutes / 60 : number(value);
        return minutes < 60 && n >= 0 && n <= 360 ? n : NaN;
    };
    const correction = (master, value) => master.bagian === 'SIKU'
        ? (angle(value) - angle(master.standar)) * 60 : number(master.standar) - number(value);
    const format = value => Number.isFinite(value) ? String(Number(value.toFixed(6))) : '';
    const limits = value => {
        const parts = String(value ?? '').trim().split(/\s*\/\s*/);
        if (parts.length !== 2) return null;
        const result = parts.map((part, i) => {
            const m = part.match(/^\s*(?:±)?\s*(\d+(?:[.,]\d+)?|[.,]\d+)\s*([^\d]*)$/u);
            return m ? number(m[1]) * (i === 1 && !/menit|[′']/u.test(m[2]) ? 60 : 1) : NaN;
        });
        return result.every(Number.isFinite) ? result : null;
    };
    const registrationFields = [
        ['no', 'No. Alat', '#reg_nomor_alat'],
        ['nama', 'Nama Alat', '#reg_nama_alat'],
        ['spesifikasi', 'Spesifikasi', '#reg_spesifikasi'],
        ['resolusi', 'Resolusi', '#reg_resolusi'],
        ['fungsi', 'Fungsi', '#reg_fungsi'],
        ['merk', 'Merk', '#reg_merk'],
        ['type', 'Type', '#reg_type'],
        ['buatan', 'Buatan', '#reg_buatan'],
        ['seksi', 'Seksi Pemilik', '#reg_seksi'],
        ['periode', 'Periode Kalibrasi (bilangan bulat lebih dari 0)', '#reg_periode'],
        ['metode', 'Metode Kalibrasi', '#reg_metode'],
        ['tol', 'Standar Toleransi', '#reg_toleransi'],
        ['standar', 'Standar Uji', '#reg_standar_uji'],
        ['satuan', 'Satuan', '#reg_satuan'],
        ['trace', 'Traceability', '#reg_trace']
    ];
    const registrationMissing = input => registrationFields.filter(([key]) => {
        const raw = input[key];
        const text = typeof raw === 'string' || typeof raw === 'number' ? String(raw).trim() : '';
        if (!text) return true;
        if (key === 'periode') return !/^\d+$/.test(text) || Number(text) <= 0 || Number(text) > 2147483647;
        return key === 'seksi' && text === 'tambah';
    });
    const validStandards = rows => Array.isArray(rows) && rows.length === 4 && rows.every((row, i) => {
        if (!row || row.bagian !== (i === 3 ? 'SIKU' : 'PENGGARIS')) return false;
        if (typeof row.standar !== 'string' && typeof row.standar !== 'number') return false;
        const n = i === 3 ? angle(row.standar) : number(row.standar);
        return Number.isFinite(n) && n >= 0;
    });
    root.qaAF = {number, angle, correction, format, limits, registrationFields, registrationMissing, validStandards};
})(typeof window === 'undefined' ? globalThis : window);
