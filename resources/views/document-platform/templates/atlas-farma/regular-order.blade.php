<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $document['document_title'] }}</title>
    <style>
        @page { size: 216mm 330mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { background: #fff; color: #000; font-family: "Times New Roman", Times, serif; font-size: 9pt; }
        .official-sheet { min-height: 330mm; position: relative; width: 216mm; }
        .official-sheet:not(:last-child) { break-after: page; page-break-after: always; }
        .copy { margin: 0 auto; min-width: 0; position: relative; width: 148mm; }
        .letterhead { height: 26mm; line-height: 1.1; padding-top: 0.5mm; position: relative; text-align: center; }
        .logo { height: 18mm; left: 1mm; object-fit: contain; position: absolute; top: 0; width: 18mm; }
        .brand { font-size: 11pt; font-weight: 700; }
        .letterhead-line { font-size: 10pt; white-space: nowrap; }
        .letterhead-rule { border-bottom: 1.2pt solid #000; bottom: 0; left: 0; position: absolute; right: 0; }
        .identity, .supplier { line-height: 1.25; }
        .identity { height: 20mm; padding-top: 1.2mm; }
        .supplier { height: 19mm; padding-top: 1mm; }
        .spacer { height: 2mm; }
        .field { display: grid; grid-template-columns: 31mm 3mm minmax(0, 1fr); white-space: nowrap; }
        .supplier .field { font-size: 8.5pt; grid-template-columns: 29mm 3mm minmax(0, 1fr); }
        .value { min-width: 0; overflow: hidden; text-overflow: clip; }
        .order-kind { height: 4.5mm; }
        .document-title { font-size: 11pt; font-weight: 700; height: 5.5mm; text-align: center; }
        .document-number { font-size: 10pt; font-weight: 700; height: 5.5mm; text-align: center; }
        .items { border-collapse: collapse; table-layout: fixed; width: 100%; }
        .items col.no { width: 8%; }
        .items col.name { width: 49%; }
        .items col.unit { width: 15%; }
        .items col.quantity { width: 11%; }
        .items col.words { width: 17%; }
        .items th, .items td { border: 0.6pt solid #000; padding: 0 1mm; }
        .items th { font-size: 9pt; font-weight: 700; height: 9mm; text-align: center; vertical-align: middle; }
        .items td { font-size: 8.5pt; height: 5.3mm; line-height: 1; vertical-align: middle; }
        .items td.no, .items td.unit, .items td.quantity, .items td.words { text-align: center; }
        .closing { font-size: 8.5pt; line-height: 1.25; padding-top: 1mm; }
        .closing-address { display: grid; grid-template-columns: 23mm minmax(0, 1fr); }
        .signature { margin-left: auto; padding-top: 1mm; text-align: center; width: 48%; }
        .signature-date { display: grid; grid-template-columns: auto 1fr; gap: 2mm; text-align: left; white-space: nowrap; }
        .signature-space { align-items: center; display: flex; height: 16mm; justify-content: center; }
        .signature-image { height: auto; max-height: 15mm; max-width: 38mm; object-fit: contain; width: auto; }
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
        <article class="copy">
                <header class="letterhead">
                    <img class="logo" src="{{ $document['logo_data_uri'] }}" alt="Logo Apotek Atlas Farma">
                    <div class="brand">{{ $document['facility_brand'] }}</div>
                    <div class="letterhead-line">{{ $document['facility_address'] }}</div>
                    <div class="letterhead-line">{{ $document['facility_header_contact'] }}</div>
                    <div class="letterhead-line">Apoteker : {{ $document['authority_name'] }}</div>
                    <div class="letterhead-line">SIPA : {{ $document['authority_license'] }}</div>
                    <div class="letterhead-rule"></div>
                </header>

                <section class="identity">
                    <div>Yang bertanda tangan di bawah ini :</div>
                    <div class="field"><span>Nama</span><span>:</span><span class="value">{{ $document['authority_name'] }}</span></div>
                    <div class="field"><span>Jabatan</span><span>:</span><span class="value">{{ $document['authority_position'] }}</span></div>
                    <div class="field"><span>Telp</span><span>:</span><span class="value">{{ $document['authority_phone'] }}</span></div>
                </section>

                <div class="spacer"></div>
                <section class="supplier">
                    <div>{{ $document['intro'] }}</div>
                    <div class="field"><span>Nama Distributor</span><span>:</span><span class="value">{{ $document['supplier_name'] }}</span></div>
                    <div class="field"><span>Alamat</span><span>:</span><span class="value">{{ $document['supplier_address'] }}</span></div>
                    <div class="field"><span>Telp</span><span>:</span><span class="value">{{ $document['supplier_phone'] }}</span></div>
                </section>

                <div class="order-kind">{{ $document['order_kind_label'] }}</div>
                <div class="document-title">{{ $document['sandbox'] ? '[SANDBOX - DUMMY] ' : '' }}{{ $document['document_title'] }}</div>
                <div class="document-number">No : {{ $document['document_number'] }}</div>

                <table class="items">
                    <colgroup>
                        <col class="no"><col class="name"><col class="unit"><col class="quantity"><col class="words">
                    </colgroup>
                    <thead>
                    <tr>
                        <th>No.</th>
                        <th>{{ $document['item_name_label'] }}</th>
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
                    <div class="closing-address"><span>Alamat&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;:</span><span>{{ $document['facility_address_line_one'] }}</span></div>
                    <div class="closing-address"><span></span><span>{{ $document['facility_address_line_two'] }}</span></div>
                    <div class="signature">
                        <div class="signature-date"><span>{{ $document['facility_city'] === '-' ? '' : $document['facility_city'].',' }}</span><span>{{ $document['document_date'] }}</span></div>
                        <div>Homat saya,</div>
                        <div class="signature-space">
                            @if ($document['authority_signature_available'])
                                <img class="signature-image" src="{{ $document['authority_signature_data_uri'] }}" alt="Tanda tangan digital APJ">
                            @endif
                        </div>
                        <div class="signature-name">{{ $document['authority_name'] }}</div>
                        <div>{{ $document['authority_license'] }}</div>
                    </div>
                </section>
        </article>
    </section>
@endforeach
</body>
</html>
