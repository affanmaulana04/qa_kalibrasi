(function(root) {
    'use strict';
    // Read the current form: hidden fields and labels belonging to another input
    // (for example the optional date beside Periode) must not become mandatory.
    function inspect(scope, isVisible) {
        if (!scope) return [];
        const labels = Array.from(scope.querySelectorAll('label'));
        const missing = [];
        for (const field of scope.querySelectorAll('input,select,textarea')) {
            if (field.type === 'hidden' || !isVisible(field) || (field.disabled && field.id !== 'reg_nomor_alat')) continue;
            let ownLabels = field.id ? labels.filter(label => label.htmlFor === field.id) : [];
            if (!ownLabels.length) {
                for (let parent = field.parentElement; parent; parent = parent.parentElement) {
                    ownLabels = Array.from(parent.children).filter(child => child.tagName === 'LABEL');
                    if (ownLabels.length || parent === scope) break;
                }
            }
            const label = ownLabels.map(item => item.textContent).join(' ').trim();
            if (!field.required && !label.includes('*')) continue;
            const value = String(field.value ?? '').trim();
            let empty = field.type === 'file' ? !field.files?.length
                : ['checkbox', 'radio'].includes(field.type) ? !field.checked : !value;
            if (field.id === 'reg_seksi' && value === 'tambah') empty = true;
            if (field.id === 'reg_periode' && (!/^\d+$/.test(value) || Number(value) <= 0 || Number(value) > 2147483647)) empty = true;
            if (empty) missing.push({field, label: label.replace(/\*/g, '').replace(/\s+/g, ' ').trim()
                || field.getAttribute('aria-label') || field.getAttribute('data-key') || field.id || 'Isian wajib'});
        }
        return missing;
    }
    root.qaRequired = {inspect};
})(typeof window === 'undefined' ? globalThis : window);
