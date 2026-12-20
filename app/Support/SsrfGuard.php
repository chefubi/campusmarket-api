<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

// Chapter 7.4: the server may fetch an image from an address chosen by a user ONLY if
//   1. it is https, with no user:password and no unusual port;
//   2. (when ALLOWED_IMAGE_HOSTS is set) the host is in our allow-list;
//   3. EVERY address the host resolves to is a public one (not 127.x, 10.x, 169.254.x, ...);
//   4. we connect to the address we checked (so a DNS trick cannot change it after the check);
//   5. redirects are NOT followed, the time and the size are limited;
//   6. what comes back really is a jpeg or png picture.
class SsrfGuard
{
    private const BLOCKED = [
        // IPv4
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        // IPv6
        '::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /** @return array{0:string,1:string} [bytes, extension] */
    public function fetchImage(string $url): array
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            throw new SsrfException('This address is not allowed.');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $host = rtrim($host, '.');

        $allowed = (array) config('campus.image_hosts', []);
        if ($allowed !== [] && ! in_array($host, $allowed, true)) {
            throw new SsrfException('This address is not allowed.');
        }

        $isLiteral = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips = $isLiteral ? [$host] : $this->resolve($host);
        if ($ips === []) {
            throw new SsrfException('This address is not allowed.');
        }
        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new SsrfException('This address is not allowed.');
            }
        }

        $options = ['allow_redirects' => false];   // a redirect could lead inside after our check
        if (! $isLiteral) {
            $options['curl'] = [CURLOPT_RESOLVE => ["{$host}:443:{$ips[0]}"]];   // connect to the address we verified
        }

        $response = Http::timeout(5)->withOptions($options)->get($url);

        $max = (int) config('campus.image_max_bytes', 1_000_000);
        $body = $response->body();
        if (! $response->ok() || strlen($body) > $max) {
            throw new SsrfException('The picture could not be loaded.');
        }

        $info = @getimagesizefromstring($body);
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
        if ($info === false || ! isset($types[$info['mime']])) {
            throw new SsrfException('The address must lead to a jpg or png picture.');
        }

        return [$body, $types[$info['mime']]];
    }

    public function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        // IPv4 written inside IPv6 (::ffff:127.0.0.1) or NAT64 (64:ff9b::7f00:1): judge the IPv4 part.
        if (strlen($packed) === 16) {
            $prefix = substr($packed, 0, 12);
            if ($prefix === str_repeat("\0", 10) . "\xff\xff" || $prefix === hex2bin('0064ff9b0000000000000000')) {
                return $this->isPublicIp(inet_ntop(substr($packed, 12)));
            }
        }

        foreach (self::BLOCKED as $cidr) {
            if ($this->inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private function inCidr(string $packedIp, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $packedNet = inet_pton($net);
        if (strlen($packedNet) !== strlen($packedIp)) {
            return false;   // IPv4 address against an IPv6 range (or the reverse)
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if ($bytes > 0 && substr($packedIp, 0, $bytes) !== substr($packedNet, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packedIp[$bytes]) & $mask) === (ord($packedNet[$bytes]) & $mask);
    }

    /** @return string[] the IP addresses of a host name (IPv4 and IPv6) */
    protected function resolve(string $host): array
    {
        $ips = [];
        foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }

        return array_values(array_filter($ips));
    }
}
