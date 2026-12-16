<?php
/**
 * Public, DNS-pinned HTTPS fetches for external reference captures.
 * No WordPress HTTP hooks, cookies, proxies, redirects or credentials.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

// phpcs:disable -- Restricted network transport, using direct cURL for DNS pinning; same style as QemuSameOriginRelay.
final class ExternalScreenshotPolicy {
    public static function allowed(string $url): bool {
        $host=self::host($url);
        if ($host===null) { return false; }
        foreach (array('home_url','site_url') as $fn) {
            if (function_exists($fn) && strtolower((string)parse_url($fn('/'),PHP_URL_HOST))===$host) { return false; }
        }
        return true;
    }

    public static function host(string $url): ?string {
        if (strlen($url)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/',$url) || strpos($url,'https://')!==0) { return null; }
        $p=parse_url($url);
        if (!is_array($p) || !isset($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])
            || (isset($p['port']) && $p['port']!==443)) { return null; }
        $h=$p['host'];
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/D',$h)
            || strlen($h)>253 || filter_var($h,FILTER_VALIDATE_IP)!==false) { return null; }
        // Reject non-canonical authority forms and IP-like / local names.
        if (!preg_match('~^https://'.preg_quote($h,'~').'(?::443)?(?:/|$)~D',$url)
            || preg_match('/\.(?:localhost|local|internal|test|invalid|onion|home|lan)$/D',$h)) { return null; }
        return $h;
    }

    public static function public_ipv4(string $ip): bool {
        if (PHP_INT_SIZE<8 || filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)===false) { return false; }
        $v=unpack('N',inet_pton($ip))[1];
        foreach (array('0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16','172.16.0.0/12',
            '192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','192.168.0.0/16','198.18.0.0/15','198.51.100.0/24',
            '203.0.113.0/24','224.0.0.0/3') as $range) {
            list($net,$bits)=explode('/',$range);
            $mask=(0xffffffff << (32-(int)$bits)) & 0xffffffff;
            if (($v & $mask)===(unpack('N',inet_pton($net))[1] & $mask)) { return false; }
        }
        return true;
    }

    /** Root-only initial version: relative links resolve against the correct origin. */
    public static function root(string $url): bool {
        return self::allowed($url) && preg_match('~^https://[^/]+/?$~D',$url)===1;
    }

    public static function fetch(string $url): array {
        // Keep the existing status-only result for rejected targets; callers
        // never receive a resolved address, URL, header or cURL error message.
        if (!self::allowed($url)) { return array('status'=>0); }
        if (!function_exists('curl_init') || !function_exists('dns_get_record')) { return array('status'=>0,'failure'=>'transport'); }
        $host=self::host($url);
        $records=@dns_get_record($host,DNS_A);
        if (!is_array($records) || !$records || count($records)>32) { return array('status'=>0,'failure'=>'dns'); }
        $ips=array();
        foreach ($records as $r) {
            if (($r['type']??'')!=='A' || !is_string($r['ip']??null) || !self::public_ipv4($r['ip'])) { return array('status'=>0,'failure'=>'private'); }
            $ips[]=$r['ip'];
        }
        $ip=$ips[0];
        $ch=curl_init($url);
        if ($ch===false) { return array('status'=>0,'failure'=>'transport'); }
        $body='';
        $size_exceeded=false;
        $max=2097152;
        try {
            if (!curl_setopt_array($ch,array(
                CURLOPT_HTTPGET=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_MAXREDIRS=>0,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_PROXY=>'', CURLOPT_NOPROXY=>'*', CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
                CURLOPT_RESOLVE=>array($host.':443:'.$ip), CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT_MS=>2500, CURLOPT_TIMEOUT_MS=>5000, CURLOPT_NOSIGNAL=>true,
                CURLOPT_HTTPHEADER=>array('Accept-Encoding: identity'), CURLOPT_USERAGENT=>'Divi5-MCP-Reference-Capture/1',
                CURLOPT_NETRC=>CURL_NETRC_IGNORED, CURLOPT_RETURNTRANSFER=>false,
                CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk) use (&$body,$max,&$size_exceeded): int {
                    if (strlen($body)+strlen($chunk)>$max) { $size_exceeded=true; return 0; }
                    $body.=$chunk;
                    return strlen($chunk);
                }
            ))) { return array('status'=>0,'failure'=>'transport'); }
            $ok=curl_exec($ch);
            if ($ok===false) { return array('status'=>0,'failure'=>self::transport_failure(curl_errno($ch),$size_exceeded)); }
            if (curl_getinfo($ch,CURLINFO_PRIMARY_IP)!==$ip) { return array('status'=>0,'failure'=>'private'); }
            return array('status'=>(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),
                'mime'=>(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE),'body'=>$body);
        } finally { curl_close($ch); }
    }

    /** Stable libcurl error numbers; no raw error text or destination data. */
    public static function transport_failure(int $errno,bool $size_exceeded): string {
        if ($size_exceeded) { return 'size'; }
        if (in_array($errno,array(5,6),true)) { return 'dns'; }
        if ($errno===28) { return 'timeout'; }
        if (in_array($errno,array(35,51,53,54,58,59,60,64,66,77,80,82,83,90,91,98),true)) { return 'tls'; }
        return 'transport';
    }

    private function __construct() {}
}
