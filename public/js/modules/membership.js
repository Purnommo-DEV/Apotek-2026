(function (factory) {
    function boot() {
        if (typeof window.jQuery !== 'function') {
            return;
        }

        factory(window.jQuery);
    }

    if (typeof window.jQuery === 'function') {
        boot();
        return;
    }

    window.addEventListener('app:ready', boot, { once: true });
})(function ($) {
    'use strict';

    const config = window.MembershipModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $levelModal = $('[data-level-modal]');
    const $memberModal = $('[data-member-modal]');
    const $levelForm = $('[data-level-form]');
    const $memberForm = $('[data-member-form]');
    const $levelMethod = $('[data-level-method]');
    const $memberMethod = $('[data-member-method]');

    let levelTable = null;
    let memberTable = null;
    let historyTable = null;
    let filterTimer = null;

    function notifySuccess(message) {
        if (message && window.toastr) {
            window.toastr.success(message);
        }
    }

    function notifyError(message) {
        if (window.toastr) {
            window.toastr.error(message || 'Terjadi kesalahan. Silakan coba lagi.');
            return;
        }
        alert(message || 'Terjadi kesalahan. Silakan coba lagi.');
    }

    function levelUrl(id) {
        return config.levelBaseUrl + '/' + id;
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function memberUrl(id) {
        return config.memberBaseUrl + '/' + id;
    }

    function badge(value) {
        const classes = value === 'Aktif' || value === 'Default'
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();
            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($form, isLoading) {
        const $button = $form.find('[type="submit"]');
        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function language(emptyTable) {
        return {
            emptyTable: emptyTable,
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

    function renderLevelActions(row) {
        const buttons = [];
        if (row.can_edit) {
            buttons.push('<button type="button" data-level-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-level-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function renderMemberActions(row) {
        const buttons = [];
        if (row.can_edit) {
            buttons.push('<button type="button" data-member-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-member-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Nonaktifkan</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTables() {
        memberTable = $('#memberships-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#member-status-filter').val();
                    params.level_id = $('#member-level-filter').val();
                },
            },
            columns: [
                { data: 'member_number', name: 'member_number' },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'patient_phone', name: 'patient.phone', orderable: false, defaultContent: '-' },
                { data: 'level_name', name: 'level.name', orderable: false },
                { data: 'point_balance', name: 'point_balance', searchable: false },
                { data: 'registered_label', name: 'registered_at' },
                { data: 'expired_label', name: 'expired_at' },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderMemberActions(row); } },
            ],
            language: language('Belum ada member pasien.'),
        });

        levelTable = $('#membership-levels-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.levelsDatatableUrl,
                data: function (params) {
                    params.active = $('#level-active-filter').val();
                },
            },
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'min_points', name: 'min_points', searchable: false },
                { data: 'discount_label', name: 'discount_percent', searchable: false },
                { data: 'default_label', name: 'is_default', searchable: false, render: badge },
                { data: 'active_label', name: 'is_active', searchable: false, render: badge },
                { data: 'memberships_count', name: 'memberships_count', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderLevelActions(row); } },
            ],
            language: language('Belum ada level member.'),
        });

        historyTable = $('#membership-histories-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.historiesDatatableUrl,
                data: function (params) {
                    params.patient_id = $('#history-patient-filter').val();
                },
            },
            columns: [
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'member_number', name: 'member_number' },
                { data: 'level_name', name: 'level.name', orderable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'started_label', name: 'started_at' },
                { data: 'ended_label', name: 'ended_at' },
                { data: 'changed_by_name', name: 'changer.name', orderable: false },
                { data: 'notes', name: 'notes', defaultContent: '-' },
            ],
            language: language('Belum ada histori membership.'),
        });
    }

    function switchTab(tab) {
        $('[data-membership-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-membership-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-membership-panel]').addClass('hidden');
        $('[data-membership-panel="' + tab + '"]').removeClass('hidden');
        if (tab === 'members' && memberTable) {
            memberTable.columns.adjust();
        }
        if (tab === 'levels' && levelTable) {
            levelTable.columns.adjust();
        }
        if (tab === 'histories' && historyTable) {
            historyTable.columns.adjust();
        }
    }

    function resetLevelForm() {
        clearErrors($levelForm);
        $levelForm[0].reset();
        $levelForm.attr('action', config.levelStoreUrl);
        $levelMethod.val('POST');
        setNumericValue($levelForm.find('[name="min_points"]'), 0);
        setNumericValue($levelForm.find('[name="discount_percent"]'), 0);
        $levelForm.find('[name="is_active"]').prop('checked', true);
    }

    function resetMemberForm() {
        clearErrors($memberForm);
        $memberForm[0].reset();
        $memberForm.attr('action', config.memberStoreUrl);
        $memberMethod.val('POST');
        $memberForm.find('[name="registered_at"]').val(config.today);
        $memberForm.find('[name="status"]').val('active');
    }

    function fillForm($form, data) {
        Object.keys(data || {}).forEach(function (key) {
            const $field = $form.find('[name="' + key + '"]');
            if (!$field.length) {
                return;
            }
            if ($field.attr('type') === 'checkbox') {
                $field.prop('checked', Boolean(data[key]));
                return;
            }
            setNumericValue($field, data[key] || '');
        });
    }

    function load(url, callback) {
        $.ajax({
            url: url,
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function submitForm(event) {
        event.preventDefault();
        const $form = $(this);
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                $levelModal.addClass('hidden').removeClass('flex');
                $memberModal.addClass('hidden').removeClass('flex');
                levelTable.ajax.reload(null, false);
                memberTable.ajax.reload(null, false);
                historyTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($form, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($form, false); },
        });
    }

    function confirmDelete(url, title, text) {
        window.Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: url,
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    levelTable.ajax.reload(null, false);
                    memberTable.ajax.reload(null, false);
                    historyTable.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay(table) {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTables();

        $('[data-membership-tab]').on('click', function () { switchTab($(this).data('membership-tab')); });
        $('#member-status-filter, #member-level-filter').on('change input', function () { reloadWithDelay(memberTable); });
        $('#level-active-filter').on('change input', function () { reloadWithDelay(levelTable); });
        $('#history-patient-filter').on('change input', function () { reloadWithDelay(historyTable); });

        $('[data-level-create]').on('click', function () {
            resetLevelForm();
            $('[data-level-modal-title]').text('Tambah Level Member');
            $levelModal.removeClass('hidden').addClass('flex');
        });
        $('[data-member-create]').on('click', function () {
            resetMemberForm();
            $('[data-member-modal-title]').text('Registrasi Member');
            $memberModal.removeClass('hidden').addClass('flex');
        });
        $('[data-level-close]').on('click', function () { $levelModal.addClass('hidden').removeClass('flex'); });
        $('[data-member-close]').on('click', function () { $memberModal.addClass('hidden').removeClass('flex'); });

        $levelForm.on('submit', submitForm);
        $memberForm.on('submit', submitForm);

        $('#membership-levels-table').on('click', '[data-level-edit]', function () {
            const id = $(this).data('level-edit');
            load(levelUrl(id), function (level) {
                resetLevelForm();
                $levelForm.attr('action', levelUrl(id));
                $levelMethod.val('PUT');
                fillForm($levelForm, level);
                $('[data-level-modal-title]').text('Edit Level Member');
                $levelModal.removeClass('hidden').addClass('flex');
            });
        });
        $('#membership-levels-table').on('click', '[data-level-delete]', function () {
            confirmDelete(levelUrl($(this).data('level-delete')), 'Hapus level member?', 'Level member akan dipindahkan ke arsip.');
        });
        $('#memberships-table').on('click', '[data-member-edit]', function () {
            const id = $(this).data('member-edit');
            load(memberUrl(id), function (membership) {
                resetMemberForm();
                $memberForm.attr('action', memberUrl(id));
                $memberMethod.val('PUT');
                fillForm($memberForm, membership);
                $('[data-member-modal-title]').text('Edit Member Pasien');
                $memberModal.removeClass('hidden').addClass('flex');
            });
        });
        $('#memberships-table').on('click', '[data-member-delete]', function () {
            confirmDelete(memberUrl($(this).data('member-delete')), 'Nonaktifkan member?', 'Status member akan menjadi tidak aktif dan masuk arsip.');
        });
    });
});
