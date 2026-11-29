<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use RuntimeException;
use ZipArchive;

/**
 * Generator file native Brother P-touch Editor 6 (.lbx & prototipe .lbxs) untuk pita TZe 12mm & 24mm (PT-P750W).
 *
 * Struktur arsip ZIP (.lbx / .lbxs) mengikuti schema resmi Brother P-touch Editor 6.x Windows:
 * - label.xml    (version="1.10", generator="P-touch Editor 6.7.1.0 Windows")
 * - prop.xml     (metadata properti dokumen)
 * - database.csv (khusus .lbxs — 1 template label tunggal + data batch CSV UTF-8 tertanam)
 */
class PtouchLbxService
{
    public const NS_PT = 'http://schemas.brother.info/ptouch/2007/lbx/main';

    public const NS_STYLE = 'http://schemas.brother.info/ptouch/2007/lbx/style';

    public const NS_TEXT = 'http://schemas.brother.info/ptouch/2007/lbx/text';

    public const NS_DRAW = 'http://schemas.brother.info/ptouch/2007/lbx/draw';

    public const NS_IMAGE = 'http://schemas.brother.info/ptouch/2007/lbx/image';

    public const NS_BARCODE = 'http://schemas.brother.info/ptouch/2007/lbx/barcode';

    public const NS_DATABASE = 'http://schemas.brother.info/ptouch/2007/lbx/database';

    public const NS_TABLE = 'http://schemas.brother.info/ptouch/2007/lbx/table';

    public const NS_CABLE = 'http://schemas.brother.info/ptouch/2007/lbx/cable';

    public const NS_META = 'http://schemas.brother.info/ptouch/2007/lbx/meta';

    public const NS_DC = 'http://purl.org/dc/elements/1.1/';

    public const NS_DCTERMS = 'http://purl.org/dc/terms/';

    /**
     * Daftar kolom CSV tertanam untuk .lbxs (indeks 1-based dipakai pada linkID & templateMergeID).
     *
     * @var list<string>
     */
    private const CSV_COLUMNS = [
        'QR_CODE',
        'SHORT_CODE',
        'HEADER',
        'NAMA_ALAT',
        'META_INFO',
        'KODE_ASET',
        'SN_PABRIK',
        'LOKASI',
    ];

    /**
     * Batas aman panjang 1 strip pita TZe (Brother PT-P750W maks 1000mm = 2834.4pt).
     */
    private const MAX_STRIP_PT = 2690.0;

    private const MARGIN_EDGE_PT = 5.6;

    /**
     * Spesifikasi pita TZe terverifikasi untuk P-touch Editor 6 (180dpi head: 12mm=28pt, 24mm=51.2pt).
     *
     * @var array<int, array<string, string|float>>
     */
    private const TAPE_SPECS = [
        12 => [
            'width' => '33.6pt',
            'marginLeft' => '2.8pt',
            'marginRight' => '2.8pt',
            'format' => '259',
            'bgY' => 2.8,
            'bgH' => 28.0,
        ],
        24 => [
            'width' => '68pt',
            'marginLeft' => '8.4pt',
            'marginRight' => '8.4pt',
            'format' => '261',
            'bgY' => 8.4,
            'bgH' => 51.2,
        ],
    ];

    /**
     * Dimensi slot tiap preset thermal (dalam point, 1mm = 2.83465pt).
     *
     * @var array<string, array{tape_mm: int, slot_w: float, gap: float}>
     */
    private const PRESET_GEOMETRY = [
        'micro_12x12' => ['tape_mm' => 12, 'slot_w' => 34.0, 'gap' => 4.0],
        'mini_12' => ['tape_mm' => 12, 'slot_w' => 113.4, 'gap' => 5.6],
        'flag_12' => ['tape_mm' => 12, 'slot_w' => 204.1, 'gap' => 5.6],
        'medium_24' => ['tape_mm' => 24, 'slot_w' => 155.9, 'gap' => 5.6],
    ];

    private int $objectSeq = 0;

    /**
     * Normalisasi preset agar selalu memakai preset pita thermal TZe (12mm/24mm).
     */
    public function resolveThermalPreset(string $preset): string
    {
        return array_key_exists($preset, self::PRESET_GEOMETRY) ? $preset : 'medium_24';
    }

    /**
     * Menghasilkan payload biner (.lbx tunggal atau .zip bila batch melebihi panjang pita 950mm).
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     * @return array{binary: string, extension: string, mime: string, preset: string, parts: int}
     */
    public function buildDownloadPackage(Collection $labels, string $preset, bool $showLocation = false): array
    {
        $thermalPreset = $this->resolveThermalPreset($preset);
        $geom = self::PRESET_GEOMETRY[$thermalPreset];

        $maxPerStrip = max(
            1,
            (int) floor((self::MAX_STRIP_PT - (self::MARGIN_EDGE_PT * 2) + $geom['gap']) / ($geom['slot_w'] + $geom['gap'])),
        );

        $chunks = $labels->values()->chunk($maxPerStrip);

        if ($chunks->count() <= 1) {
            $binary = $this->buildLbxBinary($labels->values(), $thermalPreset, $showLocation);

            return [
                'binary' => $binary,
                'extension' => 'lbx',
                'mime' => 'application/octet-stream',
                'preset' => $thermalPreset,
                'parts' => 1,
            ];
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'ptouch_bundle_');
        if ($tmpZip === false) {
            throw new RuntimeException('Gagal membuat file sementara arsip P-touch.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpZip);
            throw new RuntimeException('Gagal membuka ZipArchive untuk paket P-touch.');
        }

        try {
            $partNo = 1;
            $totalParts = $chunks->count();
            foreach ($chunks as $chunk) {
                $lbxBinary = $this->buildLbxBinary($chunk->values(), $thermalPreset, $showLocation);
                $padded = str_pad((string) $partNo, 2, '0', STR_PAD_LEFT);
                $zip->addFromString("{$padded}-ptouch-tjkt-{$thermalPreset}.lbx", $lbxBinary);
                $partNo++;
            }

            $readme = "Paket Label Brother P-touch Editor 6 — INVENTARIS TJKT\r\n"
                ."Preset       : {$thermalPreset} (Pita TZe {$geom['tape_mm']}mm)\r\n"
                ."Total Label  : {$labels->count()} stiker\r\n"
                ."Jumlah File  : {$totalParts} file .lbx (dipecah otomatis karena batas maks pita PT-P750W 1000mm per cetak)\r\n\r\n"
                ."Cara Cetak:\r\n"
                ."1. Ekstrak folder ZIP ini.\r\n"
                ."2. Buka masing-masing file .lbx di Brother P-touch Editor 6 lalu cetak berurutan.\r\n";

            $zip->addFromString('CARA-CETAK.txt', $readme);
            $zip->close();

            $binary = file_get_contents($tmpZip);
            if ($binary === false) {
                throw new RuntimeException('Gagal membaca arsip ZIP paket P-touch.');
            }

            return [
                'binary' => $binary,
                'extension' => 'zip',
                'mime' => 'application/zip',
                'preset' => $thermalPreset,
                'parts' => $totalParts,
            ];
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * Menghasilkan 1 file biner .lbx (ZIP berisi label.xml + prop.xml).
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     */
    public function buildLbxBinary(Collection $labels, string $preset, bool $showLocation = false): string
    {
        $thermalPreset = $this->resolveThermalPreset($preset);
        $labelXml = $this->buildLabelXml($labels, $thermalPreset, $showLocation);
        $propXml = $this->buildPropXml();

        $tmpFile = tempnam(sys_get_temp_dir(), 'ptouch_lbx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal membuat file sementara .lbx.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal membuat arsip .lbx.');
        }

        try {
            $zip->addFromString('label.xml', $labelXml);
            $zip->addFromString('prop.xml', $propXml);
            $zip->close();

            $binary = file_get_contents($tmpFile);
            if ($binary === false) {
                throw new RuntimeException('Gagal membaca file .lbx hasil generate.');
            }

            return $binary;
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Paket ZIP siap pakai berisi 1 template stiker (.lbx), file data Excel (.xlsx), dan panduan singkat.
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     * @return array{binary: string, extension: string, mime: string, preset: string}
     */
    public function buildBundleZipPackage(Collection $labels, string $preset, string $xlsxBinary, bool $showLocation = false): array
    {
        $thermalPreset = $this->resolveThermalPreset($preset);
        $geom = self::PRESET_GEOMETRY[$thermalPreset];
        $sampleLabel = $labels->values()->first() ?? [
            'code' => 'TJKT-NET-0001',
            'name' => 'Perangkat TJKT',
            'asset_code' => 'TJKT-NET-001',
            'category_code' => 'NET',
            'factory_sn' => '',
            'meta' => '',
            'year' => now()->format('Y'),
            'is_critical' => false,
        ];

        $templateLbx = $this->buildLbxBinary(collect([$sampleLabel]), $thermalPreset, $showLocation);

        $mappingHint = match ($thermalPreset) {
            'micro_12x12' => 'kolom QR_CODE ke objek QR dan SHORT_CODE ke teks kode pendek',
            'medium_24' => 'kolom QR_CODE ke QR & teks kode, HEADER ke judul atas, NAMA_ALAT ke nama alat, dan META_INFO ke baris keterangan bawah',
            default => 'kolom QR_CODE ke objek QR & teks kode, HEADER ke judul atas, dan NAMA_ALAT ke nama alat',
        };

        $readme = "Paket Cetak Brother P-touch Editor 6 — INVENTARIS TJKT\r\n"
            ."Preset      : {$thermalPreset} (Pita TZe {$geom['tape_mm']}mm)\r\n"
            ."Total Data  : {$labels->count()} label\r\n\r\n"
            ."Isi Folder:\r\n"
            ."1. template-{$thermalPreset}.lbx  -> Desain 1 stiker presisi (Auto-Cut per stiker).\r\n"
            ."2. data-{$thermalPreset}.xlsx     -> Tabel Excel berisi seluruh data label.\r\n\r\n"
            ."Cara Cetak:\r\n"
            ."1. Ekstrak file ZIP ini ke satu folder.\r\n"
            ."2. Buka template-{$thermalPreset}.lbx di Brother P-touch Editor 6.\r\n"
            ."3. Klik menu Database -> Connect / Hubungkan -> pilih file data-{$thermalPreset}.xlsx di folder yang sama (centang Baris pertama berisi nama kolom / Header Row Contains Field Names).\r\n"
            ."4. Hubungkan / Merge {$mappingHint}.\r\n"
            ."5. Klik Print -> pilih Semua Data (All Records) dengan Auto-Cut / Half-Cut aktif di PT-P750W.\r\n";

        $tmpZip = tempnam(sys_get_temp_dir(), 'ptouch_bundle_zip_');
        if ($tmpZip === false) {
            throw new RuntimeException('Gagal membuat file sementara paket ZIP P-touch.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpZip);
            throw new RuntimeException('Gagal membuka ZipArchive untuk paket P-touch.');
        }

        try {
            $zip->addFromString("template-{$thermalPreset}.lbx", $templateLbx);
            $zip->addFromString("data-{$thermalPreset}.xlsx", $xlsxBinary);
            $zip->addFromString('CARA-CETAK.txt', $readme);
            $zip->close();

            $binary = file_get_contents($tmpZip);
            if ($binary === false) {
                throw new RuntimeException('Gagal membaca arsip ZIP paket P-touch.');
            }

            return [
                'binary' => $binary,
                'extension' => 'zip',
                'mime' => 'application/zip',
                'preset' => $thermalPreset,
            ];
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * Prototipe generator Brother P-touch Editor 6 (.lbxs — 1 Template + Database CSV tertanam).
     *
     * Berisi 1 desain label tunggal (ukuran persis 1 stiker agar Auto-Cut berjalan per label)
     * plus arsip database.csv (UTF-8 BOM, CRLF) dan binding field database di dalam label.xml.
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     * @return array{binary: string, extension: string, mime: string, preset: string}
     */
    public function buildLbxsPackage(Collection $labels, string $preset, bool $showLocation = false): array
    {
        $thermalPreset = $this->resolveThermalPreset($preset);
        $orderedLabels = $labels->values();
        $sampleLabel = $orderedLabels->first() ?? [
            'code' => 'TJKT-NET-0001',
            'name' => 'Perangkat TJKT',
            'asset_code' => 'TJKT-NET-001',
            'category_code' => 'NET',
            'factory_sn' => '',
            'meta' => '',
            'year' => now()->format('Y'),
            'is_critical' => false,
        ];

        $labelXml = $this->buildLbxsLabelXml($sampleLabel, $thermalPreset, $showLocation);
        $propXml = $this->buildPropXml();
        $csvData = $this->buildEmbeddedCsv($orderedLabels, $showLocation);

        $tmpFile = tempnam(sys_get_temp_dir(), 'ptouch_lbxs_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal membuat file sementara .lbxs.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal membuat arsip .lbxs.');
        }

        try {
            $zip->addFromString('label.xml', $labelXml);
            $zip->addFromString('prop.xml', $propXml);
            $zip->addFromString('database.csv', $csvData);
            $zip->close();

            $binary = file_get_contents($tmpFile);
            if ($binary === false) {
                throw new RuntimeException('Gagal membaca file .lbxs hasil generate.');
            }

            return [
                'binary' => $binary,
                'extension' => 'lbxs',
                'mime' => 'application/octet-stream',
                'preset' => $thermalPreset,
            ];
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * Membangun isi XML label.xml sesuai struktur Brother P-touch Editor 6.x Windows.
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     */
    public function buildLabelXml(Collection $labels, string $preset, bool $showLocation = false): string
    {
        $this->objectSeq = 0;

        $thermalPreset = $this->resolveThermalPreset($preset);
        $geom = self::PRESET_GEOMETRY[$thermalPreset];
        $tape = self::TAPE_SPECS[$geom['tape_mm']];

        $count = max(1, $labels->count());
        $contentWidthPt = ($count * $geom['slot_w']) + (max(0, $count - 1) * $geom['gap']);
        $totalHeightPt = round((self::MARGIN_EDGE_PT * 2) + $contentWidthPt, 1);

        [$doc, $root, $objects] = $this->createBaseLabelDocument($tape, $contentWidthPt, $totalHeightPt);

        foreach ($labels->values() as $index => $label) {
            $slotX = self::MARGIN_EDGE_PT + ($index * ($geom['slot_w'] + $geom['gap']));

            match ($thermalPreset) {
                'micro_12x12' => $this->appendMicroSticker($doc, $objects, $label, $slotX, (float) $tape['bgY'], (float) $tape['bgH']),
                'mini_12' => $this->appendMiniSticker($doc, $objects, $label, $slotX, (float) $tape['bgY'], (float) $tape['bgH']),
                'flag_12' => $this->appendFlagSticker($doc, $objects, $label, $slotX, (float) $tape['bgY'], (float) $tape['bgH']),
                default => $this->appendMedium24Sticker($doc, $objects, $label, $slotX, (float) $tape['bgY'], (float) $tape['bgH'], $showLocation),
            };
        }

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Gagal men-serialisasi label.xml.');
        }

        return $xml;
    }

    /**
     * Membangun label.xml untuk 1 template tunggal + binding database tertanam (.lbxs).
     *
     * @param  array<string, mixed>  $sampleLabel
     */
    public function buildLbxsLabelXml(array $sampleLabel, string $preset, bool $showLocation = false): string
    {
        $this->objectSeq = 0;

        $thermalPreset = $this->resolveThermalPreset($preset);
        $geom = self::PRESET_GEOMETRY[$thermalPreset];
        $tape = self::TAPE_SPECS[$geom['tape_mm']];

        $contentWidthPt = $geom['slot_w'];
        $totalHeightPt = round((self::MARGIN_EDGE_PT * 2) + $contentWidthPt, 1);

        [$doc, $root, $objects] = $this->createBaseLabelDocument($tape, $contentWidthPt, $totalHeightPt);

        $bindings = [];
        $slotX = self::MARGIN_EDGE_PT;

        match ($thermalPreset) {
            'micro_12x12' => $this->appendMicroSticker($doc, $objects, $sampleLabel, $slotX, (float) $tape['bgY'], (float) $tape['bgH'], true, $bindings),
            'mini_12' => $this->appendMiniSticker($doc, $objects, $sampleLabel, $slotX, (float) $tape['bgY'], (float) $tape['bgH'], true, $bindings),
            'flag_12' => $this->appendFlagSticker($doc, $objects, $sampleLabel, $slotX, (float) $tape['bgY'], (float) $tape['bgH'], true, $bindings),
            default => $this->appendMedium24Sticker($doc, $objects, $sampleLabel, $slotX, (float) $tape['bgY'], (float) $tape['bgH'], $showLocation, true, $bindings),
        };

        $this->appendDatabaseSection($doc, $root, $bindings);

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Gagal men-serialisasi label.xml (.lbxs).');
        }

        return $xml;
    }

    /**
     * Membangun database.csv (UTF-8 BOM, CRLF) untuk ditanam di dalam arsip .lbxs.
     *
     * @param  Collection<int, array<string, mixed>>  $labels
     */
    public function buildEmbeddedCsv(Collection $labels, bool $showLocation = false): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Gagal membuat buffer CSV database .lbxs.');
        }

        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, self::CSV_COLUMNS);

        foreach ($labels as $label) {
            $code = $this->cleanText((string) ($label['code'] ?? ''));
            $shortCode = preg_replace('/^TJKT-/', '', $code) ?: $code;

            fputcsv($stream, [
                $this->csvSafe($code),
                $this->csvSafe($shortCode),
                $this->csvSafe($this->headerText($label)),
                $this->csvSafe((string) ($label['name'] ?? '')),
                $this->csvSafe($this->metaText($label, $showLocation)),
                $this->csvSafe((string) ($label['asset_code'] ?? '')),
                $this->csvSafe((string) ($label['factory_sn'] ?? '')),
                $this->csvSafe($showLocation ? (string) ($label['meta'] ?? '') : ''),
            ]);
        }

        rewind($stream);
        $raw = (string) stream_get_contents($stream);
        fclose($stream);

        return str_replace("\n", "\r\n", str_replace("\r\n", "\n", $raw));
    }

    /**
     * Membangun prop.xml sesuai standar P-touch Editor 6.7.1.0 Windows.
     */
    public function buildPropXml(): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;

        $root = $doc->createElementNS(self::NS_META, 'meta:properties');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dc', self::NS_DC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dcterms', self::NS_DCTERMS);
        $doc->appendChild($root);

        $nowUtc = now('UTC')->format('Y-m-d\TH:i:s\Z');

        $fields = [
            [self::NS_META, 'meta:appName', 'P-touch Editor 6.7.1.0 Windows'],
            [self::NS_DC, 'dc:title', 'INVENTARIS TJKT'],
            [self::NS_DC, 'dc:subject', ''],
            [self::NS_DC, 'dc:creator', 'LATEKAJE v4'],
            [self::NS_META, 'meta:keyword', ''],
            [self::NS_DC, 'dc:description', 'Label QR Inventaris TJKT SMK Walisongo Pecangaan'],
            [self::NS_META, 'meta:template', ''],
            [self::NS_DCTERMS, 'dcterms:created', $nowUtc],
            [self::NS_DCTERMS, 'dcterms:modified', $nowUtc],
            [self::NS_META, 'meta:lastPrinted', ''],
            [self::NS_META, 'meta:modifiedBy', ''],
            [self::NS_META, 'meta:revision', '1'],
            [self::NS_META, 'meta:editTime', '0'],
            [self::NS_META, 'meta:numPages', '1'],
            [self::NS_META, 'meta:numWords', '0'],
            [self::NS_META, 'meta:numChars', '0'],
            [self::NS_META, 'meta:security', '0'],
            [self::NS_META, 'meta:transferScript', ''],
        ];

        foreach ($fields as [$ns, $tag, $value]) {
            $el = $doc->createElementNS($ns, $tag);
            if ($value !== '') {
                $el->appendChild($doc->createTextNode($value));
            }
            $root->appendChild($el);
        }

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Gagal men-serialisasi prop.xml.');
        }

        return $xml;
    }

    /**
     * Inisialisasi kerangka XML label.xml (root, body, sheet, paper, cutLine, background, objects).
     *
     * @param  array<string, string|float>  $tape
     * @return array{0: DOMDocument, 1: DOMElement, 2: DOMElement}
     */
    private function createBaseLabelDocument(array $tape, float $contentWidthPt, float $totalHeightPt): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;

        $root = $doc->createElementNS(self::NS_PT, 'pt:document');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:style', self::NS_STYLE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:text', self::NS_TEXT);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:draw', self::NS_DRAW);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:image', self::NS_IMAGE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:barcode', self::NS_BARCODE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:database', self::NS_DATABASE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:table', self::NS_TABLE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cable', self::NS_CABLE);
        $root->setAttribute('version', '1.10');
        $root->setAttribute('generator', 'P-touch Editor 6.7.1.0 Windows');
        $doc->appendChild($root);

        $body = $doc->createElementNS(self::NS_PT, 'pt:body');
        $body->setAttribute('currentSheet', 'Sheet 1');
        $body->setAttribute('direction', 'LTR');
        $root->appendChild($body);

        $sheet = $doc->createElementNS(self::NS_STYLE, 'style:sheet');
        $sheet->setAttribute('name', 'Sheet 1');
        $body->appendChild($sheet);

        $paper = $doc->createElementNS(self::NS_STYLE, 'style:paper');
        $paper->setAttribute('media', '0');
        $paper->setAttribute('width', (string) $tape['width']);
        $paper->setAttribute('height', $this->pt($totalHeightPt));
        $paper->setAttribute('marginLeft', (string) $tape['marginLeft']);
        $paper->setAttribute('marginTop', $this->pt(self::MARGIN_EDGE_PT));
        $paper->setAttribute('marginRight', (string) $tape['marginRight']);
        $paper->setAttribute('marginBottom', $this->pt(self::MARGIN_EDGE_PT));
        $paper->setAttribute('orientation', 'landscape');
        $paper->setAttribute('autoLength', 'false');
        $paper->setAttribute('monochromeDisplay', 'true');
        $paper->setAttribute('printColorDisplay', 'false');
        $paper->setAttribute('printColorsID', '0');
        $paper->setAttribute('paperColor', '#FFFFFF');
        $paper->setAttribute('paperInk', '#000000');
        $paper->setAttribute('split', '1');
        $paper->setAttribute('format', (string) $tape['format']);
        $paper->setAttribute('backgroundTheme', '0');
        $paper->setAttribute('printerID', '30256');
        $paper->setAttribute('printerName', 'Brother PT-P710BT');
        $sheet->appendChild($paper);

        $cutLine = $doc->createElementNS(self::NS_STYLE, 'style:cutLine');
        $cutLine->setAttribute('regularCut', '0pt');
        $cutLine->setAttribute('freeCut', '');
        $sheet->appendChild($cutLine);

        $bg = $doc->createElementNS(self::NS_STYLE, 'style:backGround');
        $bg->setAttribute('x', $this->pt(self::MARGIN_EDGE_PT));
        $bg->setAttribute('y', $this->pt((float) $tape['bgY']));
        $bg->setAttribute('width', $this->pt($contentWidthPt));
        $bg->setAttribute('height', $this->pt((float) $tape['bgH']));
        $bg->setAttribute('brushStyle', 'NULL');
        $bg->setAttribute('brushId', '0');
        $bg->setAttribute('userPattern', 'NONE');
        $bg->setAttribute('userPatternId', '0');
        $bg->setAttribute('color', '#000000');
        $bg->setAttribute('printColorNumber', '1');
        $bg->setAttribute('backColor', '#FFFFFF');
        $bg->setAttribute('backPrintColorNumber', '0');
        $sheet->appendChild($bg);

        $objects = $doc->createElementNS(self::NS_PT, 'pt:objects');
        $sheet->appendChild($objects);

        return [$doc, $root, $objects];
    }

    /**
     * Menyisipkan metadata koneksi database.csv & daftar mergeFields di bawah <pt:document>.
     *
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendDatabaseSection(DOMDocument $doc, DOMElement $root, array $bindings): void
    {
        $database = $doc->createElementNS(self::NS_DATABASE, 'database:database');

        $info = $doc->createElementNS(self::NS_DATABASE, 'database:databaseInfo');
        $info->setAttribute('fileName', 'database.csv');
        $info->setAttribute('tableName', 'database.csv');
        $info->setAttribute('header', 'true');
        $info->setAttribute('delimiter', ',');
        $info->setAttribute('codePage', '65001');
        $info->setAttribute('readOnly', 'false');
        $info->setAttribute('embed', 'true');
        $database->appendChild($info);

        $fieldsEl = $doc->createElementNS(self::NS_DATABASE, 'database:fields');
        foreach (self::CSV_COLUMNS as $idx => $colName) {
            $fieldEl = $doc->createElementNS(self::NS_DATABASE, 'database:field');
            $fieldEl->setAttribute('index', (string) ($idx + 1));
            $fieldEl->setAttribute('name', $colName);
            $fieldsEl->appendChild($fieldEl);
        }
        $database->appendChild($fieldsEl);

        $mergeFieldsEl = $doc->createElementNS(self::NS_DATABASE, 'database:mergeFields');
        foreach ($bindings as $binding) {
            $mergeEl = $doc->createElementNS(self::NS_DATABASE, 'database:mergeField');
            $mergeEl->setAttribute('objectName', $binding['objectName']);
            $mergeEl->setAttribute('fieldName', $binding['fieldName']);
            $mergeEl->setAttribute('fieldIndex', (string) $binding['fieldIndex']);
            $mergeFieldsEl->appendChild($mergeEl);
        }
        $database->appendChild($mergeFieldsEl);

        $root->appendChild($database);
    }

    /**
     * Preset 1: XXS Micro 12×12mm (Pita TZe 12mm Putih) — QR mini + kode pendek (NET-0001).
     *
     * @param  array<string, mixed>  $label
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendMicroSticker(
        DOMDocument $doc,
        DOMElement $objects,
        array $label,
        float $slotX,
        float $topY,
        float $height,
        bool $bindDatabase = false,
        array &$bindings = [],
    ): void {
        $slotW = self::PRESET_GEOMETRY['micro_12x12']['slot_w'];
        $code = $this->cleanText((string) ($label['code'] ?? ''));
        $shortCode = preg_replace('/^TJKT-/', '', $code) ?: $code;

        $this->addRect($doc, $objects, $slotX, $topY, $slotW, $height, 0.4, false);
        $this->addQrBarcode($doc, $objects, $slotX + 7.0, $topY + 0.8, 20.0, $code, '0.8pt', false, $bindDatabase ? 'QR_CODE' : null, $bindings);
        $this->addText(
            $doc,
            $objects,
            $slotX + 1.0,
            $topY + 21.2,
            $slotW - 2.0,
            6.2,
            $shortCode,
            fontName: 'Consolas',
            fontSizePt: 4.6,
            bold: true,
            align: 'CENTER',
            dbField: $bindDatabase ? 'SHORT_CODE' : null,
            bindings: $bindings,
        );
    }

    /**
     * Preset 2: XS Mini 40×12mm (Pita TZe 12mm Putih) — QR + Header + Kode + Nama Alat.
     *
     * @param  array<string, mixed>  $label
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendMiniSticker(
        DOMDocument $doc,
        DOMElement $objects,
        array $label,
        float $slotX,
        float $topY,
        float $height,
        bool $bindDatabase = false,
        array &$bindings = [],
    ): void {
        $slotW = self::PRESET_GEOMETRY['mini_12']['slot_w'];
        $code = $this->cleanText((string) ($label['code'] ?? ''));
        $name = $this->cleanText((string) ($label['name'] ?? ''));
        $header = $this->headerText($label);

        $this->addRect($doc, $objects, $slotX, $topY, $slotW, $height, 0.5, false);
        $this->addQrBarcode($doc, $objects, $slotX + 1.8, $topY + 1.4, 25.2, $code, '1.2pt', false, $bindDatabase ? 'QR_CODE' : null, $bindings);

        $textX = $slotX + 29.0;
        $textW = $slotW - 31.0;

        $this->addText($doc, $objects, $textX, $topY + 1.0, $textW, 6.4, $header, 'Arial', 4.8, true, 'LEFT', dbField: $bindDatabase ? 'HEADER' : null, bindings: $bindings);
        $this->addText($doc, $objects, $textX, $topY + 8.0, $textW, 9.6, $code, 'Consolas', 7.2, true, 'LEFT', dbField: $bindDatabase ? 'QR_CODE' : null, bindings: $bindings);
        $this->addText($doc, $objects, $textX, $topY + 18.0, $textW, 8.6, $name, 'Arial', 5.6, false, 'LEFT', dbField: $bindDatabase ? 'NAMA_ALAT' : null, bindings: $bindings);
    }

    /**
     * Preset 3: CF Cable Flag 72×12mm (Pita TZe 12mm Kuning) — 2 sayap QR + zona lipat kabel tengah.
     *
     * @param  array<string, mixed>  $label
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendFlagSticker(
        DOMDocument $doc,
        DOMElement $objects,
        array $label,
        float $slotX,
        float $topY,
        float $height,
        bool $bindDatabase = false,
        array &$bindings = [],
    ): void {
        $slotW = self::PRESET_GEOMETRY['flag_12']['slot_w'];
        $wingW = 76.5;
        $foldW = 51.1;

        $code = $this->cleanText((string) ($label['code'] ?? ''));
        $name = $this->cleanText((string) ($label['name'] ?? ''));
        $header = $this->headerText($label, compact: true);

        $this->addRect($doc, $objects, $slotX, $topY, $slotW, $height, 0.5, false);

        // Sayap kiri
        $this->appendFlagWing($doc, $objects, $slotX, $topY, $wingW, $code, $name, $header, $bindDatabase, $bindings);

        // Zona lipat tengah (18mm = 51.1pt) — teks statis
        $foldX = $slotX + $wingW;
        $this->addRect($doc, $objects, $foldX, $topY, $foldW, $height, 0.4, false);
        $this->addText($doc, $objects, $foldX + 2.0, $topY + 8.5, $foldW - 4.0, 11.0, 'LIPAT DI KABEL', 'Arial', 4.8, true, 'CENTER');

        // Sayap kanan (cermin agar mudah dipindai dari kedua sisi kabel)
        $this->appendFlagWing($doc, $objects, $foldX + $foldW, $topY, $wingW, $code, $name, $header, $bindDatabase, $bindings);
    }

    /**
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendFlagWing(
        DOMDocument $doc,
        DOMElement $objects,
        float $wingX,
        float $topY,
        float $wingW,
        string $code,
        string $name,
        string $header,
        bool $bindDatabase = false,
        array &$bindings = [],
    ): void {
        $this->addQrBarcode($doc, $objects, $wingX + 1.6, $topY + 1.4, 25.2, $code, '1.2pt', false, $bindDatabase ? 'QR_CODE' : null, $bindings);

        $textX = $wingX + 28.2;
        $textW = $wingW - 30.0;

        $this->addText($doc, $objects, $textX, $topY + 1.0, $textW, 6.2, $header, 'Arial', 4.4, true, 'LEFT', dbField: $bindDatabase ? 'HEADER' : null, bindings: $bindings);
        $this->addText($doc, $objects, $textX, $topY + 7.8, $textW, 9.2, $code, 'Consolas', 6.0, true, 'LEFT', dbField: $bindDatabase ? 'QR_CODE' : null, bindings: $bindings);
        $this->addText($doc, $objects, $textX, $topY + 17.6, $textW, 8.6, $name, 'Arial', 4.8, false, 'LEFT', dbField: $bindDatabase ? 'NAMA_ALAT' : null, bindings: $bindings);
    }

    /**
     * Preset 4: M Sedang 55×24mm (Pita TZe 24mm Putih / Kuning) — QR besar + Header + Kode + Nama + Info Meta.
     *
     * @param  array<string, mixed>  $label
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function appendMedium24Sticker(
        DOMDocument $doc,
        DOMElement $objects,
        array $label,
        float $slotX,
        float $topY,
        float $height,
        bool $showLocation,
        bool $bindDatabase = false,
        array &$bindings = [],
    ): void {
        $slotW = self::PRESET_GEOMETRY['medium_24']['slot_w'];
        $code = $this->cleanText((string) ($label['code'] ?? ''));
        $name = $this->cleanText((string) ($label['name'] ?? ''));
        $header = $this->headerText($label);
        $metaLine = $this->metaText($label, $showLocation);
        if ($bindDatabase && $metaLine === '') {
            $metaLine = '-';
        }

        $this->addRect($doc, $objects, $slotX, $topY, $slotW, $height, 0.6, false);
        $this->addQrBarcode($doc, $objects, $slotX + 3.0, $topY + 3.0, 45.0, $code, '1.6pt', true, $bindDatabase ? 'QR_CODE' : null, $bindings);

        $textX = $slotX + 51.0;
        $textW = $slotW - 54.0;

        $this->addText($doc, $objects, $textX, $topY + 2.0, $textW, 9.4, $header, 'Arial', 7.0, true, 'LEFT', dbField: $bindDatabase ? 'HEADER' : null, bindings: $bindings);
        $this->addRect($doc, $objects, $textX, $topY + 12.0, $textW, 0.7, 0.5, true);
        $this->addText($doc, $objects, $textX, $topY + 14.0, $textW, 12.2, $code, 'Consolas', 9.2, true, 'LEFT', dbField: $bindDatabase ? 'QR_CODE' : null, bindings: $bindings);
        $this->addText($doc, $objects, $textX, $topY + 26.8, $textW, 12.0, $name, 'Arial', 7.2, true, 'LEFT', autoLf: true, dbField: $bindDatabase ? 'NAMA_ALAT' : null, bindings: $bindings);

        if ($metaLine !== '') {
            $this->addText($doc, $objects, $textX, $topY + 39.8, $textW, 9.2, $metaLine, 'Arial', 5.8, false, 'LEFT', dbField: $bindDatabase ? 'META_INFO' : null, bindings: $bindings);
        }
    }

    private function addRect(
        DOMDocument $doc,
        DOMElement $objects,
        float $x,
        float $y,
        float $w,
        float $h,
        float $strokePt,
        bool $filled,
    ): void {
        $rect = $doc->createElementNS(self::NS_DRAW, 'draw:rect');
        $objStyle = $this->createObjectStyle(
            $doc,
            $x,
            $y,
            $w,
            $h,
            penStyle: $filled ? 'NULL' : 'INSIDEFRAME',
            penWidthPt: $strokePt,
            brushStyle: $filled ? 'SOLID' : 'NULL',
            objectName: 'Shape'.(++$this->objectSeq),
        );
        $rect->appendChild($objStyle);

        $rectStyle = $doc->createElementNS(self::NS_DRAW, 'draw:rectStyle');
        $rectStyle->setAttribute('shape', 'RECTANGLE');
        $rectStyle->setAttribute('roundnessX', '0pt');
        $rectStyle->setAttribute('roundnessY', '0pt');
        $rect->appendChild($rectStyle);

        $objects->appendChild($rect);
    }

    /**
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function addQrBarcode(
        DOMDocument $doc,
        DOMElement $objects,
        float $x,
        float $y,
        float $sizePt,
        string $payload,
        string $cellSizePt,
        bool $margin,
        ?string $dbField = null,
        array &$bindings = [],
    ): void {
        if ($payload === '') {
            return;
        }

        $objectName = 'QR'.(++$this->objectSeq);

        $barcode = $doc->createElementNS(self::NS_BARCODE, 'barcode:barcode');
        $objStyle = $this->createObjectStyle(
            $doc,
            $x,
            $y,
            $sizePt,
            $sizePt,
            penStyle: 'NULL',
            penWidthPt: 0.5,
            brushStyle: 'NULL',
            objectName: $objectName,
            dbField: $dbField,
        );
        $barcode->appendChild($objStyle);

        $barcodeStyle = $doc->createElementNS(self::NS_BARCODE, 'barcode:barcodeStyle');
        $barcodeStyle->setAttribute('protocol', 'QRCODE');
        $barcodeStyle->setAttribute('lengths', '0');
        $barcodeStyle->setAttribute('zeroFill', 'false');
        $barcodeStyle->setAttribute('barWidth', '0.8pt');
        $barcodeStyle->setAttribute('barRatio', '1:3');
        $barcodeStyle->setAttribute('humanReadable', 'false');
        $barcodeStyle->setAttribute('humanReadableAlignment', 'LEFT');
        $barcodeStyle->setAttribute('checkDigit', 'false');
        $barcodeStyle->setAttribute('autoLengths', 'true');
        $barcodeStyle->setAttribute('margin', $margin ? 'true' : 'false');
        $barcodeStyle->setAttribute('sameLengthBar', 'false');
        $barcodeStyle->setAttribute('bearerBar', 'false');
        $barcode->appendChild($barcodeStyle);

        $qrStyle = $doc->createElementNS(self::NS_BARCODE, 'barcode:qrcodeStyle');
        $qrStyle->setAttribute('model', '2');
        $qrStyle->setAttribute('eccLevel', '15%');
        $qrStyle->setAttribute('cellSize', $cellSizePt);
        $qrStyle->setAttribute('mbcs', 'auto');
        $qrStyle->setAttribute('joint', '1');
        $qrStyle->setAttribute('version', 'auto');
        $barcode->appendChild($qrStyle);

        $data = $doc->createElementNS(self::NS_PT, 'pt:data');
        $data->appendChild($doc->createTextNode($payload));
        $barcode->appendChild($data);

        $objects->appendChild($barcode);

        if ($dbField !== null && ($fieldIndex = $this->columnIndex($dbField)) > 0) {
            $bindings[] = [
                'objectName' => $objectName,
                'fieldName' => $dbField,
                'fieldIndex' => $fieldIndex,
            ];
        }
    }

    /**
     * @param  list<array{objectName: string, fieldName: string, fieldIndex: int}>  $bindings
     */
    private function addText(
        DOMDocument $doc,
        DOMElement $objects,
        float $x,
        float $y,
        float $w,
        float $h,
        string $content,
        string $fontName,
        float $fontSizePt,
        bool $bold,
        string $align,
        bool $autoLf = false,
        ?string $dbField = null,
        array &$bindings = [],
    ): void {
        $text = $this->cleanText($content);
        if ($text === '') {
            return;
        }

        $objectName = 'Text'.(++$this->objectSeq);

        $textEl = $doc->createElementNS(self::NS_TEXT, 'text:text');
        $objStyle = $this->createObjectStyle(
            $doc,
            $x,
            $y,
            $w,
            $h,
            penStyle: 'NULL',
            penWidthPt: 0.5,
            brushStyle: 'NULL',
            objectName: $objectName,
            dbField: $dbField,
        );
        $textEl->appendChild($objStyle);

        $textEl->appendChild($this->createFontInfo($doc, $fontName, $fontSizePt, $bold));

        $textControl = $doc->createElementNS(self::NS_TEXT, 'text:textControl');
        $textControl->setAttribute('control', 'FIXEDFRAME');
        $textControl->setAttribute('clipFrame', 'false');
        $textControl->setAttribute('aspectNormal', 'true');
        $textControl->setAttribute('shrink', 'true');
        $textControl->setAttribute('autoLF', $autoLf ? 'true' : 'false');
        $textControl->setAttribute('avoidImage', 'false');
        $textEl->appendChild($textControl);

        $textAlign = $doc->createElementNS(self::NS_TEXT, 'text:textAlign');
        $textAlign->setAttribute('horizontalAlignment', strtoupper($align));
        $textAlign->setAttribute('verticalAlignment', 'CENTER');
        $textAlign->setAttribute('inLineAlignment', 'BASELINE');
        $textEl->appendChild($textAlign);

        $textStyle = $doc->createElementNS(self::NS_TEXT, 'text:textStyle');
        $textStyle->setAttribute('vertical', 'false');
        $textStyle->setAttribute('nullBlock', 'false');
        $textStyle->setAttribute('charSpace', '0');
        $textStyle->setAttribute('lineSpace', '0');
        $textStyle->setAttribute('orgPoint', $this->pt($fontSizePt));
        $textStyle->setAttribute('combinedChars', 'false');
        $textEl->appendChild($textStyle);

        $transfer = $doc->createElementNS(self::NS_TEXT, 'text:transferSettings');
        $transfer->setAttribute('editOnPrintFormat', '');
        $transfer->setAttribute('editOnPrintOrder', '0');
        $textEl->appendChild($transfer);

        $data = $doc->createElementNS(self::NS_PT, 'pt:data');
        $data->appendChild($doc->createTextNode($text));
        $textEl->appendChild($data);

        $stringItem = $doc->createElementNS(self::NS_TEXT, 'text:stringItem');
        $stringItem->setAttribute('charLen', (string) mb_strlen($text, 'UTF-8'));
        $stringItem->appendChild($this->createFontInfo($doc, $fontName, $fontSizePt, $bold));
        $textEl->appendChild($stringItem);

        $objects->appendChild($textEl);

        if ($dbField !== null && ($fieldIndex = $this->columnIndex($dbField)) > 0) {
            $bindings[] = [
                'objectName' => $objectName,
                'fieldName' => $dbField,
                'fieldIndex' => $fieldIndex,
            ];
        }
    }

    private function createObjectStyle(
        DOMDocument $doc,
        float $x,
        float $y,
        float $w,
        float $h,
        string $penStyle,
        float $penWidthPt,
        string $brushStyle,
        string $objectName,
        ?string $dbField = null,
    ): DOMElement {
        $objStyle = $doc->createElementNS(self::NS_PT, 'pt:objectStyle');
        $objStyle->setAttribute('x', $this->pt($x));
        $objStyle->setAttribute('y', $this->pt($y));
        $objStyle->setAttribute('width', $this->pt($w));
        $objStyle->setAttribute('height', $this->pt($h));
        $objStyle->setAttribute('backColor', '#FFFFFF');
        $objStyle->setAttribute('backPrintColorNumber', '0');
        $objStyle->setAttribute('ropMode', 'COPYPEN');
        $objStyle->setAttribute('angle', '0');
        $objStyle->setAttribute('anchor', 'TOPLEFT');
        $objStyle->setAttribute('flip', 'NONE');

        $pen = $doc->createElementNS(self::NS_PT, 'pt:pen');
        $pen->setAttribute('style', $penStyle);
        $pen->setAttribute('widthX', $this->pt($penWidthPt));
        $pen->setAttribute('widthY', $this->pt($penWidthPt));
        $pen->setAttribute('color', '#000000');
        $pen->setAttribute('printColorNumber', '1');
        $objStyle->appendChild($pen);

        $brush = $doc->createElementNS(self::NS_PT, 'pt:brush');
        $brush->setAttribute('style', $brushStyle);
        $brush->setAttribute('color', '#000000');
        $brush->setAttribute('printColorNumber', '1');
        $brush->setAttribute('id', '0');
        $objStyle->appendChild($brush);

        $expanded = $doc->createElementNS(self::NS_PT, 'pt:expanded');
        $expanded->setAttribute('objectName', $objectName);
        $expanded->setAttribute('ID', '0');
        $expanded->setAttribute('lock', '0');
        $expanded->setAttribute('templateMergeTarget', 'LABELLIST');

        if ($dbField !== null) {
            $fieldIndex = (string) $this->columnIndex($dbField);
            $expanded->setAttribute('templateMergeType', 'NAMED');
            $expanded->setAttribute('templateMergeID', $fieldIndex);
            $expanded->setAttribute('dbMergeFieldStyleName', $dbField);
            $expanded->setAttribute('allowOutOfBoundsTransfer', 'false');
            $expanded->setAttribute('linkStatus', 'CONNECTED');
            $expanded->setAttribute('linkID', $fieldIndex);
        } else {
            $expanded->setAttribute('templateMergeType', 'NONE');
            $expanded->setAttribute('templateMergeID', '0');
            $expanded->setAttribute('allowOutOfBoundsTransfer', 'false');
            $expanded->setAttribute('linkStatus', 'NONE');
            $expanded->setAttribute('linkID', '0');
        }

        $objStyle->appendChild($expanded);

        return $objStyle;
    }

    private function createFontInfo(DOMDocument $doc, string $fontName, float $fontSizePt, bool $bold): DOMElement
    {
        $fontInfo = $doc->createElementNS(self::NS_TEXT, 'text:ptFontInfo');

        $logFont = $doc->createElementNS(self::NS_TEXT, 'text:logFont');
        $logFont->setAttribute('name', $fontName);
        $logFont->setAttribute('width', '0');
        $logFont->setAttribute('italic', 'false');
        $logFont->setAttribute('weight', $bold ? '700' : '400');
        $logFont->setAttribute('charSet', '0');
        $logFont->setAttribute('pitchAndFamily', $fontName === 'Consolas' ? '49' : '34');
        $fontInfo->appendChild($logFont);

        $fontExt = $doc->createElementNS(self::NS_TEXT, 'text:fontExt');
        $fontExt->setAttribute('effect', 'NOEFFECT');
        $fontExt->setAttribute('underline', '0');
        $fontExt->setAttribute('strikeout', '0');
        $fontExt->setAttribute('size', $this->pt($fontSizePt));
        $fontExt->setAttribute('orgSize', $this->pt($fontSizePt));
        $fontExt->setAttribute('textColor', '#000000');
        $fontExt->setAttribute('textPrintColorNumber', '1');
        $fontInfo->appendChild($fontExt);

        return $fontInfo;
    }

    /**
     * @param  array<string, mixed>  $label
     */
    private function headerText(array $label, bool $compact = false): string
    {
        if (($label['category_code'] ?? '') === 'KIT') {
            return $compact ? 'KIT TJKT' : '* KIT CUSTOM - TJKT';
        }

        if (! empty($label['is_critical'])) {
            return $compact ? '* KRITIS TJKT' : '* ALAT KRITIS - TJKT';
        }

        return 'INVENTARIS TJKT';
    }

    /**
     * @param  array<string, mixed>  $label
     */
    private function metaText(array $label, bool $showLocation): string
    {
        if ($showLocation && ! empty($label['meta'])) {
            return $this->cleanText((string) $label['meta']);
        }

        if (! empty($label['factory_sn'])) {
            return 'S/N: '.$this->cleanText((string) $label['factory_sn']);
        }

        if (! empty($label['asset_code'])) {
            return 'Katalog: '.$this->cleanText((string) $label['asset_code']);
        }

        if (! empty($label['year'])) {
            return 'Th. '.$this->cleanText((string) $label['year']);
        }

        return '';
    }

    private function columnIndex(string $fieldName): int
    {
        $idx = array_search($fieldName, self::CSV_COLUMNS, true);

        return $idx === false ? 0 : ($idx + 1);
    }

    private function csvSafe(string $value): string
    {
        $clean = str_replace(["\r", "\n"], ' ', trim($value));
        if ($clean !== '' && in_array($clean[0], ['=', '+', '-', '@', "\t"], true)) {
            return "'".$clean;
        }

        return $clean;
    }

    private function cleanText(string $value): string
    {
        $normalized = str_replace(['·', '•', '—', '–', '×'], ['-', '-', '-', '-', 'x'], $value);
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', ' ', $normalized);

        return trim((string) preg_replace('/\s+/', ' ', (string) $cleaned));
    }

    private function pt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'pt';
    }
}
