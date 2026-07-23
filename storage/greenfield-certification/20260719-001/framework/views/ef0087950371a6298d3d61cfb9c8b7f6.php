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
    <h1><?php echo e($template['name'] ?? 'Document Template'); ?></h1>
    <div class="muted">Document Template Metadata Preview</div>

    <h2>Template</h2>
    <table>
        <tbody>
            <tr><th>Document Type</th><td><?php echo e($template['document_type_name'] ?? '-'); ?></td></tr>
            <tr><th>Template Key</th><td><?php echo e($template['template_key'] ?? '-'); ?></td></tr>
            <tr><th>Version</th><td><?php echo e($template['version_label'] ?? '-'); ?></td></tr>
            <tr><th>Category</th><td><?php echo e($template['category'] ?? '-'); ?></td></tr>
            <tr><th>Status</th><td><?php echo e($template['status_label'] ?? '-'); ?></td></tr>
            <tr><th>Default</th><td><?php echo e($template['default_label'] ?? '-'); ?></td></tr>
            <tr><th>Original Excel</th><td><?php echo e($template['original_filename'] ?? '-'); ?></td></tr>
            <tr><th>Uploaded</th><td><?php echo e($template['uploaded_at_label'] ?? '-'); ?> oleh <?php echo e($template['uploaded_by_name'] ?? 'System'); ?></td></tr>
            <tr><th>Notes</th><td><?php echo e($template['notes'] ?? '-'); ?></td></tr>
        </tbody>
    </table>

    <h2>Workbook Preview</h2>
    <table>
        <tbody>
            <tr><th>Type</th><td><?php echo e($template['preview']['type'] ?? '-'); ?></td></tr>
            <tr><th>Message</th><td><?php echo e($template['preview']['message'] ?? '-'); ?></td></tr>
            <tr><th>Sheets</th><td><?php echo e(implode(', ', $template['preview']['sheets'] ?? []) ?: '-'); ?></td></tr>
        </tbody>
    </table>

    <h2>Mapping</h2>
    <table>
        <tbody>
            <?php $__empty_1 = true; $__currentLoopData = ($template['mapping'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $value): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr><th><?php echo e($key); ?></th><td><?php echo e(is_scalar($value) ? $value : json_encode($value)); ?></td></tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td class="muted">Mapping belum ditentukan.</td></tr>
            <?php endif; ?>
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
            <?php $__empty_1 = true; $__currentLoopData = ($template['history'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <tr>
                    <td><?php echo e($row['version_label'] ?? '-'); ?></td>
                    <td><?php echo e($row['status_label'] ?? '-'); ?></td>
                    <td><?php echo e($row['default_label'] ?? '-'); ?></td>
                    <td><?php echo e($row['uploaded_at_label'] ?? '-'); ?></td>
                    <td><?php echo e($row['original_filename'] ?? '-'); ?></td>
                </tr>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <tr><td colspan="5" class="muted">Belum ada history.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/document-templates/pdf.blade.php ENDPATH**/ ?>