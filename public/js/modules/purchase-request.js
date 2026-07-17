(function (factory) {
    function boot() {
        if (typeof window.jQuery === 'function') {
            factory(window.jQuery);
        }
    }

    if (typeof window.jQuery === 'function') {
        boot();
    } else {
        window.addEventListener('app:ready', boot, { once: true });
    }
})(function ($) {
    'use strict';

    const config = window.PurchaseRequestModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-pr-modal]');
    const $detailModal = $('[data-pr-detail-modal]');
    const $form = $('[data-pr-form]');
    const $items = $('[data-pr-items]');
    const template = $('[data-pr-item-template]').html();
    let table = null;
    let itemIndex = 0;
    let filterTimer = null;

    function newCommandKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function notify(type, message) {
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
            return;
        }

        if (type === 'error') {
            alert(message);
        }
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(Number(value || 0)) : 'Rp ' + Number(value || 0).toLocaleString('id-ID');
    }

    function number(value, digits = 2) {
        return window.App?.formatNumber ? window.App.formatNumber(Number(value || 0), digits) : Number(value || 0).toLocaleString('id-ID');
    }

    function formatDate(value) {
        return window.App?.formatDate ? window.App.formatDate(value) : (value || '-');
    }

    function resourceUrl(id, action) {
        return String(config.baseUrl || '').replace(/\/$/, '') + '/' + id + (action ? '/' + action : '');
    }

    function statusBadge(label, color) {
        const colors = {
            gray: 'border-gray-200 bg-gray-50 text-gray-700',
            amber: 'border-amber-200 bg-amber-50 text-amber-800',
            emerald: 'border-emerald-200 bg-emerald-50 text-emerald-800',
            rose: 'border-rose-200 bg-rose-50 text-rose-800',
            blue: 'border-blue-200 bg-blue-50 text-blue-800',
        };

        return '<span class="inline-flex rounded-full border px-2 py-1 text-xs font-semibold ' + (colors[color] || colors.gray) + '">' + escapeHtml(label) + '</span>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada Permintaan Pembelian.',
            info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
            infoEmpty: 'Tidak ada data',
            lengthMenu: 'Tampilkan _MENU_ data',
            loadingRecords: 'Memuat...',
            processing: 'Memproses...',
            search: 'Cari:',
            zeroRecords: 'Data tidak ditemukan',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        };
    }

    function actionButtons(row) {
        const buttons = [
            '<button type="button" data-pr-detail="' + row.id + '" class="rounded-lg border border-gray-200 px-2 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50">Detail</button>',
        ];
        if (row.can_edit) {
            buttons.push('<button type="button" data-pr-edit="' + row.id + '" class="rounded-lg border border-sky-200 px-2 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50">Edit</button>');
        }
        if (row.can_submit) {
            buttons.push('<button type="button" data-pr-action="submit" data-pr-id="' + row.id + '" class="rounded-lg border border-emerald-200 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Ajukan</button>');
        }
        if (row.can_cancel) {
            buttons.push('<button type="button" data-pr-action="cancel" data-pr-id="' + row.id + '" class="rounded-lg border border-amber-200 px-2 py-1 text-xs font-semibold text-amber-700 hover:bg-amber-50">Batalkan</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-pr-action="delete" data-pr-id="' + row.id + '" class="rounded-lg border border-rose-200 px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-1">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#purchase-requests-table').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.search = { value: $('#pr-search').val() || '', regex: false };
                    params.branch_id = $('#pr-branch-filter').val();
                    params.warehouse_id = $('#pr-warehouse-filter').val();
                    params.status = $('#pr-status-filter').val();
                    params.priority = $('#pr-priority-filter').val();
                    params.requested_by = $('#pr-requester-filter').val();
                    params.date_from = $('#pr-date-from').val();
                    params.date_to = $('#pr-date-to').val();
                },
            },
            order: [[1, 'desc']],
            columns: [
                { data: 'request_number', name: 'request_number' },
                { data: 'request_date_label', name: 'request_date' },
                { data: 'requester_name', name: 'requester.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'warehouse_name', name: 'warehouse.name', orderable: false },
                { data: 'product_count', name: 'product_count', searchable: false },
                { data: 'total_quantity_label', name: 'total_quantity', searchable: false },
                { data: 'priority_label', name: 'priority', render: function (value, _type, row) {
                    const color = row.priority === 'urgent' ? 'rose' : (row.priority === 'high' ? 'amber' : (row.priority === 'low' ? 'gray' : 'blue'));
                    return statusBadge(value, color);
                } },
                { data: 'status_label', name: 'status', render: function (value, _type, row) { return statusBadge(value, row.status_badge); } },
                { data: null, orderable: false, searchable: false, render: function (_value, _type, row) { return actionButtons(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function scheduleReload() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 250);
    }

    function openModal(title) {
        $('[data-pr-modal-title]').text(title);
        $('body').addClass('overflow-hidden');
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
        if ($detailModal.hasClass('hidden')) {
            $('body').removeClass('overflow-hidden');
        }
    }

    function openDetail() {
        $('body').addClass('overflow-hidden');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function closeDetail() {
        $detailModal.addClass('hidden').removeClass('flex');
        if ($modal.hasClass('hidden')) {
            $('body').removeClass('overflow-hidden');
        }
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500');
    }

    function showErrors(errors) {
        Object.entries(errors || {}).forEach(function ([field, messages]) {
            const root = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + field + '"], [data-error-for="' + root + '"]').first();
            $error.text(messages[0]).removeClass('hidden');
        });
    }

    function resetForm() {
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $('[data-pr-method]').val('POST');
        $('[data-pr-idempotency-key]').val(newCommandKey());
        $('[data-pr-lock-version]').val('0');
        $('#pr-date').val(config.today);
        $items.empty();
        $('[data-pr-existing-attachments]').empty();
        itemIndex = 0;
        addItem();
        clearErrors();
        filterWarehouseOptions();
        updateSummary();
    }

    function addItem(item) {
        const index = itemIndex++;
        const html = String(template || '').replaceAll('__INDEX__', String(index));
        const $row = $(html);
        $items.append($row);
        if (item) {
            $row.find('[data-pr-product]').val(item.medicine_id);
            $row.find('[data-pr-qty]').val(item.requested_quantity);
            $row.find('input[name$="[notes]"]').val(item.notes || '');
            applyProduct($row, false);
        }

        return $row;
    }

    function filterWarehouseOptions() {
        const branchId = String($('#pr-branch').val() || '');
        $('#pr-warehouse option').each(function () {
            const optionBranch = String($(this).data('branch-id') || '');
            const visible = !$(this).val() || !optionBranch || !branchId || optionBranch === branchId;
            $(this).prop('hidden', !visible).prop('disabled', !visible);
        });
        if ($('#pr-warehouse option:selected').prop('disabled')) {
            $('#pr-warehouse').val('');
        }
    }

    function applyProduct($row, fetchInsight = true) {
        const $option = $row.find('[data-pr-product] option:selected');
        const productId = $option.val();
        $row.find('[data-pr-unit-id]').val($option.data('unit-id') || '');
        $row.find('[data-pr-unit]').text($option.data('unit') || '-');
        $row.data('last-price', 0);
        updateSummary();

        if (!productId || !fetchInsight) {
            if (productId) {
                loadInsight($row, productId);
            }
            return;
        }
        loadInsight($row, productId);
    }

    function loadInsight($row, productId) {
        const branchId = $('#pr-branch').val();
        const warehouseId = $('#pr-warehouse').val();
        if (!branchId || !warehouseId) {
            $row.find('[data-pr-insight]').addClass('hidden');
            return;
        }

        const url = String(config.insightUrl || '').replace('__ID__', encodeURIComponent(productId));
        $.getJSON(url, { branch_id: branchId, warehouse_id: warehouseId })
            .done(function (response) {
                const data = response.data || {};
                const product = data.product || {};
                const stock = data.stock || {};
                const sales = data.sales || {};
                const purchase = data.purchase || {};
                $row.data('last-price', Number(purchase.last_purchase_price || 0));
                $row.find('[data-pr-unit-id]').val(product.unit_id || '');
                $row.find('[data-pr-unit]').text(product.unit || '-');
                $row.find('[data-pr-product-info]').html(
                    '<strong>' + escapeHtml(product.name || '-') + '</strong><br>SKU: ' + escapeHtml(product.sku || '-') + '<br>Kategori: ' + escapeHtml(product.category || '-') + '<br>Rak: ' + escapeHtml(product.rack || '-')
                );
                $row.find('[data-pr-stock-info]').html(
                    'Saat ini: <strong>' + number(stock.current) + '</strong><br>Min / Maks: ' + number(stock.minimum) + ' / ' + number(stock.maximum) + '<br>Dalam PO: ' + number(stock.ordered) + '<br>Tersedia: <strong>' + number(stock.available) + '</strong><br>Estimasi tiba: ' + escapeHtml(formatDate(stock.estimated_arrival))
                );
                $row.find('[data-pr-sales-info]').html(
                    'Rata-rata/bulan: <strong>' + number(sales.average_monthly) + '</strong><br>Bulan berjalan: ' + number(sales.current_month) + '<br>Estimasi habis: ' + escapeHtml(formatDate(sales.estimated_stockout))
                );
                $row.find('[data-pr-purchase-info]').html(
                    'Supplier utama: <strong>' + escapeHtml(purchase.primary_supplier || '-') + '</strong><br>Harga terakhir: ' + escapeHtml(purchase.last_purchase_price_label || money(0)) + '<br>Tanggal terakhir: ' + escapeHtml(formatDate(purchase.last_purchase_date)) + '<br>Lead time: ' + number(purchase.lead_time_days, 0) + ' hari'
                );
                const warnings = data.warnings || [];
                $row.find('[data-pr-warnings]').toggleClass('hidden', !warnings.length).html(warnings.map(function (warning) { return '<p>' + escapeHtml(warning) + '</p>'; }).join(''));
                renderRecommendations($row, data);
                $row.find('[data-pr-insight]').removeClass('hidden');
                updateSummary();
            })
            .fail(function (xhr) {
                notify('error', xhr.responseJSON?.message || 'Informasi produk tidak dapat dimuat.');
            });
    }

    function recommendationRows(data) {
        const stock = data.stock || {};
        const purchase = data.purchase || {};
        const rows = [];
        const current = Number(stock.current || 0);
        const minimum = Number(stock.minimum || 0);
        const ordered = Number(stock.ordered || 0);

        if (current < minimum) {
            rows.push({
                title: 'Stok berada di bawah batas minimum',
                message: 'Disarankan segera membuat Purchase Order setelah Permintaan Pembelian disetujui.',
                tone: 'rose',
            });
        }

        if (ordered > 0) {
            rows.push({
                title: 'Produk masih memiliki Purchase Order aktif',
                message: 'Pertimbangkan menunggu barang datang sebelum membuat permintaan baru.',
                tone: 'amber',
            });
        }

        if (purchase.last_purchase_date) {
            const today = new Date(String(config.today) + 'T00:00:00');
            const lastPurchase = new Date(String(purchase.last_purchase_date) + 'T00:00:00');
            const daysSincePurchase = Math.floor((today.getTime() - lastPurchase.getTime()) / 86400000);

            if (Number.isFinite(daysSincePurchase) && daysSincePurchase >= 0 && daysSincePurchase <= 30) {
                rows.push({
                    title: 'Produk baru saja dibeli ' + daysSincePurchase + ' hari yang lalu',
                    message: 'Pastikan kebutuhan benar-benar mendesak sebelum permintaan diajukan.',
                    tone: 'blue',
                });
            }
        }

        if (!rows.length) {
            rows.push({
                title: 'Belum ada rekomendasi khusus',
                message: 'Periksa jumlah permintaan dan estimasi kebutuhan sebelum menyimpan draf.',
                tone: 'emerald',
            });
        }

        return rows;
    }

    function renderRecommendations($row, data) {
        const colors = {
            rose: 'border-rose-100 text-rose-900',
            amber: 'border-amber-100 text-amber-900',
            blue: 'border-blue-100 text-blue-900',
            emerald: 'border-emerald-100 text-emerald-900',
        };
        const recommendations = recommendationRows(data);

        $row.find('[data-pr-recommendation-list]').html(recommendations.map(function (item) {
            return '<div class="rounded-lg border bg-white px-3 py-2 ' + (colors[item.tone] || colors.blue) + '"><p class="font-semibold">' + escapeHtml(item.title) + '</p><p class="mt-1 leading-5 opacity-80">' + escapeHtml(item.message) + '</p></div>';
        }).join(''));
        $row.find('[data-pr-recommendations]').removeClass('hidden');
    }

    function refreshInsights() {
        $items.find('[data-pr-item-row]').each(function () {
            const $row = $(this);
            const productId = $row.find('[data-pr-product]').val();
            if (productId) {
                loadInsight($row, productId);
            }
        });
    }

    function updateSummary() {
        let products = 0;
        let quantity = 0;
        let estimated = 0;
        $items.find('[data-pr-item-row]').each(function () {
            const $row = $(this);
            const productId = $row.find('[data-pr-product]').val();
            const qty = Number($row.find('[data-pr-qty]').val() || 0);
            if (productId) {
                products++;
                quantity += qty;
                estimated += qty * Number($row.data('last-price') || 0);
            }
        });
        $('[data-pr-summary-products]').text(products);
        $('[data-pr-summary-qty]').text(number(quantity));
        $('[data-pr-summary-value]').text(money(estimated));
        $('[data-pr-summary-priority]').text($('#pr-priority option:selected').text() || 'Normal');
    }

    function loadRequest(id, callback) {
        $.getJSON(resourceUrl(id))
            .done(function (response) { callback(response.data || {}); })
            .fail(function (xhr) { notify('error', xhr.responseJSON?.message || 'Data Permintaan Pembelian tidak dapat dimuat.'); });
    }

    function fillForm(data) {
        $('[data-pr-lock-version]').val(String(data.lock_version || 0));
        $('#pr-number').val(data.request_number || '');
        $('#pr-date').val(data.request_date || config.today);
        $('#pr-branch').val(data.branch_id || '');
        filterWarehouseOptions();
        $('#pr-warehouse').val(data.warehouse_id || '');
        $('#pr-priority').val(data.priority || 'normal');
        $('#pr-needed-date').val(data.estimated_needed_date || '');
        $('#pr-notes').val(data.notes || '');
        $items.empty();
        itemIndex = 0;
        (data.items || []).forEach(addItem);
        if (!(data.items || []).length) {
            addItem();
        }
        $('[data-pr-existing-attachments]').html((data.attachments || []).map(function (attachment) {
            return '<label class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm"><a href="' + escapeHtml(attachment.download_url) + '" class="font-medium text-emerald-700 hover:underline">' + escapeHtml(attachment.name) + '</a><span class="flex items-center gap-2 text-xs text-gray-500">' + escapeHtml(attachment.size_label) + '<input type="checkbox" name="remove_attachment_ids[]" value="' + attachment.id + '"> Hapus</span></label>';
        }).join(''));
        updateSummary();
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        const $button = $('[data-pr-save]');
        const oldText = $button.text();
        $button.prop('disabled', true).text('Menyimpan...');
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: new FormData($form[0]),
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        }).done(function (response) {
            notify('success', response.message);
            closeModal();
            table.ajax.reload(null, false);
        }).fail(function (xhr) {
            const response = xhr.responseJSON || {};
            showErrors(response.errors);
            notify('error', response.message || 'Periksa kembali data permintaan.');
        }).always(function () {
            $button.prop('disabled', false).text(oldText);
        });
    }

    function askAction(action, id) {
        const settings = {
            submit: { title: 'Ajukan Permintaan Pembelian?', html: '<div class="space-y-2 text-left text-sm"><p>Draf akan diajukan ke proses persetujuan existing.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Diajukan atau Disetujui bila approval dinonaktifkan.</li><li>Belum membuat Purchase Order, stok, atau transaksi keuangan.</li><li>Pengajuan dicatat pada riwayat dan Audit Trail.</li></ul></div>', input: false, url: 'submit', method: 'POST', confirm: 'Ajukan' },
            cancel: { title: 'Batalkan Permintaan Pembelian?', html: '<div class="space-y-2 text-left text-sm"><p>Permintaan akan dihentikan sebelum dikonversi menjadi Purchase Order.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Dibatalkan.</li><li>Purchase Order, stok, dan keuangan tidak berubah.</li><li>Alasan pembatalan disimpan pada riwayat dan Audit Trail.</li></ul></div>', input: true, inputName: 'reason', url: 'cancel', method: 'POST', confirm: 'Batalkan' },
            delete: { title: 'Hapus draft Permintaan Pembelian?', html: '<div class="space-y-2 text-left text-sm"><p>Draf yang belum diajukan akan dipindahkan ke arsip.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Draf tidak lagi tersedia untuk dilanjutkan.</li><li>Approval, Purchase Order, stok, dan keuangan tidak berubah.</li><li>Histori audit tetap mengikuti mekanisme existing.</li></ul></div>', input: false, url: '', method: 'DELETE', confirm: 'Hapus' },
            approve: { title: 'Setujui Permintaan Pembelian?', html: '<div class="space-y-2 text-left text-sm"><p>Permintaan yang diajukan akan disetujui melalui approval existing.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Disetujui.</li><li>Permintaan menjadi siap dikonversi, tetapi Purchase Order belum otomatis dibuat.</li><li>Stok dan keuangan tidak berubah.</li></ul></div>', input: true, inputName: 'approval_notes', url: 'approve', method: 'POST', confirm: 'Setujui', optional: true },
            reject: { title: 'Tolak Permintaan Pembelian?', html: '<div class="space-y-2 text-left text-sm"><p>Permintaan akan ditolak dan tidak dapat dilanjutkan ke Purchase Order.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Ditolak.</li><li>Purchase Order, stok, dan keuangan tidak berubah.</li><li>Alasan penolakan disimpan pada riwayat dan Audit Trail.</li></ul></div>', input: true, inputName: 'approval_notes', url: 'reject', method: 'POST', confirm: 'Tolak' },
        }[action];
        if (!settings) {
            return;
        }

        if (window.Swal) {
            window.Swal.fire({
                title: settings.title,
                html: settings.html,
                input: settings.input ? 'textarea' : undefined,
                inputPlaceholder: settings.optional ? 'Catatan opsional' : 'Tuliskan alasan',
                inputValidator: function (value) { return settings.input && !settings.optional && !String(value || '').trim() ? 'Alasan wajib diisi.' : undefined; },
                showCancelButton: true,
                confirmButtonText: settings.confirm,
                cancelButtonText: 'Batal',
                confirmButtonColor: action === 'delete' || action === 'reject' ? '#e11d48' : '#059669',
            }).then(function (result) {
                if (result.isConfirmed) {
                    processAction(id, settings, result.value || '');
                }
            });
            return;
        }

        if (confirm(settings.title)) {
            const value = settings.input ? prompt('Alasan:') : '';
            if (!settings.input || settings.optional || value) {
                processAction(id, settings, value || '');
            }
        }
    }

    function processAction(id, settings, value) {
        const payload = {};
        if (settings.inputName) {
            payload[settings.inputName] = value;
        }
        $.ajax({
            url: resourceUrl(id, settings.url),
            method: settings.method,
            data: payload,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        }).done(function (response) {
            notify('success', response.message);
            closeDetail();
            table.ajax.reload(null, false);
        }).fail(function (xhr) {
            notify('error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {})[0]?.[0] || 'Aksi tidak dapat diproses.');
        });
    }

    function summaryCard(label, value, accent) {
        const classes = {
            gray: 'bg-gray-50',
            amber: 'bg-amber-50',
            emerald: 'bg-emerald-50',
            blue: 'bg-blue-50',
        };

        return '<div class="rounded-lg border border-gray-200 ' + (classes[accent] || classes.gray) + ' p-3"><p class="text-xs text-gray-500">' + escapeHtml(label) + '</p><p class="mt-1 font-semibold text-gray-950">' + escapeHtml(value || '-') + '</p></div>';
    }

    function approvalStatusLabel(status) {
        return {
            pending: 'Menunggu Persetujuan',
            approved: 'Disetujui',
            rejected: 'Ditolak',
        }[status] || status;
    }

    function timelineNote(note) {
        const value = String(note || '');

        if (value === 'Draft dibuat.') {
            return 'Draf dibuat.';
        }
        if (value.startsWith('Approval request #') && value.endsWith(' dibuat melalui ApprovalEngine.')) {
            return value.replace('Approval request', 'Permintaan persetujuan').replace(' dibuat melalui ApprovalEngine.', ' dibuat.');
        }
        if (value === 'Approved otomatis karena approval tidak diwajibkan oleh Approval Matrix.') {
            return 'Disetujui otomatis karena persetujuan tidak diwajibkan.';
        }

        return value;
    }

    function renderModernTimeline(data) {
        const history = {};
        (data.timeline || []).forEach(function (item) {
            if (!history[item.to_status]) {
                history[item.to_status] = item;
            }
        });

        const stages = [
            { key: 'draft', label: 'Draf' },
            { key: 'submitted', label: 'Diajukan' },
            { key: 'waiting_approval', label: 'Menunggu Persetujuan' },
            { key: 'approved', label: 'Disetujui' },
            { key: 'awaiting_purchase_order', label: 'Menunggu Dibuatkan Purchase Order', virtual: true },
            { key: 'converted_to_purchase_order', label: 'Purchase Order Dibuat' },
        ];

        if (data.status === 'completed' || history.completed) {
            stages.push({ key: 'completed', label: 'Selesai' });
        }

        if (['rejected', 'cancelled'].includes(data.status)) {
            stages.push({ key: data.status, label: data.status === 'rejected' ? 'Ditolak' : 'Dibatalkan', outcome: true });
        }

        return stages.map(function (stage, index) {
            const isLast = index === stages.length - 1;
            const stageHistory = stage.virtual ? history.approved : history[stage.key];
            const isCurrent = !stage.virtual && data.status === stage.key;
            const convertedReached = ['converted_to_purchase_order', 'completed'].includes(data.status);
            const isReached = (!stage.virtual && Boolean(stageHistory))
                || isCurrent
                || (stage.virtual && convertedReached)
                || (stage.key === 'converted_to_purchase_order' && convertedReached);
            const iconClass = stage.outcome
                ? 'border-rose-500 bg-rose-500 text-white'
                : (isCurrent ? 'border-blue-600 bg-blue-600 text-white' : (isReached ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-gray-300 bg-white text-gray-400'));
            const connectorClass = isReached ? 'bg-emerald-200' : 'bg-gray-200';
            const badge = stage.outcome
                ? '<span class="rounded-full bg-rose-50 px-2 py-1 text-[10px] font-semibold text-rose-700">Hasil Akhir</span>'
                : (isCurrent
                    ? '<span class="rounded-full bg-blue-50 px-2 py-1 text-[10px] font-semibold text-blue-700">Tahap Saat Ini</span>'
                    : (isReached
                        ? '<span class="rounded-full bg-emerald-50 px-2 py-1 text-[10px] font-semibold text-emerald-700">Selesai</span>'
                        : '<span class="rounded-full bg-gray-100 px-2 py-1 text-[10px] font-semibold text-gray-500">Berikutnya</span>'));
            const meta = stageHistory && isReached
                ? '<p class="mt-1 text-xs text-gray-500">' + escapeHtml(stageHistory.changed_at || '-') + ' · ' + escapeHtml(stageHistory.user_name || 'System') + '</p>'
                : '<p class="mt-1 text-xs text-gray-400">Belum berlangsung</p>';
            const note = stageHistory?.notes && isReached
                ? '<p class="mt-1 text-xs leading-5 text-gray-600">' + escapeHtml(timelineNote(stageHistory.notes)) + '</p>'
                : '';

            return '<div class="relative flex gap-3 ' + (isLast ? '' : 'pb-5') + '">' +
                (isLast ? '' : '<span class="absolute left-[15px] top-8 h-[calc(100%-1rem)] w-0.5 ' + connectorClass + '"></span>') +
                '<span class="relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold ' + iconClass + '">' + (isReached ? '&#10003;' : '&#9675;') + '</span>' +
                '<div class="min-w-0 flex-1 rounded-xl border border-gray-200 bg-white px-3 py-2 shadow-sm"><div class="flex flex-wrap items-center justify-between gap-2"><strong class="text-sm text-gray-900">' + escapeHtml(stage.label) + '</strong>' + badge + '</div>' + meta + note + '</div>' +
            '</div>';
        }).join('');
    }

    function renderDetail(data) {
        $('[data-pr-detail-title]').text(data.request_number + ' - ' + data.status_label);
        $('[data-pr-detail-summary]').html([
            summaryCard('Tanggal', data.request_date_label, 'gray'),
            summaryCard('Pemohon', data.requester_name, 'gray'),
            summaryCard('Cabang / Gudang', (data.branch_name || '-') + ' / ' + (data.warehouse_name || '-'), 'gray'),
            summaryCard('Prioritas', data.priority_label, 'amber'),
            summaryCard('Jumlah Produk', String(data.product_count), 'gray'),
            summaryCard('Total Qty', data.total_quantity_label, 'gray'),
            summaryCard('Nilai Estimasi', data.estimated_value_label, 'emerald'),
            summaryCard('Status', data.status_label, 'blue'),
        ].join(''));

        const itemRows = (data.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100"><td class="px-3 py-2 font-medium text-gray-900">' + escapeHtml(item.sku || '-') + ' - ' + escapeHtml(item.medicine_name || '-') + '</td><td class="px-3 py-2">' + escapeHtml(item.category || '-') + '</td><td class="px-3 py-2 text-right">' + number(item.requested_quantity) + '</td><td class="px-3 py-2">' + escapeHtml(item.unit_name || '-') + '</td><td class="px-3 py-2 text-right">' + escapeHtml(item.last_purchase_price_label) + '</td><td class="px-3 py-2 text-right font-semibold">' + escapeHtml(item.estimated_value_label) + '</td><td class="px-3 py-2">' + escapeHtml(item.notes || '-') + '</td></tr>';
        }).join('');
        $('[data-pr-detail-items]').html('<table class="w-full min-w-[900px] text-sm"><thead><tr class="border-b border-gray-200 text-xs uppercase text-gray-500"><th class="px-3 py-2 text-left">Produk</th><th class="px-3 py-2 text-left">Kategori</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-left">Satuan</th><th class="px-3 py-2 text-right">Referensi</th><th class="px-3 py-2 text-right">Estimasi</th><th class="px-3 py-2 text-left">Catatan</th></tr></thead><tbody>' + itemRows + '</tbody></table>');

        $('[data-pr-detail-timeline]').html(renderModernTimeline(data));

        $('[data-pr-detail-approvals]').html((data.approvals || []).map(function (item) {
            return '<div class="rounded-lg border border-gray-200 p-3"><div class="flex items-center justify-between gap-2"><strong class="text-sm text-gray-900">' + escapeHtml(item.matrix || 'Matriks Persetujuan') + '</strong>' + statusBadge(approvalStatusLabel(item.status), item.status === 'approved' ? 'emerald' : (item.status === 'rejected' ? 'rose' : 'amber')) + '</div><p class="mt-2 text-xs text-gray-600">Pemohon: ' + escapeHtml(item.requester || '-') + ' | Penyetuju: ' + escapeHtml(item.approver || '-') + '</p><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.notes || item.created_at || '-') + '</p></div>';
        }).join('') || '<p class="text-sm text-gray-500">Approval tidak diperlukan atau belum diajukan.</p>');

        $('[data-pr-detail-audit]').html((data.audit_logs || []).map(function (item) {
            return '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3"><div class="flex items-center justify-between gap-2"><strong class="text-xs text-gray-900">' + escapeHtml(item.event || item.action || '-') + '</strong><span class="text-xs text-gray-500">' + escapeHtml(item.created_at) + '</span></div><p class="mt-1 text-xs text-gray-600">' + escapeHtml(item.description || '-') + '</p><p class="mt-1 text-xs font-medium text-gray-500">' + escapeHtml(item.user_name || 'System') + '</p></div>';
        }).join('') || '<p class="text-sm text-gray-500">Belum ada Audit Trail.</p>');

        $('[data-pr-detail-attachments]').html((data.attachments || []).map(function (item) {
            return '<a href="' + escapeHtml(item.download_url) + '" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50">' + escapeHtml(item.name) + ' (' + escapeHtml(item.size_label) + ')</a>';
        }).join('') || '<p class="text-sm text-gray-500">Tidak ada lampiran.</p>');

        const actions = ['<a href="' + escapeHtml(data.preview_url) + '" target="_blank" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Pratinjau</a>'];
        if (config.canExport) {
            actions.push('<a href="' + escapeHtml(data.print_url) + '" target="_blank" class="rounded-lg border border-sky-200 px-3 py-2 text-sm font-semibold text-sky-700 hover:bg-sky-50">Cetak</a>');
            actions.push('<a href="' + escapeHtml(data.excel_url) + '" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Excel</a>');
            actions.push('<a href="' + escapeHtml(data.pdf_url) + '" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">PDF</a>');
        }
        if (data.can_submit) {
            actions.push('<button type="button" data-pr-detail-action="submit" data-pr-id="' + data.id + '" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-semibold text-white">Ajukan</button>');
        }
        if (data.can_approve && ['submitted', 'waiting_approval'].includes(data.status)) {
            actions.push('<button type="button" data-pr-detail-action="approve" data-pr-id="' + data.id + '" class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white">Setujui</button>');
            actions.push('<button type="button" data-pr-detail-action="reject" data-pr-id="' + data.id + '" class="rounded-lg bg-rose-600 px-3 py-2 text-sm font-semibold text-white">Tolak</button>');
        }
        if (data.can_cancel) {
            actions.push('<button type="button" data-pr-detail-action="cancel" data-pr-id="' + data.id + '" class="rounded-lg border border-amber-200 px-3 py-2 text-sm font-semibold text-amber-700">Batalkan</button>');
        }
        $('[data-pr-detail-actions]').html(actions.join(''));
        $('[data-pr-conversion]').toggleClass('hidden', !data.conversion_ready && !data.converted_purchase_order_id);
        $('[data-pr-conversion-note]').text(data.conversion_note || '');
        $('[data-pr-conversion-link]')
            .toggleClass('hidden', !data.conversion_ready)
            .attr('href', data.conversion_url || '#');
        $('[data-pr-converted-link]')
            .toggleClass('hidden', !data.converted_purchase_order_id)
            .attr('href', data.converted_purchase_order_url || '#')
            .text(data.converted_purchase_order_number ? 'Lihat ' + data.converted_purchase_order_number : 'Lihat Purchase Order');
        openDetail();
    }

    $(function () {
        initTable();
        $('#pr-search, #pr-branch-filter, #pr-warehouse-filter, #pr-status-filter, #pr-priority-filter, #pr-requester-filter, #pr-date-from, #pr-date-to').on('input change', scheduleReload);
        $('[data-pr-create]').on('click', function () { resetForm(); openModal('Buat Permintaan Pembelian'); });
        $('[data-pr-close]').on('click', closeModal);
        $('[data-pr-detail-close]').on('click', closeDetail);
        $('[data-pr-add-item]').on('click', function () { addItem(); });
        $('#pr-branch').on('change', function () { filterWarehouseOptions(); refreshInsights(); });
        $('#pr-warehouse').on('change', refreshInsights);
        $('#pr-priority').on('change', updateSummary);
        $items.on('change', '[data-pr-product]', function () { applyProduct($(this).closest('[data-pr-item-row]')); });
        $items.on('input', '[data-pr-qty]', updateSummary);
        $items.on('click', '[data-pr-remove-item]', function () {
            if ($items.find('[data-pr-item-row]').length > 1) {
                $(this).closest('[data-pr-item-row]').remove();
                updateSummary();
            }
        });
        $form.on('submit', submitForm);

        $('#purchase-requests-table').on('click', '[data-pr-detail]', function () { loadRequest($(this).data('pr-detail'), renderDetail); });
        $('#purchase-requests-table').on('click', '[data-pr-edit]', function () {
            const id = $(this).data('pr-edit');
            loadRequest(id, function (data) {
                resetForm();
                $form.attr('action', resourceUrl(id));
                $('[data-pr-method]').val('PUT');
                fillForm(data);
                openModal('Edit ' + data.request_number);
            });
        });
        $('#purchase-requests-table').on('click', '[data-pr-action]', function () { askAction($(this).data('pr-action'), $(this).data('pr-id')); });
        $detailModal.on('click', '[data-pr-detail-action]', function () { askAction($(this).data('pr-detail-action'), $(this).data('pr-id')); });

        const quickPurchaseRequestId = new URLSearchParams(window.location.search).get('purchase_request_id');
        if (quickPurchaseRequestId) {
            loadRequest(quickPurchaseRequestId, renderDetail);
        }
    });
});
