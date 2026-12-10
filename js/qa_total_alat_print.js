(function () {
    'use strict';

    var report = document.querySelector('.print-report');
    if (!report) return;

    // A3 landscape: 297 mm high, with 8 mm margins. Reserve 1 mm for print rounding.
    var contentWidthMm = 420 - 16;
    var contentHeightMm = 297 - 16 - 1;
    var cssPixelsPerMm = 96 / 25.4;
    var maxHeight = contentHeightMm * cssPixelsPerMm;

    function measurementStyles() {
        var result = '';
        Array.prototype.forEach.call(document.styleSheets, function (sheet) {
            if (!sheet.href || sheet.href.indexOf('/qa_total_alat.css') < 0) return;
            Array.prototype.forEach.call(sheet.cssRules, function (rule) {
                if (!rule.media || rule.media.mediaText !== 'print') return;
                Array.prototype.forEach.call(rule.cssRules, function (printRule) {
                    if (!printRule.selectorText || !printRule.style) return;
                    var selectors = printRule.selectorText.split(',').map(function (selector) {
                        return '#total-print-measure ' + selector.trim();
                    });
                    result += selectors.join(',') + '{' + printRule.style.cssText + '}\n';
                });
            });
        });
        if (!result) throw new Error('Print styles are unavailable.');
        return result;
    }

    function paginate() {
        var measure = document.createElement('div');
        var style = document.createElement('style');
        measure.id = 'total-print-measure';
        measure.style.cssText = 'position:fixed;left:-100000px;top:0;visibility:hidden;'
            + 'pointer-events:none;display:block;width:' + contentWidthMm + 'mm;';

        try {
            style.textContent = measurementStyles();
            document.head.appendChild(style);
            document.body.appendChild(measure);
            var output = document.createDocumentFragment();

            ['INTERNAL', 'EXTERNAL'].forEach(function (executor) {
                var sources = report.querySelectorAll('.report-page[data-executor="' + executor + '"]');
                if (!sources.length) return;
                var rows = [];
                var totals = [];
                Array.prototype.forEach.call(sources, function (source) {
                    Array.prototype.push.apply(rows, source.querySelectorAll('.tool-count-row'));
                    Array.prototype.push.apply(totals, source.querySelectorAll('.totals'));
                });

                var pages = [];
                function newPage() {
                    var page = sources[0].cloneNode(true);
                    Array.prototype.forEach.call(page.querySelectorAll('.tool-count-row, .totals'), function (row) {
                        row.remove();
                    });
                    if (rows.length) {
                        Array.prototype.forEach.call(page.querySelectorAll('.empty'), function (cell) {
                            cell.parentNode.remove();
                        });
                    }
                    measure.appendChild(page);
                    pages.push(page);
                    return page;
                }

                var current = newPage();
                rows.forEach(function (row) {
                    var copy = row.cloneNode(true);
                    current.querySelector('.total-matrix tbody').appendChild(copy);
                    if (current.getBoundingClientRect().height > maxHeight
                        && current.querySelectorAll('.tool-count-row').length > 1) {
                        copy.remove();
                        current = newPage();
                        current.querySelector('.total-matrix tbody').appendChild(copy);
                    }
                });

                // Totals stay with at least one tool row on the final page.
                var totalCopies = totals.map(function (row) { return row.cloneNode(true); });
                totalCopies.forEach(function (row) { current.querySelector('.total-matrix tbody').appendChild(row); });
                if (current.getBoundingClientRect().height > maxHeight
                    && current.querySelectorAll('.tool-count-row').length > 1) {
                    totalCopies.forEach(function (row) { row.remove(); });
                    var lastRow = current.querySelector('.tool-count-row:last-of-type');
                    lastRow.remove();
                    current = newPage();
                    current.querySelector('.total-matrix tbody').appendChild(lastRow);
                    totalCopies.forEach(function (row) { current.querySelector('.total-matrix tbody').appendChild(row); });
                }

                pages.forEach(function (page, index) {
                    page.querySelector('.page-number').textContent = 'Hal. ' + (index + 1) + '/' + pages.length;
                    // Keep the proven server pagination if a single unusually tall row cannot fit.
                    if (page.getBoundingClientRect().height > maxHeight + 1) {
                        throw new Error('A report row exceeds the available print height.');
                    }
                });
                pages.forEach(function (page) { output.appendChild(page); });
            });

            report.replaceChildren(output);
        } catch (error) {
            // The existing server-rendered pages remain printable if measurement is unavailable.
            console.warn('Laporan total alat: ' + error.message);
        } finally {
            measure.remove();
            style.remove();
        }
    }

    window.addEventListener('beforeprint', paginate);
}());
