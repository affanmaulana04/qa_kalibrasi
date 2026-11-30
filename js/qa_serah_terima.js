(function () {
    'use strict';
    var config = window.stConfig;
    var tools = [];
    var chosen = {};
    var documents = [];
    var busy = false;
    var requestVersion = 0;
    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }
    function notify(message) {
        BootstrapDialog.show({title: 'Serah Terima Alat Ukur', message: $('<div>').text(message)});
    }
    function request(action, values, done, method) {
        $.ajax({
            url: 'api.php', type: method || 'POST', dataType: 'json',
            data: $.extend({action: action, csrf: config.csrf}, values)
        }).done(function (result) {
            if (result.status !== 'success') {
                notify(result.message || 'Proses gagal.');
                return;
            }
            done(result.data);
        }).fail(function (xhr) {
            notify(xhr.responseJSON ? xhr.responseJSON.message : 'Koneksi gagal. Muat ulang dan periksa status terakhir.');
        }).always(function () {
            busy = false;
            $('#submit').prop('disabled', Object.keys(chosen).length === 0);
        });
    }
    function key(tool) {
        return tool.no_part.trim().toUpperCase();
    }
    var listMessage = 'Pilih seksi terlebih dahulu.';
    function updateSelection() {
        var count = Object.keys(chosen).length;
        var visible = $('#available input:enabled');
        var checked = visible.filter(':checked').length;
        $('#all-tools').prop({
            checked: visible.length > 0 && checked === visible.length,
            indeterminate: checked > 0 && checked < visible.length,
            disabled: visible.length === 0 || busy
        });
        $('#count').text(count + ' alat dipilih');
        $('#submit').text('Serahkan ke QA (' + count + ' alat)').prop('disabled', busy || count === 0);
    }
    function renderPicker() {
        var target = $('#available');
        if (!target.length) {
            return;
        }
        var query = ($('#search-tools').val() || '').toLowerCase().trim();
        target.empty();
        tools.forEach(function (tool) {
            if ((tool.no_part + ' ' + tool.nama_part).toLowerCase().indexOf(query) < 0) {
                return;
            }
            var label = $('<label class="st-row">');
            var checkbox = $('<input type="checkbox" class="st-tool">')
                .val(key(tool))
                .prop('checked', !!chosen[key(tool)])
                .prop('disabled', !!tool.status || busy);
            var description = $('<span>')
                .append($('<strong>').text(tool.no_part))
                .append(document.createTextNode(' — ' + tool.nama_part));
            label.append(checkbox, description);
            if (tool.status) {
                label.addClass('disabled');
                description.append($('<small>').text('Sedang diserahterimakan · dokumen #' + tool.dokumen_id));
            }
            target.append(label);
        });
        if (!target.children().length) {
            target.append($('<p class="st-empty text-muted">').text(tools.length ? 'Alat tidak ditemukan.' : listMessage));
        }
        updateSelection();
    }
    $('#section').on('change', function () {
        var version = ++requestVersion;
        tools = [];
        chosen = {};
        $('#search-tools').val('');
        listMessage = this.value ? 'Memuat daftar alat…' : 'Pilih seksi terlebih dahulu.';
        renderPicker();
        if (!this.value) {
            return;
        }
        request('tools', {seksi: this.value}, function (rows) {
            if (version === requestVersion) {
                tools = rows;
                listMessage = 'Belum ada alat aktif pada seksi ini.';
                renderPicker();
            }
        }, 'GET');
    });
    $('#search-tools').on('input', renderPicker);
    $('#available').on('change', '.st-tool', function () {
        if (this.checked) {
            chosen[this.value] = true;
        } else {
            delete chosen[this.value];
        }
        updateSelection();
    });
    $('#all-tools').on('change', function () {
        var checked = this.checked;
        $('#available input:enabled').each(function () {
            this.checked = checked;
            if (checked) {
                chosen[this.value] = true;
            } else {
                delete chosen[this.value];
            }
        });
        updateSelection();
    });
    $('#submit').on('click', function () {
        if (busy) { return; }
        BootstrapDialog.confirm('Serahkan ' + Object.keys(chosen).length + ' alat ke QA?', function (yes) {
            if (!yes || busy) { return; }
            busy = true;
            $('#submit').prop('disabled', true);
            request('create', {seksi: $('#section').val(), numbers: Object.keys(chosen), note: $('#note').val()}, function (data) {
                chosen = {};
                $('#note').val('');
                $('#section').trigger('change');
                loadDocuments();
                notify('Dokumen ' + data.nomor + ' dibuat. Menunggu penerimaan fisik oleh QA.');
            });
        });
    });
    function date(value) {
        if (!value) { return '-'; }
        return value.slice(0, 10).split('-').reverse().join('-');
    }
    var statusNames = {
        MENUNGGU_QA: 'Menunggu QA',
        DI_QA: 'Di QA',
        MENUNGGU_SEKSI: 'Menunggu Seksi',
        SELESAI: 'Selesai',
        DIBATALKAN: 'Dibatalkan'
    };
    var reportActions = [
        {key: 'receive', state: 'MENUNGGU_QA', allowed: config.qa, label: 'Terima di QA', style: 'btn-primary'},
        {key: 'return', state: 'DI_QA', allowed: config.qa, label: 'Kembalikan Alat', style: 'btn-default'},
        {key: 'finish', state: 'MENUNGGU_SEKSI', allowed: config.give, label: 'Konfirmasi Diterima Seksi', style: 'btn-success'},
        {key: 'cancel', state: 'MENUNGGU_QA', allowed: config.give, label: 'Batalkan Alat', style: 'btn-default'}
    ];
    function appendReportRow(body, doc) {
        var row = $('<tr class="st-report-row">').attr('data-id', doc.id);
        var counts = {};
        doc.items.forEach(function (item) {
            counts[item.status] = (counts[item.status] || 0) + 1;
        });
        row.append($('<td>').append($('<strong>').text(doc.nomor)));
        row.append($('<td class="st-report-date">').text(date(doc.dibuat_at)));
        row.append($('<td>').text(doc.seksi));
        row.append($('<td class="text-center">').text(doc.items.length));
        var statuses = $('<td>');
        Object.keys(counts).forEach(function (state) {
            statuses.append($('<div class="st-report-status">').text((statusNames[state] || state) + ' (' + counts[state] + ')'));
        });
        row.append(statuses, $('<td>').text(doc.pemberi));
        var actions = $('<div class="st-actions">');
        reportActions.forEach(function (action) {
            if (action.allowed && counts[action.state]) {
                actions.append($('<button type="button" class="btn btn-sm">')
                    .addClass(action.style)
                    .attr('data-report-action', action.key)
                    .text(action.label + ' (' + counts[action.state] + ')'));
            }
        });
        actions.append($('<a class="btn btn-default btn-sm">')
            .attr('href', 'cetak.php?id=' + encodeURIComponent(doc.id))
            .text('Lihat / Cetak'));
        row.append($('<td>').append(actions));
        body.append(row);
    }
    function renderDocuments() {
        var target = $('#documents').empty();
        var query = ($('#search-doc').val() || '').toLowerCase().trim();
        var groups = Object.create(null);
        documents.forEach(function (doc) {
            var haystack = doc.nomor + ' ' + doc.seksi + ' ' + doc.items.map(function (item) {
                return item.no_alat + ' ' + item.nama_alat;
            }).join(' ');
            if (haystack.toLowerCase().indexOf(query) < 0) {
                return;
            }
            var groupKey = config.qa ? doc.seksi.trim().toUpperCase() : 'REPORTS';
            if (!groups[groupKey]) {
                groups[groupKey] = {label: doc.seksi, docs: []};
            }
            groups[groupKey].docs.push(doc);
        });
        Object.keys(groups).sort(function (first, second) {
            return groups[first].label.localeCompare(groups[second].label);
        }).forEach(function (groupKey) {
            var group = groups[groupKey];
            var section = $('<section class="st-report-group">');
            if (config.qa) {
                section.append($('<h4 class="st-report-section">').text(group.label));
            }
            var table = $('<table class="table table-bordered table-striped st-report-table">');
            table.append('<thead><tr><th>No. Laporan</th><th>Tanggal</th><th>Seksi</th><th>Jumlah Alat</th><th>Status</th><th>Pemberi</th><th>Aksi</th></tr></thead>');
            var body = $('<tbody>');
            group.docs.forEach(function (doc) {
                appendReportRow(body, doc);
            });
            table.append(body);
            section.append($('<div class="table-responsive">').append(table));
            target.append(section);
        });
        if (!target.children().length) {
            target.append('<p class="text-muted st-empty">Belum ada dokumen yang sesuai.</p>');
        }
    }
    function loadDocuments() {
        $('#documents').text('Memuat riwayat…');
        request('list', {}, function (rows) { documents = rows; renderDocuments(); }, 'GET');
    }
    $('#reload').on('click', loadDocuments);
    $('#search-doc').on('input', renderDocuments);
    $('#documents').on('click', '[data-report-action]', function () {
        if (busy) {
            return;
        }
        var row = $(this).closest('.st-report-row');
        var documentId = row.attr('data-id');
        var actionKey = $(this).attr('data-report-action');
        var doc = documents.filter(function (item) {
            return String(item.id) === documentId;
        })[0];
        var action = reportActions.filter(function (item) {
            return item.key === actionKey && item.allowed;
        })[0];
        if (!doc || !action) {
            return;
        }
        var eligible = doc.items.filter(function (item) {
            return item.status === action.state;
        });
        if (!eligible.length) {
            notify('Status alat sudah berubah. Muat ulang riwayat.');
            return;
        }
        var content = $('<div>').append($('<p>').text(doc.nomor + ' · ' + doc.seksi));
        var selectAll = $('<input type="checkbox" checked>');
        content.append($('<label class="st-all">').append(selectAll, document.createTextNode(' Pilih semua alat pada tahap ini')));
        var picker = $('<div class="st-list st-action-picker">');
        eligible.forEach(function (item) {
            picker.append($('<label class="st-row">')
                .append($('<input type="checkbox" class="st-action-item" checked>').val(item.id))
                .append($('<span>').text(item.no_alat + ' — ' + item.nama_alat)));
        });
        selectAll.on('change', function () {
            picker.find('input').prop('checked', this.checked);
        });
        picker.on('change', 'input', function () {
            var count = picker.find('input:checked').length;
            selectAll.prop({checked: count === eligible.length, indeterminate: count > 0 && count < eligible.length});
        });
        content.append(picker);
        var reason = $('<textarea class="form-control" maxlength="2000" placeholder="Alasan pembatalan">');
        if (actionKey === 'cancel') {
            content.append($('<div class="form-group">').append($('<label>').text('Alasan pembatalan'), reason));
        }
        BootstrapDialog.show({
            title: action.label,
            message: content,
            buttons: [{label: 'Tutup', action: function (dialog) { dialog.close(); }}, {
                label: 'Konfirmasi', cssClass: 'btn-primary', action: function (dialog) {
                    if (busy) {
                        return;
                    }
                    var selected = picker.find('input:checked').map(function () {
                        return this.value;
                    }).get();
                    if (!selected.length) {
                        notify('Pilih minimal satu alat untuk diproses.');
                        return;
                    }
                    if (actionKey === 'cancel' && !reason.val().trim()) {
                        reason.focus();
                        return;
                    }
                    busy = true;
                    dialog.close();
                    request(actionKey, {id: doc.id, items: selected, reason: reason.val()}, function () {
                        loadDocuments();
                        $('#section').trigger('change');
                    });
                }
            }]
        });
    });
    if ($('#section').val()) { $('#section').trigger('change'); }
    if ($('#documents').length) { loadDocuments(); }
}());
