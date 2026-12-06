<?php
declare(strict_types=1);

namespace App;

/** Fetch supplier feeds from public HTTP(S) hosts without following redirects. */
final class SupplierFeedDownloader
{
    public static function download(string $url, string $path, int $maxBytes): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $rawHost = (string)($parts['host'] ?? '');
        $host = strtolower($rawHost);
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || $host !== $rawHost || isset($parts['user']) || isset($parts['pass']) || !in_array($port, [80, 443], true)) {
            throw new \RuntimeException('Unsupported supplier URL');
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $host : gethostbyname($host);
        if (!$ip || $ip === $host && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException('Blocked supplier URL host');
        }

        $out = @fopen($path, 'wb');
        if (!$out) throw new \RuntimeException('Could not create supplier feed file');
        $bytes = 0;
        $tooLarge = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'SKAY Catalog Manager',
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip],
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($out, $maxBytes, &$bytes, &$tooLarge): int {
                $length = strlen($chunk);
                if ($maxBytes > 0 && $bytes + $length > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $written = fwrite($out, $chunk);
                if ($written === false || $written !== $length) return 0;
                $bytes += $written;
                return $written;
            },
        ]);

        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($out);

        if ($ok === false || $status < 200 || $status >= 300) {
            @unlink($path);
            if ($tooLarge) throw new \RuntimeException('Supplier feed is too large');
            if ($status >= 300 && $status < 400) throw new \RuntimeException('Supplier feed redirects are not allowed');
            throw new \RuntimeException($error !== '' ? 'Supplier download failed: ' . $error : 'Supplier returned HTTP ' . $status);
        }
        if ($bytes === 0) {
            @unlink($path);
            throw new \RuntimeException('Supplier feed is empty');
        }
    }
}
