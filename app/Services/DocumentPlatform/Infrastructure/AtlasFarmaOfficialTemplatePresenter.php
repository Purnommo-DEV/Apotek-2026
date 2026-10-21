<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;

final class AtlasFarmaOfficialTemplatePresenter
{
    public const PROFILE = 'atlas-farma-official-v1';

    public const REGULAR = 'regular';

    public const PRECURSOR = 'precursor';

    public function supports(DocumentTemplateProfile $template): bool
    {
        return ($template->layoutProfile['profile'] ?? null) === self::PROFILE;
    }

    public function workbookPath(DocumentTemplateProfile $template): string
    {
        return resource_path('document-platform/templates/'.match ($this->variant($template)) {
            self::REGULAR => 'atlas-farma-regular-order-v1.xlsx',
            self::PRECURSOR => 'atlas-farma-precursor-order-v1.xlsx',
        });
    }

    public function viewName(DocumentTemplateProfile $template): string
    {
        return match ($this->variant($template)) {
            self::REGULAR => 'document-platform.templates.atlas-farma.regular-order',
            self::PRECURSOR => 'document-platform.templates.atlas-farma.precursor-order',
        };
    }

    /** @return array<string, mixed> */
    public function present(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): array {
        $variant = $this->variant($template);
        $definition = $this->documentDefinition($projection->documentTypeCode, $variant);
        $facilityName = $this->partyName($projection->facility);
        $companyProfile = is_array($projection->document['company_profile'] ?? null)
            ? $projection->document['company_profile']
            : [];
        $facilityAddress = $this->partyAddress($projection->facility, '');
        $facilityCity = $this->value($projection->facility, ['city', 'legal_city'], '');
        $facilityPhone = $this->value($projection->facility, ['phone'], '');
        $facilityAddress = $facilityAddress !== '' ? $facilityAddress : $this->profileValue($companyProfile, 'address');
        $facilityCity = $facilityCity !== '' ? $facilityCity : $this->profileValue($companyProfile, 'city');
        $facilityPhone = $facilityPhone !== '' ? $facilityPhone : $this->profileValue($companyProfile, 'phone');
        $facilityAddress = $facilityAddress === '' ? '-' : $facilityAddress;
        $facilityCity = $facilityCity === '' ? '-' : $facilityCity;
        $facilityPhone = $facilityPhone === '' ? '-' : $facilityPhone;
        $authority = is_array($projection->authority) ? $projection->authority : [];
        $authorityName = $this->authorityName(
            $this->value($authority, ['name']),
            $this->profileValue($companyProfile, 'apj_degree')
        );
        $authorityLicense = $this->value($authority, ['license_number']);
        $authorityStra = $this->value($authority, ['str_number'], '');
        $authorityPhone = $this->value($authority, ['phone'], $facilityPhone);
        $authoritySignature = $this->signatureDataUri($authority);
        $supplierName = $this->partyName($projection->supplier);
        $supplierAddress = $this->partyAddress($projection->supplier);
        $supplierPhone = $this->value($projection->supplier, ['phone']);
        [$closingAddressLineOne, $closingAddressLineTwo] = $this->splitAddress($facilityAddress);
        $headerContact = implode(', ', array_values(array_filter([
            $facilityCity === '-' ? null : $facilityCity,
            $facilityPhone === '-' ? null : 'Telp. '.$facilityPhone,
        ]))) ?: '-';
        $items = $this->items($projection);
        $capacity = $variant === self::REGULAR ? 13 : 2;
        $pages = array_chunk($items, $capacity);
        if ($pages === []) {
            $pages = [[]];
        }

        return [
            'variant' => $variant,
            'document_type_code' => $projection->documentTypeCode,
            'document_uid' => $projection->documentUid,
            'snapshot_hash' => $projection->snapshotHash,
            'document_number' => $projection->documentNumber,
            'render_format' => $context->format,
            'document_title' => $definition['title'],
            'intro' => $definition['intro'],
            'order_kind_label' => $definition['order_kind_label'],
            'item_name_label' => $definition['item_name_label'],
            'purpose' => $definition['purpose'],
            'facility_brand' => $this->profileValue($companyProfile, 'letter_header', $this->facilityBrand($facilityName)),
            'facility_name' => $facilityName,
            'facility_address' => $facilityAddress,
            'facility_address_line_one' => $closingAddressLineOne,
            'facility_address_line_two' => $closingAddressLineTwo,
            'facility_header_contact' => $headerContact,
            'facility_city' => $facilityCity,
            'facility_phone' => $facilityPhone,
            'authority_name' => $authorityName,
            'authority_position' => $this->profileValue($companyProfile, 'apj_position', 'Apoteker Pengelola Apotek'),
            'authority_license' => $authorityLicense,
            'authority_stra' => $authorityStra,
            'authority_phone' => $authorityPhone,
            'authority_signature_data_uri' => $authoritySignature,
            'authority_signature_available' => $authoritySignature !== null,
            'supplier_name' => $supplierName,
            'supplier_address' => $supplierAddress,
            'supplier_phone' => $supplierPhone,
            'document_date' => $this->indonesianDate($context),
            'document_date_with_city' => ($facilityCity === '-' ? '' : $facilityCity.', ')
                .$this->indonesianDate($context),
            'item_capacity' => $capacity,
            'items' => $items,
            'pages' => $pages,
            'page_count' => count($pages),
            'sandbox' => is_array($projection->document['sandbox'] ?? null),
            'logo_data_uri' => $this->profileLogoDataUri($companyProfile) ?? $this->logoDataUri(),
        ];
    }

    private function variant(DocumentTemplateProfile $template): string
    {
        $variant = (string) ($template->layoutProfile['variant'] ?? '');
        if (! in_array($variant, [self::REGULAR, self::PRECURSOR], true)) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.OFFICIAL_VARIANT_INVALID',
                'Varian template resmi Apotek Atlas Farma tidak valid.',
                ['template_code' => $template->templateCode, 'variant' => $variant]
            );
        }

        return $variant;
    }

    /** @return array{title: string, intro: string, order_kind_label: string, item_name_label: string, purpose: string} */
    private function documentDefinition(string $documentTypeCode, string $variant): array
    {
        $definitions = [
            'REGULAR_DRUG_ORDER' => [
                'title' => 'SURAT PESANAN OBAT REGULER',
                'intro' => 'Mengajukan Pesanan obat kepada :',
                'order_kind_label' => 'Jenis Pesanan Obat Adalah :',
                'item_name_label' => 'Nama Obat',
                'purpose' => 'Obat tersebut akan dipergunakan untuk memenuhi kekurangan kebutuhan :',
            ],
            'MEDICAL_DEVICE_ORDER' => [
                'title' => 'SURAT PESANAN ALAT KESEHATAN',
                'intro' => 'Mengajukan Pesanan alat kesehatan kepada :',
                'order_kind_label' => 'Jenis Pesanan Alat Kesehatan Adalah :',
                'item_name_label' => 'Nama Alat Kesehatan',
                'purpose' => 'Alat kesehatan tersebut akan dipergunakan untuk memenuhi kekurangan kebutuhan :',
            ],
            'BMHP_ORDER' => [
                'title' => 'SURAT PESANAN BMHP',
                'intro' => 'Mengajukan Pesanan BMHP kepada :',
                'order_kind_label' => 'Jenis Pesanan BMHP Adalah :',
                'item_name_label' => 'Nama BMHP',
                'purpose' => 'BMHP tersebut akan dipergunakan untuk memenuhi kekurangan kebutuhan :',
            ],
            'PRECURSOR_ORDER' => [
                'title' => 'SURAT PESANAN OBAT MENGANDUNG PREKURSOR',
                'intro' => 'Mengajukan Pesanan obat mengandung Prekursor kepada :',
                'order_kind_label' => 'dengan obat yang mengandung Prekursor dipesan Adalah :',
                'item_name_label' => 'Nama Obat',
                'purpose' => 'Obat yang mengandung Prekursor tersebut akan dipergunakan untuk :',
            ],
        ];
        $definition = $definitions[$documentTypeCode] ?? null;
        $allowed = $variant === self::REGULAR
            ? ['REGULAR_DRUG_ORDER', 'MEDICAL_DEVICE_ORDER', 'BMHP_ORDER']
            : ['PRECURSOR_ORDER'];
        if (! is_array($definition) || ! in_array($documentTypeCode, $allowed, true)) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.OFFICIAL_DOCUMENT_TYPE_INVALID',
                'Document Type tidak sesuai dengan varian template resmi Apotek Atlas Farma.',
                ['document_type_code' => $documentTypeCode, 'variant' => $variant]
            );
        }

        return $definition;
    }

    /** @return list<array<string, int|string>> */
    private function items(DocumentProjection $projection): array
    {
        $items = [];
        foreach (($projection->document['items'] ?? []) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $product = is_array($item['product'] ?? null) ? $item['product'] : [];
            $quantity = $this->normalizeDecimal((string) ($item['quantity'] ?? '0'));
            $items[] = [
                'number' => $index + 1,
                'product_name' => $this->value($product, ['name']),
                'active_ingredient' => $this->activeIngredient($item, $product),
                'form_strength' => $this->formStrength($item),
                'unit' => $this->value($item, ['unit']),
                'quantity' => $quantity,
                'quantity_display' => str_replace('.', ',', $quantity),
                'quantity_in_words' => ucfirst($this->indonesianNumber($quantity)),
            ];
        }

        return $items;
    }

    /** @param array<string, mixed> $item @param array<string, mixed> $product */
    private function activeIngredient(array $item, array $product): string
    {
        $ingredients = $item['active_ingredients'] ?? $product['active_ingredients'] ?? null;
        if (is_array($ingredients)) {
            $values = [];
            foreach ($ingredients as $ingredient) {
                if (is_scalar($ingredient) && trim((string) $ingredient) !== '') {
                    $values[] = trim((string) $ingredient);
                } elseif (is_array($ingredient)) {
                    $value = $this->value($ingredient, ['name', 'ingredient', 'substance'], '');
                    if ($value !== '') {
                        $values[] = $value;
                    }
                }
            }
            if ($values !== []) {
                return implode(', ', $values);
            }
        }

        return $this->value($product, ['generic_name']);
    }

    /** @param array<string, mixed> $item */
    private function formStrength(array $item): string
    {
        $parts = array_values(array_filter([
            filled($item['dosage_form'] ?? null) ? trim((string) $item['dosage_form']) : null,
            filled($item['strength'] ?? null) ? trim((string) $item['strength']) : null,
        ]));

        return $parts === [] ? '-' : implode(', ', $parts);
    }

    /** @param array<string, mixed> $authority */
    private function signatureDataUri(array $authority): ?string
    {
        $signature = is_array($authority['digital_signature'] ?? null)
            ? $authority['digital_signature']
            : [];
        $dataUri = $signature['content_data_uri'] ?? null;
        if (! is_string($dataUri)
            || preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUri, $matches) !== 1) {
            return null;
        }

        $contents = base64_decode($matches[1], true);
        if ($contents === false || $contents === '') {
            return null;
        }

        $expectedHash = $signature['content_hash'] ?? null;
        if (! is_string($expectedHash)
            || ! preg_match('/^[a-f0-9]{64}$/i', $expectedHash)
            || ! hash_equals(strtolower($expectedHash), hash('sha256', $contents))) {
            return null;
        }

        $image = @getimagesizefromstring($contents);
        if (! is_array($image) || ($image[2] ?? null) !== IMAGETYPE_PNG) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($contents);
    }

    /** @param array<string, mixed> $party */
    private function partyName(array $party): string
    {
        return $this->value($party, ['legal_name', 'name']);
    }

    /** @param array<string, mixed> $party */
    private function partyAddress(array $party, string $fallback = '-'): string
    {
        return $this->value($party, ['legal_address', 'address'], $fallback);
    }

    /** @param array<string, mixed> $source @param list<string> $keys */
    private function value(array $source, array $keys, string $fallback = '-'): string
    {
        foreach ($keys as $key) {
            if (filled($source[$key] ?? null)) {
                return trim((string) $source[$key]);
            }
        }

        return $fallback;
    }

    private function facilityBrand(string $facilityName): string
    {
        if (preg_match('/^apotek\s+(.+)$/i', trim($facilityName), $matches) === 1) {
            return 'APOTEK “'.mb_strtoupper(trim($matches[1]), 'UTF-8').'”';
        }

        return mb_strtoupper($facilityName, 'UTF-8');
    }

    /** @param array<string, mixed> $companyProfile */
    private function profileValue(array $companyProfile, string $key, string $fallback = ''): string
    {
        return filled($companyProfile[$key] ?? null)
            ? trim((string) $companyProfile[$key])
            : $fallback;
    }

    private function authorityName(string $name, string $degree): string
    {
        if ($name === '-' || $degree === '') {
            return $name;
        }

        return str_contains(mb_strtolower($name, 'UTF-8'), mb_strtolower($degree, 'UTF-8'))
            ? $name
            : trim($name.', '.$degree);
    }

    /** @return array{string, string} */
    private function splitAddress(string $address): array
    {
        if ($address === '-' || mb_strlen($address, 'UTF-8') <= 72) {
            return [$address, ''];
        }

        $parts = preg_split('/,\s*/u', $address) ?: [$address];
        $first = '';
        $second = '';
        foreach ($parts as $part) {
            $candidate = $first === '' ? $part : $first.', '.$part;
            if ($first === '' || mb_strlen($candidate, 'UTF-8') <= 72) {
                $first = $candidate;
            } else {
                $second .= ($second === '' ? '' : ', ').$part;
            }
        }

        return [$first, $second];
    }

    private function indonesianDate(DocumentRenderContext $context): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
        $date = $context->generatedAt;

        return $date->day.' '.$months[$date->month].' '.$date->year;
    }

    private function logoDataUri(): string
    {
        $path = resource_path('document-platform/templates/atlas-farma-logo.jpg');
        $contents = is_file($path) ? file_get_contents($path) : false;
        if (! is_string($contents) || $contents === '') {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.OFFICIAL_LOGO_MISSING',
                'Logo resmi Apotek Atlas Farma tidak tersedia.'
            );
        }

        return 'data:image/jpeg;base64,'.base64_encode($contents);
    }

    /** @param array<string, mixed> $companyProfile */
    private function profileLogoDataUri(array $companyProfile): ?string
    {
        $logo = is_array($companyProfile['logo'] ?? null) ? $companyProfile['logo'] : [];
        $dataUri = $logo['content_data_uri'] ?? null;
        $mimeType = strtolower((string) ($logo['mime_type'] ?? ''));
        if (! is_string($dataUri)
            || ! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
            || preg_match('#^data:'.preg_quote($mimeType, '#').';base64,([A-Za-z0-9+/=]+)$#', $dataUri, $matches) !== 1) {
            return null;
        }

        $contents = base64_decode($matches[1], true);
        if ($contents === false || $contents === '') {
            return null;
        }
        $expectedHash = $logo['content_hash'] ?? null;
        if (! is_string($expectedHash)
            || ! preg_match('/^[a-f0-9]{64}$/i', $expectedHash)
            || ! hash_equals(strtolower($expectedHash), hash('sha256', $contents))) {
            return null;
        }
        $image = @getimagesizefromstring($contents);
        if (! is_array($image) || strtolower((string) ($image['mime'] ?? '')) !== $mimeType) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }

    private function normalizeDecimal(string $value): string
    {
        $value = trim($value);
        if (! is_numeric($value)) {
            return '0';
        }
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return $value === '' || $value === '-0' ? '0' : $value;
    }

    private function indonesianNumber(string $value): string
    {
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '+'), 2), 2, '');
        $integerValue = (int) ($integer === '' || $integer === '-' ? '0' : $integer);
        $words = $this->indonesianInteger($integerValue);
        $fraction = rtrim($fraction, '0');
        if ($fraction === '') {
            return $words;
        }

        $digits = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
        $fractionWords = implode(' ', array_map(
            static fn (string $digit): string => $digits[(int) $digit],
            str_split($fraction)
        ));

        return trim($words.' koma '.$fractionWords);
    }

    private function indonesianInteger(int $value): string
    {
        if ($value < 0) {
            return 'minus '.$this->indonesianInteger(abs($value));
        }
        $basic = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($value < 12) {
            return $basic[$value];
        }
        if ($value < 20) {
            return $this->indonesianInteger($value - 10).' belas';
        }
        if ($value < 100) {
            return trim($this->indonesianInteger(intdiv($value, 10)).' puluh '
                .$this->indonesianRemainder($value % 10));
        }
        if ($value < 200) {
            return trim('seratus '.$this->indonesianRemainder($value - 100));
        }
        if ($value < 1000) {
            return trim($this->indonesianInteger(intdiv($value, 100)).' ratus '
                .$this->indonesianRemainder($value % 100));
        }
        if ($value < 2000) {
            return trim('seribu '.$this->indonesianRemainder($value - 1000));
        }
        foreach ([[1_000_000_000_000, 'triliun'], [1_000_000_000, 'miliar'], [1_000_000, 'juta'], [1000, 'ribu']] as [$unit, $name]) {
            if ($value >= $unit) {
                return trim($this->indonesianInteger(intdiv($value, $unit)).' '.$name.' '
                    .$this->indonesianRemainder($value % $unit));
            }
        }

        return 'nol';
    }

    private function indonesianRemainder(int $value): string
    {
        return $value === 0 ? '' : $this->indonesianInteger($value);
    }
}
