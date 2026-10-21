@extends('layouts.app')

@section('breadcrumb', 'Pengaturan / Pengaturan Dokumen')
@section('page-title', 'Pengaturan Dokumen')

@section('content')
    <section class="space-y-5" data-document-configuration>
        <div class="border border-slate-200 bg-white px-5 py-4 shadow-sm">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">Pengaturan Dokumen</h2>
                    <p class="mt-1 max-w-3xl text-sm text-slate-600">Kelola sumber informasi dan penomoran Surat Pesanan. Dokumen yang sudah diterbitkan tetap menggunakan snapshot serta nomor yang sudah tercatat.</p>
                </div>
                <a href="{{ route('documents.index') }}" class="inline-flex items-center justify-center border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Buka Registri Dokumen</a>
            </div>
        </div>
        <div data-configuration-notice class="hidden border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status"></div>

        <div class="border-b border-slate-200 bg-white px-4">
            <div class="flex gap-1 overflow-x-auto" role="tablist" aria-label="Pengaturan dokumen">
                @foreach (['profile' => 'Profil Apotek', 'numbering' => 'Penomoran Dokumen', 'signature' => 'Tanda Tangan', 'template' => 'Template Dokumen', 'stamp' => 'Stamp'] as $tab => $label)
                    <button type="button" data-document-tab="{{ $tab }}" class="shrink-0 border-b-2 border-transparent px-3 py-3 text-sm font-medium text-slate-600 hover:text-emerald-700" role="tab">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div data-document-panel="profile" class="space-y-5">
            <form action="{{ route('settings.company-profile.update') }}" method="POST" enctype="multipart/form-data" data-company-profile-form class="space-y-5">
                @csrf
                <div class="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(280px,0.8fr)]">
                    <div class="border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="mb-5">
                            <h3 class="text-base font-semibold text-slate-900">Profil Apotek pada Surat</h3>
                            <p class="mt-1 text-sm text-slate-500">Nilai ini digunakan saat Surat Pesanan baru disiapkan, kemudian disimpan di snapshot dokumen.</p>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <label for="company-name" class="mb-1 block text-sm font-medium text-slate-700">Nama Perusahaan</label>
                                <input id="company-name" name="company_name" value="{{ old('company_name', $companyValues['company_name'] ?? '') }}" required class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="pharmacy-name" class="mb-1 block text-sm font-medium text-slate-700">Nama Apotek</label>
                                <input id="pharmacy-name" name="pharmacy_clinic_name" value="{{ old('pharmacy_clinic_name', $companyValues['pharmacy_clinic_name'] ?? '') }}" required class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div class="md:col-span-2">
                                <label for="operational-letter-header" class="mb-1 block text-sm font-medium text-slate-700">Header Surat</label>
                                <textarea id="operational-letter-header" name="operational_letter_header" rows="2" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">{{ old('operational_letter_header', $companyValues['operational_letter_header'] ?? '') }}</textarea>
                                <p class="mt-1 text-xs text-slate-500">Kosongkan untuk tetap memakai nama fasilitas dari Purchase Order.</p>
                            </div>
                            <div class="md:col-span-2">
                                <label for="company-address" class="mb-1 block text-sm font-medium text-slate-700">Alamat</label>
                                <textarea id="company-address" name="company_address" rows="3" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">{{ old('company_address', $companyValues['company_address'] ?? '') }}</textarea>
                            </div>
                            <div>
                                <label for="company-village" class="mb-1 block text-sm font-medium text-slate-700">Kelurahan</label>
                                <input id="company-village" name="company_village" value="{{ old('company_village', $companyValues['company_village'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-district" class="mb-1 block text-sm font-medium text-slate-700">Kecamatan</label>
                                <input id="company-district" name="company_district" value="{{ old('company_district', $companyValues['company_district'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-city" class="mb-1 block text-sm font-medium text-slate-700">Kota</label>
                                <input id="company-city" name="company_city" value="{{ old('company_city', $companyValues['company_city'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-province" class="mb-1 block text-sm font-medium text-slate-700">Provinsi</label>
                                <input id="company-province" name="company_province" value="{{ old('company_province', $companyValues['company_province'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-postal-code" class="mb-1 block text-sm font-medium text-slate-700">Kode Pos</label>
                                <input id="company-postal-code" name="company_postal_code" value="{{ old('company_postal_code', $companyValues['company_postal_code'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-phone" class="mb-1 block text-sm font-medium text-slate-700">Telepon</label>
                                <input id="company-phone" name="company_phone" value="{{ old('company_phone', $companyValues['company_phone'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
                                <input id="company-email" name="company_email" type="email" value="{{ old('company_email', $companyValues['company_email'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="company-website" class="mb-1 block text-sm font-medium text-slate-700">Website</label>
                                <input id="company-website" name="company_website" type="url" value="{{ old('company_website', $companyValues['company_website'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="pharmacy-sia-number" class="mb-1 block text-sm font-medium text-slate-700">Nomor SIA Apotek</label>
                                <input id="pharmacy-sia-number" name="pharmacy_sia_number" value="{{ old('pharmacy_sia_number', $companyValues['pharmacy_sia_number'] ?? '') }}" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="operational-apj-degree" class="mb-1 block text-sm font-medium text-slate-700">Gelar APJ</label>
                                <input id="operational-apj-degree" name="operational_apj_degree" value="{{ old('operational_apj_degree', $companyValues['operational_apj_degree'] ?? '') }}" placeholder="Contoh: S.Farm., Apt." class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label for="operational-apj-position" class="mb-1 block text-sm font-medium text-slate-700">Jabatan APJ pada Surat</label>
                                <input id="operational-apj-position" name="operational_apj_position" value="{{ old('operational_apj_position', $companyValues['operational_apj_position'] ?? 'Apoteker Pengelola Apotek') }}" required class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                    </div>

                    <aside class="space-y-5">
                        <div class="border border-slate-200 bg-white p-5 shadow-sm">
                            <h3 class="text-base font-semibold text-slate-900">Logo Surat</h3>
                            @if (! empty($companyValues['logo']))
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($companyValues['logo']) }}" alt="Logo apotek saat ini" class="mt-3 h-24 max-w-full object-contain">
                            @endif
                            <label for="company-logo" class="mt-3 block text-sm font-medium text-slate-700">Upload Logo</label>
                            <input id="company-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block w-full text-sm text-slate-600 file:mr-3 file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-emerald-700">
                            <p class="mt-2 text-xs text-slate-500">PNG, JPG, atau WEBP hingga 2 MB. Logo disalin ke snapshot Surat Pesanan baru.</p>
                        </div>
                        <div class="border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">
                            <p class="font-semibold">Sumber APJ dan izin praktik</p>
                            <p class="mt-1">Nama APJ, SIPA, dan STRA tetap berasal dari Master Apoteker aktif yang terhubung ke cabang Purchase Order. Pemilihan APJ global tidak dibuat agar tidak mengubah aturan scope cabang.</p>
                        </div>
                    </aside>
                </div>
                <div data-form-errors class="hidden border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"></div>
                @can('update', App\Models\SystemSetting::class)
                    <div class="flex justify-end border-t border-slate-200 pt-4">
                        <button type="submit" class="bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan Profil Apotek</button>
                    </div>
                @endcan
            </form>

            <div class="border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">APJ Aktif</h3>
                        <p class="mt-1 text-sm text-slate-500">Data ini dipakai langsung oleh Surat Pesanan sesuai cabang PO.</p>
                    </div>
                    <a href="{{ route('pharmacists.index') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-800">Kelola Master Apoteker</a>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Cabang Aktif</th><th class="px-3 py-2">SIPA</th><th class="px-3 py-2">STRA</th><th class="px-3 py-2">Telepon</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($pharmacists as $pharmacist)
                                <tr class="border-b border-slate-100 text-slate-700">
                                    <td class="px-3 py-3 font-medium">{{ $pharmacist->name }}</td>
                                    <td class="px-3 py-3">{{ $pharmacist->user?->branches->pluck('name')->join(', ') ?: '-' }}</td>
                                    <td class="px-3 py-3">{{ $pharmacist->sip_number ?: '-' }}</td>
                                    <td class="px-3 py-3">{{ $pharmacist->str_number ?: '-' }}</td>
                                    <td class="px-3 py-3">{{ $pharmacist->phone ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Belum ada Apoteker aktif. Surat baru akan memberi validasi sesuai aturan Document Platform yang ada.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div data-document-panel="numbering" class="hidden space-y-5">
            <div class="border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">Setel Nomor Terakhir saat migrasi dari sistem lama atau untuk melanjutkan sequence yang sah. Nilai tidak dapat diturunkan melewati nomor yang sudah pernah diterbitkan.</div>
            <div class="grid gap-5 xl:grid-cols-2">
                @foreach ($numberingConfigurations as $configuration)
                    <form action="{{ route('settings.documents.numbering.update', ['letterType' => $configuration['key']]) }}" method="POST" data-numbering-form class="border border-slate-200 bg-white p-5 shadow-sm">
                        @csrf
                        <input type="hidden" name="reset_period" value="never">
                        <div class="flex items-start justify-between gap-3">
                            <div><h3 class="text-base font-semibold text-slate-900">{{ $configuration['label'] }}</h3><p class="mt-1 text-xs text-slate-500">Counter terpisah: {{ $configuration['number_type'] }}</p></div>
                            <span class="border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700">Aktif</span>
                        </div>
                        <div class="mt-5 grid gap-4 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-slate-700">Format Nomor</label>
                                <input name="format" value="{{ $configuration['format'] }}" data-number-format class="w-full border border-slate-300 px-3 py-2 font-mono text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <p class="mt-1 text-xs text-slate-500">Token: <code>{seq}</code>, <code>{year}</code>, <code>{month}</code>, <code>{month_roman}</code>, <code>{date}</code>.</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-slate-700">Nomor Terakhir</label>
                                <input name="last_number" type="number" min="0" value="{{ $configuration['last_number'] }}" data-number-last class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-slate-700">Panjang Minimum Sequence</label>
                                <input name="number_length" type="number" min="1" max="12" value="{{ $configuration['number_length'] }}" data-number-length class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                            <div class="md:col-span-2 border border-slate-200 bg-slate-50 px-3 py-3">
                                <p class="text-xs font-medium uppercase text-slate-500">Preview Nomor Berikutnya</p>
                                <output data-number-preview class="mt-1 block break-all font-mono text-base font-semibold text-slate-900">{{ $configuration['next_preview'] }}</output>
                            </div>
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-slate-700">Alasan Perubahan</label>
                                <input name="reason" maxlength="500" placeholder="Contoh: melanjutkan nomor dari sistem lama" class="w-full border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            </div>
                        </div>
                        <div data-form-errors class="mt-4 hidden border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"></div>
                        @can('update', App\Models\SystemSetting::class)
                            <div class="mt-4 flex justify-end border-t border-slate-200 pt-4"><button type="submit" class="bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan Penomoran</button></div>
                        @endcan
                    </form>
                @endforeach
            </div>
        </div>

        <div data-document-panel="signature" class="hidden space-y-5">
            <div class="border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div><h3 class="text-base font-semibold text-slate-900">Tanda Tangan Dokumen</h3><p class="mt-1 text-sm text-slate-500">Surat Pesanan menggunakan signature PNG aktif milik APJ pada cabang PO sesuai masa berlaku.</p></div>
                    @if ($canManageDocuments)<a href="{{ route('document-signatures.index') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-800">Kelola Master Tanda Tangan</a>@endif
                </div>
                <div class="mt-4 overflow-x-auto"><table class="w-full min-w-[640px] text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Jabatan</th><th class="px-3 py-2">User</th><th class="px-3 py-2">Masa Berlaku</th><th class="px-3 py-2">File</th></tr></thead><tbody>
                    @forelse ($signatures as $signature)<tr class="border-b border-slate-100 text-slate-700"><td class="px-3 py-3 font-medium">{{ $signature->name }}</td><td class="px-3 py-3">{{ $signature->role_label ?: '-' }}</td><td class="px-3 py-3">{{ $signature->user?->name ?: '-' }}</td><td class="px-3 py-3">{{ $signature->valid_from?->format('d/m/Y') ?: '-' }} s.d. {{ $signature->valid_until?->format('d/m/Y') ?: '-' }}</td><td class="px-3 py-3">{{ str_ends_with(strtolower((string) $signature->signature_path), '.png') ? 'PNG' : 'Non-PNG' }}</td></tr>
                    @empty<tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Belum ada signature aktif.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>

        <div data-document-panel="template" class="hidden space-y-5">
            <div class="border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h3 class="text-base font-semibold text-slate-900">Template Surat Pesanan</h3><p class="mt-1 text-sm text-slate-500">Template tetap diresolusikan oleh Enterprise Document Platform dan Registry tidak diubah.</p></div>@if ($canManageDocuments)<a href="{{ route('document-templates.index') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-800">Kelola Template Dokumen</a>@endif</div>
                <div class="mt-4 overflow-x-auto"><table class="w-full min-w-[680px] text-left text-sm"><thead class="border-b border-slate-200 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Document Type</th><th class="px-3 py-2">Template</th><th class="px-3 py-2">Versi</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Format</th></tr></thead><tbody>
                    @forelse ($templates as $template)<tr class="border-b border-slate-100 text-slate-700"><td class="px-3 py-3 font-medium">{{ $template->documentType?->name ?: $template->document_type_id }}</td><td class="px-3 py-3">{{ $template->template_name }}</td><td class="px-3 py-3">{{ $template->template_version }}</td><td class="px-3 py-3">{{ $template->status?->value ?? $template->status }}</td><td class="px-3 py-3">{{ implode(', ', $template->supported_formats ?? []) }}</td></tr>
                    @empty<tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Template Surat Pesanan belum tersedia.</td></tr>@endforelse
                </tbody></table></div>
            </div>
        </div>

        <div data-document-panel="stamp" class="hidden space-y-5"><div class="border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900"><h3 class="text-base font-semibold">Stamp belum diaktifkan</h3><p class="mt-2">Audit v2.4 tidak menemukan storage stamp operasional yang telah disetujui. Karena belum ada kebutuhan legal dan keputusan bisnis eksplisit, tidak ada upload atau pemakaian stamp baru yang dibuat pada refinement ini.</p></div></div>
    </section>
@endsection

@push('scripts')
    <script>
        (() => {
            const tabs = document.querySelectorAll('[data-document-tab]');
            const panels = document.querySelectorAll('[data-document-panel]');
            const activateTab = (tab) => {
                panels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.documentPanel !== tab));
                tabs.forEach((button) => {
                    const active = button.dataset.documentTab === tab;
                    button.classList.toggle('border-emerald-600', active);
                    button.classList.toggle('text-emerald-700', active);
                    button.classList.toggle('border-transparent', !active);
                    button.classList.toggle('text-slate-600', !active);
                    button.setAttribute('aria-selected', active ? 'true' : 'false');
                });
            };
            tabs.forEach((button) => button.addEventListener('click', () => activateTab(button.dataset.documentTab)));
            activateTab('profile');

            const showErrors = (form, messages) => {
                const target = form.querySelector('[data-form-errors]');
                if (!target) return;
                const values = Object.values(messages || {}).flat().filter(Boolean);
                target.textContent = values.length ? values.join(' ') : 'Permintaan tidak dapat diproses.';
                target.classList.toggle('hidden', values.length === 0);
            };
            const showNotice = (message) => {
                const target = document.querySelector('[data-configuration-notice]');
                if (!target) return;
                target.textContent = message;
                target.classList.remove('hidden');
            };
            const submitForm = async (form) => {
                showErrors(form, {});
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    showErrors(form, payload.errors || { request: [payload.message] });
                    return null;
                }
                showNotice(payload.message || 'Pengaturan berhasil disimpan.');
                return payload;
            };
            document.querySelectorAll('[data-company-profile-form]').forEach((form) => form.addEventListener('submit', async (event) => { event.preventDefault(); await submitForm(form); }));

            const roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
            const updatePreview = (form) => {
                const format = form.querySelector('[data-number-format]').value || '';
                const last = Math.max(parseInt(form.querySelector('[data-number-last]').value || '0', 10), 0);
                const length = Math.max(parseInt(form.querySelector('[data-number-length]').value || '1', 10), 1);
                const now = new Date();
                const next = String(last + 1).padStart(length, '0');
                const preview = format
                    .replaceAll('{seq}', next)
                    .replaceAll('{year}', String(now.getFullYear()))
                    .replaceAll('{month}', String(now.getMonth() + 1).padStart(2, '0'))
                    .replaceAll('{month_roman}', roman[now.getMonth()])
                    .replaceAll('{date}', `${now.getFullYear()}${String(now.getMonth() + 1).padStart(2, '0')}${String(now.getDate()).padStart(2, '0')}`);
                form.querySelector('[data-number-preview]').textContent = preview || '-';
            };
            document.querySelectorAll('[data-numbering-form]').forEach((form) => {
                form.querySelectorAll('[data-number-format], [data-number-last], [data-number-length]').forEach((input) => input.addEventListener('input', () => updatePreview(form)));
                form.addEventListener('submit', async (event) => {
                    event.preventDefault();
                    const payload = await submitForm(form);
                    if (payload?.data) {
                        form.querySelector('[data-number-last]').value = payload.data.last_number;
                        form.querySelector('[data-number-preview]').textContent = payload.data.next_preview;
                    }
                });
            });
        })();
    </script>
@endpush
