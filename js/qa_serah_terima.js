(function () {
    'use strict';
    var config = window.stConfig;
    var tools = [];
    var chosen = Object.create(null);
    var documents = [];
    var busy = false;
    var requestVersion = 0;
    var selectedTab = 'process';
    var holdCount = 0;
    var documentPage = 1;
    var pageSize = 10;
    function isHistory(item) { return ['SELESAI', 'DIBATALKAN'].indexOf(item.status) >= 0; }
    var pendingRequests = 0;
    function kind() { return $('#handover-kind').val() || 'kalibrasi'; }
    function receiver() { return kind() === 'registrasi' ? 'Seksi' : 'QA'; }
    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }
    function notify(message) {
        BootstrapDialog.show({title: 'Serah Terima Alat Ukur', message: $('<div>').text(message)});
    }
    function request(action, values, done, method) {
        pendingRequests++;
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
            pendingRequests--;
            if (pendingRequests === 0) busy = false;
            $('#handover-kind, #section, #note, .st-mode-card, #handover-tabs button').prop('disabled', busy);
            updateSelection();
        });
    }
    function key(tool) {
        return tool.no_part.trim().toUpperCase();
    }
    var listMessage = 'Pilih seksi terlebih dahulu.';
    function selectedGroups() {
        var groups = Object.create(null);
        tools.forEach(function (tool) {
            if (!chosen[key(tool)]) return;
            var section = String(tool.seksi_pemilik || '').trim();
            var groupKey = section.toUpperCase();
            if (!groups[groupKey]) groups[groupKey] = {section: section, count: 0};
            groups[groupKey].count++;
        });
        return Object.keys(groups).sort().map(function (groupKey) { return groups[groupKey]; });
    }
    function updateSelection() {
        var count = Object.keys(chosen).length;
        var visible = $('#available .st-tool:enabled');
        var checked = visible.filter(':checked').length;
        $('#all-tools').prop({
            checked: visible.length > 0 && checked === visible.length,
            indeterminate: checked > 0 && checked < visible.length,
            disabled: visible.length === 0 || busy
        });
        $('#count').text(count + ' alat dipilih');
        var groupCount = selectedGroups().length;
        $('#selected-summary').text(kind() === 'registrasi' && groupCount ? groupCount + ' seksi · ' + groupCount + ' surat' : '');
        $('#submit')
            .text('Serahkan ke ' + receiver() + ' (' + count + ' alat)')
            .prop('disabled', busy || count === 0);
    }
    function renderPicker() {
        var target = $('#available');
        if (!target.length) {
            return;
        }
        var query = ($('#search-tools').val() || '').toLowerCase().trim();
        target.empty().toggleClass('st-unified-tools', kind() !== 'registrasi');
        if (kind() === 'registrasi') {
            var table = $('<table class="table table-bordered table-striped st-registration-table">')
                .append('<thead><tr><th>Pilih</th><th>Nomor / Nama Alat</th><th>Seksi Tujuan</th><th>Registrasi</th><th>Status</th></tr></thead>');
            var body = $('<tbody>');
            var sectionFilter = String($('#section').val() || '').trim().toUpperCase();
            var ordered = tools.slice().sort(function (first, second) {
                var a = String(first.seksi_pemilik || '').trim().toUpperCase();
                var b = String(second.seksi_pemilik || '').trim().toUpperCase();
                return a.localeCompare(b, 'id', {numeric: true})
                    || String(first.created_at || '').localeCompare(String(second.created_at || ''))
                    || first.no_part.localeCompare(second.no_part, 'id', {numeric: true});
            });
            $('#registration-queue-count').text('(' + ordered.filter(function (tool) { return !tool.status; }).length + ' alat)');
            ordered.forEach(function (tool) {
                var owner = String(tool.seksi_pemilik || '').trim();
                if (tool.status || (sectionFilter && owner.toUpperCase() !== sectionFilter)
                    || (tool.no_part + ' ' + tool.nama_part).toLowerCase().indexOf(query) < 0) return;
                var checkbox = $('<input type="checkbox" class="st-tool">')
                    .val(key(tool)).prop('checked', !!chosen[key(tool)]).prop('disabled', busy)
                    .attr('aria-label', 'Pilih ' + tool.no_part);
                var description = $('<td>').append(
                    $('<strong>').text(tool.no_part),
                    $('<div class="text-muted st-tool-name">').text(tool.nama_part)
                );
                body.append($('<tr>').attr('data-section', owner).append(
                    $('<td>').append($('<label class="st-table-check">').append(checkbox)),
                    description,
                    $('<td>').text(owner),
                    $('<td class="st-report-date">').text(date(tool.created_at)),
                    $('<td>').append($('<span class="st-hold-badge">').text('Belum Diserahkan'))
                ));
            });
            if (body.children().length) target.append($('<div class="table-responsive">').append(table.append(body)));
            else target.append($('<p class="st-empty text-muted">').text(query ? 'Alat tidak ditemukan.' : listMessage));
            updateSelection(); return;
        }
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
            var group = tool.kelompok_jadwal || 'lainnya';
            var due = tool.jadwal_kalibrasi ? date(tool.jadwal_kalibrasi) : '';
            var status = group === 'terlewat' ? 'Terlewat jadwal' : (group === 'hari_ini' ? 'Jadwal Hari Ini' : (due ? 'Terjadwal' : 'Belum dijadwalkan'));
            description.append($('<small>').addClass('st-due st-due-' + group).text(status + (due ? ' — ' + due : '')));
            target.append(label);
        });
        if (!target.children().length) {
            target.append($('<p class="st-empty text-muted">').text(tools.length ? 'Alat tidak ditemukan.' : listMessage));
        }
        updateSelection();
    }
    function loadTools() {
        var version = ++requestVersion;
        tools = [];
        chosen = Object.create(null);
        $('#search-tools').val('');
        var registration = kind() === 'registrasi';
        var section = registration ? '' : $('#section').val();
        listMessage = registration || section ? 'Memuat daftar alat…' : 'Pilih seksi terlebih dahulu.';
        renderPicker();
        if ((registration ? !config.qa : !config.give) || (!registration && !section)) {
            return;
        }
        request('tools', {seksi: section, jenis: kind()}, function (rows) {
            if (version === requestVersion) {
                tools = rows;
                listMessage = registration
                    ? 'Tidak ada alat siap diserahkan. Alat registrasi manual harus menyelesaikan kalibrasi pertama dan persetujuan terlebih dahulu.'
                    : 'Belum ada alat aktif pada seksi ini.';
                renderPicker();
            }
        }, 'GET');
    }
    $('#section').on('change', function () {
        if (kind() === 'registrasi') renderPicker();
        else loadTools();
    });
    function updateMode() {
        var registration = kind() === 'registrasi';
        $('#section-label').text(registration ? 'Filter Seksi Tujuan' : 'Seksi Pemilik');
        $('#section option[value=""]').text(registration ? 'Semua seksi' : '-- Pilih Seksi --');
        $('#registration-queue-heading').prop('hidden', !registration);
        var pendingView = registration && selectedTab === 'process';
        $('#registration-pending').prop('hidden', !pendingView);
        $('#document-area').appendTo(pendingView ? '#registration-pending-host' : '#document-home');
        $('.st-mode-card').each(function () { var active = $(this).attr('data-kind') === kind(); $(this).toggleClass('active', active).attr('aria-pressed', active ? 'true' : 'false'); });
        $('#mode-title').text(registration ? (config.qa ? 'Penyerahan Alat Registrasi' : 'Penerimaan Alat dari QA') : 'Serah Terima Kalibrasi');
        $('#handover-tabs button').each(function () { var active = $(this).attr('data-tab') === selectedTab; $(this).toggleClass('active', active).attr('aria-pressed', active ? 'true' : 'false'); });
        $('#handover-create').toggle(selectedTab === 'process' && (registration ? config.qa : config.give));
        $('#document-title').text(selectedTab === 'history' ? 'Riwayat Serah Terima' : 'Serah Terima dalam Proses');
        $('#search-doc').attr('placeholder', selectedTab === 'history' ? 'Cari riwayat: nomor dokumen, alat, atau seksi' : 'Cari proses: nomor dokumen, alat, atau seksi');
        renderDocuments();
    }
    $('.st-mode-card').on('click', function () {
        if (busy) return;
        $('#handover-kind').val($(this).attr('data-kind')).trigger('change');
    });
    $('#handover-tabs').on('click', '[data-tab]', function () { if (!busy) { selectedTab = $(this).attr('data-tab'); documentPage = 1; updateMode(); } });
    $('#handover-kind').on('change', function () {
        selectedTab = 'process';
        documentPage = 1;
        if (kind() === 'registrasi' && config.qa) $('#section').val('');
        updateMode();
        loadTools();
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
        $('#available .st-tool:enabled').each(function () {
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
        if (busy || !Object.keys(chosen).length) return;
        var registration = kind() === 'registrasi';
        var selection = Object.keys(chosen);
        var groups = selectedGroups();
        var preview = $('<div>').append($('<p>').text(registration
            ? selection.length + ' alat akan diserahkan dalam ' + groups.length + ' surat terpisah:'
            : 'Serahkan ' + selection.length + ' alat ke QA?'));
        if (registration) {
            var list = $('<ul class="st-letter-preview">');
            groups.forEach(function (group) {
                list.append($('<li>').text(group.section + ' — ' + group.count + ' alat · 1 surat'));
            });
            preview.append(list);
        }
        var notePicker = $('<div class="st-note-picker">');
        notePicker.append('<div class="st-note-header"><span>Nomor / Nama Alat</span><span>Keterangan (opsional)</span></div>');
        selection.forEach(function (number) {
            var tool = tools.filter(function (item) { return key(item) === number; })[0];
            var row = $('<div class="st-note-row">');
            row.append($('<div class="st-note-tool">').append($('<strong>').text(tool ? tool.no_part : number), $('<div>').text(tool ? tool.nama_part : '')));
            row.append($('<textarea class="form-control st-item-note" rows="2" maxlength="2000" placeholder="Keterangan opsional...">').attr('data-no-alat', number).attr('aria-label', 'Keterangan ' + number));
            notePicker.append(row);
        });
        preview.append(notePicker);
        BootstrapDialog.confirm({
            title: 'Konfirmasi Penyerahan Alat',
            btnCancelLabel: 'Tutup',
            btnOKLabel: 'Konfirmasi',
            message: preview,
            callback: function (yes) {
                if (!yes || busy) return;
                busy = true;
                $('#submit, #handover-kind, #section, #note, .st-mode-card, #handover-tabs button')
                    .prop('disabled', true);
                request('create', {
                    jenis: kind(), seksi: registration ? '' : $('#section').val(),
                    numbers: selection, notes: JSON.stringify(notePicker.find('.st-item-note').map(function () { return {no_alat: $(this).attr('data-no-alat'), keterangan: $(this).val()}; }).get())
                }, function (data) {
                    chosen = Object.create(null);
                    selectedTab = 'process';
                    documentPage = 1;
                    updateMode();
                    $('#note').val('');
                    loadTools();
                    loadDocuments();
                    if (registration) {
                        $('#registration-pending').prop('open', true);
                        var success = $('<div>').append($('<p>').text(
                            data.documents.length + ' surat dibuat. Menunggu penerimaan fisik oleh Seksi.'
                        ));
                        var printButtons = [{
                            label: 'Tutup',
                            cssClass: 'btn-default',
                            action: function (dialog) { dialog.close(); }
                        }];
                        data.documents.forEach(function (doc) {
                            success.append($('<p>').append(
                                $('<strong>').text(doc.seksi + ' — ' + doc.jumlah_alat + ' alat')
                            ));
                            printButtons.push({
                                label: 'Lihat / Cetak',
                                cssClass: 'btn-success',
                                action: function () {
                                    window.location.href = 'cetak.php?id=' + encodeURIComponent(doc.id);
                                }
                            });
                        });
                        BootstrapDialog.show({
                            title: 'Penyerahan Berhasil',
                            message: success,
                            buttons: printButtons
                        });
                    } else notify('Dokumen ' + data.nomor + ' dibuat. Menunggu penerimaan fisik oleh QA.');
                });
            }
        }).setSize(BootstrapDialog.SIZE_WIDE);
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
        {key: 'cancel-registration', state: 'MENUNGGU_SEKSI', allowed: config.qa, label: 'Batalkan Penyerahan', style: 'btn-default'},
        {key: 'cancel', state: 'MENUNGGU_QA', allowed: config.give, label: 'Batalkan Alat', style: 'btn-default'}
    ];
    function appendReportRow(body, doc) {
        var row = $('<tr class="st-report-row">').attr('data-id', doc.id);
        var counts = {};
        doc.items.forEach(function (item) {
            counts[item.status] = (counts[item.status] || 0) + 1;
        });
        row.append($('<td>').append($('<strong>').text(doc.nomor), $('<div class="st-document-kind">').text(doc.jenis === 'registrasi' ? 'Registrasi · QA → Seksi' : '')));
        if (doc.alasan_luar_jadwal) row.find('td').first().append($('<div class="st-document-kind">').text('Di Luar Jadwal: ' + doc.alasan_luar_jadwal));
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
            var applicable = doc.jenis === 'registrasi' ? ['finish','cancel-registration'] : ['receive','return','finish','cancel'];
            if (applicable.indexOf(action.key) >= 0 && action.allowed && counts[action.state]) {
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
        var processCount = kind() === 'registrasi' && config.qa ? holdCount : 0;
        var historyCount = 0;
        var filtered = [];
        documents.forEach(function (original) {
            if ((original.jenis || 'kalibrasi') !== kind()) return;
            original.items.forEach(function (item) { if (isHistory(item)) historyCount++; else processCount++; });
            var doc = $.extend({}, original);
            doc.items = original.items.filter(function (item) { return selectedTab === 'history' ? isHistory(item) : !isHistory(item); });
            if (!doc.items.length) return;
            var haystack = (doc.jenis || 'kalibrasi') + ' ' + doc.nomor + ' ' + doc.seksi + ' ' + doc.items.map(function (item) {
                return item.no_alat + ' ' + item.nama_alat;
            }).join(' ');
            if (haystack.toLowerCase().indexOf(query) < 0) {
                return;
            }
            filtered.push(doc);
        });
        $('#process-count').text('(' + processCount + ')');
        $('#history-count').text('(' + historyCount + ')');
        var pendingCount = documents.reduce(function (count, doc) {
            if (doc.jenis !== 'registrasi') return count;
            return count + doc.items.filter(function (item) {
                return item.status === 'MENUNGGU_SEKSI';
            }).length;
        }, 0);
        $('#registration-pending-count').text('(' + pendingCount + ' alat)');
        var totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
        documentPage = Math.min(documentPage, totalPages);
        var pagination = $('#document-pagination').empty();
        if (filtered.length) {
            var first = (documentPage - 1) * pageSize;
            pagination.append($('<span class="text-muted">').text((first + 1) + '–' + Math.min(first + pageSize, filtered.length) + ' dari ' + filtered.length + ' dokumen'));
            if (totalPages > 1) pagination.append($('<div class="st-actions">').append(
                $('<button type="button" class="btn btn-default btn-sm">').attr('data-page', documentPage - 1).prop('disabled', documentPage === 1).text('Sebelumnya'),
                $('<span class="btn btn-default btn-sm disabled">').text('Halaman ' + documentPage + ' / ' + totalPages),
                $('<button type="button" class="btn btn-default btn-sm">').attr('data-page', documentPage + 1).prop('disabled', documentPage === totalPages).text('Berikutnya')));
        }
        filtered.slice((documentPage - 1) * pageSize, documentPage * pageSize).forEach(function (doc) {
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
            target.append($('<p class="text-muted st-empty">').text(query ? 'Dokumen tidak ditemukan.' : (selectedTab === 'history' ? 'Belum ada riwayat serah terima selesai atau dibatalkan.' : 'Belum ada dokumen serah terima yang sedang diproses.')));
        }
    }
    function loadHoldCount() {
        if (!config.qa) return;
        request('hold_count', {}, function (data) { holdCount = Number(data.count) || 0; renderDocuments(); }, 'GET');
    }
    function loadDocuments() {
        loadHoldCount();
        $('#documents').text('Memuat riwayat…');
        request('list', {}, function (rows) { documents = rows; renderDocuments(); }, 'GET');
    }
    $('#reload').on('click', function () { loadDocuments(); loadTools(); });
    $('#search-doc').on('input', function () { documentPage = 1; renderDocuments(); });
    $('#document-pagination').on('click', '[data-page]', function () { if (!busy) { documentPage = Number($(this).attr('data-page')); renderDocuments(); } });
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
            return selectedTab === 'process' && item.status === action.state && !isHistory(item);
        });
        if (!eligible.length) {
            notify('Status alat sudah berubah. Muat ulang riwayat.');
            return;
        }
        var content = $('<div>').append($('<p>').text(doc.nomor + ' · ' + doc.seksi));
        var selectAll = $('<input type="checkbox" checked>');
        content.append($('<label class="st-all">').append(selectAll, document.createTextNode(' Pilih semua alat pada tahap ini')));
        var picker = $('<div class="st-note-picker st-action-picker">');
        var canEditNotes = actionKey === 'return';
        picker.toggleClass('st-checkbox-picker', !canEditNotes);
        if (canEditNotes) {
            picker.append('<div class="st-note-header"><span>Nomor / Nama Alat</span><span>Keterangan (opsional)</span></div>');
        }
        eligible.forEach(function (item) {
            var row = $('<div class="st-note-row">');
            var nonOk = canEditNotes && item.calibration_non_ok;
            var itemNumber = $('<strong>').text(item.no_alat).toggleClass('text-danger', !!nonOk);
            row.append($('<label class="st-note-tool">')
                .append($('<input type="checkbox" class="st-action-item" checked>').val(item.id))
                .append($('<span>').append(itemNumber, $('<span class="st-note-name">').text(item.nama_alat))));
            if (canEditNotes) {
                var initialNote = item.keterangan || '';
                if (nonOk) {
                    var conditionNote = 'Kondisi alat (' + item.calibration_status + ')';
                    if (initialNote === item.calibration_status) initialNote = '';
                    else if (initialNote.indexOf(item.calibration_status + ' · ') === 0) initialNote = initialNote.slice(item.calibration_status.length + 3);
                    if (initialNote.toUpperCase().indexOf(conditionNote.toUpperCase()) < 0) initialNote = conditionNote + (initialNote ? ' · ' + initialNote : '');
                }
                row.append($('<textarea class="form-control st-item-note" rows="2" maxlength="2000" placeholder="Keterangan opsional...">').attr('data-item-id', item.id).attr('aria-label', 'Keterangan ' + item.no_alat).val(initialNote));
            }
            picker.append(row);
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
        if (actionKey.indexOf('cancel') === 0) {
            content.append($('<div class="form-group">').append($('<label>').text('Alasan pembatalan'), reason));
        }
        BootstrapDialog.show({
            title: action.label,
            size: BootstrapDialog.SIZE_WIDE,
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
                    if (canEditNotes) {
                        var missing = eligible.filter(function (item) { return selected.indexOf(String(item.id)) >= 0 && item.calibration_ready === false; });
                        if (missing.length) {
                            notify('No. alat ' + missing.map(function (item) { return item.no_alat; }).join(', ') + ' belum dilakukan kalibrasi pada serah terima ini atau hasil terakhir ditolak.');
                            return;
                        }
                    }
                    if (actionKey.indexOf('cancel') === 0 && !reason.val().trim()) {
                        reason.focus();
                        return;
                    }
                    busy = true;
                    dialog.close();
                    var payload = {id: doc.id, items: selected, reason: reason.val()};
                    if (canEditNotes) {
                        payload.notes = JSON.stringify(picker.find('.st-action-item:checked').map(function () { return {id: this.value, keterangan: $(this).closest('.st-note-row').find('.st-item-note').val()}; }).get());
                    }
                    request(actionKey === 'cancel-registration' ? 'cancel' : actionKey, payload, function () {
                        loadDocuments();
                        loadTools();
                    });
                }
            }]
        });
    });
    if (new URLSearchParams(window.location.search).get('jenis') === 'registrasi') $('#handover-kind').val('registrasi');
    $('#handover-kind').trigger('change');
    if ($('#documents').length) { loadDocuments(); }
}());
