<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Llm;

/**
 * Decides whether the OpenAI-compatible base URL may be called. The plugin
 * sends the API key to that address from the server, so by default it must
 * be https and its host must be, and resolve only to, public addresses:
 * loopback, private, link-local, shared (100.64.0.0/10) and reserved ranges
 * are refused. A self-hosted provider on the local network needs the
 * explicit opt-in: the TLDR_BLOCK_ALLOW_LOCAL_BASE_URL constant or the
 * tldr_block_allow_local_base_url filter.
 */
final class AddressGuard
{
    /** Whether local addresses and plain http are allowed for this URL. */
    public static function allowLocal(string $url): bool
    {
        $default = defined('TLDR_BLOCK_ALLOW_LOCAL_BASE_URL') && (bool) constant('TLDR_BLOCK_ALLOW_LOCAL_BASE_URL');

        return (bool) apply_filters('tldr_block_allow_local_base_url', $default, $url);
    }

    /**
     * Why the URL is refused, or '' when it may be called. An empty URL is
     * not refused here (it simply means no compatible provider is set).
     */
    public static function refusal(string $url): string
    {
        $url = trim($url);
        if ($url === '' || self::allowLocal($url)) {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return __('The base URL is not a valid address.', 'tldr-block');
        }
        if (strtolower($parts['scheme']) !== 'https') {
            return __('The base URL must use https. Plain http is allowed only with the local provider opt-in.', 'tldr-block');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $addresses = self::addresses($host);
        if ($addresses === []) {
            return __('The base URL host does not resolve to an address.', 'tldr-block');
        }
        foreach ($addresses as $ip) {
            if (!self::isPublic($ip)) {
                return __('The base URL points at a loopback, private, link-local or reserved address. A self-hosted provider needs the local provider opt-in.', 'tldr-block');
            }
        }

        return '';
    }

    /** True for an address outside every local and reserved range. */
    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        $v4 = $ip;
        // IPv4-mapped IPv6 (::ffff:a.b.c.d) is checked as the IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) === 1) {
            if (filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
            $v4 = $m[1];
        }
        if (filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $o = array_map('intval', explode('.', $v4));
            // Shared address space (carrier-grade NAT), 100.64.0.0/10.
            if ($o[0] === 100 && $o[1] >= 64 && $o[1] <= 127) {
                return false;
            }
        } elseif (preg_match('/^f[cd]|^fe[89ab]/i', $ip) === 1) {
            // Unique local (fc00::/7) and link-local (fe80::/10) IPv6.
            return false;
        }

        return true;
    }

    /** @return list<string> */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $found = gethostbynamel($host);

        return is_array($found) ? $found : [];
    }
}
