<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document['document_title'] }}</title>
    <style>
        @page { size: Letter landscape; margin: 25.4mm 25.4mm 25.4mm 33.02mm; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { background: #fff; color: #000; font-family: "Times New Roman", Times, serif; font-size: 10pt; }
        .official-sheet { min-height: 122.4mm; position: relative; width: 213.4mm; }
        .official-sheet:not(:last-child) { break-after: page; page-break-after: always; }
        .letterhead { border-bottom: 1.5pt solid #000; height: 23mm; line-height: 1.05; padding-top: 0.5mm; position: relative; text-align: center; }
        .logo { height: 21mm; left: 0; object-fit: contain; position: absolute; top: 1mm; width: 21mm; }
        .brand { font-size: 12pt; font-weight: 700; }
        .letterhead-line { font-size: 11pt; white-space: nowrap; }
        .document-title { font-size: 11pt; font-weight: 700; height: 4.2mm; text-align: center; }
        .document-number { font-size: 10pt; height: 4.2mm; text-align: center; }
        .identity { height: 17mm; line-height: 1.22; padding-top: 0.5mm; }
        .supplier { height: 17mm; line-height: 1.22; padding-top: 0.5mm; }
        .field { display: grid; grid-template-columns: 35mm 3mm minmax(0, 1fr); white-space: nowrap; }
        .supplier .field { grid-template-columns: 32mm 3mm minmax(0, 1fr); }
        .value { min-width: 0; overflow: hidden; text-overflow: clip; }
        .order-kind { height: 4.5mm; }
        .items { border-collapse: collapse; table-layout: fixed; width: 100%; }
        .items col.no { width: 5%; }
        .items col.name { width: 35%; }
        .items col.ingredient { width: 23%; }
        .items col.form { width: 10%; }
        .items col.unit { width: 9%; }
        .items col.quantity { width: 10%; }
        .items col.words { width: 11%; }
        .items th, .items td { border: 0.6pt solid #000; padding: 0 1mm; }
        .items th { font-size: 10pt; font-weight: 700; height: 8.2mm; line-height: 1.05; text-align: center; vertical-align: middle; }
        .items td { font-size: 9pt; height: 4.1mm; line-height: 1; vertical-align: middle; }
        .items td.no, .items td.ingredient, .items td.form, .items td.unit, .items td.quantity, .items td.words { text-align: center; }
        .closing { line-height: 1.2; padding-top: 1mm; }
        .date { margin-left: auto; padding-top: 1mm; text-align: center; width: 34%; }
        .signature { margin-left: auto; text-align: center; width: 42%; }
        .signature-space { align-items: center; display: flex; height: 13mm; justify-content: center; }
        .signature-image { height: auto; max-height: 12mm; max-width: 42mm; object-fit: contain; width: auto; }
        .signature-name { font-weight: 700; text-decoration: underline; }
        .sandbox { align-items: center; color: rgba(150, 0, 0, 0.18); display: flex; font: 700 30pt Arial, sans-serif; inset: 0; justify-content: center; pointer-events: none; position: absolute; transform: rotate(-24deg); z-index: 5; }
        @media screen {
            body { background: #d7d7d7; }
            .official-sheet { background: #fff; margin: 8px auto; }
        }
    </style>
</head>
<body data-document-uid="{{ $document['document_uid'] }}" data-snapshot-hash="{{ $document['snapshot_hash'] }}">
@foreach ($document['pages'] as $page)
    <section class="official-sheet">
        @if ($document['sandbox'])
            <div class="sandbox">SANDBOX - DUMMY</div>
        @endif
        <header class="letterhead">
            <img class="logo" src="{{ $document['logo_data_uri'] }}" alt="Logo Apotek Atlas Farma">
            <div class="brand">{{ $document['facility_brand'] }}</div>
            <div class="letterhead-line">{{ $document['facility_address'] }}</div>
            <div class="letterhead-line">{{ $document['facility_header_contact'] }}</div>
            <div class="letterhead-line">Apoteker : {{ $document['authority_name'] }}</div>
            <div class="letterhead-line">SIPA : {{ $document['authority_license'] }}</div>
        </header>
        <div class="document-title">{{ $document['sandbox'] ? '[SANDBOX - DUMMY] ' : '' }}{{ $document['document_title'] }}</div>
        <div class="document-number">No.&nbsp;&nbsp;{{ $document['document_number'] }}</div>

        <section class="identity">
            <div>Yang bertanda tangan di bawah ini :</div>
            <div class="field"><span>Nama</span><span>:</span><span class="value">{{ $document['authority_name'] }}</span></div>
            <div class="field"><span>Jabatan</span><span>:</span><span class="value">{{ $document['authority_position'] }}</span></div>
            <div class="field"><span>Telp</span><span>:</span><span class="value">{{ $document['authority_phone'] }}</span></div>
        </section>

        <section class="supplier">
            <div>{{ $document['intro'] }}</div>
            <div class="field"><span>Nama Distributor</span><span>:</span><span class="value">{{ $document['supplier_name'] }}</span></div>
            <div class="field"><span>Alamat</span><span>:</span><span class="value">{{ $document['supplier_address'] }}</span></div>
            <div class="field"><span>Telp</span><span>:</span><span class="value">{{ $document['supplier_phone'] }}</span></div>
        </section>

        <div class="order-kind">{{ $document['order_kind_label'] }}</div>
        <table class="items">
            <colgroup>
                <col class="no"><col class="name"><col class="ingredient"><col class="form"><col class="unit"><col class="quantity"><col class="words">
            </colgroup>
            <thead>
            <tr>
                <th>No</th>
                <th>{{ $document['item_name_label'] }}</th>
                <th>Zat Aktif Prekursor</th>
                <th>Bentuk,<br>Kekuatan</th>
                <th>Satuan</th>
                <th>Jumlah</th>
                <th>Terbilang</th>
            </tr>
            </thead>
            <tbody>
            @for ($row = 0; $row < $document['item_capacity']; $row++)
                @php($item = $page[$row] ?? null)
                <tr>
                    <td class="no">{{ $item['number'] ?? '' }}</td>
                    <td>{{ $item['product_name'] ?? '' }}</td>
                    <td class="ingredient">{{ $item['active_ingredient'] ?? '' }}</td>
                    <td class="form">{{ $item['form_strength'] ?? '' }}</td>
                    <td class="unit">{{ $item['unit'] ?? '' }}</td>
                    <td class="quantity">{{ $item['quantity_display'] ?? '' }}</td>
                    <td class="words">{{ $item['quantity_in_words'] ?? '' }}</td>
                </tr>
            @endfor
            </tbody>
        </table>

        <section class="closing">
            <div>{{ $document['purpose'] }}</div>
            <div>Nama Sarana&nbsp; : {{ $document['facility_name'] }}</div>
            <div>Alamat&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $document['facility_address'] }}</div>
            <div class="date">{{ $document['document_date_with_city'] }}</div>
            <div class="signature">
                <div class="signature-space">
                    @if ($document['authority_signature_available'])
                        <img class="signature-image" src="{{ $document['authority_signature_data_uri'] }}" alt="Tanda tangan digital APJ">
                    @endif
                </div>
                <div class="signature-name">{{ $document['authority_name'] }}</div>
                <div>{{ $document['authority_license'] }}</div>
            </div>
        </section>
    </section>
@endforeach
</body>
</html>
