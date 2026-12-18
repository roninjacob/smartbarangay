<?php

namespace App\Support;

/**
 * Hinahati ang message sa text at links. Link lang ang http(s) papunta sa website na ito; ang ibang address ay plain
 * text, para hindi madala ang tao sa ibang site sa isang tap. Plain text pa rin ang parts: ine-escape ng Blade at text
 * nodes ang gamit ng message-thread.js.
 */
final class MessageText
{
    /** @return list<array{text: string, href: ?string}> */
    public static function parts(string $body): array
    {
        $parts = [];
        foreach (preg_split('~(https?://[^\s<>"\']+)~iu', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$body] as $piece) {
            if ($piece === '') {
                continue;
            }
            if (! preg_match('~\Ahttps?://~i', $piece)) {
                $parts[] = ['text' => $piece, 'href' => null];

                continue;
            }
            $url = rtrim($piece, '.,;:!?)]}');
            $parts[] = ['text' => $url, 'href' => self::isOwnSite($url) ? $url : null];
            if ($url !== $piece) {
                $parts[] = ['text' => substr($piece, strlen($url)), 'href' => null];
            }
        }

        return $parts;
    }

    private static function isOwnSite(string $url): bool
    {
        $target = parse_url($url);
        $site = parse_url((string) config('app.url'));

        return is_array($target) && is_array($site) && ! isset($target['user']) && ! isset($target['pass'])
            && isset($target['host'], $site['host']) && strcasecmp($target['host'], $site['host']) === 0
            && strcasecmp($target['scheme'], $site['scheme'] ?? '') === 0
            && ($target['port'] ?? null) === ($site['port'] ?? null);
    }
}
