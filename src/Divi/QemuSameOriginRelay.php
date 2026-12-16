<?php
// phpcs:disable -- Restricted QEMU relay; full style pass follows host acceptance.
/**
 * Request-scoped WordPress frontend asset relay for the isolated QEMU guest.
 *
 * Only a fixed guest IP/port is exposed to Chromium. All outward requests are
 * performed by WordPress for the *configured* home origin; no guest-supplied
 * hostname, port, cookies, credentials, or redirect destination is trusted.
 *
 * This class does not start QEMU or register a screenshot renderer.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class QemuSameOriginRelay {
    public const GUEST_ORIGIN = 'http://10.0.2.100:8080';
    private const MAX_REQUESTS = 128;
    private const MAX_BODY = 2097152;
    private const MAX_TOTAL = 25165824;
    private const MAX_HEADER = 8192;

    private string $page_url;
    private string $origin;
    private bool $external = false;
    private $listener = null;
    private $serialPeer = null;
    private string $serialReceive = '';
    private string $serialSend = '';
    private ?string $unixSocket = null;
    private ?string $unixDirectory = null;
    private bool $helperSpawned = false;
    private $fetcher;
    private ?\Closure $rootUrlFactory;
    private string $authToken;
    private int $requests = 0;
    private int $bytes = 0;
    private int $blocked = 0;
    private int $accepted = 0;
    private int $authenticated = 0;
    private int $rootUpstreamStatus = -1;
    private string $rootDocumentResult = 'not_requested';
    private int $upstreamFailures = 0;
    private const FAILURE_COUNTERS = array('up_redirect','up_http_403','up_http_404','up_http_429','up_http_5xx','up_http_other','up_dns','up_private','up_timeout','up_tls','up_size','up_transport','up_cross_origin');
    private array $failureMetrics = array();
    private function note_external_failure(int $status,string $failure,string $url): void {
        if (!$this->external) { return; }
        $key='up_transport';
        if ($status>=300 && $status<400) { $key='up_redirect'; }
        elseif (in_array($status,array(403,404,429),true)) { $key='up_http_'.$status; }
        elseif ($status>=500 && $status<=599) { $key='up_http_5xx'; }
        elseif ($status!==0 && $status!==200) { $key='up_http_other'; }
        elseif (in_array($failure,array('dns','private','timeout','tls','size','transport'),true)) { $key='up_'.$failure; }
        $this->failureMetrics[$key]=min(128,($this->failureMetrics[$key]??0)+1);
        if (parse_url($url,PHP_URL_HOST)!==parse_url($this->origin,PHP_URL_HOST)) {
            $this->failureMetrics['up_cross_origin']=min(128,($this->failureMetrics['up_cross_origin']??0)+1);
        }
        if (!isset($this->failureMetrics['up_first_index'])) {
            $this->failureMetrics['up_first_index']=min(128,$this->requests);
            $this->failureMetrics['up_first_http']=$status;
        }
        $this->failureMetrics['up_last_index']=min(128,$this->requests);
        $this->failureMetrics['up_last_http']=$status;
    }
    private int $rootDocumentBytes = 0;
    private int $rootWireBytes = 0;
    private string $rootContentEncoding = 'identity';
    private int $rootFetchMillis = 0;
    private int $serialFramesQueued = 0;
    private int $serialFramesSent = 0;
    private int $serialBytesSent = 0;
    // Fixed bounded timing only. Never record request paths or signed document URLs.
    private float $startedAt = 0.0;
    private int $firstRequestMillis = -1;
    private int $lastRequestMillis = -1;
    private int $requestsAfter60s = 0;

    /**
     * @param callable|null $fetcher Optional deterministic test callback; production uses WordPress HTTP API.
     */
    public function __construct(string $page_url, string $home_url, $fetcher = null, ?\Closure $root_url_factory = null) {
        $site = self::url_parts($home_url);
        $page = self::url_parts($page_url);
        if ($site === null || $page === null ||
            $site['scheme'] !== $page['scheme'] ||
            !hash_equals($site['host'], $page['host']) ||
            $site['port'] !== $page['port']) {
            throw new \InvalidArgumentException('same_origin_frontend_required');
        }
        if ($fetcher !== null && !is_callable($fetcher)) {
            throw new \InvalidArgumentException('invalid_relay_fetcher');
        }
        $this->page_url = $page_url;
        $this->origin = $site['scheme'] . '://' . $site['host'] .
            ($site['port'] === ($site['scheme'] === 'https' ? 443 : 80) ? '' : ':' . $site['port']);
        $this->fetcher = $fetcher;
        $this->rootUrlFactory = $root_url_factory;
        $this->authToken = bin2hex(random_bytes(32));
        $this->startedAt = microtime(true);
    }

    /** A deterministic fetcher is injectable only by PHP tests, never through an MCP request. */
    public static function external(string $url, ?callable $fetcher = null): self {
        if (!ExternalScreenshotPolicy::root($url)) { throw new \InvalidArgumentException('external_capture_not_allowed'); }
        $relay=new self($url,$url,$fetcher ?? array(ExternalScreenshotPolicy::class,'fetch'));
        $relay->external=true;
        return $relay;
    }

    private static function url_parts(string $url): ?array {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);
        if (!in_array($scheme, array('http','https'), true) ||
            $host === '' || strlen($host) > 253 ||
            !preg_match('/^[a-z0-9.-]+$/D', $host) ||
            strpos($host, '..') !== false) {
            return null;
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return null;
        }
        return array('scheme' => $scheme, 'host' => $host, 'port' => $port);
    }

    /**
     * Resolve only the pinned root document and ordinary public static assets.
     * Never forward guest-supplied absolute URLs, nested pages, or executable
     * WordPress routes. The HMAC draft-preview URL is *never* handed to QEMU.
     */
    public function authorize(string $method, string $target): ?string {
        if ($method !== 'GET' || strlen($target) > 2048 ||
            $target === '' || $target[0] !== '/' || substr($target, 0, 2) === '//' ||
            preg_match('/[\x00-\x20\x7f\\\\#]/', $target)) {
            return null;
        }
        if ($target === '/') {
            return !$this->external || ExternalScreenshotPolicy::root($this->page_url) ? $this->page_url : null;
        }
        // External documents may use arbitrary public GET paths, query strings
        // and CDN resource names (including extensionless endpoints). The
        // guest CDP controller routes absolute resource URLs here; every
        // upstream fetch still applies independent DNS/IP/TLS validation.
        if ($this->external) {
            $prefix='/__mcp_public/https/';
            $url=strpos($target,$prefix)===0
                ? 'https://' . substr($target,strlen($prefix))
                : $this->origin . $target;
            return ExternalScreenshotPolicy::allowed($url) ? $url : null;
        }
        $parts = parse_url($target);
        if (!is_array($parts) || isset($parts['host'], $parts['scheme']) ||
            isset($parts['fragment']) || !isset($parts['path'])) {
            return null;
        }
        $path = (string) $parts['path'];
        $decoded = rawurldecode($path);
        // Reject percent-encoded percent signs to prevent multi-stage URL
        // decoding from turning a static asset into traversal or PHP routes.
        if (preg_match('/%25/i', $path)) {
            return null;
        }
        if (strpos($decoded, '\\') !== false ||
            preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|%2[ef]|%5c~i', $decoded) ||
            preg_match('/[\x00-\x1f\x7f]/', $decoded)) {
            return null;
        }
        // No arbitrary PHP, REST, admin or page actions via a guest-controlled URL.
        if (!preg_match('~^/(?:wp-content/|wp-includes/|wp-admin/(?:css|js)/)~D', $decoded) ||
            !preg_match('/\.(?:css|js|mjs|png|jpe?g|gif|webp|svg|ico|avif|woff2?|ttf|otf|eot|json)$/iD', $decoded)) {
            return null;
        }
        if (isset($parts['query'])) {
            $query = (string) $parts['query'];
            if (strlen($query) > 512 || !preg_match('/^(?:(?:ver|v|version)=[A-Za-z0-9._-]{0,80})(?:&(?:ver|v|version)=[A-Za-z0-9._-]{0,80})*$/D', $query)) {
                return null;
            }
        }
        $url=$this->origin . $target;
        return $url;
    }

    /** Return a complete bounded HTTP/1.1 response, with no upstream cookies or redirects. */
    public function respond(string $request_line): string {
        // Request arrival includes failed/blocked attempts, but never their content.
        $elapsed = min(135000, max(0, (int) round((microtime(true) - $this->startedAt) * 1000)));
        if ($this->firstRequestMillis < 0) {
            $this->firstRequestMillis = $elapsed;
        }
        $this->lastRequestMillis = $elapsed;
        if ($elapsed >= 60000) {
            ++$this->requestsAfter60s;
        }
        ++$this->requests;
        if ($this->requests > self::MAX_REQUESTS ||
            !preg_match('/^(GET) (\/[^ ]*) HTTP\/1\.[01]$/D', $request_line, $m)) {
            ++$this->blocked;
            return self::http(403, 'text/plain', 'Forbidden');
        }
        $url = $this->authorize($m[1], $m[2]);
        if ($url === null || $this->bytes >= self::MAX_TOTAL) {
            ++$this->blocked;
            return self::http(403, 'text/plain', 'Forbidden');
        }
        $is_root = $m[2] === '/';
        $fetch_start = microtime(true);
        // Only the pinned root GET can mint a credential. Never pass guest
        // input to the factory or use it for static resources.
        if ($is_root && $this->rootUrlFactory !== null) {
            try { $signed = ($this->rootUrlFactory)(); }
            catch (\Throwable $e) { $signed = ''; }
            if (!is_string($signed) || !self::same_preview_target($this->page_url,$signed)) {
                ++$this->upstreamFailures;
                $this->rootUpstreamStatus = -1;
                $this->rootDocumentResult = 'preview_authorization_denied';
                return self::http(502, 'text/plain', 'Document unavailable');
            }
            $url = $signed;
        }
        $response = $this->fetcher !== null
            ? ($this->fetcher)($url)
            : self::wordpress_fetch($url);
        if ($is_root) {
            $this->rootFetchMillis = min(30000, max(0, (int) round((microtime(true) - $fetch_start) * 1000)));
        }
        // Keep only an integer HTTP status, never the signed draft URL,
        // headers, response body, WP_Error message or auth credentials.
        $upstream = is_array($response) ? (int) ($response['status'] ?? 0) : 0;
        $safe_status = $upstream >= 100 && $upstream <= 599 ? $upstream : 0;
        if ($is_root) {
            $this->rootUpstreamStatus = $safe_status;
            $this->rootDocumentResult = $safe_status === 200 ? 'invalid_response' : 'upstream_non200';
        }
        if ($safe_status !== 200) {
            ++$this->upstreamFailures;
            $kind=is_array($response)&&is_string($response['failure']??null)?$response['failure']:'transport';
            $this->note_external_failure($safe_status,$kind,$url);
        }
        if (!is_array($response) || ($response['status'] ?? 0) !== 200 ||
            !isset($response['body']) || !is_string($response['body']) ||
            !isset($response['mime']) || !is_string($response['mime'])) {
            return self::http(502, 'text/plain', 'Asset unavailable');
        }
        $body = $response['body'];
        $mime = strtolower(trim(explode(';', $response['mime'], 2)[0]));
        if ($is_root && $body === '') {
            $this->rootDocumentResult = 'empty_document';
            return self::http(502, 'text/plain', 'Asset unavailable');
        }
        // Preserve the internal MIME allowlist. Public external resources may
        // use arbitrary MIME types; only emit a header-safe media type.
        if ($this->external && !$is_root && !preg_match('~^[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+$~D',$mime)) {
            $mime='application/octet-stream';
        }
        if (strlen($body) > self::MAX_BODY ||
            (!$this->external && !preg_match('~^(?:text/html|text/css|(?:text|application)/(?:javascript|json)|image/[a-z0-9.+-]+|font/[a-z0-9.+-]+|application/(?:font-woff|octet-stream))$~D', $mime))) {
            if ($is_root) {
                $this->rootDocumentResult = strlen($body) > self::MAX_BODY ? 'body_too_large' : 'mime_unsupported';
            }
            return self::http(502, 'text/plain', 'Asset unavailable');
        }
        if ($is_root && $mime !== 'text/html') {
            $this->rootDocumentResult = 'document_not_html';
            return self::http(502, 'text/plain', 'Document unavailable');
        }
        if ($mime === 'text/html' || $mime === 'text/css' || $mime === 'application/javascript' || $mime === 'text/javascript') {
            // Rewrite exact root-origin absolute references. Cross-origin
            // public resources in external mode use the CDP relay; internal
            // captures retain the original isolated network boundary.
            $body = (string) preg_replace(
                '~(?<![A-Za-z0-9._-])' . preg_quote($this->origin, '~') . '(?=[/?"\x27#\s<]|$)~i',
                self::GUEST_ORIGIN,
                $body
            );
        }
        $n = strlen($body);
        if ($n > self::MAX_BODY || $this->bytes + $n > self::MAX_TOTAL) {
            if ($is_root) {
                $this->rootDocumentResult = $n > self::MAX_BODY ? 'body_too_large' : 'relay_budget_exceeded';
            }
            return self::http(503, 'text/plain', 'Relay budget exhausted');
        }
        // Enforce all budgets on UNCOMPRESSED trusted WordPress bytes. The
        // low-bandwidth virtio-serial transport need not carry 300-KiB Divi
        // HTML when the isolated Chromium client can decode gzip natively.
        // Never compress untrusted binary formats or unsafe HTTP error pages.
        $wire = $body;
        $encoding = 'identity';
        if ($n >= 8192 && function_exists('gzencode') &&
            in_array($mime, array('text/html', 'text/css', 'application/javascript', 'text/javascript'), true)) {
            $compressed = gzencode($body, 1);
            if (is_string($compressed) && strlen($compressed) < (int) ($n * 0.9)) {
                $wire = $compressed;
                $encoding = 'gzip';
            }
        }
        $this->bytes += $n;
        if ($is_root) {
            $this->rootDocumentBytes = $n;
            $this->rootWireBytes = strlen($wire);
            $this->rootContentEncoding = $encoding;
            $this->rootDocumentResult = 'ok';
        }
        return self::http(200, $mime, $wire, $encoding, $this->external);
    }

    /** The trusted signer can add only the six preview authorization fields. */
    private static function same_preview_target(string $pinned,string $signed): bool {
        if (self::url_parts($signed) !== self::url_parts($pinned)
            || parse_url($signed, PHP_URL_PATH) !== parse_url($pinned, PHP_URL_PATH)) {
            return false;
        }
        parse_str((string) parse_url($pinned, PHP_URL_QUERY), $expected);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $actual);
        foreach (array('_divi_mcp_screenshot','_divi_mcp_ss_post','_divi_mcp_ss_user',
            '_divi_mcp_ss_exp','_divi_mcp_ss_target','_divi_mcp_ss_sig') as $key) {
            if (isset($expected[$key]) || !isset($actual[$key]) || !is_string($actual[$key])) {
                return false;
            }
            unset($actual[$key]);
        }
        ksort($expected);
        ksort($actual);
        return $expected === $actual;
    }

    private static function wordpress_fetch(string $url): array {
        if (!function_exists('wp_safe_remote_get')) {
            return array('status' => 0);
        }
        $result = wp_safe_remote_get($url, array(
            'timeout' => 7,
            'redirection' => 0,
            'reject_unsafe_urls' => true,
            'sslverify' => true,
            'limit_response_size' => self::MAX_BODY + 1,
            'headers' => array('Accept-Encoding' => 'identity'),
            'cookies' => array(),
        ));
        if (!is_array($result)) {
            return array('status' => 0);
        }
        return array(
            'status' => (int) wp_remote_retrieve_response_code($result),
            'mime' => (string) wp_remote_retrieve_header($result, 'content-type'),
            'body' => (string) wp_remote_retrieve_body($result),
        );
    }

    private static function http(int $status, string $mime, string $body, string $encoding = 'identity', bool $public_resource = false): string {
        $reasons = array(200 => 'OK', 403 => 'Forbidden', 502 => 'Bad Gateway', 503 => 'Service Unavailable');
        return 'HTTP/1.1 ' . $status . ' ' . $reasons[$status] . "\r\n" .
            'Content-Type: ' . $mime . "\r\n" .
            ($encoding === 'gzip' ? "Content-Encoding: gzip\r\n" : '') .
            'Content-Length: ' . strlen($body) . "\r\n" .
            "Cache-Control: no-store\r\nConnection: close\r\n" .
            ($public_resource ? "Access-Control-Allow-Origin: *\r\n" : "X-Content-Type-Options: nosniff\r\n") .
            "\r\n" . $body;
    }

    /** Auth token is passed to the trusted native helper's environment only. */
    public function auth_token(): string {
        return $this->authToken;
    }

    /** Bind only random loopback port; production requires the secret prelude. */
    public function listen(): int {
        if ($this->listener !== null) {
            throw new \LogicException('relay_already_listening');
        }
        $errno = 0;
        $errstr = '';
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN);
        if (!is_resource($server)) {
            throw new \RuntimeException('relay_loopback_unavailable');
        }
        $this->listener = $server;
        $name = stream_socket_get_name($server, false);
        $port = is_string($name) ? (int) substr(strrchr($name, ':'), 1) : 0;
        if ($port < 1024 || $port > 65535) {
            $this->close();
            throw new \RuntimeException('relay_port_invalid');
        }
        return $port;
    }

    /**
     * Hostinger disallows even PHP-to-PHP loopback TCP connections. A private
     * per-capture AF_UNIX socket avoids host TCP without relaxing guest policy.
     * The directory is mode 0700, socket 0600, and helper authentication
     * remains mandatory. Neither path nor auth token is exposed to the guest.
     */
    public function listen_unix(): string {
        if ($this->listener !== null) {
            throw new \LogicException('relay_already_listening');
        }
        $this->helperSpawned = false;
        $directory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) .
            DIRECTORY_SEPARATOR . 'mcpq-' . bin2hex(random_bytes(12));
        $socket = $directory . DIRECTORY_SEPARATOR . 'relay.sock';
        // Linux sockaddr_un.sun_path is typically 108 bytes including NUL.
        // Leave headroom for the terminating byte and platform constraints.
        if (strlen($socket) > 95 || !@mkdir($directory, 0700)) {
            throw new \RuntimeException('relay_unix_directory_unavailable');
        }
        $this->unixDirectory = $directory;
        $this->unixSocket = $socket;
        if (!@chmod($directory, 0700) || is_link($directory)) {
            $this->close();
            throw new \RuntimeException('relay_unix_directory_unsafe');
        }
        $errno = 0;
        $errstr = '';
        $server = @stream_socket_server(
            'unix://' . $socket, $errno, $errstr,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN
        );
        if (!is_resource($server)) {
            $this->close();
            throw new \RuntimeException('relay_unix_socket_unavailable');
        }
        $this->listener = $server;
        if (!@chmod($socket, 0600) || is_link($socket)) {
            $this->close();
            throw new \RuntimeException('relay_unix_socket_unsafe');
        }
        return $socket;
    }

    /**
     * Persistent, per-capture virtio-serial transport, without QEMU host TCP.
     * QEMU's direct AF_UNIX connection is protected by a cryptographically
     * random directory restricted to the PHP worker's UID (mode 0700). The
     * guest sees neither the path nor the WordPress preview credentials.
     *
     * Protocol: BE32 request-line length + request line, then BE32 response
     * length + complete HTTP/1.1 response. There is NO guest-supplied host,
     * cookies, request body or upstream URL: respond() enforces the original
     * pinned, static-asset-only WordPress boundary for every frame.
     */
    public function poll_serial(): void {
        if (!is_resource($this->listener)) {
            return;
        }
        if (!is_resource($this->serialPeer)) {
            $peer = @stream_socket_accept($this->listener, 0);
            if (!is_resource($peer)) {
                return;
            }
            $this->serialPeer = $peer;
            stream_set_blocking($peer, false);
            ++$this->accepted;
        }
        $peer = $this->serialPeer;
        if ($this->serialSend !== '') {
            $written = @fwrite($peer, substr($this->serialSend, 0, 32768));
            if (is_int($written) && $written > 0) {
                $this->serialBytesSent = min(30000000, $this->serialBytesSent + $written);
                $this->serialSend = substr($this->serialSend, $written);
                if ($this->serialSend === '') {
                    ++$this->serialFramesSent;
                }
            }
            // Never handle another request while a large asset response is
            // pending, to bound memory and enforce serialized guest traffic.
            return;
        }
        $received = @fread($peer, 4096);
        if (is_string($received) && $received !== '') {
            $this->serialReceive .= $received;
        }
        if (@feof($peer) || strlen($this->serialReceive) > 4100) {
            fclose($peer);
            $this->serialPeer = null;
            $this->serialReceive = '';
            $this->serialSend = '';
            return;
        }
        if (strlen($this->serialReceive) < 4) {
            return;
        }
        $frame = unpack('Nbytes', substr($this->serialReceive, 0, 4));
        $length = is_array($frame) ? (int) $frame['bytes'] : 0;
        if ($length < 1 || $length > 2048) {
            ++$this->blocked;
            fclose($peer);
            $this->serialPeer = null;
            $this->serialReceive = '';
            return;
        }
        if (strlen($this->serialReceive) < 4 + $length) {
            return;
        }
        $request_line = substr($this->serialReceive, 4, $length);
        $this->serialReceive = substr($this->serialReceive, 4 + $length);
        $response = $this->respond($request_line);
        // respond() bounds bodies to <= 2 MiB. Add a conservative header cap.
        if (strlen($response) > 2105344) {
            $response = "HTTP/1.1 503 Service Unavailable\r\n" .
                "Content-Length: 0\r\nConnection: close\r\n\r\n";
        }
        $this->serialSend = pack('N', strlen($response)) . $response;
        ++$this->serialFramesQueued;
    }

    /** One connection per poll; caller must also drain the QEMU serial pipe. */
    public function poll(): void {
        if (!is_resource($this->listener)) {
            return;
        }
        $peer = @stream_socket_accept($this->listener, 0);
        if (!is_resource($peer)) {
            return;
        }
        ++$this->accepted;
        stream_set_timeout($peer, 1);
        $header = '';
        while (strlen($header) < self::MAX_HEADER && strpos($header, "\r\n\r\n") === false) {
            $part = fread($peer, min(2048, self::MAX_HEADER - strlen($header)));
            if ($part === false || $part === '') {
                break;
            }
            $header .= $part;
        }
        // Authenticate the *host helper*, never the guest. The Chrome
        // request remains unchanged; no secret is exposed to page content.
        $auth_line = 'MCP-RELAY-AUTH ' . $this->authToken . "\r\n";
        if (substr($header, 0, strlen($auth_line)) !== $auth_line ||
            !hash_equals($auth_line, substr($header, 0, strlen($auth_line)))) {
            ++$this->blocked;
            fclose($peer);
            return;
        }
        ++$this->authenticated;
        $http_header = substr($header, strlen($auth_line));
        $line = strpos($http_header, "\r\n") !== false ? substr($http_header, 0, strpos($http_header, "\r\n")) : '';
        $data = $this->respond($line);
        $offset = 0;
        while ($offset < strlen($data)) {
            $n = @fwrite($peer, substr($data, $offset, 8192));
            if (!is_int($n) || $n < 1) {
                break;
            }
            $offset += $n;
        }
        fclose($peer);
    }

    /** Aggregate only, never URL, path, host or response contents. */
    public function external_failure_metrics(): array {
        if (!$this->external) { return array(); }
        return array_merge(array_fill_keys(self::FAILURE_COUNTERS,0),$this->failureMetrics);
    }

    public function statistics(): array {
        return array('requests' => $this->requests, 'blocked' => $this->blocked, 'accepted' => $this->accepted, 'authenticated' => $this->authenticated, 'bytes_served' => $this->bytes, 'root_upstream_status' => $this->rootUpstreamStatus, 'root_document_result' => $this->rootDocumentResult, 'root_document_bytes' => $this->rootDocumentBytes, 'root_wire_bytes' => $this->rootWireBytes, 'root_content_encoding' => $this->rootContentEncoding, 'root_fetch_ms' => $this->rootFetchMillis, 'serial_frames_queued' => $this->serialFramesQueued, 'serial_frames_sent' => $this->serialFramesSent, 'serial_bytes_sent' => $this->serialBytesSent, 'serial_pending_bytes' => strlen($this->serialSend), 'upstream_failures' => $this->upstreamFailures, 'request_first_ms' => $this->firstRequestMillis, 'request_last_ms' => $this->lastRequestMillis, 'requests_after60s' => min(self::MAX_REQUESTS + 1, $this->requestsAfter60s));
    }

    /** Whether a native helper entered the private Unix transport path. */
    public function helper_spawned(): bool {
        return $this->helperSpawned;
    }

    public function close(): void {
        if (is_resource($this->serialPeer)) {
            fclose($this->serialPeer);
        }
        $this->serialPeer = null;
        $this->serialReceive = '';
        $this->serialSend = '';
        if (is_resource($this->listener)) {
            fclose($this->listener);
        }
        $this->listener = null;
        if ($this->unixDirectory !== null) {
            $marker = $this->unixDirectory . DIRECTORY_SEPARATOR . 'spawned';
            if (is_file($marker) && !is_link($marker)) {
                $this->helperSpawned = true;
                @unlink($marker);
            }
        }
        if ($this->unixSocket !== null) {
            @unlink($this->unixSocket);
            $this->unixSocket = null;
        }
        if ($this->unixDirectory !== null) {
            @rmdir($this->unixDirectory);
            $this->unixDirectory = null;
        }
    }

    public function __destruct() {
        $this->close();
    }
}
