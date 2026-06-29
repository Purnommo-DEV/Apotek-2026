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

    const config = window.DoctorModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-doctor-modal]');
    const $detailModal = $('[data-doctor-detail-modal]');
    const $form = $('[data-doctor-form]');
    const $method = $('[data-doctor-method]');
    const $schedules = $('[data-doctor-schedules]');

    let table = null;
    let filterTimer = null;
    let scheduleIndex = 0;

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

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function doctorUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"], [name="' + baseField + '[]"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading(isLoading) {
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

    function openModal(title) {
        $('[data-doctor-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function formatDate(value) {
        if (!value) {
            return '-';
        }

        return new Date(value).toLocaleString('id-ID', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    function formatCurrency(value) {
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            maximumFractionDigits: 0,
        }).format(Number(value || 0));
    }

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-doctor-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-doctor-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-doctor-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function branchOptions(selectedId) {
        const options = ['<option value="">Pilih cabang</option>'];

        (config.branches || []).forEach(function (branch) {
            const selected = String(branch.id) === String(selectedId || '') ? ' selected' : '';
            options.push('<option value="' + branch.id + '"' + selected + '>' + escapeHtml(branch.label) + '</option>');
        });

        return options.join('');
    }

    function dayOptions(selectedDay) {
        const options = [];

        Object.keys(config.days || {}).forEach(function (day) {
            const selected = String(day) === String(selectedDay || '') ? ' selected' : '';
            options.push('<option value="' + day + '"' + selected + '>' + escapeHtml(config.days[day]) + '</option>');
        });

        return options.join('');
    }

    function addScheduleRow(schedule) {
        const index = scheduleIndex++;
        const data = schedule || {};
        const isActive = data.is_active === undefined ? true : Boolean(data.is_active);
        const row = [
            '<div class="rounded border border-gray-200 p-3" data-doctor-schedule-row>',
            '<div class="grid gap-3 md:grid-cols-[minmax(0,1.5fr)_150px_130px_130px_110px_110px_auto] md:items-end">',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Cabang</label>',
            '<select name="schedules[' + index + '][branch_id]" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            branchOptions(data.branch_id),
            '</select>',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Hari</label>',
            '<select name="schedules[' + index + '][day_of_week]" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            dayOptions(data.day_of_week || 1),
            '</select>',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Mulai</label>',
            '<input type="time" name="schedules[' + index + '][start_time]" value="' + escapeHtml(data.start_time || '08:00') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Selesai</label>',
            '<input type="time" name="schedules[' + index + '][end_time]" value="' + escapeHtml(data.end_time || '12:00') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Kuota</label>',
            '<input type="number" min="1" name="schedules[' + index + '][quota]" value="' + escapeHtml(data.quota || '') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Status</label>',
            '<label class="flex h-[38px] items-center gap-2 text-sm text-gray-700">',
            '<input type="hidden" name="schedules[' + index + '][is_active]" value="0">',
            '<input type="checkbox" name="schedules[' + index + '][is_active]" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"' + (isActive ? ' checked' : '') + '>',
            'Aktif',
            '</label>',
            '</div>',
            '<button type="button" data-doctor-schedule-remove class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>',
            '</div>',
            '</div>',
        ].join('');

        $schedules.append(row);
    }

    function resetSchedules() {
        scheduleIndex = 0;
        $schedules.empty();
        addScheduleRow();
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $('[data-doctor-user]').val('').trigger('change');
        $form.find('[name="status"]').val('active');
        $form.find('[name="service_fee"]').val('0');
        resetSchedules();
    }

    function fillForm(doctor) {
        $form.find('[name="user_id"]').val(doctor.user_id ? String(doctor.user_id) : '').trigger('change');
        $form.find('[name="code"]').val(doctor.code);
        $form.find('[name="name"]').val(doctor.name);
        $form.find('[name="specialization"]').val(doctor.specialization || '');
        $form.find('[name="sip_number"]').val(doctor.sip_number);
        $form.find('[name="str_number"]').val(doctor.str_number);
        $form.find('[name="phone"]').val(doctor.phone || '');
        $form.find('[name="email"]').val(doctor.email || '');
        $form.find('[name="service_fee"]').val(Number(doctor.service_fee || 0));
        $form.find('[name="status"]').val(doctor.status);
        $form.find('[name="notes"]').val(doctor.notes || '');

        scheduleIndex = 0;
        $schedules.empty();
        (doctor.schedules || []).forEach(addScheduleRow);

        if (!$schedules.children().length) {
            addScheduleRow();
        }
    }

    function initSelects() {
        $('[data-doctor-user]').select2({
            width: '100%',
            placeholder: 'Pilih akun login',
            allowClear: true,
        });
    }

    function initTable() {
        table = $('#doctors-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#doctor-status-filter').val();
                    params.branch_id = $('#doctor-branch-filter').val();
                    params.specialization = $('#doctor-specialization-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'specialization', name: 'specialization', defaultContent: '-' },
                { data: 'sip_number', name: 'sip_number' },
                { data: 'str_number', name: 'str_number' },
                { data: 'service_fee_label', name: 'service_fee', searchable: false },
                { data: 'branch_names', name: 'branch_names', orderable: false },
                { data: 'schedule_count', name: 'schedule_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data dokter.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: {
                    first: 'Pertama',
                    last: 'Terakhir',
                    next: 'Berikutnya',
                    previous: 'Sebelumnya',
                },
            },
        });
    }

    function loadDoctor(id, callback) {
        $.ajax({
            url: doctorUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                callback(response.data);
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        setLoading(true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors(response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading(false);
            },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Hapus dokter?',
            text: 'Data dokter akan dipindahkan ke arsip dan jadwal praktik dilepas.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: doctorUrl(id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function renderSchedules(schedules) {
        if (!schedules || !schedules.length) {
            return '<span class="text-sm text-gray-500">Belum ada jadwal praktik.</span>';
        }

        return schedules.map(function (schedule) {
            const status = schedule.is_active ? 'Aktif' : 'Nonaktif';
            const quota = schedule.quota ? ' Kuota ' + schedule.quota : '';
            const text = [
                escapeHtml(schedule.day_label),
                escapeHtml(schedule.start_time + ' - ' + schedule.end_time),
                escapeHtml(schedule.branch_name || '-'),
                status + quota,
            ].join(' · ');

            return '<div class="rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">' + text + '</div>';
        }).join('');
    }

    function showDetail(doctor) {
        $('[data-doctor-detail-code]').text(doctor.code);
        $('[data-doctor-detail-name]').text(doctor.name);
        $('[data-doctor-detail-status]').text(doctor.status_label);
        $('[data-doctor-detail-specialization]').text(doctor.specialization || '-');
        $('[data-doctor-detail-sip]').text(doctor.sip_number);
        $('[data-doctor-detail-str]').text(doctor.str_number);
        $('[data-doctor-detail-service-fee]').text(formatCurrency(doctor.service_fee));
        $('[data-doctor-detail-phone]').text(doctor.phone || '-');
        $('[data-doctor-detail-email]').text(doctor.email || '-');
        $('[data-doctor-detail-user]').text(doctor.user ? doctor.user.name + ' - ' + doctor.user.email : '-');
        $('[data-doctor-detail-notes]').text(doctor.notes || '-');
        $('[data-doctor-detail-schedules]').html(renderSchedules(doctor.schedules));

        $detailModal.removeClass('hidden').addClass('flex');
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initSelects();
        resetSchedules();
        initTable();

        $('#doctor-status-filter, #doctor-branch-filter').on('change', function () {
            table.ajax.reload();
        });
        $('#doctor-specialization-filter').on('input', reloadWithDelay);

        $('[data-doctor-create]').on('click', function () {
            resetForm();
            openModal('Tambah Dokter');
        });

        $('[data-doctor-close]').on('click', closeModal);
        $('[data-doctor-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-doctor-schedule-add]').on('click', function () {
            addScheduleRow();
        });

        $schedules.on('click', '[data-doctor-schedule-remove]', function () {
            if ($schedules.find('[data-doctor-schedule-row]').length <= 1) {
                notifyError('Minimal satu jadwal praktik wajib diisi.');
                return;
            }

            $(this).closest('[data-doctor-schedule-row]').remove();
        });

        $form.on('submit', submitForm);

        $('#doctors-table').on('click', '[data-doctor-edit]', function () {
            const id = $(this).data('doctor-edit');

            loadDoctor(id, function (doctor) {
                resetForm();
                $form.attr('action', doctorUrl(id));
                $method.val('PUT');
                fillForm(doctor);
                openModal('Edit Dokter');
            });
        });

        $('#doctors-table').on('click', '[data-doctor-detail]', function () {
            loadDoctor($(this).data('doctor-detail'), showDetail);
        });

        $('#doctors-table').on('click', '[data-doctor-delete]', function () {
            confirmDelete($(this).data('doctor-delete'));
        });
    });
});
