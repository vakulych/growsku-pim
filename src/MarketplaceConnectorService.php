<?php
declare(strict_types=1);

namespace App;

/** Native store adapters used by ApiExportService's existing retryable delivery queue. */
final class MarketplaceConnectorService
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
    private static string $appKey = '';
    /** @var array<string,array{token:string,expires:int}> */
    private static array $horoshopTokens = [];

    public static function configure(string $appSecret): void
    {
        self::$appKey = strlen($appSecret) >= 32 && !str_starts_with($appSecret, 'CHANGE-ME') ? hash('sha256', $appSecret, true) : '';
    }

    public static function seal(string $value): string
    {
        if (str_starts_with($value, 'enc:v1:')) return $value;
        if (self::$appKey === '' || !function_exists('openssl_encrypt')) throw new \RuntimeException('Set app_secret and enable OpenSSL before saving marketplace credentials');
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', self::$appKey, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) throw new \RuntimeException('Could not encrypt marketplace credentials');
        return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function unseal(string $value): string
    {
        if (!str_starts_with($value, 'enc:v1:')) return $value;
        if (self::$appKey === '' || !function_exists('openssl_decrypt')) throw new \RuntimeException('Marketplace credential encryption key is not configured');
        $raw = base64_decode(substr($value, 7), true);
        if ($raw === false || strlen($raw) < 29) throw new \RuntimeException('Stored marketplace credential is invalid');
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::$appKey, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) throw new \RuntimeException('Could not decrypt marketplace credentials; check app_secret');
        return $plain;
    }

    public static function supports(string $type): bool
    {
        return in_array($type, ['horoshop', 'woocommerce', 'prom'], true);
    }

    /** Return null for the generic GrowSKU webhook, otherwise a standard transport result. */
    public static function send(array $dest, array $event): ?array
    {
        $type = (string)($dest['connector_type'] ?? 'generic');
        if ($type === 'generic') return null;
        if (!self::supports($type)) return self::result(501, 'Connector is not implemented for this platform yet', '', 0, 1);
        if ($type === 'prom') return self::sendProm($dest, $event);
        $base = self::baseUrl((string)($dest['url'] ?? ''));
        if ($base === null) return self::result(422, 'Enter a valid HTTPS store URL', '', 0, 1);
        $timeout = max(3, min(120, (int)($dest['timeout_sec'] ?? 15)));
        $started = microtime(true);
        try {
            if ($type === 'horoshop') {
                $login = trim(self::unseal((string)($dest['auth_token'] ?? '')));
                $password = self::unseal((string)($dest['secret'] ?? ''));
                if ($login === '' || $password === '') return self::result(422, 'Horoshop requires API login and password', '', 0, 1);
                if (($event['event'] ?? '') === 'ping') {
                    $auth = self::horoshopAuth($base, $login, $password, $timeout, true);
                    return self::withTiming($auth, $started);
                }
                $doc = $event['product'] ?? null;
                if (($event['event'] ?? '') === 'product.removed' && !is_array($doc)) $doc = ['sku'=>(string)($event['key']['sku'] ?? ''),'stock'=>['available'=>false,'quantity'=>0],'flags'=>['active'=>false]];
                if (!is_array($doc)) return self::result(422, 'Native connectors need a full product payload. Set payload mode to Full.', '', 0, 1);
                $product = self::horoshopProduct($doc, (string)($event['event'] ?? ''));
                if (isset($product['_error'])) return self::result(422, $product['_error'], '', 0, 1);
                $auth = self::horoshopAuth($base, $login, $password, $timeout);
                $token = (string)($auth['token'] ?? '');
                if (empty($auth['ok']) || $token === '') return self::withTiming($auth, $started, 'Horoshop authentication failed');
                $sent = self::jsonRequest('POST', $base . '/api/catalog/import/', ['token'=>$token,'products'=>[$product]], [], $timeout);
                $data = json_decode($sent['body'], true);
                if (($data['status'] ?? '') === 'ERROR') $sent['ok'] = false;
                return self::withTiming($sent, $started);
            }

            $key = trim(self::unseal((string)($dest['auth_token'] ?? '')));
            $secret = trim(self::unseal((string)($dest['secret'] ?? '')));
            if ($key === '' || $secret === '') return self::result(422, 'WooCommerce requires a Consumer Key and Consumer Secret', '', 0, 1);
            $api = rtrim($base, '/') . '/wp-json/wc/v3';
            $auth = ['Authorization: Basic ' . base64_encode($key . ':' . $secret)];
            if (($event['event'] ?? '') === 'ping') {
                $probe = self::request('GET', $api . '/products?per_page=1', null, $auth, $timeout);
                return self::withTiming($probe, $started);
            }
            $doc = $event['product'] ?? null;
            if (($event['event'] ?? '') === 'product.removed' && !is_array($doc)) $doc = ['sku'=>(string)($event['key']['sku'] ?? '')];
            if (!is_array($doc)) return self::result(422, 'Native connectors need a full product payload. Set payload mode to Full.', '', 0, 1);
            $product = self::wooProduct($doc, (string)($event['event'] ?? ''));
            $sku = (string)($product['sku'] ?? '');
            if ($sku === '') return self::result(422, 'WooCommerce requires a SKU (article) to safely find the product', '', 0, 1);
            $lookup = self::request('GET', $api . '/products?sku=' . rawurlencode($sku) . '&per_page=2', null, $auth, $timeout);
            if (!$lookup['ok']) return self::withTiming($lookup, $started);
            $matches = json_decode($lookup['body'], true);
            if (!is_array($matches)) return self::result(502, 'WooCommerce returned an unreadable product lookup response', $lookup['body'], (int)round((microtime(true)-$started)*1000), 1);
            if (count($matches) > 1) return self::result(409, 'More than one WooCommerce product has this SKU; resolve the duplicate before syncing', '', (int)round((microtime(true)-$started)*1000), 1);
            if (($event['event'] ?? '') === 'product.removed') {
                if (!$matches) return self::result(200, null, '{"status":"already absent"}', (int)round((microtime(true)-$started)*1000), 1);
                $product = ['status'=>'draft'];
            }
            if ($matches) {
                $id = (int)($matches[0]['id'] ?? 0);
                if ($id < 1) return self::result(502, 'WooCommerce lookup response did not include product id', '', 0, 1);
                $sent = self::request('PUT', $api . '/products/' . $id, $product, $auth, $timeout);
            } else {
                if (($event['event'] ?? '') === 'product.removed') return self::result(200, null, '{"status":"already absent"}', (int)round((microtime(true)-$started)*1000), 1);
                $sent = self::request('POST', $api . '/products', $product, $auth, $timeout);
            }
            return self::withTiming($sent, $started);
        } catch (\Throwable $e) {
            return self::result(null, 'Connector error: ' . mb_substr($e->getMessage(), 0, 240), '', (int)round((microtime(true)-$started)*1000), 1);
        }
    }

    private static function sendProm(array $dest, array $event): array
    {
        $started = microtime(true); $token = trim(self::unseal((string)($dest['auth_token'] ?? '')));
        if ($token === '') return self::result(422, 'Prom requires a company API token', '', 0, 1);
        $headers = ['Authorization: Bearer ' . $token, 'X-LANGUAGE: uk'];
        $timeout = max(3, min(120, (int)($dest['timeout_sec'] ?? 15)));
        if (($event['event'] ?? '') === 'ping') return self::withTiming(self::request('GET', 'https://my.prom.ua/api/v1/products/list?limit=1', null, $headers, $timeout), $started);
        $p = $event['product'] ?? [];
        $id = trim((string)($p['external_id'] ?? $event['key']['external_id'] ?? ''));
        if ($id === '') return self::result(422, 'Prom updates products by external_id; this product has no external ID', '', 0, 1);
        $update = ['id'=>$id];
        if (($event['event'] ?? '') === 'product.removed') {
            $update['presence'] = 'not_available'; $update['in_stock'] = false; $update['quantity_in_stock'] = 0;
        } else {
            if (isset($p['price']['current'])) $update['price'] = (float)$p['price']['current'];
            if (isset($p['price']['old']) && isset($p['price']['current']) && (float)$p['price']['old'] > (float)$p['price']['current']) $update['oldprice'] = (float)$p['price']['old'];
            elseif (isset($p['price']['current'])) $update['discount'] = null;
            $available = !empty($p['stock']['available']);
            $update['presence'] = $available ? 'available' : 'not_available';
            $update['in_stock'] = $available;
            $update['quantity_in_stock'] = max(0, (int)($p['stock']['quantity'] ?? 0));
            if (!empty($p['name'])) $update['name'] = mb_substr((string)$p['name'], 0, 110);
            $update['description'] = mb_substr((string)($p['description']['full'] ?? ''), 0, 50000);
            $update['keywords'] = mb_substr(implode(', ', array_map('strval', (array)($p['tags'] ?? []))), 0, 1024);
        }
        $response = self::request('POST', 'https://my.prom.ua/api/v1/products/edit_by_external_id', [$update], $headers, $timeout);
        $data = json_decode((string)($response['body'] ?? ''), true);
        if (!empty($data['errors'])) {
            $response['ok'] = false;
            $response['error'] = 'Prom rejected this product update';
        }
        return self::withTiming($response, $started);
    }

    private static function horoshopProduct(array $p, string $event): array
    {
        $sku = trim((string)($p['sku'] ?? ''));
        if ($sku === '') return ['_error'=>'Horoshop requires the product article (SKU)'];
        $out = [
            'article'=>$sku,
            'display_in_showcase'=>($event !== 'product.removed') && !empty($p['flags']['active']),
            'presence'=>!empty($p['stock']['available']) ? 'in stock' : 'out of stock',
        ];
        if (!empty($p['name'])) $out['title'] = (string)$p['name'];
        elseif ($event === 'product.created') return ['_error'=>'Horoshop requires a product name when creating a product'];
        $out['description'] = (string)($p['description']['full'] ?? '');
        $out['short_description'] = (string)($p['description']['short'] ?? '');
        $localizedTitle = []; $localizedDescription = [];
        foreach (($p['translations'] ?? []) as $translation) {
            $lang = strtolower((string)($translation['lang'] ?? ''));
            $code = match ($lang) { 'uk','ua','uk-ua'=>'ua', 'ru','ru-ru'=>'ru', 'en','en-us','en-gb'=>'en', default=>null };
            if ($code === null) continue;
            if (!empty($translation['name'])) $localizedTitle[$code] = (string)$translation['name'];
            if (!empty($translation['full'])) $localizedDescription[$code] = (string)$translation['full'];
        }
        if ($localizedTitle) $out['title'] = $localizedTitle;
        if ($localizedDescription) $out['description'] = $localizedDescription;
        if (isset($p['price']['current'])) $out['price'] = (float)$p['price']['current'];
        if (isset($p['price']['old'])) $out['price_old'] = (float)$p['price']['old'];
        if (!empty($p['price']['currency'])) $out['currency'] = (string)$p['price']['currency'];
        if (!empty($p['brand'])) $out['brand'] = (string)$p['brand'];
        if (!empty($p['ean13'])) $out['gtin'] = (string)$p['ean13'];
        if (!empty($p['media']['images'])) $out['images'] = array_values(array_map('strval', $p['media']['images']));
        elseif (!empty($p['media']['cover'])) $out['images'] = [(string)$p['media']['cover']];
        $category = $p['category'] ?? [];
        if (isset($category['marketplace']) && !empty($category['id'])) $out['parent'] = ['id'=>(string)$category['id']];
        elseif ($event === 'product.created') return ['_error'=>'Map the product category to a Horoshop category ID before creating it'];
        $out['seo_title'] = (string)($p['seo']['title'] ?? '');
        $out['seo_description'] = (string)($p['seo']['description'] ?? '');
        $out['seo_keywords'] = (string)($p['seo']['keywords'] ?? '');
        $out['images'] = !empty($p['media']['images']) ? array_values(array_map('strval', $p['media']['images'])) : (!empty($p['media']['cover']) ? [(string)$p['media']['cover']] : []);
        if (!empty($p['stock']['warehouse']) && (int)($p['stock']['quantity'] ?? 0) >= 0) {
            $out['residues'] = [['warehouse'=>(string)$p['stock']['warehouse'],'quantity'=>max(0,(int)$p['stock']['quantity'])]];
        }
        return $out;
    }

    private static function wooProduct(array $p, string $event): array
    {
        if ($event === 'product.removed') return ['sku'=>(string)($p['sku'] ?? ''),'status'=>'draft'];
        $out = ['sku'=>(string)($p['sku'] ?? ''),'name'=>(string)($p['name'] ?? ''),'status'=>!empty($p['flags']['active'])?'publish':'draft'];
        $out['description'] = (string)($p['description']['full'] ?? '');
        $out['short_description'] = (string)($p['description']['short'] ?? '');
        if (isset($p['price']['current'])) { $out['regular_price'] = (string)$p['price']['current']; $out['sale_price'] = ''; }
        if (!empty($p['price']['old']) && (float)$p['price']['old'] > (float)($p['price']['current'] ?? 0)) {
            $out['regular_price'] = (string)$p['price']['old'];
            $out['sale_price'] = (string)$p['price']['current'];
        }
        $out['manage_stock'] = true;
        $out['stock_quantity'] = max(0, (int)($p['stock']['quantity'] ?? 0));
        $out['stock_status'] = !empty($p['stock']['available']) ? 'instock' : 'outofstock';
        $attrs = [];
        if (!empty($p['brand'])) $attrs[] = ['name'=>'Brand','visible'=>true,'variation'=>false,'options'=>[(string)$p['brand']]];
        foreach (($p['attributes'] ?? []) as $attribute) {
            $name = trim((string)($attribute['name'] ?? '')); $value = trim((string)($attribute['value'] ?? ''));
            if ($name !== '' && $value !== '') $attrs[] = ['name'=>$name,'visible'=>true,'variation'=>false,'options'=>[$value]];
        }
        $out['attributes'] = $attrs;
        $images = !empty($p['media']['images']) ? $p['media']['images'] : (!empty($p['media']['cover']) ? [$p['media']['cover']] : []);
        $out['images'] = array_map(static fn($url)=>['src'=>(string)$url], $images);
        $cat = $p['category'] ?? [];
        if (isset($cat['marketplace']) && ctype_digit((string)($cat['id'] ?? ''))) $out['categories'] = [['id'=>(int)$cat['id']]];
        return $out;
    }

    private static function baseUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return null;
        $path = rtrim((string)($parts['path'] ?? ''), '/');
        $path = preg_replace('#/(api|wp-json/wc/v[0-9]+)$#i', '', $path) ?? $path;
        return 'https://' . $parts['host'] . ($parts['port'] ?? null ? ':' . (int)$parts['port'] : '') . $path;
    }

    private static function jsonRequest(string $method, string $url, array $payload, array $headers, int $timeout): array
    {
        return self::request($method, $url, $payload, $headers, $timeout);
    }

    private static function horoshopAuth(string $base, string $login, string $password, int $timeout, bool $force = false): array
    {
        $cacheKey = hash('sha256', $base . "\0" . $login . "\0" . $password);
        $cached = self::$horoshopTokens[$cacheKey] ?? null;
        if (!$force && $cached && $cached['expires'] > time() + 30) return ['ok'=>true,'token'=>$cached['token'],'code'=>200,'body'=>'{"status":"OK","response":{"token":"cached"}}'];
        $response = self::jsonRequest('POST', $base . '/api/auth/', ['login'=>$login,'password'=>$password], [], $timeout);
        $data = json_decode((string)($response['body'] ?? ''), true);
        $token = (string)($data['response']['token'] ?? '');
        if (!empty($response['ok']) && ($data['status'] ?? '') === 'OK' && $token !== '') {
            self::$horoshopTokens[$cacheKey] = ['token'=>$token,'expires'=>time()+570];
            $response['token'] = $token;
        } else { $response['ok'] = false; }
        return $response;
    }

    private static function request(string $method, string $url, ?array $payload, array $headers, int $timeout): array
    {
        $headers = array_merge(['Accept: application/json'], $headers);
        $body = null;
        if ($payload !== null) { $body = json_encode($payload, self::FLAGS); if ($body === false) return ['ok'=>false,'code'=>422,'body'=>'','error'=>'Could not encode platform request as JSON','retry_after'=>0]; $headers[] = 'Content-Type: application/json; charset=utf-8'; }
        if (!function_exists('curl_init')) return self::result(null, 'cURL is required for native marketplace connectors', '', 0, 1);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>min(10,$timeout),CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0]);
        $response = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_errno($ch) ? curl_error($ch) : null; curl_close($ch);
        $snippet = trim(preg_replace('/\s+/u', ' ', (string)$response) ?? '');
        $ok = $code >= 200 && $code < 300;
        if ($ok && is_string($response) && ($json = json_decode($response, true)) && isset($json['status']) && strtoupper((string)$json['status']) === 'ERROR') $ok = false;
        $error = $ok ? null : ($err ? 'Network error: ' . $err : 'HTTP ' . ($code ?: 'no response'));
        return ['ok'=>$ok,'code'=>$code ?: null,'body'=>(string)$response,'error'=>$error,'retry_after'=>0];
    }

    private static function withTiming(array $response, float $started, ?string $prefix = null): array
    {
        $code = $response['code'] ?? null; $ok = !empty($response['ok']);
        return ['ok'=>$ok,'status_code'=>$code,'error'=>$ok?null:(($prefix ? $prefix . ': ' : '') . (string)($response['error'] ?? 'Platform rejected the request')),'snippet'=>isset($response['body'])?mb_substr(trim(preg_replace('/\s+/u',' ',(string)$response['body'])??''),0,500):null,'duration_ms'=>(int)round((microtime(true)-$started)*1000),'attempts'=>1,'retryable'=>!$ok && ($code===null || $code>=500 || in_array($code,[408,425,429],true)),'endpoint_failure'=>!$ok && ($code===null || $code>=500 || in_array($code,[401,403,404,405,429],true))];
    }

    private static function result(?int $code, ?string $error, string $body, int $duration, int $attempts): array
    {
        $ok = $error === null;
        return ['ok'=>$ok,'status_code'=>$code,'error'=>$error,'snippet'=>$body===''?null:mb_substr(trim(preg_replace('/\s+/u',' ',$body)??''),0,500),'duration_ms'=>$duration,'attempts'=>$attempts,'retryable'=>!$ok && ($code===null || $code>=500 || in_array($code,[408,425,429],true)),'endpoint_failure'=>!$ok && ($code===null || $code>=500 || in_array($code,[401,403,404,405,429],true))];
    }
}
