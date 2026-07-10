<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; }
        th { background: #f1f5f9; text-align: left; }
        h1 { font-size: 18px; margin: 0 0 12px; }
    </style>
</head>
<body>
    <h1>Laporan Credit Note Supplier</h1>
    <table>
        <thead>
            <tr>
                <th>Nomor</th>
                <th>Supplier</th>
                <th>Return</th>
                <th>Invoice</th>
                <th>Tanggal</th>
                <th>Expired</th>
                <th>Nilai Awal</th>
                <th>Saldo</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row->credit_note_number }}</td>
                    <td>{{ $row->supplier?->name }}</td>
                    <td>{{ $row->returnOrder?->return_number }}</td>
                    <td>{{ $row->invoice_reference }}</td>
                    <td>{{ date_id($row->issued_date) }}</td>
                    <td>{{ date_id($row->expired_at) }}</td>
                    <td>{{ currency($row->initial_amount) }}</td>
                    <td>{{ currency($service->balance($row)) }}</td>
                    <td>{{ $row->status->label() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
