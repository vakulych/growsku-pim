<?php
declare(strict_types=1);

namespace App;

/**
 * Very small helper for product-card auto-translation.
 * - detect(): guesses uk / ru / en from the text itself (cheap heuristic, no external call).
 * - translate(): calls the free MyMemory Translation API (https://mymemory.translated.net/doc/spec.php).
 *   No API key required; requests are chunked to stay under its ~500 char limit and rate-limited politely.
 *   This is a best-effort convenience translation, meant as a starting draft for the manager to review —
 *   not a certified/legal translation.
 */
final class TranslationService
{
    private static ?float $deadline = null;
    /** Guess whether text is Ukrainian, Russian or English. */
    public static function detect(string $text): string
    {
        $text = mb_strtolower($text);
        if ($text === '') return 'uk';

        if (!preg_match('/\p{Cyrillic}/u', $text)) {
            return 'en';
        }

        $ukOnly = preg_match_all('/[іїєґ]/u', $text);
        $ruOnly = preg_match_all('/[ыэъё]/u', $text);

        if ($ukOnly > $ruOnly) return 'uk';
        if ($ruOnly > $ukOnly) return 'ru';

        // No distinctive letters found (ambiguous cyrillic overlap) — default to Ukrainian
        return 'uk';
    }

    /**
     * Translate $text from $from to $to. Returns null on any failure (network disabled, API error, etc.)
     * so the caller can fall back gracefully instead of overwriting content with an error string.
     */
    public static function translate(string $text, string $from, string $to): ?string
    {
        $text = trim($text);
        if ($text === '') return '';
        if ($from === $to) return $text;

        $map = ['uk' => 'uk', 'ru' => 'ru', 'en' => 'en'];
        if (!isset($map[$from]) || !isset($map[$to])) return null;

        if (preg_match('/<\/?[a-z][^>]*>/i', $text)) {
            $parts = preg_split('/(<[^>]*>)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            $out = ''; $skip = false;
            foreach ($parts as $part) {
                if (str_starts_with($part, '<')) {
                    if (preg_match('/^<(script|style)\b/i', $part)) $skip = true;
                    if (preg_match('/^<\/(script|style)\b/i', $part)) $skip = false;
                    $out .= $part; continue;
                }
                if ($skip || trim($part) === '') { $out .= $part; continue; }
                $translated = self::translate($part, $from, $to);
                if ($translated === null) return null;
                preg_match('/^\s*/u', $part, $before); preg_match('/\s*$/u', $part, $after);
                $out .= $before[0].htmlspecialchars($translated, ENT_NOQUOTES|ENT_SUBSTITUTE, 'UTF-8').$after[0];
            }
            return $out;
        }
        $chunks = self::splitIntoChunks($text, 450);
        $out = [];
        foreach ($chunks as $chunk) {
            $piece = self::translateChunk($chunk, $map[$from], $map[$to]);
            if ($piece === null) return null;
            $out[] = $piece;
        }
        return implode(' ', $out);
    }

    private static function translateChunk(string $chunk, string $from, string $to): ?string
    {
        self::$deadline ??= microtime(true)+50;
        $remaining=self::$deadline-microtime(true);
        if($remaining<=0) return null;
        $url = 'https://api.mymemory.translated.net/get?' . http_build_query([
            'q'        => $chunk,
            'langpair' => $from . '|' . $to,
            'de'       => 'support@skay.ua',
        ]);

        $ctx = stream_context_create(['http' => [
            'method'  => 'GET',
            'timeout' => min(8,$remaining),
            'header'  => "User-Agent: SkayCatalogManager/1.0\r\n",
        ]]);

        try {
            $raw = @file_get_contents($url, false, $ctx);
        } catch (\Throwable $e) {
            return null;
        }
        if ($raw === false) return null;

        $data = json_decode($raw, true);
        if ((int)($data['responseStatus'] ?? 0) !== 200 || !empty($data['quotaFinished'])) return null;
        $translated = $data['responseData']['translatedText'] ?? null;
        if (!is_string($translated) || $translated === '') return null;

        return html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Split long text into pieces under $max chars, preferring sentence/line boundaries. */
    private static function splitIntoChunks(string $text, int $max): array
    {
        $chunks = [];
        while (strlen($text) > $max) {
            $piece = mb_strcut($text, 0, $max, 'UTF-8');
            $cut = strrpos($piece, ' ');
            if ($cut !== false && $cut > strlen($piece) / 2) $piece = substr($piece, 0, $cut + 1);
            $chunks[] = $piece;
            $text = substr($text, strlen($piece));
        }
        if ($text !== '') $chunks[] = $text;
        return $chunks;
    }
}
