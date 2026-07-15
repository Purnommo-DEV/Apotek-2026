@extends('layouts.app')

@section('breadcrumb', 'Master / Supplier / Supplier 360')
@section('page-title', 'Supplier 360')

@section('content')
    @php
        $supplier = $supplier360['supplier'];
        $period = $supplier360['period'];
        $toneClasses = [
            'positive' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
            'info' => 'border-sky-200 bg-sky-50 text-sky-900',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
            'danger' => 'border-rose-200 bg-rose-50 text-rose-900',
            'neutral' => 'border-slate-200 bg-slate-50 text-slate-800',
        ];
        $timelineIcons = [
            'purchase' => 'shopping-cart',
            'goods_receive' => 'package',
            'supplier_return' => 'repeat',
            'credit_note' => 'receipt',
            'supplier_debt' => 'file-text',
            'payment' => 'cash',
        ];
    @endphp

    <section class="space-y-6">
        <header class="border-b border-slate-200 pb-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('suppliers.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-slate-800">
                            <span aria-hidden="true">&larr;</span>
                            Supplier
                        </a>
                        <span class="text-slate-300">/</span>
                        <span class="text-sm text-slate-500">{{ $supplier['code'] }}</span>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <h2 class="text-2xl font-semibold text-slate-950">{{ $supplier['name'] }}</h2>
                        <span class="inline-flex rounded border px-2 py-1 text-xs font-semibold {{ $supplier['status'] === 'active' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
                            {{ $supplier['status_label'] }}
                        </span>
                    </div>
                    <p class="mt-2 text-sm text-slate-500">{{ $supplier['pic_name'] }} | {{ $supplier['contact'] }}</p>
                </div>

                <form method="GET" action="{{ route('suppliers.360', $supplier['id']) }}" class="grid w-full gap-3 rounded border border-slate-200 bg-white p-3 sm:grid-cols-[1fr_1fr_auto] lg:w-auto">
                    <div>
                        <label for="supplier-360-date-from" class="mb-1 block text-xs font-medium text-slate-600">Dari</label>
                        <input id="supplier-360-date-from" name="date_from" type="date" value="{{ $period['from'] }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label for="supplier-360-date-to" class="mb-1 block text-xs font-medium text-slate-600">Sampai</label>
                        <input id="supplier-360-date-to" name="date_to" type="date" value="{{ $period['to'] }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <button type="submit" class="self-end rounded bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Terapkan</button>
                </form>
            </div>

            <div class="mt-4 rounded border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                Halaman ini digunakan untuk melihat seluruh aktivitas supplier dalam satu tempat. Semua informasi bersifat read-only dan berasal dari transaksi existing.
            </div>
        </header>

        <section>
            <div class="mb-3 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-slate-950">Supplier Overview</h3>
                    <p class="mt-1 text-xs text-slate-500">Periode {{ $period['label'] }}</p>
                </div>
                <span class="text-xs text-slate-400">Generated {{ $supplier360['generated_at'] }}</span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($supplier360['overview'] as $index => $metric)
                    @php
                        $styles = [
                            'border-emerald-200 bg-emerald-50 text-emerald-950',
                            'border-sky-200 bg-sky-50 text-sky-950',
                            'border-amber-200 bg-amber-50 text-amber-950',
                            'border-violet-200 bg-violet-50 text-violet-950',
                            'border-rose-200 bg-rose-50 text-rose-950',
                            'border-slate-200 bg-slate-50 text-slate-950',
                            'border-cyan-200 bg-cyan-50 text-cyan-950',
                            'border-blue-200 bg-blue-50 text-blue-950',
                        ];
                    @endphp
                    <article class="rounded border p-4 {{ $styles[$index % count($styles)] }}">
                        <p class="text-xs font-semibold uppercase">{{ $metric['label'] }}</p>
                        <p class="mt-2 text-xl font-semibold">{{ $metric['value'] }}</p>
                        <p class="mt-2 text-xs opacity-75">{{ $metric['hint'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        @if ($supplier360['quick_actions'] !== [])
            <section class="border-y border-slate-200 py-4">
                <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Quick Action</h3>
                        <p class="mt-1 text-xs text-slate-500">Akses mengikuti permission user dan tetap memakai workflow existing.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($supplier360['quick_actions'] as $action)
                            <a href="{{ $action['url'] }}" class="inline-flex items-center gap-2 rounded border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                <x-ui.icon name="chevron-down" class="size-3 -rotate-90" />
                                {{ $action['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section>
            <div class="mb-3 flex items-center gap-2">
                <x-ui.icon name="activity" class="size-5 text-slate-600" />
                <h3 class="text-base font-semibold text-slate-950">Supplier Transaction Summary</h3>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                @foreach ($supplier360['transaction_summary'] as $transaction)
                    <article class="rounded border border-slate-200 bg-white p-4">
                        <p class="text-xs font-semibold uppercase text-slate-500">{{ $transaction['label'] }}</p>
                        <p class="mt-2 text-lg font-semibold text-slate-950">{{ $transaction['count_label'] }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $transaction['amount_label'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2">
                    <x-ui.icon name="calendar" class="size-5 text-cyan-600" />
                    <h3 class="text-base font-semibold text-slate-950">Lead Time Analysis</h3>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded border border-cyan-200 bg-cyan-50 p-4"><p class="text-xs text-cyan-700">Average Lead Time</p><p class="mt-2 text-xl font-semibold text-cyan-950">{{ $supplier360['lead_time_analysis']['average_label'] }}</p></div>
                    <div class="rounded border border-emerald-200 bg-emerald-50 p-4"><p class="text-xs text-emerald-700">Fastest</p><p class="mt-2 text-xl font-semibold text-emerald-950">{{ $supplier360['lead_time_analysis']['fastest_label'] }}</p></div>
                    <div class="rounded border border-amber-200 bg-amber-50 p-4"><p class="text-xs text-amber-700">Longest</p><p class="mt-2 text-xl font-semibold text-amber-950">{{ $supplier360['lead_time_analysis']['longest_label'] }}</p></div>
                </div>
                <p class="mt-2 text-xs text-slate-500">Dihitung dari {{ number($supplier360['lead_time_analysis']['sample_count']) }} Goods Receive dengan referensi Purchase.</p>
            </div>

            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2">
                    <x-ui.icon name="truck" class="size-5 text-blue-600" />
                    <h3 class="text-base font-semibold text-slate-950">Delivery Performance</h3>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded border border-emerald-200 bg-emerald-50 p-3"><p class="text-xs text-emerald-700">Completed</p><p class="mt-2 text-lg font-semibold text-emerald-950">{{ number($supplier360['delivery_performance']['completed']) }}</p></div>
                    <div class="rounded border border-amber-200 bg-amber-50 p-3"><p class="text-xs text-amber-700">Partial Receive</p><p class="mt-2 text-lg font-semibold text-amber-950">{{ number($supplier360['delivery_performance']['partial_receive']) }}</p></div>
                    <div class="rounded border border-rose-200 bg-rose-50 p-3"><p class="text-xs text-rose-700">Over Delivery</p><p class="mt-2 text-lg font-semibold text-rose-950">{{ number($supplier360['delivery_performance']['over_delivery']) }}</p></div>
                    <div class="rounded border border-orange-200 bg-orange-50 p-3"><p class="text-xs text-orange-700">Under Delivery</p><p class="mt-2 text-lg font-semibold text-orange-950">{{ number($supplier360['delivery_performance']['under_delivery']) }}</p></div>
                    <div class="rounded border border-blue-200 bg-blue-50 p-3 sm:col-span-2"><p class="text-xs text-blue-700">Delivery Accuracy</p><p class="mt-2 text-lg font-semibold text-blue-950">{{ $supplier360['delivery_performance']['accuracy_label'] }}</p><p class="mt-1 text-xs text-blue-700">Receive tanpa over atau under delivery.</p></div>
                </div>
            </div>
        </section>

        @can('permission', 'supplier-payments.view')
            <section class="border-t border-slate-200 pt-4" data-supplier-payment-summary data-url="{{ route('supplier-payments.suppliers.summary', $supplier['id']) }}">
                <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-2"><x-ui.icon name="cash" class="size-5 text-emerald-600" /><h3 class="text-base font-semibold text-slate-950">Supplier Payment Summary</h3></div>
                    <a data-supplier-payment-list href="{{ route('supplier-payments.index', ['supplier_id' => $supplier['id']]) }}" class="text-sm font-semibold text-emerald-700 hover:text-emerald-900">Lihat Pembayaran</a>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded border border-rose-100 bg-rose-50 p-3"><p class="text-xs text-rose-700">Invoice Outstanding</p><p class="mt-2 text-lg font-semibold text-rose-950" data-supplier-payment-outstanding-count>-</p><p class="mt-1 text-xs text-rose-700" data-supplier-payment-outstanding-amount>Memuat...</p></div>
                    <div class="rounded border border-emerald-100 bg-emerald-50 p-3"><p class="text-xs text-emerald-700">Invoice Lunas</p><p class="mt-2 text-lg font-semibold text-emerald-950" data-supplier-payment-paid-count>-</p><p class="mt-1 text-xs text-emerald-700">Invoice yang settlement-nya selesai.</p></div>
                    <div class="rounded border border-sky-100 bg-sky-50 p-3"><p class="text-xs text-sky-700">Pembayaran Terakhir</p><p class="mt-2 text-lg font-semibold text-sky-950" data-supplier-payment-latest>-</p><p class="mt-1 text-xs text-sky-700" data-supplier-payment-latest-meta>Belum ada settlement.</p></div>
                    <div class="rounded border border-violet-100 bg-violet-50 p-3"><p class="text-xs text-violet-700">Total Pembayaran</p><p class="mt-2 text-lg font-semibold text-violet-950" data-supplier-payment-total>-</p><p class="mt-1 text-xs text-violet-700">Akumulasi settlement supplier.</p></div>
                </div>
            </section>
        @endcan

        <section class="grid gap-6 xl:grid-cols-2">
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2">
                    <x-ui.icon name="package" class="size-5 text-emerald-600" />
                    <h3 class="text-base font-semibold text-slate-950">Top Purchased Product</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <tr><th class="px-3 py-2">Produk</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Nilai</th><th class="px-3 py-2 text-right">Frekuensi</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($supplier360['top_products'] as $product)
                                <tr class="border-b border-slate-100"><td class="px-3 py-3 font-medium text-slate-900">{{ $product['product_name'] }}</td><td class="px-3 py-3 text-right">{{ $product['quantity_label'] }}</td><td class="px-3 py-3 text-right">{{ $product['value_label'] }}</td><td class="px-3 py-3 text-right">{{ $product['frequency_label'] }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">Belum ada produk purchase pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2">
                    <x-ui.icon name="repeat" class="size-5 text-rose-600" />
                    <h3 class="text-base font-semibold text-slate-950">Return Analysis</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <tr><th class="px-3 py-2">Reason</th><th class="px-3 py-2 text-right">Jumlah</th><th class="px-3 py-2">Persentase</th><th class="px-3 py-2 text-right">Nilai</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($supplier360['return_analysis'] as $reason)
                                <tr class="border-b border-slate-100">
                                    <td class="px-3 py-3 font-medium text-slate-900">{{ $reason['name'] }}</td>
                                    <td class="px-3 py-3 text-right">{{ $reason['count_label'] }}</td>
                                    <td class="px-3 py-3">
                                        <div class="h-2 w-full overflow-hidden rounded bg-slate-100"><div class="h-full bg-rose-500" style="width: {{ min($reason['percentage'], 100) }}%"></div></div>
                                        <span class="mt-1 block text-xs text-slate-500">{{ $reason['percentage_label'] }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right">{{ $reason['value_label'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-3 py-6 text-center text-slate-500">Belum ada data alasan retur.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2"><x-ui.icon name="receipt" class="size-5 text-violet-600" /><h3 class="text-base font-semibold text-slate-950">Credit Note Summary</h3></div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($supplier360['credit_360_summary'] as $metric)
                        <div class="rounded border border-violet-100 bg-violet-50 p-3"><p class="text-xs text-violet-700">{{ $metric['label'] }}</p><p class="mt-2 text-lg font-semibold text-violet-950">{{ $metric['value'] }}</p><p class="mt-1 text-xs text-violet-700">{{ $metric['hint'] }}</p></div>
                    @endforeach
                </div>
            </div>
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2"><x-ui.icon name="cash" class="size-5 text-amber-600" /><h3 class="text-base font-semibold text-slate-950">Supplier Debt Summary</h3></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($supplier360['debt_360_summary'] as $metric)
                        <div class="rounded border border-amber-100 bg-amber-50 p-3"><p class="text-xs text-amber-700">{{ $metric['label'] }}</p><p class="mt-2 text-lg font-semibold text-amber-950">{{ $metric['value'] }}</p><p class="mt-1 text-xs text-amber-700">{{ $metric['hint'] }}</p></div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-4 flex items-center gap-2"><x-ui.icon name="activity" class="size-5 text-blue-600" /><h3 class="text-base font-semibold text-slate-950">Supplier Timeline</h3></div>
                <div class="relative space-y-0 border-l border-slate-200 pl-6">
                    @forelse ($supplier360['activity_timeline'] as $activity)
                        <article class="relative border-b border-slate-100 py-4 first:pt-0">
                            <span class="absolute -left-[35px] top-4 flex size-6 items-center justify-center rounded border border-blue-200 bg-white text-blue-600 first:top-0">
                                <x-ui.icon name="{{ $timelineIcons[$activity['type']] ?? 'circle' }}" class="size-3.5" />
                            </span>
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <p class="text-xs font-semibold uppercase text-slate-500">{{ $activity['label'] }}</p>
                                    <p class="mt-1 font-semibold text-slate-950">{{ $activity['document'] }}</p>
                                    <p class="mt-1 text-sm text-slate-600">{{ $activity['value'] }}</p>
                                </div>
                                <div class="sm:text-right">
                                    <p class="text-xs text-slate-500">{{ $activity['date_label'] }}</p>
                                    <span class="mt-1 inline-flex rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-medium text-slate-700">{{ $activity['status'] }}</span>
                                </div>
                            </div>
                        </article>
                    @empty
                        <p class="py-4 text-sm text-slate-500">Belum ada aktivitas supplier pada periode ini.</p>
                    @endforelse
                </div>
            </div>

            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2"><x-ui.icon name="file-text" class="size-5 text-slate-600" /><h3 class="text-base font-semibold text-slate-950">Document Summary</h3></div>
                <div class="divide-y divide-slate-100 border-y border-slate-200">
                    @foreach ($supplier360['document_summary'] as $metric)
                        <div class="flex items-center justify-between gap-3 py-3"><div><p class="text-sm font-medium text-slate-900">{{ $metric['label'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $metric['hint'] }}</p></div><strong class="text-lg text-slate-950">{{ $metric['value'] }}</strong></div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2"><x-ui.icon name="analytics" class="size-5 text-sky-600" /><h3 class="text-base font-semibold text-slate-950">Business Insight</h3></div>
                <div class="space-y-3">
                    @foreach ($supplier360['business_insights'] as $insight)
                        <article class="rounded border p-4 {{ $toneClasses[$insight['tone']] ?? $toneClasses['neutral'] }}"><h4 class="text-sm font-semibold">{{ $insight['title'] }}</h4><p class="mt-2 text-sm">{{ $insight['description'] }}</p><p class="mt-2 text-xs font-medium opacity-75">Evidence: {{ $insight['evidence'] }}</p></article>
                    @endforeach
                </div>
            </div>
            <div class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center justify-between gap-3"><div class="flex items-center gap-2"><x-ui.icon name="circle-help" class="size-5 text-emerald-600" /><h3 class="text-base font-semibold text-slate-950">Recommendation</h3></div><span class="rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-600">Suggestion Only</span></div>
                <div class="space-y-3">
                    @foreach ($supplier360['recommendations'] as $recommendation)
                        <article class="rounded border p-4 {{ $toneClasses[$recommendation['tone']] ?? $toneClasses['neutral'] }}"><h4 class="text-sm font-semibold">{{ $recommendation['title'] }}</h4><p class="mt-2 text-sm">{{ $recommendation['description'] }}</p><p class="mt-2 text-xs font-medium opacity-75">Evidence: {{ $recommendation['evidence'] }}</p></article>
                    @endforeach
                </div>
            </div>
        </section>

        @if ($supplier360['quick_reports'] !== [])
            <section class="border-t border-slate-200 pt-4">
                <div class="mb-3 flex items-center gap-2"><x-ui.icon name="file-text" class="size-5 text-slate-600" /><h3 class="text-base font-semibold text-slate-950">Quick Report</h3></div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($supplier360['quick_reports'] as $report)
                        <a href="{{ $report['url'] }}" class="inline-flex items-center gap-2 rounded border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><x-ui.icon name="archive" class="size-4" />{{ $report['label'] }}</a>
                    @endforeach
                </div>
            </section>
        @endif
    </section>

    @can('permission', 'supplier-payments.view')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var root = document.querySelector('[data-supplier-payment-summary]');
                if (!root) return;
                fetch(root.dataset.url, { headers: { Accept: 'application/json' } })
                    .then(function (response) { if (!response.ok) throw new Error('Gagal memuat'); return response.json(); })
                    .then(function (response) {
                        var data = response.data || {};
                        root.querySelector('[data-supplier-payment-outstanding-count]').textContent = Number(data.outstanding_invoice_count || 0).toLocaleString('id-ID') + ' invoice';
                        root.querySelector('[data-supplier-payment-outstanding-amount]').textContent = data.outstanding_invoice_amount_label || 'Rp 0,00';
                        root.querySelector('[data-supplier-payment-paid-count]').textContent = Number(data.paid_invoice_count || 0).toLocaleString('id-ID') + ' invoice';
                        root.querySelector('[data-supplier-payment-latest]').textContent = data.latest_payment_number || 'Belum ada';
                        root.querySelector('[data-supplier-payment-latest-meta]').textContent = data.latest_payment_number ? (data.latest_payment_date_label + ' | ' + data.latest_payment_amount_label) : 'Belum ada settlement.';
                        root.querySelector('[data-supplier-payment-total]').textContent = data.total_payment_label || 'Rp 0,00';
                        root.querySelector('[data-supplier-payment-list]').href = data.list_url || root.querySelector('[data-supplier-payment-list]').href;
                    })
                    .catch(function () { root.querySelector('[data-supplier-payment-outstanding-amount]').textContent = 'Ringkasan belum dapat dimuat.'; });
            });
        </script>
    @endcan
@endsection
