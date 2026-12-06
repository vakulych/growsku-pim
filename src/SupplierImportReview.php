<?php
declare(strict_types=1);

namespace App;

/** Preflight checks and private, durable previews for suspicious supplier imports. */
final class SupplierImportReview
{
    public static function analyze(int $supplierId, array $parsed): array
    {
        $products = $parsed['products'] ?? [];
        if (!is_array($products) || !$products) throw new \RuntimeException(__('Import has no products'));

        $seen = [];
        $missingPrices = 0;
        $stockMismatchCount = 0;
        $stockMismatchSamples = [];
        foreach ($products as $row) {
            $id = trim((string)($row['id'] ?? ''));
            if ($id === '' || trim((string)($row['name'] ?? '')) === '') throw new \RuntimeException(__('Import has invalid product rows'));
            $identity=mb_strtolower($id,'UTF-8');
            if (isset($seen[$identity])) throw new \RuntimeException(__('Import has duplicate product ids'));
            $seen[$identity] = true;
            $price = DecimalValue::normalize($row['price'] ?? null);
            if ($price === null) $missingPrices++;
            $balance = $row['balance'] ?? null;
            if (!empty($row['_stock_present']) && is_scalar($balance) && is_numeric(str_replace(',', '.', trim((string)$balance)))) {
                $quantity = (float)str_replace(',', '.', trim((string)$balance));
                $available = !empty($row['available']);
                if (($available && $quantity <= 0) || (!$available && $quantity > 0)) {
                    $stockMismatchCount++;
                    if (count($stockMismatchSamples) < 12) $stockMismatchSamples[] = [
                        'external_id'=>$id,
                        'name'=>mb_substr((string)$row['name'],0,120),
                        'available'=>$available,
                        'quantity'=>$quantity,
                    ];
                }
            }
        }

        $existingRows=DB::fetchAll('SELECT external_id,name,price FROM products WHERE supplier_id=:s AND is_deleted=0',['s'=>$supplierId]);
        $existingById=[];
        foreach($existingRows as $existing) $existingById[mb_strtolower((string)$existing['external_id'],'UTF-8')]=$existing;
        $existingCount=count($existingById); $matchedCount=0; $missingSamples=[];
        foreach($existingById as $externalId=>$existing) {
            if(isset($seen[$externalId])) $matchedCount++;
            elseif(count($missingSamples)<12) $missingSamples[]=['external_id'=>(string)$existing['external_id'],'name'=>mb_substr((string)$existing['name'],0,120)];
        }
        $oldPrices=[];
        foreach($products as $row) {
            $id=(string)$row['id']; $identity=mb_strtolower($id,'UTF-8');
            if(isset($existingById[$identity])) $oldPrices[$id]=$existingById[$identity]['price'];
        }

        $largeChanges=[]; $largeChangeCount=0;
        foreach($products as $row) {
            $id=(string)$row['id']; $old=$oldPrices[$id]??null;
            $raw=DecimalValue::normalize($row['price']??null);
            if($old===null||$old===''||$raw===null||(float)$old<=0) continue;
            $change=((float)$raw-(float)$old)/(float)$old;
            if(abs($change)>=0.50) {
                $largeChangeCount++;
                if(count($largeChanges)<12) $largeChanges[]=['external_id'=>$id,'name'=>mb_substr((string)$row['name'],0,120),'old'=>(float)$old,'new'=>(float)$raw,'change_percent'=>round($change*100,1)];
            }
        }

        $incomingCount=count($products); $dropped=max(0,$existingCount-$matchedCount);
        $dropPercent=$existingCount>0?round($dropped/$existingCount*100,1):0.0;
        $reasons=[];
        // A new source has no baseline for price, stock, or omissions. Always require
        // an explicit review before its first batch can enter the live catalogue.
        if ($existingCount === 0) $reasons[]='first_import';
        $dropThreshold=$existingCount<=3?1:max(2,(int)ceil($existingCount*0.10));
        if($existingCount>0 && $dropped>=$dropThreshold) $reasons[]='product_drop';
        $priceChangeThreshold=max(1,(int)ceil($existingCount*0.05));
        if($existingCount>0 && $largeChangeCount>=$priceChangeThreshold) $reasons[]='price_changes';
        $missingPriceThreshold=max(1,(int)ceil($incomingCount*0.20));
        if($incomingCount>0 && $missingPrices>=$missingPriceThreshold) $reasons[]='missing_prices';
        $stockMismatchThreshold=max(1,(int)ceil($incomingCount*0.05));
        if($incomingCount>0 && $stockMismatchCount>=$stockMismatchThreshold) $reasons[]='stock_mismatch';

        return [
            'existing_products'=>$existingCount,'incoming_products'=>$incomingCount,'matched_products'=>$matchedCount,
            'new_products'=>max(0,$incomingCount-$matchedCount),'missing_products'=>$dropped,'missing_product_samples'=>$missingSamples,
            'missing_products_percent'=>$dropPercent,'missing_prices'=>$missingPrices,
            'large_price_changes'=>$largeChangeCount,'price_change_samples'=>$largeChanges,
            'stock_mismatches'=>$stockMismatchCount,'stock_mismatch_samples'=>$stockMismatchSamples,
            'requires_review'=>(bool)$reasons,'reasons'=>$reasons,
        ];
    }

    public static function save(string $directory, array $parsed): string
    {
        if (!is_dir($directory) && !mkdir($directory,0775,true) && !is_dir($directory)) throw new \RuntimeException('Cannot create preview directory');
        $name='review_'.date('Ymd_His').'_'.bin2hex(random_bytes(8)).'.json';
        $path=rtrim($directory,'/').'/'.$name;
        $json=json_encode($parsed,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
        if($json===false || file_put_contents($path,$json,LOCK_EX)===false) throw new \RuntimeException('Cannot save import preview');
        @chmod($path,0600);
        return $name;
    }

    public static function load(string $directory, string $name): array
    {
        if(!preg_match('/^review_[0-9]{8}_[0-9]{6}_[a-f0-9]{16}\.json$/',$name)) throw new \RuntimeException('Invalid import preview');
        $path=rtrim($directory,'/').'/'.$name;
        if(!is_file($path)) throw new \RuntimeException('Import preview has expired');
        $parsed=json_decode((string)file_get_contents($path),true);
        if(!is_array($parsed)||!is_array($parsed['products']??null)||!$parsed['products']) throw new \RuntimeException('Import preview is invalid');
        return $parsed;
    }

    public static function remove(string $directory, ?string $name): void
    {
        if($name && preg_match('/^review_[0-9]{8}_[0-9]{6}_[a-f0-9]{16}\.json$/',$name)) {
            $path=rtrim($directory,'/').'/'.$name;
            if(is_file($path)) @unlink($path);
        }
    }
}
