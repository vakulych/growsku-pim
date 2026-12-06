<?php
declare(strict_types=1);

namespace App;

/**
 * Push of product cards to an external "engine" (your site / CRM / marketplace connector) over HTTP.
 *
 * What the engine receives (see buildDocument() for the exact field list):
 *   product.created  - the full product card (first time this product is sent to this destination, or after a reset)
 *   product.updated  - only what changed since the last successful delivery: "changes": {"price.current": {"old":..,"new":..}}
 *                      (destination option "full" additionally attaches the whole card)
 *   product.removed  - the product left the scope of this destination (deleted / merged / out of stock when
 *                      "only in stock" is on / supplier filter no longer matches)
 *   ping             - connection test
 *
 * Reliability rules:
 *   - the card sent to the engine contains NO internal bookkeeping (export counters, updated_at ...), so an
 *     unchanged product is never re-sent;
 *   - a destination is processed by one worker at a time (named DB lock) - cron overlap and the "Send now"
 *     button can't produce duplicates;
 *   - the whole catalogue is scanned on every run, only products that really changed cost an HTTP request;
 *     "max_per_run" and a time budget cap the number of requests, the rest is picked up by the next run;
 *   - failures are retried with a per-product exponential backoff, a rejected card (HTTP 4xx) doesn't block the others;
 *     8 endpoint-level failures in a row abort the run (dead engine / wrong token);
 *   - every request carries Idempotency-Key (= stable delivery id) and, if a secret is set, an HMAC signature.
 */
final class ApiExportService
{
    public const PAYLOAD_VERSION = 2;
    public const EVENT_CREATED = 'product.created';
    public const EVENT_UPDATED = 'product.updated';
    public const EVENT_REMOVED = 'product.removed';
    public const EVENT_PING    = 'ping';

    private const ABORT_AFTER_FAILURES = 8;
    private const LOG_KEEP_DAYS = 30;
    private const CHUNK = 200;
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;

    /** @var array<int,array<string,array{name:string,parent:string}>> */
    private static array $categoryCache = [];
    /** @var array<string,array|null> */
    private static array $categoryMappingCache = [];

    /* =====================================================================
     *  1. THE DOCUMENT (the contract between this app and the engine)
     * ===================================================================== */

    /**
     * @param array<int,array{url:string}>               $images
     * @param array<int,array{name:string,value:string}> $params
     * @param array<int,array<string,mixed>>             $translations rows of product_translations
     * @param string[]                                   $categoryPath names from root to leaf
     */
    public static function buildDocument(array $p, array $images, array $params, array $translations, ?array $supplier, array $categoryPath, bool $includeWholesale = false): array
    {
        $str  = static fn($v) => ($v === null || $v === '') ? null : (string)$v;
        $num  = static fn($v) => ($v === null || $v === '') ? null : round((float)$v, 2);
        $num3 = static fn($v) => ($v === null || $v === '') ? null : round((float)$v, 3);
        $date = static fn($v) => ($v === null || $v === '' || str_starts_with((string)$v, '0000')) ? null : (string)$v;

        $imageUrls = array_values(array_filter(array_map(static fn($i) => trim((string)$i['url']), $images), static fn($u) => $u !== ''));
        $cover = $str($p['image'] ?? null) ?? ($imageUrls[0] ?? null);

        $tags = [];
        foreach (preg_split('/\s*,\s*/u', (string)($p['tags'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
            $t = trim($t);
            if ($t !== '' && !in_array($t, $tags, true)) $tags[] = $t;
        }

        $price = [
            'current'  => $num($p['price'] ?? null),
            'old'      => $num($p['old_price'] ?? null),
            'currency' => $str($p['currency'] ?? null),
            'rrc'      => $num($p['price_rrc_uah'] ?? null),
            'discount' => [
                'amount'  => $num($p['discount_amount'] ?? null),
                'percent' => $num($p['discount_percent'] ?? null),
                'from'    => $date($p['discount_from'] ?? null),
                'to'      => $date($p['discount_to'] ?? null),
            ],
            'ecotax'   => $num($p['ecotax'] ?? null),
        ];
        if ($includeWholesale) $price['wholesale'] = $num($p['wholesale_price'] ?? null);

        $translated = [];
        foreach ($translations as $t) {
            $row = ['lang' => (string)$t['lang'], 'name' => $str($t['name'] ?? null), 'short' => $str($t['short_description'] ?? null), 'full' => $str($t['description'] ?? null)];
            if ($row['name'] !== null || $row['short'] !== null || $row['full'] !== null) $translated[] = $row;
        }
        usort($translated, static fn($a, $b) => strcmp($a['lang'], $b['lang']));

        $attributes = [];
        foreach ($params as $x) {
            $name = trim((string)$x['name']);
            if ($name !== '') $attributes[] = ['name' => $name, 'value' => (string)$x['value']];
        }

        return [
            'id'           => (int)$p['id'],
            'external_id'  => (string)$p['external_id'],
            'sku'          => $str($p['article'] ?? null),
            'preferred_offer' => empty($p['preferred_offer_id']) ? null : ['product_id'=>(int)$p['preferred_offer_id'],'supplier_id'=>isset($p['preferred_supplier_id'])?(int)$p['preferred_supplier_id']:null],
            'supplier_sku' => $str($p['supplier_article'] ?? null),
            'ean13'        => $str($p['ean13'] ?? null),
            'upc'          => $str($p['upc'] ?? null),
            'name'         => (string)$p['name'],
            'slug'         => $str($p['slug'] ?? null),
            'url'          => $str($p['url'] ?? null),
            'brand'        => $str($p['vendor'] ?? null),
            'manufacturer' => $str($p['manufacturer'] ?? null),
            'category'     => [
                'id'   => $str($p['category_external_id'] ?? null),
                'name' => $categoryPath ? end($categoryPath) : null,
                'path' => array_values($categoryPath),
            ],
            'description'  => ['short' => $str($p['short_description'] ?? null), 'full' => $str($p['description'] ?? null)],
            'tags'         => $tags,
            'price'        => $price,
            'stock'        => [
                'available'          => (bool)($p['available'] ?? 0),
                'quantity'           => (int)($p['quantity'] ?? 0),
                'min_quantity'       => (int)($p['min_quantity'] ?? 1),
                'balance'            => $str($p['balance'] ?? null),
                'warehouse'          => $str($p['warehouse'] ?? null),
                'orderable'          => (bool)($p['available_for_order'] ?? 1),
                'available_date'     => $date($p['available_date'] ?? null),
                'label_in_stock'     => $str($p['available_now_text'] ?? null),
                'label_out_of_stock' => $str($p['available_later_text'] ?? null),
            ],
            'dimensions'   => [
                'width'  => $num3($p['width'] ?? null),
                'height' => $num3($p['height'] ?? null),
                'depth'  => $num3($p['depth'] ?? null),
                'weight' => $num3($p['weight'] ?? null),
            ],
            'seo'          => [
                'title'       => $str($p['meta_title'] ?? null),
                'description' => $str($p['meta_description'] ?? null),
                'keywords'    => $str($p['meta_keywords'] ?? null),
            ],
            'media'        => ['cover' => $cover, 'images' => $imageUrls, 'video' => $str($p['video'] ?? null)],
            'attributes'   => $attributes,
            'flags'        => [
                'active'      => (bool)($p['active'] ?? 1),
                'visibility'  => (string)($p['visibility'] ?? 'both'),
                'condition'   => (string)($p['condition'] ?? 'new'),
                'online_only' => (bool)($p['online_only'] ?? 0),
                'on_sale'     => (bool)($p['on_sale'] ?? 0),
            ],
            'supplier'     => ['id' => (int)$p['supplier_id'], 'name' => $supplier['name'] ?? null],
            'translations' => $translated,
        ];
    }

    /** Stable key the engine uses to find "its" record. */
    public static function keyOf(array $p): array
    {
        return [
            'id'          => (int)$p['id'],
            'external_id' => (string)$p['external_id'],
            'sku'         => ($p['article'] ?? '') !== '' ? (string)$p['article'] : null,
            'ean13'       => ($p['ean13'] ?? '') !== '' ? (string)$p['ean13'] : null,
            'supplier_id' => (int)$p['supplier_id'],
        ];
    }

    public static function hashDocument(array $doc): string
    {
        return hash('sha256', json_encode($doc, self::JSON_FLAGS));
    }

    /** "price.discount.percent" => value. Objects are flattened, lists stay whole. */
    public static function flatten(array $doc, string $prefix = ''): array
    {
        $out = [];
        foreach ($doc as $k => $v) {
            $path = $prefix === '' ? (string)$k : $prefix . '.' . $k;
            if (is_array($v) && $v !== [] && !array_is_list($v)) $out += self::flatten($v, $path);
            else $out[$path] = $v;
        }
        return $out;
    }

    /** @return array<string,array{old:mixed,new:mixed}> */
    public static function diff(array $old, array $new): array
    {
        $a = self::flatten($old);
        $b = self::flatten($new);
        $changes = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $path) {
            $ov = $a[$path] ?? null;
            $nv = $b[$path] ?? null;
            if (json_encode($ov, self::JSON_FLAGS) !== json_encode($nv, self::JSON_FLAGS)) $changes[$path] = ['old' => $ov, 'new' => $nv];
        }
        return $changes;
    }

    /* =====================================================================
     *  2. ENVELOPES
     * ===================================================================== */

    public static function deliveryId(array $dest, int $productId, string $event, string $fingerprint): string
    {
        return 'dlv_' . substr(hash('sha256', (int)$dest['id'] . '|' . $productId . '|' . $event . '|' . $fingerprint), 0, 28);
    }

    private static function envelope(array $dest, string $event, string $deliveryId): array
    {
        return [
            'event'       => $event,
            'api_version' => self::PAYLOAD_VERSION,
            'delivery_id' => $deliveryId,
            'sent_at'     => date(DATE_ATOM),
            'destination' => ['id' => (int)$dest['id'], 'name' => (string)$dest['name']],
        ];
    }

    public static function createdEnvelope(array $dest, array $key, array $doc, string $deliveryId): array
    {
        return self::envelope($dest, self::EVENT_CREATED, $deliveryId) + ['key' => $key, 'product' => $doc];
    }

    public static function updatedEnvelope(array $dest, array $key, array $changes, array $doc, string $deliveryId, bool $resync = false): array
    {
        $body = self::envelope($dest, self::EVENT_UPDATED, $deliveryId) + [
            'key'     => $key,
            'changed' => array_keys($changes),
            'changes' => $changes,
        ];
        if ($resync) $body['resync'] = true;
        if ($resync || ($dest['payload_mode'] ?? 'diff') === 'full') $body['product'] = $doc;
        return $body;
    }

    public static function removedEnvelope(array $dest, array $key, string $reason, string $deliveryId, ?array $mergedInto = null): array
    {
        $body = self::envelope($dest, self::EVENT_REMOVED, $deliveryId) + ['key' => $key, 'reason' => $reason];
        if ($mergedInto) $body['merged_into'] = $mergedInto;
        return $body;
    }

    /* =====================================================================
     *  3. RUNNING A DESTINATION
     * ===================================================================== */

    /**
     * @param array{trigger?:string,time_budget?:float|int,max_sends?:int} $opts
     * @return array{sent:int,skipped:int,removed:int,errors:int,remaining:int,status:string,message:string,locked?:bool}
     */
    public static function runDestination(array $dest, array $opts = []): array
    {
        $trigger = (string)($opts['trigger'] ?? 'cron');
        $selectedIds = array_values(array_unique(array_filter(array_map('intval',(array)($opts['product_ids'] ?? [])),static fn($id)=>$id>0)));
        $actorId = max(0,(int)($opts['actor_id'] ?? 0));
        $deadline = microtime(true) + (float)($opts['time_budget'] ?? 240);
        $maxSends = max(1, (int)($opts['max_sends'] ?? ($dest['max_per_run'] ?: 500)));
        $stats = ['sent' => 0, 'skipped' => 0, 'removed' => 0, 'errors' => 0, 'remaining' => 0, 'status' => 'ok', 'message' => ''];

        $lock = 'growsku_apiexp_' . (int)$dest['id'];
        if (!self::acquireLock($lock)) {
            return ['status' => 'locked', 'message' => 'already running', 'locked' => true] + $stats;
        }

        $runId = (int)DB::insert('api_export_runs', ['destination_id' => (int)$dest['id'], 'trigger_by' => $trigger, 'status' => 'running']);
        try {
            self::pruneOld();
            self::scan($dest, $stats, $deadline, $maxSends, $selectedIds, $actorId);
            if (!$selectedIds && $stats['status'] === 'ok' && !empty($dest['send_removed'])) {
                self::sendRemovals($dest, $stats, $deadline, $maxSends);
            }
            if ($stats['status'] === 'ok' && $stats['errors'] > 0) $stats['status'] = 'partial';
        } catch (\Throwable $e) {
            $stats['status'] = 'error';
            $stats['message'] = mb_substr($e->getMessage(), 0, 400);
        } finally {
            self::releaseLock($lock);
        }

        DB::q(
            'UPDATE api_export_runs SET status = :s, sent = :a, skipped = :b, removed = :c, errors = :d, remaining = :r, message = :m, finished_at = NOW() WHERE id = :id',
            ['s' => $stats['status'], 'a' => $stats['sent'], 'b' => $stats['skipped'], 'c' => $stats['removed'], 'd' => $stats['errors'], 'r' => $stats['remaining'], 'm' => $stats['message'] ?: null, 'id' => $runId]
        );
        $failedRun = in_array($stats['status'], ['error', 'aborted'], true) || ($stats['status'] === 'partial' && $stats['sent'] + $stats['removed'] === 0);
        DB::q(
            'UPDATE api_destinations SET last_run_at = NOW(), last_run_status = :s, last_run_summary = :m, failed_runs = ' . ($failedRun ? 'failed_runs + 1' : '0') . ' WHERE id = :id',
            ['s' => $stats['status'], 'm' => $stats['message'] !== '' ? mb_substr($stats['message'], 0, 250) : null, 'id' => (int)$dest['id']]
        );
        return $stats;
    }

    /** Walks the whole catalogue (in id order, 200 rows at a time) and delivers what is new / changed. */
    private static function scan(array $dest, array &$stats, float $deadline, int $maxSends, array $selectedIds = [], int $actorId = 0): void
    {
        $where = ['p.is_deleted = 0'];
        $params = [];
        if (!empty($dest['available_only'])) $where[] = 'p.available = 1';
        if (!empty($dest['supplier_id']))    { $where[] = 'p.supplier_id = :sid'; $params['sid'] = (int)$dest['supplier_id']; }
        if ($selectedIds) {
            $placeholders=[];
            foreach($selectedIds as $i=>$id){$key='selected_'.$i;$placeholders[]=':'.$key;$params[$key]=$id;}
            $where[]='p.id IN ('.implode(',',$placeholders).')';
        }
        $whereSql = implode(' AND ', $where);

        $includeWholesale = !empty($dest['include_wholesale']);
        $delay = max(0, (int)($dest['delay_ms'] ?? 0)) * 1000;
        $requests = 0;
        $endpointFailures = 0;
        $lastId = 0;

        while (true) {
            $rows = DB::fetchAll("SELECT p.* FROM effective_products p WHERE $whereSql AND p.id > :last ORDER BY p.id ASC LIMIT " . self::CHUNK, $params + ['last' => $lastId]);
            if (!$rows) break;

            $ids = array_map(static fn($r) => (int)$r['id'], $rows);
            $ctx = self::loadContext($ids);
            $states = [];
            foreach (DB::fetchAll('SELECT * FROM api_export_state WHERE destination_id = :d AND product_id IN (' . implode(',', $ids) . ')', ['d' => (int)$dest['id']]) as $st) {
                $states[(int)$st['product_id']] = $st;
            }

            foreach ($rows as $p) {
                $pid = (int)$p['id'];

                if ($requests >= $maxSends || microtime(true) > $deadline) {
                    $stats['remaining'] = (int)(DB::fetch("SELECT COUNT(*) c FROM effective_products p WHERE $whereSql AND p.id >= :last", $params + ['last' => $pid])['c'] ?? 0);
                    $stats['message'] = $requests >= $maxSends ? 'limit' : 'time';
                    return;
                }
                $lastId = $pid;

                $doc  = self::documentFor($p, $ctx, $includeWholesale, (string)($dest['marketplace'] ?? 'generic'));
                $hash = self::hashDocument($doc);
                $state = $states[$pid] ?? null;

                if ($state && !empty($state['next_retry_at']) && strtotime((string)$state['next_retry_at']) > time()) {
                    $stats['skipped']++;      // still cooling down after a failure
                    continue;
                }

                $synced = $state && $state['status'] === 'synced';
                if ($synced && (int)$state['payload_version'] === self::PAYLOAD_VERSION && hash_equals((string)$state['last_hash'], $hash)) {
                    if ((int)$state['fail_count'] > 0) {
                        DB::q('UPDATE api_export_state SET fail_count = 0, next_retry_at = NULL, last_error = NULL WHERE destination_id = :d AND product_id = :p', ['d' => (int)$dest['id'], 'p' => $pid]);
                    }
                    if ($actorId>0 && $selectedIds && class_exists(WorkflowService::class)) WorkflowService::markPublished($pid,(int)$dest['id'],$actorId);
                    $stats['skipped']++;
                    continue;
                }

                $key = self::keyOf($p);
                if (!$synced) {
                    $event = self::EVENT_CREATED;
                    $body  = self::createdEnvelope($dest, $key, $doc, self::deliveryId($dest, $pid, $event, $hash));
                } else {
                    $event = self::EVENT_UPDATED;
                    $prev  = ((int)$state['payload_version'] === self::PAYLOAD_VERSION) ? json_decode((string)$state['last_payload'], true) : null;
                    $resync = !is_array($prev);
                    $changes = $resync ? self::diff([], $doc) : self::diff($prev, $doc);
                    $body = self::updatedEnvelope($dest, $key, $changes, $doc, self::deliveryId($dest, $pid, $event, $hash), $resync);
                }

                $requests++;
                $res = self::deliver($dest, $body, $pid);

                if ($res['ok']) {
                    self::saveSynced((int)$dest['id'], $pid, (string)$p['external_id'], $doc, $hash);
                    DB::q('UPDATE products SET export_count = export_count + 1, last_exported_at = NOW() WHERE id = :id', ['id' => $pid]);
                    if ($actorId>0 && $selectedIds && class_exists(WorkflowService::class)) WorkflowService::markPublished($pid,(int)$dest['id'],$actorId);
                    $stats['sent']++;
                    $endpointFailures = 0;
                } else {
                    self::saveFailure((int)$dest['id'], $pid, (string)$p['external_id'], $res, $state);
                    $stats['errors']++;
                    $endpointFailures = $res['endpoint_failure'] ? $endpointFailures + 1 : 0;
                    if ($endpointFailures >= self::ABORT_AFTER_FAILURES) {
                        $stats['status'] = 'aborted';
                        $stats['message'] = 'aborted: ' . (string)$res['error'];
                        $stats['remaining'] = (int)(DB::fetch("SELECT COUNT(*) c FROM effective_products p WHERE $whereSql AND p.id > :last", $params + ['last' => $pid])['c'] ?? 0);
                        return;
                    }
                }
                if ($delay > 0) usleep($delay);
            }
        }
    }

    /** Products the engine already knows about but which no longer belong to this destination. */
    private static function sendRemovals(array $dest, array &$stats, float $deadline, int $maxSends): void
    {
        $remainingBudget = max(0, $maxSends - $stats['sent'] - $stats['removed'] - $stats['errors']);
        if ($remainingBudget === 0) return;

        $or = ['p.is_deleted = 1'];
        $params = ['d' => (int)$dest['id']];
        if (!empty($dest['available_only'])) $or[] = 'p.available = 0';
        if (!empty($dest['supplier_id']))    { $or[] = 'p.supplier_id <> :sid'; $params['sid'] = (int)$dest['supplier_id']; }

        $rows = DB::fetchAll(
            "SELECT st.product_id, st.last_hash, st.next_retry_at, p.id, p.external_id, p.article, p.ean13, p.supplier_id, p.is_deleted, p.available, p.merged_into_id
               FROM api_export_state st JOIN products p ON p.id = st.product_id
              WHERE st.destination_id = :d AND st.status = 'synced'
                AND (st.next_retry_at IS NULL OR st.next_retry_at <= NOW())
                AND (" . implode(' OR ', $or) . ')
              ORDER BY st.product_id ASC LIMIT ' . $remainingBudget,
            $params
        );

        $endpointFailures = 0;
        foreach ($rows as $r) {
            if (microtime(true) > $deadline) { $stats['remaining']++; continue; }
            if (!empty($r['next_retry_at']) && strtotime((string)$r['next_retry_at']) > time()) continue;

            $reason = (int)$r['is_deleted'] === 1 ? (!empty($r['merged_into_id']) ? 'merged' : 'deleted')
                    : (!empty($dest['supplier_id']) && (int)$r['supplier_id'] !== (int)$dest['supplier_id'] ? 'out_of_scope' : 'unavailable');
            $merged = null;
            if ($reason === 'merged') {
                $m = DB::fetch('SELECT id, external_id, article, ean13, supplier_id FROM effective_products WHERE id = :i', ['i' => (int)$r['merged_into_id']]);
                if ($m) $merged = self::keyOf($m);
            }

            $key  = self::keyOf($r);
            $body = self::removedEnvelope($dest, $key, $reason, self::deliveryId($dest, (int)$r['product_id'], self::EVENT_REMOVED, (string)$r['last_hash'] . $reason), $merged);
            $res  = self::deliver($dest, $body, (int)$r['product_id']);

            if ($res['ok']) {
                DB::q('DELETE FROM api_export_state WHERE destination_id = :d AND product_id = :p', ['d' => (int)$dest['id'], 'p' => (int)$r['product_id']]);
                $stats['removed']++;
                $endpointFailures = 0;
            } else {
                $state = DB::fetch('SELECT * FROM api_export_state WHERE destination_id = :d AND product_id = :p', ['d' => (int)$dest['id'], 'p' => (int)$r['product_id']]);
                self::saveFailure((int)$dest['id'], (int)$r['product_id'], (string)$r['external_id'], $res, $state);
                $stats['errors']++;
                $endpointFailures = $res['endpoint_failure'] ? $endpointFailures + 1 : 0;
                if ($endpointFailures >= self::ABORT_AFTER_FAILURES) {
                    $stats['status'] = 'aborted';
                    $stats['message'] = 'aborted: ' . (string)$res['error'];
                    return;
                }
            }
        }
    }

    /** Connection test: sends a "ping" event, logs it, returns the result. */
    public static function ping(array $dest): array
    {
        $deliveryId = 'dlv_ping_' . bin2hex(random_bytes(8));
        $body = self::envelope($dest, self::EVENT_PING, $deliveryId) + ['message' => 'GrowSKU connection test'];
        return self::deliver($dest, $body, 0);
    }

    /* =====================================================================
     *  4. HTTP
     * ===================================================================== */

    /** Sends one envelope and writes it to api_export_log. */
    private static function deliver(array $dest, array $body, int $productId): array
    {
        $event = (string)$body['event'];
        $res = self::send($dest, $body);
        $action = match ($event) { self::EVENT_CREATED => 'create', self::EVENT_UPDATED => 'update', self::EVENT_REMOVED => 'removed', default => 'ping' };
        try {
            DB::insert('api_export_log', [
                'destination_id'   => (int)$dest['id'],
                'product_id'       => $productId,
                'action'           => $action,
                'event'            => $event,
                'delivery_id'      => (string)$body['delivery_id'],
                'payload'          => json_encode($body, self::JSON_FLAGS),
                'status_code'      => $res['status_code'],
                'ok'               => $res['ok'] ? 1 : 0,
                'error'            => $res['error'],
                'response_snippet' => $res['snippet'],
                'duration_ms'      => $res['duration_ms'],
                'attempts'         => $res['attempts'],
            ]);
        } catch (\Throwable $e) {
            // history must never break delivery
        }
        return $res;
    }

    /** Headers the engine gets. $mask = true gives a copy-paste-safe version for the UI. */
    public static function buildHeaders(array $dest, string $event, string $deliveryId, string $json, bool $mask = false): array
    {
        $h = [
            'Content-Type'       => 'application/json; charset=utf-8',
            'Accept'             => 'application/json',
            'User-Agent'         => 'GrowSKU-ApiExport/2.0',
            'X-GrowSKU-Event'    => $event,
            'X-GrowSKU-Delivery' => $deliveryId,
            'Idempotency-Key'    => $deliveryId,
        ];
        if (!empty($dest['auth_token'])) {
            $h[trim((string)($dest['auth_header'] ?: 'Authorization'))] = $mask ? '<your token>' : (string)$dest['auth_token'];
        }
        if (!empty($dest['secret'])) {
            $ts = time();
            $h['X-GrowSKU-Timestamp'] = (string)$ts;
            $h['X-GrowSKU-Signature'] = 'sha256=' . ($mask ? '<hmac>' : hash_hmac('sha256', $ts . '.' . $json, (string)$dest['secret']));
        }
        return $h;
    }

    /**
     * @return array{ok:bool,status_code:?int,error:?string,snippet:?string,duration_ms:int,attempts:int,retryable:bool,endpoint_failure:bool}
     */
    private static function send(array $dest, array $body): array
    {
        $native = MarketplaceConnectorService::send($dest, $body);
        if ($native !== null) return $native;
        $json = json_encode($body, self::JSON_FLAGS);
        $timeout = max(3, min(120, (int)($dest['timeout_sec'] ?? 15)));
        $t0 = microtime(true);
        $attempts = 0;
        $r = ['code' => null, 'body' => '', 'error' => null, 'retry_after' => 0];

        while ($attempts < 2) {
            $attempts++;
            $headers = [];
            foreach (self::buildHeaders($dest, (string)$body['event'], (string)$body['delivery_id'], $json) as $k => $v) $headers[] = $k . ': ' . $v;
            $r = function_exists('curl_init') ? self::curlPost((string)$dest['url'], $json, $headers, $timeout) : self::streamPost((string)$dest['url'], $json, $headers, $timeout);

            $code = $r['code'];
            if ($code !== null && $code >= 200 && $code < 300) break;
            $retryable = $code === null || $code >= 500 || in_array($code, [408, 425, 429], true);
            if (!$retryable || $attempts >= 2) break;
            usleep((int)(min(30, max(1, (float)$r['retry_after'])) * 1_000_000));
        }

        $code = $r['code'];
        $ok = $code !== null && $code >= 200 && $code < 300;
        $error = null;
        if (!$ok) {
            $error = $code === null ? ($r['error'] ?: 'No response from the destination')
                                    : 'HTTP ' . $code . ($r['error'] ? ' - ' . $r['error'] : '');
        }
        $snippet = trim(preg_replace('/\s+/u', ' ', (string)$r['body']) ?? '');
        $snippet = $snippet === '' ? null : mb_substr($snippet, 0, 500);

        $retryable = !$ok && ($code === null || $code >= 500 || in_array($code, [408, 425, 429], true));
        // "the card is rejected" (400/409/422) is about one product; anything else means the endpoint itself is unhappy
        $endpointFailure = !$ok && ($code === null || $code >= 500 || in_array($code, [401, 403, 404, 405, 429], true));

        return [
            'ok' => $ok, 'status_code' => $code, 'error' => $error, 'snippet' => $snippet,
            'duration_ms' => (int)round((microtime(true) - $t0) * 1000),
            'attempts' => $attempts, 'retryable' => $retryable, 'endpoint_failure' => $endpointFailure,
        ];
    }

    private static function curlPost(string $url, string $json, array $headers, int $timeout): array
    {
        $ch = curl_init($url);
        $retryAfter = 0;
        $body = '';
        $bodyLimit = 65536;
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            // Bound memory when a destination returns an unexpectedly large response.
            CURLOPT_WRITEFUNCTION  => static function ($c, string $chunk) use (&$body, $bodyLimit): int {
                $remaining = $bodyLimit - strlen($body);
                if ($remaining > 0) $body .= substr($chunk, 0, $remaining);
                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$retryAfter): int {
                if (stripos($line, 'retry-after:') === 0) {
                    $value = trim(substr($line, 12));
                    $seconds = ctype_digit($value) ? (int)$value : (strtotime($value) !== false ? strtotime($value) - time() : 0);
                    $retryAfter = max(0, $seconds);
                }
                return strlen($line);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_errno($ch) ? curl_error($ch) : null;
        $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);

        if ($ok === false && $err === null) $err = 'Could not read response from destination';
        if ($code >= 300 && $code < 400 && $redirect !== '') $err = 'Destination returned a redirect; use the final URL';
        return ['code' => $code > 0 ? $code : null, 'body' => $body, 'error' => $err, 'retry_after' => $retryAfter];
    }

    private static function streamPost(string $url, string $json, array $headers, int $timeout): array
    {
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0,
            'header' => implode("\r\n", $headers), 'content' => $json,
        ]]);
        $stream = @fopen($url, 'rb', false, $ctx);
        if ($stream === false) return ['code'=>null,'body'=>'','error'=>'Could not connect to destination','retry_after'=>0];
        $meta = stream_get_meta_data($stream);
        $responseHeaders = is_array($meta['wrapper_data'] ?? null) ? $meta['wrapper_data'] : [];
        $line = $responseHeaders[0] ?? '';
        $code = preg_match('/\s(\d{3})\s/', $line, $m) ? (int)$m[1] : null;
        $retryAfter = 0;
        foreach ($responseHeaders as $header) {
            if (stripos($header, 'retry-after:') !== 0) continue;
            $value = trim(substr($header, 12));
            $retryAfter = max(0, ctype_digit($value) ? (int)$value : (strtotime($value) !== false ? strtotime($value) - time() : 0));
        }
        $body = '';
        $bodyLimit = 65536;
        while (!feof($stream) && strlen($body) < $bodyLimit) {
            $chunk = fread($stream, min(8192, $bodyLimit - strlen($body)));
            if ($chunk === false || $chunk === '') break;
            $body .= $chunk;
        }
        $timedOut = !empty(stream_get_meta_data($stream)['timed_out']);
        fclose($stream);
        return ['code'=>$code,'body'=>$body,'error'=>$code===null?($timedOut?'Destination response timed out':'No response from the destination'):null,'retry_after'=>$retryAfter];
    }

    /* =====================================================================
     *  5. STATE
     * ===================================================================== */

    private static function saveSynced(int $destId, int $productId, string $externalId, array $doc, string $hash): void
    {
        DB::q(
            "INSERT INTO api_export_state (destination_id, product_id, external_key, status, payload_version, last_payload, last_hash, last_sent_at, fail_count, next_retry_at, last_error)
             VALUES (:d, :p, :ek, 'synced', :v, :payload, :hash, NOW(), 0, NULL, NULL)
             ON DUPLICATE KEY UPDATE status = 'synced', payload_version = VALUES(payload_version), last_payload = VALUES(last_payload),
                                     last_hash = VALUES(last_hash), last_sent_at = NOW(), fail_count = 0, next_retry_at = NULL, last_error = NULL",
            [
                'd' => $destId, 'p' => $productId, 'ek' => $externalId, 'v' => self::PAYLOAD_VERSION,
                'payload' => json_encode($doc, self::JSON_FLAGS), 'hash' => $hash,
            ]
        );
    }

    /** Exponential backoff per product: 5 min, 15 min, 1 h, 4 h, 12 h (rejections wait longer: 1 h .. 24 h). */
    private static function saveFailure(int $destId, int $productId, string $externalId, array $res, ?array $state): void
    {
        $fails = ((int)($state['fail_count'] ?? 0)) + 1;
        $steps = $res['retryable'] ? [5, 15, 60, 240, 720] : [60, 240, 720, 1440];
        $minutes = $steps[min($fails, count($steps)) - 1];
        $err = mb_substr((string)$res['error'], 0, 250);

        if ($state) {
            DB::q(
                'UPDATE api_export_state SET fail_count = :f, next_retry_at = DATE_ADD(NOW(), INTERVAL ' . (int)$minutes . ' MINUTE), last_error = :e WHERE destination_id = :d AND product_id = :p',
                ['f' => $fails, 'e' => $err, 'd' => $destId, 'p' => $productId]
            );
            return;
        }
        DB::q(
            "INSERT INTO api_export_state (destination_id, product_id, external_key, status, payload_version, last_payload, last_hash, last_sent_at, fail_count, next_retry_at, last_error)
             VALUES (:d, :p, :ek, 'failed', :v, '{}', '', NULL, :f, DATE_ADD(NOW(), INTERVAL " . (int)$minutes . " MINUTE), :e)
             ON DUPLICATE KEY UPDATE fail_count = VALUES(fail_count), next_retry_at = VALUES(next_retry_at), last_error = VALUES(last_error)",
            ['d' => $destId, 'p' => $productId, 'ek' => $externalId, 'v' => self::PAYLOAD_VERSION, 'f' => $fails, 'e' => $err]
        );
    }

    /** Forget what the engine has: the next run sends every card again as product.created. */
    public static function resetDestination(int $destId): void
    {
        DB::q('DELETE FROM api_export_state WHERE destination_id = :d', ['d' => $destId]);
    }

    /** Failed products wait for their next_retry_at; this makes them eligible right now. */
    public static function retryFailedNow(int $destId): int
    {
        return DB::q("UPDATE api_export_state SET next_retry_at = NULL WHERE destination_id = :d AND (fail_count > 0 OR status = 'failed')", ['d' => $destId])->rowCount();
    }

    private static function pruneOld(): void
    {
        try {
            DB::q('DELETE FROM api_export_log WHERE created_at < DATE_SUB(NOW(), INTERVAL ' . self::LOG_KEEP_DAYS . ' DAY) LIMIT 5000');
            DB::q('DELETE FROM api_export_runs WHERE started_at < DATE_SUB(NOW(), INTERVAL 90 DAY) LIMIT 1000');
        } catch (\Throwable $e) {
        }
    }

    public static function isRunning(int $destId): bool
    {
        try {
            $r = DB::fetch('SELECT IS_USED_LOCK(:n) AS u', ['n' => 'growsku_apiexp_' . $destId]);
            return $r !== null && $r['u'] !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Reserve a destination while its configuration or delivery state is changed. */
    public static function lockDestination(int $destId): bool
    {
        return self::acquireLock('growsku_apiexp_' . $destId);
    }

    public static function unlockDestination(int $destId): void
    {
        self::releaseLock('growsku_apiexp_' . $destId);
    }

    private static function acquireLock(string $name): bool
    {
        $r = DB::fetch('SELECT GET_LOCK(:n, 0) AS l', ['n' => $name]);
        return $r !== null && (int)$r['l'] === 1;
    }

    private static function releaseLock(string $name): void
    {
        try { DB::fetch('SELECT RELEASE_LOCK(:n) AS l', ['n' => $name]); } catch (\Throwable $e) {}
    }

    /* =====================================================================
     *  6. LOADING + PREVIEW
     * ===================================================================== */

    /** Bulk-loads images / params / translations / suppliers for a set of product ids. */
    private static function loadContext(array $ids): array
    {
        $in = implode(',', array_map('intval', $ids));
        $ctx = ['images' => [], 'params' => [], 'translations' => [], 'suppliers' => []];
        foreach (DB::fetchAll("SELECT product_id, url FROM product_images WHERE product_id IN ($in) ORDER BY product_id, sort, id") as $r) $ctx['images'][(int)$r['product_id']][] = $r;
        foreach (DB::fetchAll("SELECT product_id, name, value FROM product_params WHERE product_id IN ($in) ORDER BY product_id, sort, id") as $r) $ctx['params'][(int)$r['product_id']][] = $r;
        foreach (DB::fetchAll("SELECT product_id, lang, name, short_description, description FROM product_translations WHERE product_id IN ($in)") as $r) $ctx['translations'][(int)$r['product_id']][] = $r;
        foreach (DB::fetchAll('SELECT id, name FROM suppliers') as $r) $ctx['suppliers'][(int)$r['id']] = $r;
        return $ctx;
    }

    private static function documentFor(array $p, array $ctx, bool $includeWholesale, string $marketplace = 'generic'): array
    {
        $pid = (int)$p['id'];
        $doc = self::buildDocument(
            $p,
            $ctx['images'][$pid] ?? [],
            $ctx['params'][$pid] ?? [],
            $ctx['translations'][$pid] ?? [],
            $ctx['suppliers'][(int)$p['supplier_id']] ?? null,
            self::categoryPath((int)$p['supplier_id'], (string)$p['category_external_id']),
            $includeWholesale
        );
        $marketplace = trim($marketplace) ?: 'generic';
        if ($marketplace !== 'generic' && !empty($p['category_external_id'])) {
            $cacheKey = (int)$p['supplier_id'] . ':' . (string)$p['category_external_id'] . ':' . $marketplace;
            if (!array_key_exists($cacheKey, self::$categoryMappingCache)) {
                self::$categoryMappingCache[$cacheKey] = DB::fetch(
                    'SELECT target_category_id, target_category_name FROM category_mappings WHERE supplier_id = :s AND source_category_id = :c AND target_marketplace = :m',
                    ['s' => (int)$p['supplier_id'], 'c' => (string)$p['category_external_id'], 'm' => $marketplace]
                );
            }
            $mapping = self::$categoryMappingCache[$cacheKey];
            if ($mapping && (trim((string)$mapping['target_category_id']) !== '' || trim((string)$mapping['target_category_name']) !== '')) {
                $source = $doc['category'];
                $doc['category'] = [
                    'id' => trim((string)$mapping['target_category_id']) !== '' ? (string)$mapping['target_category_id'] : $source['id'],
                    'name' => trim((string)$mapping['target_category_name']) !== '' ? (string)$mapping['target_category_name'] : $source['name'],
                    'path' => trim((string)$mapping['target_category_name']) !== '' ? [(string)$mapping['target_category_name']] : $source['path'],
                    'source' => $source,
                    'marketplace' => $marketplace,
                ];
            }
        }
        return $doc;
    }

    /** @return string[] */
    private static function categoryPath(int $supplierId, string $externalId): array
    {
        if (!isset(self::$categoryCache[$supplierId])) {
            $map = [];
            foreach (DB::fetchAll('SELECT external_id, parent_external_id, name FROM categories WHERE supplier_id = :s', ['s' => $supplierId]) as $c) {
                $map[(string)$c['external_id']] = ['name' => (string)$c['name'], 'parent' => (string)$c['parent_external_id']];
            }
            self::$categoryCache[$supplierId] = $map;
        }
        $map = self::$categoryCache[$supplierId];
        $path = [];
        $cur = $externalId;
        for ($i = 0; $i < 12 && $cur !== '' && $cur !== '0' && isset($map[$cur]); $i++) {
            array_unshift($path, $map[$cur]['name']);
            $cur = $map[$cur]['parent'];
        }
        return $path;
    }

    /** One real (or sample) product rendered the way the engine will receive it. Used by the UI preview. */
    public static function preview(array $dest, ?int $productId = null): array
    {
        $p = null;
        if ($productId) {
            $p = DB::fetch('SELECT * FROM effective_products WHERE id = :i', ['i' => $productId]);
        } else {
            $where = 'is_deleted = 0'; $params = [];
            if (!empty($dest['available_only'])) $where .= ' AND available = 1';
            if (!empty($dest['supplier_id'])) { $where .= ' AND supplier_id = :s'; $params['s'] = (int)$dest['supplier_id']; }
            $p = DB::fetch("SELECT * FROM effective_products WHERE $where ORDER BY (description IS NOT NULL AND description <> '') DESC, id DESC LIMIT 1", $params);
        }
        if ($p) {
            $doc = self::documentFor($p, self::loadContext([(int)$p['id']]), !empty($dest['include_wholesale']), (string)($dest['marketplace'] ?? 'generic'));
            $key = self::keyOf($p);
            $sample = false;
        } else {
            [$doc, $key] = self::sampleDocument(!empty($dest['include_wholesale']));
            $sample = true;
        }
        return self::examples($dest, $doc, $key) + ['sample' => $sample, 'product_name' => (string)$doc['name'], 'product_id' => (int)$doc['id']];
    }

    /** @return array{0:array,1:array} */
    public static function sampleDocument(bool $includeWholesale = false): array
    {
        $row = [
            'id' => 14, 'supplier_id' => 1, 'external_id' => 'MH-4471', 'category_external_id' => 'cat-221', 'name' => 'Гроубокс Mars Hydro TS 1000 (70×70×160 см)',
            'article' => 'TS1000-BOX', 'supplier_article' => 'MH-TS1000', 'manufacturer' => 'Mars Hydro', 'vendor' => 'Mars Hydro', 'ean13' => '6970000000012', 'upc' => null,
            'available' => 1, 'active' => 1, 'visibility' => 'both', 'condition' => 'new', 'online_only' => 0, 'on_sale' => 1,
            'price' => '3290.00', 'wholesale_price' => '2790.00', 'old_price' => '3590.00', 'discount_amount' => '300.00', 'discount_percent' => '8.36', 'discount_from' => '2026-10-01', 'discount_to' => '2026-10-31',
            'price_rrc_uah' => '3490.00', 'ecotax' => null, 'currency' => 'UAH', 'balance' => '24', 'quantity' => 24, 'min_quantity' => 1,
            'width' => '70.000', 'height' => '160.000', 'depth' => '70.000', 'weight' => '4.200', 'available_now_text' => 'В наявності', 'available_later_text' => 'Під замовлення',
            'available_for_order' => 1, 'available_date' => null, 'warehouse' => 'Київ', 'url' => 'https://shop.example.com/growbox-mars-hydro-ts-1000',
            'video' => null, 'image' => 'https://cdn.example.com/p/14/1.jpg', 'short_description' => 'Гроубокс 70×70×160 см для вирощування рослин.',
            'description' => 'Компактний гроубокс зі світловідбивним покриттям і міцним каркасом.', 'tags' => 'гроубокс, 70x70, mars hydro',
            'meta_title' => 'Гроубокс Mars Hydro TS 1000 купити', 'meta_description' => 'Гроубокс 70×70×160 см — ціна, характеристики, доставка.', 'meta_keywords' => null, 'slug' => 'growbox-mars-hydro-ts-1000',
        ];
        $images = [['url' => 'https://cdn.example.com/p/14/1.jpg'], ['url' => 'https://cdn.example.com/p/14/2.jpg']];
        $params = [['name' => 'Розмір', 'value' => '70×70×160 см'], ['name' => 'Матеріал', 'value' => 'Oxford 600D'], ['name' => 'Колір', 'value' => 'Чорний']];
        $tr = [['lang' => 'ru', 'name' => 'Гроубокс Mars Hydro TS 1000 (70×70×160 см)', 'short_description' => 'Гроубокс 70×70×160 см для выращивания растений.', 'description' => null]];
        $doc = self::buildDocument($row, $images, $params, $tr, ['name' => 'Mars Hydro'], ['Обладнання', 'Гроубокси', '70×70'], $includeWholesale);
        return [$doc, self::keyOf($row)];
    }

    /** Same examples for the documentation tab (always the built-in sample product, never real data). */
    public static function sampleExamples(array $dest): array
    {
        [$doc, $key] = self::sampleDocument(!empty($dest['include_wholesale']));
        return self::examples($dest, $doc, $key);
    }

    /** created / updated / removed / curl for the UI. */
    private static function examples(array $dest, array $doc, array $key): array
    {
        $hash = self::hashDocument($doc);

        $changed = $doc;
        if ($changed['price']['current'] !== null) $changed['price']['current'] = round($changed['price']['current'] * 0.95, 2);
        $changed['stock']['quantity'] = max(0, (int)$doc['stock']['quantity'] - 3);
        $changes = self::diff($doc, $changed);

        $created = self::createdEnvelope($dest, $key, $doc, self::deliveryId($dest, (int)$doc['id'], self::EVENT_CREATED, $hash));
        $updated = self::updatedEnvelope($dest, $key, $changes, $changed, self::deliveryId($dest, (int)$doc['id'], self::EVENT_UPDATED, self::hashDocument($changed)));
        $removed = self::removedEnvelope($dest, $key, 'unavailable', self::deliveryId($dest, (int)$doc['id'], self::EVENT_REMOVED, $hash));

        $flags = self::JSON_FLAGS | JSON_PRETTY_PRINT;
        $headers = self::buildHeaders($dest, self::EVENT_UPDATED, $updated['delivery_id'], '', true);
        $curl = "curl -X POST '" . ($dest['url'] ?? 'https://example.com/api/products') . "' \\\n";
        foreach ($headers as $k => $v) $curl .= "  -H '" . $k . ': ' . $v . "' \\\n";
        $curl .= '  --data-binary @payload.json';

        return [
            'created' => json_encode($created, $flags),
            'updated' => json_encode($updated, $flags),
            'removed' => json_encode($removed, $flags),
            'curl'    => $curl,
            'headers' => $headers,
        ];
    }
}
