<?php
declare(strict_types=1);

namespace App;

final class ExcelCatalogService
{
    private array $editable = [
        'name','article','supplier_article','manufacturer','vendor','ean13','upc','available','active',
        'price','wholesale_price','old_price','discount_percent','currency','balance','quantity',
        'short_description','description','tags','meta_title','meta_keywords','meta_description','slug'
    ];

    public function import(string $path): array
    {
        $rows = $this->readXlsx($path);
        if (count($rows) < 2) return ['updated' => 0, 'skipped' => 0];
        $header = array_map(fn($v) => trim(mb_strtolower((string)$v, 'UTF-8')), array_shift($rows));
        $updated = 0; $skipped = 0;
        foreach ($rows as $row) {
            $data = [];
            foreach ($header as $i => $col) {
                if ($col !== '') $data[$col] = $row[$i] ?? '';
            }
            $product = $this->findProduct($data);
            if (!$product) { $skipped++; continue; }
            $fields = [];
            foreach ($this->editable as $f) {
                if (!array_key_exists($f, $data)) continue;
                $v = trim((string)$data[$f]);
                if (in_array($f, ['price','wholesale_price','old_price','discount_percent'], true)) {
                    $v = str_replace(',', '.', $v); $fields[$f] = $v !== '' && is_numeric($v) ? (float)$v : null;
                } elseif ($f === 'quantity') {
                    $fields[$f] = $v !== '' && is_numeric($v) ? (int)$v : 0;
                } elseif (in_array($f, ['available','active'], true)) {
                    $fields[$f] = in_array(mb_strtolower($v), ['1','true','yes','да','так','в наличии'], true) ? 1 : 0;
                } else {
                    $fields[$f] = $v === '' ? null : $v;
                }
            }
            if (!$fields) { $skipped++; continue; }
            $fields['is_edited'] = 1;
            DB::update('products', $fields, 'id = :id', ['id' => (int)$product['id']]);
            AuditLogger::log('excel_import_update', 'product', (int)$product['id'], ['fields' => array_keys($fields)]);
            WebhookService::dispatch('product.updated', ['product_id' => (int)$product['id'], 'source' => 'excel']);
            $updated++;
        }
        return ['updated' => $updated, 'skipped' => $skipped];
    }

    private function findProduct(array $data): ?array
    {
        foreach (['id','external_id','ean13','article','supplier_article'] as $key) {
            $v = trim((string)($data[$key] ?? ''));
            if ($v === '') continue;
            $where = $key === 'id' ? 'id = :v' : "$key = :v";
            $row = DB::fetch("SELECT id FROM products WHERE $where AND is_deleted = 0 LIMIT 1", ['v' => $v]);
            if ($row) return $row;
        }
        return null;
    }

    private function readXlsx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('Cannot open XLSX');
        $strings = [];
        $sst = $zip->getFromName('xl/sharedStrings.xml');
        if ($sst !== false) {
            $xml = simplexml_load_string($sst);
            if ($xml) foreach ($xml->si as $si) $strings[] = (string)($si->t ?? $si->r->t ?? '');
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) throw new \RuntimeException('sheet1.xml not found');
        $xml = simplexml_load_string($sheet);
        if (!$xml) throw new \RuntimeException('Invalid sheet XML');
        $rows = [];
        foreach ($xml->sheetData->row as $row) {
            $vals = [];
            foreach ($row->c as $c) {
                $ref = (string)$c['r'];
                $idx = $this->colIndex($ref);
                $type = (string)$c['t'];
                $v = (string)$c->v;
                $vals[$idx] = $type === 's' ? ($strings[(int)$v] ?? '') : $v;
            }
            if ($vals) {
                ksort($vals);
                $max = max(array_keys($vals));
                $out = [];
                for ($i=0; $i<=$max; $i++) $out[] = $vals[$i] ?? '';
                $rows[] = $out;
            }
        }
        return $rows;
    }

    private function colIndex(string $ref): int
    {
        preg_match('/^[A-Z]+/', strtoupper($ref), $m);
        $letters = $m[0] ?? 'A'; $n = 0;
        for ($i=0; $i<strlen($letters); $i++) $n = $n * 26 + (ord($letters[$i]) - 64);
        return $n - 1;
    }
}
