<?php $attributes ??= new \Illuminate\View\ComponentAttributeBag;

$__newAttributes = [];
$__propNames = \Illuminate\View\ComponentAttributeBag::extractPropNames(([
    'name' => 'circle',
    'class' => 'size-5',
]));

foreach ($attributes->all() as $__key => $__value) {
    if (in_array($__key, $__propNames)) {
        $$__key = $$__key ?? $__value;
    } else {
        $__newAttributes[$__key] = $__value;
    }
}

$attributes = new \Illuminate\View\ComponentAttributeBag($__newAttributes);

unset($__propNames);
unset($__newAttributes);

foreach (array_filter(([
    'name' => 'circle',
    'class' => 'size-5',
]), 'is_string', ARRAY_FILTER_USE_KEY) as $__key => $__value) {
    $$__key = $$__key ?? $__value;
}

$__defined_vars = get_defined_vars();

foreach ($attributes->all() as $__key => $__value) {
    if (array_key_exists($__key, $__defined_vars)) unset($$__key);
}

unset($__defined_vars, $__key, $__value); ?>

<?php
    $stroke = 'currentColor';
?>

<svg <?php echo e($attributes->merge(['class' => $class])); ?> viewBox="0 0 24 24" fill="none" stroke="<?php echo e($stroke); ?>" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <?php switch($name):
        case ('activity'): ?>
            <path d="M22 12h-4l-3 8L9 4l-3 8H2" />
            <?php break; ?>
        <?php case ('analytics'): ?>
            <path d="M3 3v18h18" />
            <path d="m7 15 4-4 3 3 5-7" />
            <?php break; ?>
        <?php case ('alert-triangle'): ?>
            <path d="m12 3 9 16H3z" />
            <path d="M12 9v4" />
            <path d="M12 17h.01" />
            <?php break; ?>
        <?php case ('archive'): ?>
            <path d="M21 8v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8" />
            <path d="M1 3h22v5H1z" />
            <path d="M10 12h4" />
            <?php break; ?>
        <?php case ('arrow-right'): ?>
            <path d="M5 12h14" />
            <path d="m13 6 6 6-6 6" />
            <?php break; ?>
        <?php case ('badge'): ?>
            <path d="M8 7V5a4 4 0 0 1 8 0v2" />
            <path d="M6 21V9h12v12" />
            <path d="M9 13h6" />
            <path d="M9 17h6" />
            <?php break; ?>
        <?php case ('badge-percent'): ?>
            <path d="M19 5 5 19" />
            <circle cx="7" cy="7" r="2" />
            <circle cx="17" cy="17" r="2" />
            <?php break; ?>
        <?php case ('bell'): ?>
            <path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
            <path d="M10 21h4" />
            <?php break; ?>
        <?php case ('boxes'): ?>
            <path d="m7.5 4.3 4.5 2.6 4.5-2.6" />
            <path d="M3 8.6 12 14l9-5.4" />
            <path d="M3 8.6v6.8L12 21l9-5.6V8.6L12 3z" />
            <?php break; ?>
        <?php case ('building'): ?>
            <path d="M4 21V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v16" />
            <path d="M3 21h18" />
            <path d="M8 7h1" />
            <path d="M8 11h1" />
            <path d="M8 15h1" />
            <path d="M13 7h1" />
            <path d="M13 11h1" />
            <path d="M13 15h1" />
            <?php break; ?>
        <?php case ('calendar'): ?>
            <path d="M8 2v4" />
            <path d="M16 2v4" />
            <path d="M3 10h18" />
            <rect x="3" y="4" width="18" height="18" rx="2" />
            <?php break; ?>
        <?php case ('cash'): ?>
            <rect x="3" y="6" width="18" height="12" rx="2" />
            <circle cx="12" cy="12" r="3" />
            <path d="M6 10v4" />
            <path d="M18 10v4" />
            <?php break; ?>
        <?php case ('chevron-down'): ?>
            <path d="m6 9 6 6 6-6" />
            <?php break; ?>
        <?php case ('circle'): ?>
            <circle cx="12" cy="12" r="9" />
            <?php break; ?>
        <?php case ('circle-help'): ?>
            <circle cx="12" cy="12" r="9" />
            <path d="M9.6 9a2.4 2.4 0 1 1 4.3 1.5c-.8.8-1.9 1.1-1.9 2.5" />
            <path d="M12 17h.01" />
            <?php break; ?>
        <?php case ('database'): ?>
            <ellipse cx="12" cy="5" rx="8" ry="3" />
            <path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5" />
            <path d="M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6" />
            <?php break; ?>
        <?php case ('dashboard'): ?>
            <rect x="3" y="3" width="7" height="8" rx="1.5" />
            <rect x="14" y="3" width="7" height="5" rx="1.5" />
            <rect x="14" y="12" width="7" height="9" rx="1.5" />
            <rect x="3" y="15" width="7" height="6" rx="1.5" />
            <?php break; ?>
        <?php case ('file-text'): ?>
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <path d="M14 2v6h6" />
            <path d="M8 13h8" />
            <path d="M8 17h5" />
            <?php break; ?>
        <?php case ('filter'): ?>
            <path d="M4 5h16" />
            <path d="M7 12h10" />
            <path d="M10 19h4" />
            <?php break; ?>
        <?php case ('heartbeat'): ?>
            <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z" />
            <path d="M7 12h2l1.5-3 3 6L15 12h2" />
            <?php break; ?>
        <?php case ('history'): ?>
            <path d="M3 12a9 9 0 1 0 3-6.7" />
            <path d="M3 4v6h6" />
            <path d="M12 7v5l3 2" />
            <?php break; ?>
        <?php case ('log-out'): ?>
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <path d="M16 17l5-5-5-5" />
            <path d="M21 12H9" />
            <?php break; ?>
        <?php case ('menu'): ?>
            <path d="M4 6h16" />
            <path d="M4 12h16" />
            <path d="M4 18h16" />
            <?php break; ?>
        <?php case ('package'): ?>
            <path d="m16.5 9.4-9-5.2" />
            <path d="M21 16V8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
            <path d="M3.3 7 12 12l8.7-5" />
            <path d="M12 22V12" />
            <?php break; ?>
        <?php case ('pill'): ?>
            <path d="m10.5 20.5 10-10a4.2 4.2 0 0 0-6-6l-10 10a4.2 4.2 0 0 0 6 6z" />
            <path d="m8.5 8.5 7 7" />
            <?php break; ?>
        <?php case ('plus'): ?>
            <path d="M12 5v14" />
            <path d="M5 12h14" />
            <?php break; ?>
        <?php case ('receipt'): ?>
            <path d="M4 2v20l3-2 3 2 3-2 3 2 3-2 1 .7V2z" />
            <path d="M8 7h8" />
            <path d="M8 11h8" />
            <path d="M8 15h5" />
            <?php break; ?>
        <?php case ('repeat'): ?>
            <path d="m17 1 4 4-4 4" />
            <path d="M3 11V9a4 4 0 0 1 4-4h14" />
            <path d="m7 23-4-4 4-4" />
            <path d="M21 13v2a4 4 0 0 1-4 4H3" />
            <?php break; ?>
        <?php case ('search'): ?>
            <circle cx="11" cy="11" r="7" />
            <path d="m21 21-4.3-4.3" />
            <?php break; ?>
        <?php case ('settings'): ?>
            <path d="M12 15.5A3.5 3.5 0 1 0 12 8a3.5 3.5 0 0 0 0 7.5z" />
            <path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.6-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9l-.1-.1A2 2 0 1 1 7.1 4.2l.1.1A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.1a2 2 0 1 1 0 4H21a1.7 1.7 0 0 0-1.6 1z" />
            <?php break; ?>
        <?php case ('shield'): ?>
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
            <?php break; ?>
        <?php case ('shopping-cart'): ?>
            <circle cx="9" cy="21" r="1" />
            <circle cx="20" cy="21" r="1" />
            <path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 2-1.6L22 6H6" />
            <?php break; ?>
        <?php case ('stethoscope'): ?>
            <path d="M6 3v5a4 4 0 0 0 8 0V3" />
            <path d="M6 3H4" />
            <path d="M14 3h2" />
            <path d="M10 12v2a5 5 0 0 0 10 0v-1" />
            <circle cx="20" cy="10" r="2" />
            <?php break; ?>
        <?php case ('truck'): ?>
            <path d="M10 17H6a3 3 0 1 1-6 0h2" />
            <path d="M20 17h2v-5l-3-5h-4v10" />
            <path d="M14 17H8" />
            <path d="M2 17V5h13v12" />
            <circle cx="6" cy="17" r="3" />
            <circle cx="17" cy="17" r="3" />
            <?php break; ?>
        <?php case ('users'): ?>
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
            <circle cx="9" cy="7" r="4" />
            <path d="M22 21v-2a4 4 0 0 0-3-3.9" />
            <path d="M16 3.1a4 4 0 0 1 0 7.8" />
            <?php break; ?>
    <?php endswitch; ?>
</svg>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/components/ui/icon.blade.php ENDPATH**/ ?>