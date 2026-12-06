<?php
declare(strict_types=1);

namespace App;

final class WebhookService
{
    private const MAX_ATTEMPTS = 8;
    private const RETRY_MINUTES = [1, 5, 15, 60, 240, 720, 1440, 1440];
    private const RESPONSE_LIMIT = 65536;
    private static ?array $activeHooksCache = null;
    private static int $activeHooksLoadedAt = 0;

    public static function resetActiveHooksCache(): void
    {
        self::$activeHooksCache = null;
        self::$activeHooksLoadedAt = 0;
    }

    /** Persist each matching event before attempting delivery so a process exit cannot lose it. */
    public static function dispatch(string $event, array $payload): void
    {
        try {
            // Product imports can dispatch thousands of events. Refresh this tiny
            // configuration list occasionally instead of querying it for every event.
            if (self::$activeHooksCache === null || time() - self::$activeHooksLoadedAt >= 30) {
                self::$activeHooksCache = DB::fetchAll('SELECT * FROM webhooks WHERE is_active = 1');
                self::$activeHooksLoadedAt = time();
            }
            $hooks = self::$activeHooksCache;
            foreach ($hooks as $hook) {
                try {
                    $events = array_filter(array_map('trim', explode(',', (string)$hook['events'])));
                    if (!in_array($event, $events, true) && !in_array('*', $events, true)) continue;
                    $deliveryId = 'whk_' . bin2hex(random_bytes(16));
                    $body = json_encode([
                        'event'=>$event,
                        'payload'=>$payload,
                        'sent_at'=>date(DATE_ATOM),
                        'delivery_id'=>$deliveryId,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                    if (!is_string($body)) continue;
                    $id = (int)DB::insert('webhook_deliveries', [
                        'webhook_id'=>(int)$hook['id'],
                        'event'=>$event,
                        'delivery_id'=>$deliveryId,
                        'payload'=>$body,
                        'ok'=>0,
                        'attempts'=>0,
                    ]);
                    // Import transactions must commit before the receiver can fetch their products.
                    if (!DB::pdo()->inTransaction()) self::deliver($id);
                } catch (\Throwable $e) { }
            }
        } catch (\Throwable $e) { }
    }

    /** Attempt due deliveries; concurrent workers safely claim individual rows. */
    public static function retryPending(int $limit = 100): int
    {
        $limit = min(500, max(1, $limit));
        $rows = DB::fetchAll(
            "SELECT id FROM webhook_deliveries
              WHERE ok=0 AND payload IS NOT NULL AND attempts < :max_attempts
                AND (next_retry_at IS NULL OR next_retry_at <= NOW())
                AND (locked_until IS NULL OR locked_until < NOW())
              ORDER BY id ASC LIMIT $limit",
            ['max_attempts'=>self::MAX_ATTEMPTS]
        );
        $processed = 0;
        foreach ($rows as $row) {
            try { if (self::deliver((int)$row['id'])) $processed++; }
            catch (\Throwable $e) { }
        }
        return $processed;
    }

    private static function deliver(int $id): bool
    {
        $claimed = DB::q(
            "UPDATE webhook_deliveries
                SET locked_until=DATE_ADD(NOW(), INTERVAL 90 SECOND), attempts=attempts+1
              WHERE id=:id AND ok=0 AND payload IS NOT NULL AND attempts < :max_attempts
                AND (next_retry_at IS NULL OR next_retry_at <= NOW())
                AND (locked_until IS NULL OR locked_until < NOW())",
            ['id'=>$id,'max_attempts'=>self::MAX_ATTEMPTS]
        )->rowCount();
        if ($claimed !== 1) return false;

        $row = DB::fetch(
            'SELECT d.*,w.url,w.secret,w.is_active FROM webhook_deliveries d LEFT JOIN webhooks w ON w.id=d.webhook_id WHERE d.id=:id',
            ['id'=>$id]
        );
        if (!$row) return false;
        if (empty($row['is_active']) || empty($row['url'])) {
            DB::q('UPDATE webhook_deliveries SET attempts=:max_attempts,locked_until=NULL,next_retry_at=NULL,error=:error WHERE id=:id',
                ['max_attempts'=>self::MAX_ATTEMPTS,'error'=>'Webhook is inactive or unavailable','id'=>$id]);
            return true;
        }

        $result = self::post($row);
        $attempts = (int)$row['attempts'];
        if ($result['ok']) {
            DB::q('UPDATE webhook_deliveries SET status_code=:code,ok=1,error=NULL,response_snippet=:snippet,next_retry_at=NULL,locked_until=NULL WHERE id=:id',
                ['code'=>$result['code'],'snippet'=>$result['snippet'],'id'=>$id]);
            return true;
        }

        $error = mb_substr((string)$result['error'], 0, 5000);
        if ($attempts >= self::MAX_ATTEMPTS) $error = 'Gave up after ' . self::MAX_ATTEMPTS . ' attempts: ' . $error;
        $minutes = self::RETRY_MINUTES[min(max(0,$attempts-1), count(self::RETRY_MINUTES)-1)];
        if ($result['retry_after'] > 0) $minutes = max($minutes, (int)ceil(min(86400,$result['retry_after'])/60));
        $retrySql = $attempts >= self::MAX_ATTEMPTS ? 'NULL' : 'DATE_ADD(NOW(), INTERVAL ' . (int)$minutes . ' MINUTE)';
        DB::q('UPDATE webhook_deliveries SET status_code=:code,ok=0,error=:error,response_snippet=:snippet,next_retry_at=' . $retrySql . ',locked_until=NULL WHERE id=:id',
            ['code'=>$result['code'],'error'=>$error,'snippet'=>$result['snippet'],'id'=>$id]);
        return true;
    }

    /** @return array{ok:bool,code:?int,error:?string,snippet:?string,retry_after:int} */
    private static function post(array $row): array
    {
        $deliveryId = (string)$row['delivery_id'];
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'User-Agent: SKAY-Catalog-Webhook/2.0',
            'X-SKAY-Event: ' . (string)$row['event'],
            'X-SKAY-Delivery: ' . $deliveryId,
            'Idempotency-Key: ' . $deliveryId,
        ];
        if (!empty($row['secret'])) $headers[] = 'X-SKAY-Signature: sha256=' . hash_hmac('sha256',(string)$row['payload'],(string)$row['secret']);
        $ctx = stream_context_create(['http'=>[
            'method'=>'POST',
            'timeout'=>5,
            'ignore_errors'=>true,
            'follow_location'=>0,
            'max_redirects'=>0,
            'header'=>implode("\r\n",$headers),
            'content'=>(string)$row['payload'],
        ],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $stream = @fopen((string)$row['url'],'rb',false,$ctx);
        if ($stream === false) return ['ok'=>false,'code'=>null,'error'=>'Could not connect to webhook','snippet'=>null,'retry_after'=>0];
        $meta = stream_get_meta_data($stream);
        $headersOut = is_array($meta['wrapper_data']??null) ? $meta['wrapper_data'] : [];
        $code = null; $retryAfter=0;
        foreach ($headersOut as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/i',(string)$header,$m)) { $code=(int)$m[1]; $retryAfter=0; }
            if (stripos((string)$header,'retry-after:')===0) {
                $value=trim(substr((string)$header,12));
                $retryAfter=max(0,ctype_digit($value)?(int)$value:(strtotime($value)!==false?strtotime($value)-time():0));
            }
        }
        $body='';
        while (!feof($stream) && strlen($body)<self::RESPONSE_LIMIT) {
            $chunk=fread($stream,min(8192,self::RESPONSE_LIMIT-strlen($body)));
            if($chunk===false||$chunk==='') break;
            $body.=$chunk;
        }
        $timedOut=!empty(stream_get_meta_data($stream)['timed_out']);
        fclose($stream);
        $snippet=trim(preg_replace('/\s+/u',' ',$body)??'');
        $snippet=$snippet===''?null:mb_substr($snippet,0,500);
        $ok=$code!==null&&$code>=200&&$code<300;
        $error=$ok?null:($code===null?($timedOut?'Webhook response timed out':'No HTTP response'):'HTTP '.$code);
        return ['ok'=>$ok,'code'=>$code,'error'=>$error,'snippet'=>$snippet,'retry_after'=>$retryAfter];
    }
}
