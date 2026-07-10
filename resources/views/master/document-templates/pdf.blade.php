<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 11px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 18px 0 8px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; vertical-align: top; }
        th { background: #f1f5f9; text-align: left; }
        .muted { color: #64748b; }
    </style>
</head>
<body>
    <h1>{{ $template['name'] ?? 'Document Template' }}</h1>
    <div class="muted">Document Template Metadata Preview</div>

    <h2>Template</h2>
    <table>
        <tbody>
            <tr><th>Document Type</th><td>{{ $template['document_type_name'] ?? '-' }}</td></tr>
            <tr><th>Template Key</th><td>{{ $template['template_key'] ?? '-' }}</td></tr>
            <tr><th>Version</th><td>{{ $template['version_label'] ?? '-' }}</td></tr>
            <tr><th>Category</th><td>{{ $template['category'] ?? '-' }}</td></tr>
            <tr><th>Status</th><td>{{ $template['status_label'] ?? '-' }}</td></tr>
            <tr><th>Default</th><td>{{ $template['default_label'] ?? '-' }}</td></tr>
            <tr><th>Original Excel</th><td>{{ $template['original_filename'] ?? '-' }}</td></tr>
            <tr><th>Uploaded</th><td>{{ $template['uploaded_at_label'] ?? '-' }} oleh {{ $template['uploaded_by_name'] ?? 'System' }}</td></tr>
            <tr><th>Notes</th><td>{{ $template['notes'] ?? '-' }}</td></tr>
        </tbody>
    </table>

    <h2>Workbook Preview</h2>
    <table>
        <tbody>
            <tr><th>Type</th><td>{{ $template['preview']['type'] ?? '-' }}</td></tr>
            <tr><th>Message</th><td>{{ $template['preview']['message'] ?? '-' }}</td></tr>
            <tr><th>Sheets</th><td>{{ implode(', ', $template['preview']['sheets'] ?? []) ?: '-' }}</td></tr>
        </tbody>
    </table>

    <h2>Mapping</h2>
    <table>
        <tbody>
            @forelse (($template['mapping'] ?? []) as $key => $value)
                <tr><th>{{ $key }}</th><td>{{ is_scalar($value) ? $value : json_encode($value) }}</td></tr>
            @empty
                <tr><td class="muted">Mapping belum ditentukan.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Version History</h2>
    <table>
        <thead>
            <tr>
                <th>Version</th>
                <th>Status</th>
                <th>Default</th>
                <th>Uploaded</th>
                <th>File</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($template['history'] ?? []) as $row)
                <tr>
                    <td>{{ $row['version_label'] ?? '-' }}</td>
                    <td>{{ $row['status_label'] ?? '-' }}</td>
                    <td>{{ $row['default_label'] ?? '-' }}</td>
                    <td>{{ $row['uploaded_at_label'] ?? '-' }}</td>
                    <td>{{ $row['original_filename'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Belum ada history.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
