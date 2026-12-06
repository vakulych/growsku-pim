<?php
declare(strict_types=1);

namespace App;

/** Reads the common supplier feed formats and normalizes them to XmlImporter rows. */
final class SupplierFeedImporter
{
    /** Parsed payload consumed by the review screen and the persistence adapter. */
    public array $result = ['format' => '', 'categories' => [], 'products' => []];
    private array $customHeaders = [];
    private const ALIASES = [
        'id' => ['id','externalid','supplierid','код','кодтовара','идентификатор','артикулпоставщика','vendorcode'],
        'name' => ['name','title','productname','название','названиетовара','наименование','товар','найменування','назватовару'],
        'price' => ['price','priceuah','currentprice','цена','ценаопт','ціна','цінагрн','вартість'],
        'old_price' => ['oldprice','old_price','rrp','priceold','стараяцена','стараціна','ррц'],
        'available' => ['available','availability','in_stock','instock','наличие','вналичии','наявність','євнаявності'],
        'balance' => ['balance','quantity','qty','stock','stockquantity','остаток','количество','залишок','кількість'],
        'category' => ['category','categoryname','categoryid','категория','категорія','группа'],
        'article' => ['article','sku','артикул','кодпроизводителя'],
        'vendor' => ['vendor','brand','manufacturer','производитель','бренд','виробник'],
        'description' => ['description','описание','опис','описание товара'],
        'url' => ['url','link','producturl','ссылка','посилання'],
        'image' => ['image','picture','imageurl','фото','изображение','зображення'],
        'images' => ['images','pictures','gallery','фотографии','галерея','зображеннясписок'],
        'currency' => ['currency','currencyid','валюта'],
        'discount' => ['discount','discountpercent','скидка','знижка'],
        'price_rrc_UAH' => ['pricerrcuah','rrcuah','ррцгрн'],
    ];

    public function parseFile(string $path, array $mapping = [], ?callable $progress = null): array
    {
        $this->customHeaders = [];
        foreach ($mapping as $field => $header) {
            $field = (string)$field; $header = trim((string)$header);
            if (isset(self::ALIASES[$field]) && $header !== '') $this->customHeaders[$this->normalizeHeader($header)] = $field;
        }
        $in = @fopen($path, 'rb');
        if (!$in) throw new \RuntimeException(__('Could not open supplier feed'));
        $sample = fread($in, 4096) ?: '';
        fclose($in);
        $sample = preg_replace('/^\xEF\xBB\xBF/', '', $sample) ?? $sample;
        $first = ltrim($sample);
        if (str_starts_with($first, '<')) $this->result = (new XmlImporter())->parseFile($path, $progress);
        elseif (str_starts_with($sample, "PK")) $this->result = $this->parseXlsx($path, $progress);
        elseif (str_starts_with($first, '{') || str_starts_with($first, '[')) $this->result = $this->parseJson($path, $progress);
        else $this->result = $this->parseCsv($path, $sample, $progress);
        return $this->result;
    }

    /** Persist the normalized payload through the existing XML/catalog writer. */
    public function persist(int $supplierId, ?callable $progress = null): array
    {
        if (empty($this->result['products']) || !is_array($this->result['products'])) {
            throw new \RuntimeException(__('Import has no products'));
        }
        $writer = new XmlImporter();
        $writer->result = $this->result;
        return $writer->persist($supplierId, $progress);
    }

    public function headers(string $path): array
    {
        $in=@fopen($path,'rb');
        if(!$in) return [];
        $sample=fread($in,4096)?:''; fclose($in);
        $first=ltrim(preg_replace('/^\xEF\xBB\xBF/','',$sample)??$sample);
        if(str_starts_with($first,'<')) return [];
        if(str_starts_with($sample,"PK")) {
            try { $rows=$this->xlsxRows($path,1); } catch(\Throwable) { return []; }
            return $rows?array_slice(array_values(array_unique(array_filter(array_map(static fn($v)=>trim((string)$v),$rows[0]),static fn($v)=>$v!==''))),0,100):[];
        }
        if(str_starts_with($first,'{')||str_starts_with($first,'[')) {
            if((@filesize($path)?:0)>16*1024*1024) return [];
            $data=json_decode((string)@file_get_contents($path),true);
            $rows=is_array($data)?$this->findRows($data):[];
            return $rows&&is_array($rows[0]??null)?array_slice(array_map('strval',array_keys($rows[0])),0,100):[];
        }
        $line=(preg_split('/\r\n|\n|\r/',$sample)[0]??'');
        $delimiter=','; $best=0;
        foreach(["\t",';',',','|'] as $candidate) {
            $count=count(str_getcsv($line,$candidate));
            if($count>$best) { $best=$count; $delimiter=$candidate; }
        }
        $fh=@fopen($path,'rb'); if(!$fh) return [];
        $header=fgetcsv($fh,0,$delimiter); fclose($fh);
        if(!$header) return [];
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0])??(string)$header[0];
        return array_slice(array_values(array_unique(array_filter(array_map(static fn($v)=>trim((string)$v),$header),static fn($v)=>$v!==''))),0,100);
    }

    private function parseJson(string $path, ?callable $progress = null): array
    {
        $json = file_get_contents($path);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) throw new \RuntimeException(__('Invalid JSON supplier feed'));
        $rows = $this->findRows($data);
        if (!$rows) throw new \RuntimeException(__('No products in supplier feed'));
        return $this->normalize($rows, 'JSON', $progress);
    }

    private function parseXlsx(string $path, ?callable $progress = null): array
    {
        $rows=$this->xlsxRows($path);
        if(count($rows)<2) throw new \RuntimeException(__('No products in supplier feed'));
        $header=array_map(static fn($v)=>trim((string)$v),array_shift($rows));
        $records=[];
        foreach($rows as $row) {
            $record=[];
            foreach($header as $i=>$key) if($key!=='') $record[$key]=$row[$i]??'';
            $records[]=$record;
        }
        return $this->normalize($records,'XLSX',$progress);
    }

    /** Read the first worksheet while enforcing a bound on expanded ZIP size. */
    private function xlsxRows(string $path, int $rowLimit=0): array
    {
        if(!class_exists(\ZipArchive::class)) throw new \RuntimeException(__('XLSX support unavailable'));
        $zip=new \ZipArchive();
        if($zip->open($path)!==true) throw new \RuntimeException(__('Invalid XLSX supplier feed'));
        $expanded=0;
        for($i=0;$i<$zip->numFiles;$i++) {
            $stat=$zip->statIndex($i);
            $expanded+=(int)($stat['size']??0);
            if($expanded>33554432) { $zip->close(); throw new \RuntimeException(__('XLSX expanded size limit exceeded')); }
        }
        $strings=[];
        $shared=$zip->getFromName('xl/sharedStrings.xml');
        if(is_string($shared)) {
            $dom=new \DOMDocument();
            if(!$dom->loadXML($shared,LIBXML_NONET)) { $zip->close(); throw new \RuntimeException(__('Invalid XLSX supplier feed')); }
            $xp=new \DOMXPath($dom);
            foreach($xp->query('//*[local-name()="si"]') as $si) {
                $parts=[];
                foreach($xp->query('.//*[local-name()="t"]',$si) as $text) $parts[]=$text->textContent;
                $strings[]=implode('',$parts);
            }
        }
        $sheetPath='xl/worksheets/sheet1.xml';
        $workbook=$zip->getFromName('xl/workbook.xml');
        $rels=$zip->getFromName('xl/_rels/workbook.xml.rels');
        if(is_string($workbook)&&is_string($rels)) {
            $workbookDom=new \DOMDocument(); $relsDom=new \DOMDocument();
            if($workbookDom->loadXML($workbook,LIBXML_NONET)&&$relsDom->loadXML($rels,LIBXML_NONET)) {
                $workbookXp=new \DOMXPath($workbookDom); $relsXp=new \DOMXPath($relsDom);
                $firstSheet=$workbookXp->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);
                $relationshipId=$firstSheet?$firstSheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id'):'';
                foreach($relsXp->query('//*[local-name()="Relationship"]') as $relationship) {
                    if($relationship->getAttribute('Id')!==$relationshipId) continue;
                    $target=ltrim($relationship->getAttribute('Target'),'/');
                    if(!str_starts_with($target,'xl/')) $target='xl/'.$target;
                    if(!str_contains($target,'../')) $sheetPath=$target;
                    break;
                }
            }
        }
        $sheet=$zip->getFromName($sheetPath);
        $zip->close();
        if(!is_string($sheet)) throw new \RuntimeException(__('Invalid XLSX supplier feed'));
        $dom=new \DOMDocument();
        if(!$dom->loadXML($sheet,LIBXML_NONET)) throw new \RuntimeException(__('Invalid XLSX supplier feed'));
        $xp=new \DOMXPath($dom); $rows=[];
        foreach($xp->query('//*[local-name()="sheetData"]/*[local-name()="row"]') as $rowNode) {
            $values=[]; $max=-1;
            foreach($xp->query('./*[local-name()="c"]',$rowNode) as $cell) {
                $ref=(string)$cell->getAttribute('r');
                if(!preg_match('/^([A-Z]+)/i',$ref,$m)) continue;
                $column=$this->xlsxColumnIndex(strtoupper($m[1]));
                if($column>299) throw new \RuntimeException(__('XLSX has too many columns'));
                $type=$cell->getAttribute('t');
                $value='';
                if($type==='inlineStr') {
                    foreach($xp->query('.//*[local-name()="t"]',$cell) as $text) $value.=$text->textContent;
                } else {
                    $v=$xp->query('./*[local-name()="v"]',$cell)->item(0);
                    $value=$v?$v->textContent:'';
                    if($type==='s') $value=$strings[(int)$value]??'';
                    elseif($type==='b') $value=$value==='1'?'1':'0';
                }
                $values[$column]=$value; $max=max($max,$column);
            }
            if($max>=0) {
                $row=[]; for($i=0;$i<=$max;$i++) $row[]=$values[$i]??'';
                $rows[]=$row;
                if($rowLimit>0&&count($rows)>=$rowLimit) break;
            }
        }
        return $rows;
    }

    private function xlsxColumnIndex(string $letters): int
    {
        $number=0;
        for($i=0;$i<strlen($letters);$i++) $number=$number*26+(ord($letters[$i])-64);
        return $number-1;
    }

    private function findRows(array $data): array
    {
        foreach (['products','items','offers','товары','продукты'] as $key) {
            if (isset($data[$key]) && is_array($data[$key]) && array_is_list($data[$key])) return $data[$key];
        }
        if (isset($data['data']) && is_array($data['data'])) {
            $nested = $this->findRows($data['data']);
            if ($nested) return $nested;
        }
        return array_is_list($data) ? $data : [];
    }

    private function parseCsv(string $path, string $sample, ?callable $progress = null): array
    {
        $lines = preg_split('/\r\n|\n|\r/', $sample) ?: [];
        $headerLine = (string)($lines[0] ?? '');
        $delimiters = ["\t", ';', ',', '|'];
        $delimiter = ','; $best = 0;
        foreach ($delimiters as $candidate) {
            $count = count(str_getcsv($headerLine, $candidate));
            if ($count > $best) { $best = $count; $delimiter = $candidate; }
        }
        $fh = fopen($path, 'rb');
        if (!$fh) throw new \RuntimeException(__('Could not open supplier feed'));
        $header = fgetcsv($fh, 0, $delimiter);
        if (!$header) { fclose($fh); throw new \RuntimeException(__('Supplier feed has no header')); }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]) ?? (string)$header[0];
        $rows = (static function () use ($fh, $header, $delimiter): \Generator {
            try {
                while (($cells = fgetcsv($fh, 0, $delimiter)) !== false) {
                    if (count($cells) === 1 && trim((string)$cells[0]) === '') continue;
                    $row = [];
                    foreach ($header as $i => $key) if (trim((string)$key) !== '') $row[(string)$key] = $cells[$i] ?? '';
                    yield $row;
                }
            } finally { fclose($fh); }
        })();
        return $this->normalize($rows, 'CSV', $progress);
    }

    private function normalize(iterable $rows, string $format, ?callable $progress = null): array
    {
        $products = []; $categories = []; $seenCategories = [];
        $done = 0;
        $total = is_countable($rows) ? count($rows) : 0;
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $values = [];
            foreach ($row as $key => $value) {
                $canonical = $this->canonical((string)$key);
                if ($canonical !== null && !array_key_exists($canonical, $values)) {
                    if (is_bool($value)) $values[$canonical] = $value ? '1' : '0';
                    elseif ($canonical === 'images' && is_array($value)) $values[$canonical] = implode('|', array_filter(array_map(static fn($item) => is_scalar($item) ? trim((string)$item) : '', $value)));
                    else $values[$canonical] = is_scalar($value) ? trim((string)$value) : '';
                }
            }
            $article = trim((string)($values['article'] ?? ''));
            $id = trim((string)($values['id'] ?? '')) ?: $article;
            $name = trim((string)($values['name'] ?? ''));
            if ($id === '' && $name === '') continue;
            if ($id === '' || $name === '') throw new \RuntimeException(__('Import has invalid product rows'));
            $quantity = (string)($values['balance'] ?? '');
            $available = $this->boolValue($values['available'] ?? null, $quantity);
            $rawPrice=DecimalValue::normalize($values['price']??null);
            $rawOldPrice=DecimalValue::normalize($values['old_price']??null);
            $rawDiscount=DecimalValue::normalize(str_replace('%','',(string)($values['discount']??'')),99999.999);
            $rawRrc=DecimalValue::normalize($values['price_rrc_UAH']??null);
            $category = trim((string)($values['category'] ?? ''));
            if ($category !== '') {
                $categoryId = $category;
                if (!isset($seenCategories[$categoryId])) {
                    $seenCategories[$categoryId] = true;
                    $categories[] = ['id'=>$categoryId,'parentID'=>'0','name'=>$category];
                }
            } else $categoryId = '';
            $images = preg_split('/\s*[|;]\s*/u', (string)($values['images'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $image = trim((string)($values['image'] ?? ''));
            if ($image !== '' && !in_array($image, $images, true)) array_unshift($images, $image);
            $products[] = [
                'id'=>$id,'name'=>$name,'available'=>$available,
                'description'=>(string)($values['description']??''),'categoryId'=>$categoryId,
                'url'=>(string)($values['url']??''),'article'=>$article,
                'image'=>$images[0]??'','video'=>'','balance'=>$quantity,
                'price'=>$rawPrice??'',
                'old_price'=>$rawOldPrice??'',
                'discount'=>$rawDiscount??'',
                'price_rrc_UAH'=>$rawRrc,
                'currency'=>(string)($values['currency']??'UAH'),'vendor'=>(string)($values['vendor']??''),
                '_price_present'=>$rawPrice!==null,
                '_old_price_present'=>$rawOldPrice!==null,
                '_discount_present'=>$rawDiscount!==null,
                '_rrc_present'=>$rawRrc!==null,
                '_currency_present'=>isset($values['currency'])&&trim((string)$values['currency'])!=='',
                '_stock_present'=>$this->availabilityValue($values['available']??null)!==null||trim($quantity)!=='',
                '_image_present'=>!empty($images),
                '_description_present'=>trim((string)($values['description']??''))!=='',
                '_params_present'=>false,
                'images'=>$images,'params'=>[],
            ];
            $done++;
            if ($progress && ($done % 250 === 0 || ($total > 0 && $done === $total))) $progress($done, $total);
        }
        if (!$products) throw new \RuntimeException(__('No products in supplier feed'));
        return ['format'=>$format,'categories'=>$categories,'products'=>$products];
    }

    private function canonical(string $key): ?string
    {
        $normalized = $this->normalizeHeader($key);
        if (isset($this->customHeaders[$normalized])) return $this->customHeaders[$normalized];
        foreach (self::ALIASES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $candidate = $this->normalizeHeader($alias);
                if ($normalized === $candidate) return $canonical;
            }
        }
        return null;
    }

    private function normalizeHeader(string $header): string
    {
        $normalized = mb_strtolower(trim($header), 'UTF-8');
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $normalized) ?? $normalized;
    }

    private function boolValue(?string $value, string $quantity): bool
    {
        $parsed=$this->availabilityValue($value);
        if($parsed!==null) return $parsed;
        if (is_numeric(str_replace(',', '.', $quantity))) return (float)str_replace(',', '.', $quantity) > 0;
        return $quantity !== '' && !preg_match('/нет|немає|відсутн|out of stock/i', $quantity);
    }

    private function availabilityValue(?string $value): ?bool
    {
        if($value===null||trim($value)==='') return null;
        $v=mb_strtolower(trim($value),'UTF-8');
        if(in_array($v,['1','true','yes','да','так','в наличии','есть','available','in stock','in_stock'],true)) return true;
        if(in_array($v,['0','false','no','нет','ні','не','unavailable','out of stock','out_of_stock','нет в наличии','немає'],true)) return false;
        if(is_numeric(str_replace(',','.',$v))) return (float)str_replace(',','.',$v)>0;
        if(preg_match('/нет в наличии|нет на складе|не в наличии|немає|відсутн|out of stock|not in stock|not available|unavailable|sold out/u',$v)) return false;
        if(preg_match('/в наличии|є в наявності|есть|in stock|available/u',$v)) return true;
        return null;
    }
}
