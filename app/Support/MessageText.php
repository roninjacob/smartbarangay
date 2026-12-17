<?php

namespace App\Support;

/**
 * Splits a plain-text message into text and link parts. Only http(s) links to this website become links; any
 * other address stays plain text, so a message can never send somebody to an unknown site with one tap.
 * The parts are still plain text: Blade escapes them and message-thread.js writes them as text nodes.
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
