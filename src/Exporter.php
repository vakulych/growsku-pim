<?php
declare(strict_types=1);

namespace App;

final class Exporter
{
    public static function build(string $format, array $products, string $outDir, array $meta = []): string
    {
        if (!is_dir($outDir)) @mkdir($outDir, 0775, true);
        $ts = date('Ymd_His');
        switch (strtolower($format)) {
            case 'xml':
            case 'yml':
                $path = $outDir . "/catalog_{$ts}.xml";
                self::buildYml($products, $path, $meta);
                return $path;
            case 'csv':
                $path = $outDir . "/catalog_{$ts}.csv";
                self::buildCsv($products, $path);
                return $path;
            case 'xlsx':
                $path = $outDir . "/catalog_{$ts}.xlsx";
                self::buildXlsx($products, $path);
                return $path;
            case 'json':
                $path = $outDir . "/catalog_{$ts}.json";
                file_put_contents($path, json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
                return $path;
            default:
                throw new \InvalidArgumentException(__('Unknown export format') . $format);
        }
    }

    public static function buildToPath(string $format, array $products, string $path, array $meta = []): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        switch (strtolower($format)) {
            case 'xml':
            case 'yml':
                self::buildYml($products, $path, $meta);
                return;
            case 'csv':
                self::buildCsv($products, $path);
                return;
            case 'xlsx':
                self::buildXlsx($products, $path);
                return;
            case 'json':
                file_put_contents($path, json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
                return;
            default:
                throw new \InvalidArgumentException(__('Unknown export format') . $format);
        }
    }

    private static function buildYml(array $products, string $path, array $meta): void
    {
        $xml = new \XMLWriter();
        $xml->openURI($path);
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('yml_catalog');
        $xml->writeAttribute('date', date('Y-m-d H:i'));
        $xml->startElement('shop');
        $xml->writeElement('name',    $meta['shop']    ?? 'SKAY');
        $xml->writeElement('company', $meta['company'] ?? 'SKAY.UA');

        $forceUah = !empty($meta['force_uah']);
        $currencies = $forceUah ? ['UAH' => true] : [];
        if (!$forceUah) {
            foreach ($products as $p) {
                $c = trim((string)($p['currency'] ?? ''));
                if ($c !== '') $currencies[$c] = true;
            }
            if (!$currencies) $currencies['UAH'] = true;
        }
        $xml->startElement('currencies');
        foreach (array_keys($currencies) as $c) {
            $xml->startElement('currency');
            $xml->writeAttribute('id', $c);
            $xml->writeAttribute('rate', '1');
            $xml->endElement();
        }
        $xml->endElement();

        $cats = [];
        foreach ($products as $p) {
            $cid = (string)($p['category_external_id'] ?? '');
            if ($cid === '' || isset($cats[$cid])) continue;
            $cats[$cid] = (string)($p['category_name'] ?? $cid);
        }
        $xml->startElement('categories');
        foreach ($cats as $id => $name) {
            $xml->startElement('category');
            $xml->writeAttribute('id', $id);
            $xml->text($name);
            $xml->endElement();
        }
        $xml->endElement();

        $xml->startElement('offers');
        foreach ($products as $p) {
            $xml->startElement('offer');
            $xml->writeAttribute('id', (string)($p['external_id'] ?? $p['id'] ?? ''));
            $xml->writeAttribute('available', !empty($p['available']) ? 'true' : 'false');

            if (!empty($p['url']))              $xml->writeElement('url', (string)$p['url']);
            if (isset($p['price']) && $p['price'] !== null && $p['price'] !== '') {
                $xml->writeElement('price', self::money($p['price']));
            }
            if (!empty($p['old_price']) && (float)$p['old_price'] > (float)($p['price'] ?? 0)) {
                $xml->writeElement('oldprice', self::money($p['old_price']));
            }
            $xml->writeElement('currencyId', $forceUah ? 'UAH' : (string)(($p['currency'] ?? '') ?: 'UAH'));
            if (!empty($p['category_external_id'])) $xml->writeElement('categoryId', (string)$p['category_external_id']);

            $imgs = $p['images'] ?? [];
            if (!$imgs && !empty($p['image'])) $imgs = [$p['image']];
            foreach ($imgs as $u) {
                if ($u !== '') $xml->writeElement('picture', (string)$u);
            }

            if (!empty($p['vendor']))       $xml->writeElement('vendor', (string)$p['vendor']);
            if (!empty($p['manufacturer'])) $xml->writeElement('manufacturer', (string)$p['manufacturer']);
            if (!empty($p['article']))      $xml->writeElement('vendorCode', (string)$p['article']);
            if (!empty($p['ean13']))        $xml->writeElement('barcode', (string)$p['ean13']);
            if (!empty($p['upc']))          $xml->writeElement('upc', (string)$p['upc']);
            $xml->writeElement('name', (string)($p['name'] ?? ''));
            foreach (($p['translations'] ?? []) as $lang => $tr) {
                $lang = preg_replace('/[^a-z]/', '', strtolower((string)$lang));
                if ($lang === '') continue;
                if (!empty($tr['name'])) $xml->writeElement('name_' . $lang, (string)$tr['name']);
                if (!empty($tr['short_description'])) {
                    $xml->startElement('description_short_' . $lang);
                    $xml->writeCData((string)$tr['short_description']);
                    $xml->endElement();
                }
                if (!empty($tr['description'])) {
                    $xml->startElement('description_' . $lang);
                    $xml->writeCData((string)$tr['description']);
                    $xml->endElement();
                }
            }
            $mp = (string)($meta['marketplace'] ?? '');
            $qty = $p['quantity'] ?? ($p['balance'] ?? '');
            if (in_array($mp, ['prom', 'rozetka', 'hotline'], true) && $qty !== '' && $qty !== null) {
                $xml->writeElement('stock_quantity', (string)(int)$qty);
            }
            if (!empty($p['discount_percent'])) {
                $xml->writeElement('discount', rtrim(rtrim((string)$p['discount_percent'], '0'), '.'));
            }
            if (!empty($p['weight'])) $xml->writeElement('weight', (string)$p['weight']);
            if (!empty($p['width']) || !empty($p['height']) || !empty($p['depth'])) {
                $xml->writeElement('dimensions', trim(sprintf('%s/%s/%s',
                    (string)($p['width'] ?? ''), (string)($p['height'] ?? ''), (string)($p['depth'] ?? '')), '/'));
            }

            if (!empty($p['short_description'])) {
                $xml->startElement('description_ua');
                $xml->writeCData((string)$p['short_description']);
                $xml->endElement();
            }
            if (!empty($p['description'])) {
                $xml->startElement('description');
                $xml->writeCData((string)$p['description']);
                $xml->endElement();
            }

            if (!empty($p['tags'])) {
                foreach (preg_split('/\s*,\s*/u', (string)$p['tags']) as $tag) {
                    if ($tag !== '') $xml->writeElement('keyword', $tag);
                }
            }

            foreach ($p['params'] ?? [] as $pr) {
                if (empty($pr['name'])) continue;
                $xml->startElement('param');
                $xml->writeAttribute('name', (string)$pr['name']);
                $xml->text((string)($pr['value'] ?? ''));
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    private static function buildCsv(array $products, string $path): void
    {
        $f = fopen($path, 'w');

        fwrite($f, "\xEF\xBB\xBF");
        $header = [
            'id','external_id','name','slug','article','supplier_article','vendor','manufacturer',
            'ean13','upc','category','available','active','condition','visibility',
            'price','wholesale_price','old_price','discount_percent','discount_amount',
            'discount_from','discount_to','currency','ecotax',
            'quantity','min_quantity','balance','warehouse',
            'weight','width','height','depth','delivery_addcost',
            'url','image','images','short_description','description','tags',
            'meta_title','meta_keywords','meta_description','params',
        ];
        fputcsv($f, $header, ';');
        foreach ($products as $p) {
            $imgs = $p['images'] ?? [];
            $params = [];
            foreach (($p['params'] ?? []) as $pr) {
                $params[] = ($pr['name'] ?? '') . '=' . ($pr['value'] ?? '');
            }
            fputcsv($f, [
                $p['id'] ?? '',
                $p['external_id'] ?? '',
                $p['name'] ?? '',
                $p['slug'] ?? '',
                $p['article'] ?? '',
                $p['supplier_article'] ?? '',
                $p['vendor'] ?? '',
                $p['manufacturer'] ?? '',
                $p['ean13'] ?? '',
                $p['upc'] ?? '',
                $p['category_name'] ?? ($p['category_external_id'] ?? ''),
                !empty($p['available']) ? 'true' : 'false',
                !empty($p['active']) ? 'true' : 'false',
                $p['condition'] ?? 'new',
                $p['visibility'] ?? 'both',
                $p['price'] ?? '',
                $p['wholesale_price'] ?? '',
                $p['old_price'] ?? '',
                $p['discount_percent'] ?? '',
                $p['discount_amount'] ?? '',
                $p['discount_from'] ?? '',
                $p['discount_to'] ?? '',
                $p['currency'] ?? '',
                $p['ecotax'] ?? '',
                $p['quantity'] ?? '',
                $p['min_quantity'] ?? '',
                $p['balance'] ?? '',
                $p['warehouse'] ?? '',
                $p['weight'] ?? '',
                $p['width'] ?? '',
                $p['height'] ?? '',
                $p['depth'] ?? '',
                $p['delivery_addcost'] ?? '',
                $p['url'] ?? '',
                $p['image'] ?? '',
                implode('|', $imgs),
                strip_tags((string)($p['short_description'] ?? '')),
                strip_tags((string)($p['description'] ?? '')),
                $p['tags'] ?? '',
                $p['meta_title'] ?? '',
                $p['meta_keywords'] ?? '',
                $p['meta_description'] ?? '',
                implode('|', $params),
            ], ';');
        }
        fclose($f);
    }

    private static function buildXlsx(array $products, string $path): void
    {
        $header = ['id','external_id','name','article','vendor','available','price','old_price','discount_percent','currency','category','url','image','description'];
        $rows = [$header];
        foreach ($products as $p) {
            $rows[] = [
                (string)($p['id'] ?? ''),
                (string)($p['external_id'] ?? ''),
                (string)($p['name'] ?? ''),
                (string)($p['article'] ?? ''),
                (string)($p['vendor'] ?? ''),
                !empty($p['available']) ? 'true' : 'false',
                (string)($p['price'] ?? ''),
                (string)($p['old_price'] ?? ''),
                (string)($p['discount_percent'] ?? ''),
                (string)($p['currency'] ?? ''),
                (string)($p['category_name'] ?? ($p['category_external_id'] ?? '')),
                (string)($p['url'] ?? ''),
                (string)($p['image'] ?? ''),
                strip_tags((string)($p['description'] ?? '')),
            ];
        }

        $sst = [];
        $sstIndex = [];
        $sheetRowsXml = '';
        $rowNum = 0;
        foreach ($rows as $row) {
            $rowNum++;
            $sheetRowsXml .= '<row r="' . $rowNum . '">';
            $colNum = 0;
            foreach ($row as $val) {
                $colNum++;
                $cellRef = self::colLetter($colNum) . $rowNum;
                if ($val === '' || $val === null) {
                    continue;
                }
                if (is_numeric($val) && $val !== '' && !preg_match('/^0\d/', (string)$val)) {
                    $sheetRowsXml .= '<c r="' . $cellRef . '"><v>' . self::xmlNum($val) . '</v></c>';
                } else {
                    $s = (string)$val;
                    if (!isset($sstIndex[$s])) {
                        $sstIndex[$s] = count($sst);
                        $sst[] = $s;
                    }
                    $idx = $sstIndex[$s];
                    $sheetRowsXml .= '<c r="' . $cellRef . '" t="s"><v>' . $idx . '</v></c>';
                }
            }
            $sheetRowsXml .= '</row>';
        }

        $sharedXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($sst) . '" uniqueCount="' . count($sst) . '">';
        foreach ($sst as $s) {
            $sharedXml .= '<si><t xml:space="preserve">' . self::xmlEsc($s) . '</t></si>';
        }
        $sharedXml .= '</sst>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<sheetData>' . $sheetRowsXml . '</sheetData></worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" ' .
            'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
            '<sheets><sheet name="Catalog" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' .
            '</Relationships>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' .
            '</Types>';

        @unlink($path);
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE) !== true) {
            throw new \RuntimeException(__('Could not create XLSX'));
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->close();
    }

    private static function colLetter(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $s = chr(65 + $rem) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    private static function xmlEsc(string $s): string
    {
        return str_replace(["&","<",">","\r"], ["&amp;","&lt;","&gt;",""], $s);
    }
    private static function xmlNum($v): string
    {
        return (string)(float)$v;
    }

    private static function money($v): string
    {
        return number_format((float)$v, 2, '.', '');
    }
}
