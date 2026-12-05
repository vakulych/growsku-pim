<?php
declare(strict_types=1);

namespace App;

final class WebhookService
{
    public static function dispatch(string $event, array $payload): void
    {
        try {
            $hooks = DB::fetchAll('SELECT * FROM webhooks WHERE is_active = 1');
            foreach ($hooks as $hook) {
                $events = array_filter(array_map('trim', explode(',', (string)$hook['events'])));
                if (!in_array($event, $events, true) && !in_array('*', $events, true)) continue;
                self::send($hook, $event, $payload);
            }
        } catch (\Throwable $e) { }
    }

    private static function send(array $hook, string $event, array $payload): void
    {
        $body = json_encode(['event' => $event, 'payload' => $payload, 'sent_at' => date(DATE_ATOM)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type: application/json',
            'User-Agent: SKAY-Catalog-Webhook',
            'X-SKAY-Event: ' . $event,
        ];
        if (!empty($hook['secret'])) $headers[] = 'X-SKAY-Signature: sha256=' . hash_hmac('sha256', $body, (string)$hook['secret']);
        $ok = 0; $code = null; $err = null;
        try {
            $ctx = stream_context_create(['http' => [
                'method' => 'POST', 'timeout' => 5, 'ignore_errors' => true,
                'header' => implode("\r\n", $headers), 'content' => $body,
            ]]);
            @file_get_contents((string)$hook['url'], false, $ctx);
            $line = $http_response_header[0] ?? '';
            if (preg_match('/\s(\d{3})\s/', $line, $m)) $code = (int)$m[1];
            $ok = $code !== null && $code >= 200 && $code < 300 ? 1 : 0;
            if (!$ok) $err = $line ?: 'No HTTP response';
        } catch (\Throwable $e) {
            $err = $e->getMessage();
        }
        DB::insert('webhook_deliveries', [
            'webhook_id' => (int)$hook['id'],
            'event' => $event,
            'status_code' => $code,
            'ok' => $ok,
            'error' => $err,
        ]);
    }
}
