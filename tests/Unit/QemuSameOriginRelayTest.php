<?php
/**
 * Fail-closed QEMU browser same-origin relay tests.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\QemuSameOriginRelay;
use PHPUnit\Framework\TestCase;

final class QemuSameOriginRelayTest extends TestCase {
    private function relay(?callable $fetcher = null): QemuSameOriginRelay {
        return new QemuSameOriginRelay(
            'https://example.test/private-preview/?_divi_mcp_ss_sig=SENSITIVE',
            'https://example.test/',
            $fetcher
        );
    }

    public function test_only_fixed_document_and_public_static_asset_paths_are_authorized(): void {
        $relay = $this->relay();
        self::assertSame(
            'https://example.test/private-preview/?_divi_mcp_ss_sig=SENSITIVE',
            $relay->authorize('GET', '/')
        );
        self::assertSame(
            'https://example.test/wp-content/themes/Divi/style.css?ver=5.0',
            $relay->authorize('GET', '/wp-content/themes/Divi/style.css?ver=5.0')
        );
        self::assertSame(
            'https://example.test/wp-includes/js/jquery/jquery.min.js',
            $relay->authorize('GET', '/wp-includes/js/jquery/jquery.min.js')
        );
        foreach (array(
            '/?post=1', '/another-page/', '/wp-admin/', '/wp-login.php',
            '/wp-json/wp/v2/users', '/xmlrpc.php', '/wp-content/plugins/evil/run.php',
            '/wp-content/../wp-config.php', '/wp-content/%2e%2e/wp-config.php',
            '/wp-content/%252e%252e/escape.css',
            '/wp-content/%25252e%25252e/escape.css',
            '//evil.test/admin', 'http://evil.test/', '/wp-content/app.js?url=evil',
            '/wp-content/app.css?_divi_mcp_ss_sig=SENSITIVE',
            '/wp-content/x.css#fragment', '/wp-content\secret.css',
            '/wp-content/.env', '/wp-content/x.php.css/evil.php',
        ) as $bad) {
            self::assertNull($relay->authorize('GET', $bad), $bad);
        }
        self::assertNull($relay->authorize('POST', '/'));
    }

    public function test_external_upstream_failures_are_distinguished_without_resource_urls(): void {
        $responses=array(
            array('status'=>302),
            array('status'=>403),
            array('status'=>0,'failure'=>'size'),
            array('status'=>0,'failure'=>'dns'),
            array('status'=>503),
        );
        $relay=QemuSameOriginRelay::external('https://example.org/',static function(string $url) use (&$responses): array {
            return array_shift($responses);
        });
        foreach (array('/resource','/__mcp_public/https/cdn.example.net/secret?token=hidden','/big','/dns','/server') as $path) {
            self::assertStringContainsString('502 Bad Gateway',$relay->respond('GET '.$path.' HTTP/1.1'));
        }
        $d=$relay->external_failure_metrics();
        foreach (array('up_redirect','up_http_403','up_size','up_dns','up_http_5xx','up_cross_origin') as $key) {
            self::assertSame(1,$d[$key]);
        }
        self::assertSame(302,$d['up_first_http']);
        self::assertSame(503,$d['up_last_http']);
        self::assertSame(1,$d['up_first_index']);
        self::assertSame(5,$d['up_last_index']);
        self::assertStringNotContainsString('secret',(string)json_encode($d));
        self::assertStringNotContainsString('hidden',(string)json_encode($d));
    }

    public function test_external_public_resources_are_not_filtered_by_extension_query_or_origin(): void {
        $hits=array();
        $relay=QemuSameOriginRelay::external('https://example.org/',static function(string $url) use (&$hits): array {
            $hits[]=$url;
            return array('status'=>200,'mime'=>'video/mp4','body'=>'fixture');
        });
        foreach (array(
            '/api/public?theme=dark&size=1'=>'https://example.org/api/public?theme=dark&size=1',
            '/__mcp_public/https/cdn.example.net/library?build=2026&format=js'=>'https://cdn.example.net/library?build=2026&format=js',
            '/__mcp_public/https/cdn.example.net/video.mp4'=>'https://cdn.example.net/video.mp4',
        ) as $target=>$url) {
            self::assertSame($url,$relay->authorize('GET',$target));
            $response=$relay->respond('GET '.$target.' HTTP/1.1');
            self::assertStringContainsString('200 OK',$response);
            self::assertStringContainsString('Content-Type: video/mp4',$response);
            self::assertStringContainsString('Access-Control-Allow-Origin: *',$response);
        }
        foreach (array('/__mcp_public/https/127.0.0.1/x','/__mcp_public/https/169.254.169.254/x',
            '/__mcp_public/https/cdn.example.net:8443/x','/__mcp_public/https/user@cdn.example.net/x',
            '/__mcp_public/https/x.internal/x','//cdn.example.net/x','/__mcp_public/https/cdn.example.net/x#fragment') as $bad) {
            self::assertNull($relay->authorize('GET',$bad),$bad);
        }
        self::assertNull($relay->authorize('POST','/__mcp_public/https/cdn.example.net/library'));
        self::assertSame(3,count($hits));
        self::assertNull($this->relay()->authorize('GET','/__mcp_public/https/cdn.example.net/library'));
    }

    public function test_refuses_cross_origin_credentials_scheme_port_and_fragment(): void {
        foreach (array(
            'http://example.test/', 'https://example.test:444/',
            'https://example.test.evil.invalid/',
            'https://admin@example.test/',
            'file:///etc/passwd', 'https://example.test/#secret'
        ) as $url) {
            try {
                new QemuSameOriginRelay($url, 'https://example.test/');
                self::fail('Accepted unsafe document ' . $url);
            } catch (\InvalidArgumentException $expected) {
                self::assertSame('same_origin_frontend_required', $expected->getMessage());
            }
        }
    }

    public function test_rewrites_only_first_party_html_css_and_js_no_credentials_forwarded(): void {
        $requested = array();
        $relay = $this->relay(static function (string $url) use (&$requested): array {
            $requested[] = $url;
            return array(
                'status' => 200, 'mime' => 'text/html; charset=UTF-8',
                'body' => '<a href="https://example.test/page/">ok</a>' .
                    '<img src="https://example.test.evil.invalid/trap">' .
                    '<script src="https://example.test/wp-content/app.js"></script>',
            );
        });
        $html = $relay->respond('GET / HTTP/1.1');
        self::assertStringContainsString('HTTP/1.1 200 OK', $html);
        self::assertStringContainsString('http://10.0.2.100:8080/page/', $html);
        self::assertStringContainsString('https://example.test.evil.invalid/trap', $html);
        self::assertStringNotContainsString('SENSITIVE', $html);
        self::assertSame(1, count($requested));
        self::assertStringContainsString('SENSITIVE', $requested[0]);
    }

    public function test_root_factory_is_lazy_and_never_used_for_assets_or_invalid_requests(): void {
        $calls=0;
        $requested=array();
        $relay=new QemuSameOriginRelay('https://example.test/draft/?preview=true','https://example.test/',
            static function (string $url) use (&$requested): array {
                $requested[]=$url;
                return array('status'=>200,'mime'=>'text/html','body'=>'<p>actual document</p>');
            },static function () use (&$calls): string {
                ++$calls;
                return 'https://example.test/draft/?preview=true&_divi_mcp_screenshot=1&_divi_mcp_ss_post=259&_divi_mcp_ss_user=17&_divi_mcp_ss_exp=123&_divi_mcp_ss_target=target&_divi_mcp_ss_sig=private'.$calls;
            });
        self::assertSame(0,$calls);
        self::assertStringContainsString('403 Forbidden',$relay->respond('GET /another-page/ HTTP/1.1'));
        $relay->respond('GET /wp-content/a.css HTTP/1.1');
        self::assertSame(0,$calls);
        self::assertStringNotContainsString('private1',$relay->respond('GET / HTTP/1.1'));
        $relay->respond('GET / HTTP/1.1');
        self::assertSame(2,$calls);
        self::assertStringContainsString('private1',$requested[1]);
        self::assertStringContainsString('private2',$requested[2]);
    }

    public function test_root_factory_denial_never_fetches_unsigned_or_cross_origin_document(): void {
        foreach (array('', 'https://other.test/draft/', 'https://example.test/other/',
            'https://example.test/draft/',
            'https://example.test/draft/?post=999&_divi_mcp_screenshot=1&_divi_mcp_ss_post=259&_divi_mcp_ss_user=17&_divi_mcp_ss_exp=123&_divi_mcp_ss_target=target&_divi_mcp_ss_sig=private') as $invalid) {
            $relay=new QemuSameOriginRelay('https://example.test/draft/','https://example.test/',
                static function (): array { self::fail('Unauthorized upstream fetch'); },
                static function () use ($invalid): string { return $invalid; });
            self::assertStringContainsString('502 Bad Gateway',$relay->respond('GET / HTTP/1.1'));
            self::assertSame('preview_authorization_denied',$relay->statistics()['root_document_result']);
        }
    }

    public function test_refuses_guest_direct_private_requests_and_cross_origin_redirects(): void {
        $calls = 0;
        $relay = $this->relay(static function () use (&$calls): array {
            ++$calls;
            return array('status' => 302, 'mime' => 'text/html', 'body' => 'redirect');
        });
        self::assertStringContainsString('403 Forbidden', $relay->respond('GET /wp-admin/ HTTP/1.1'));
        self::assertStringContainsString('403 Forbidden', $relay->respond('GET http://169.254.169.254/ HTTP/1.1'));
        self::assertStringContainsString('502 Bad Gateway', $relay->respond('GET / HTTP/1.1'));
        self::assertSame(1, $calls);
        self::assertSame(2, $relay->statistics()['blocked']);
    }

    public function test_limits_payload_and_rejects_non_html_document(): void {
        $relay = $this->relay(static function (): array {
            return array('status' => 200, 'mime' => 'text/plain', 'body' => 'not html');
        });
        self::assertStringContainsString('502 Bad Gateway', $relay->respond('GET / HTTP/1.1'));
        $huge = $this->relay(static function (): array {
            return array('status' => 200, 'mime' => 'text/css', 'body' => str_repeat('x', 2097153));
        });
        self::assertStringContainsString('502 Bad Gateway', $huge->respond('GET /wp-content/x.css HTTP/1.1'));
    }

    public function test_relay_authentication_is_unguessable_and_not_exposed_in_responses(): void {
        $relay = $this->relay();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $relay->auth_token());
        self::assertNotSame($relay->auth_token(), $this->relay()->auth_token());
        $resp = $relay->respond('GET /wp-admin/ HTTP/1.1');
        self::assertStringNotContainsString($relay->auth_token(), $resp);
    }

    public function test_local_http_request_without_secret_is_discarded(): void {
        if (!function_exists('stream_socket_server')) {
            self::markTestSkipped('Sockets unavailable.');
        }
        $relay = $this->relay();
        $port = $relay->listen();
        $client = stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 2);
        self::assertIsResource($client);
        fwrite($client, "GET / HTTP/1.1\r\nHost: localhost\r\n\r\n");
        $relay->poll();
        self::assertSame(1, $relay->statistics()['blocked']);
        self::assertSame(1, $relay->statistics()['accepted']);
        self::assertSame(0, $relay->statistics()['authenticated']);
        self::assertSame(0, $relay->statistics()['requests']);
        fclose($client);
        $relay->close();
    }

    public function test_local_http_request_with_helper_secret_is_authorized(): void {
        if (!function_exists('stream_socket_server')) {
            self::markTestSkipped('Sockets unavailable.');
        }
        $relay = $this->relay(static function (string $url): array {
            return array('status'=>200, 'mime'=>'text/html', 'body'=>'<body>OK</body>');
        });
        $port = $relay->listen();
        $client = stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 2);
        self::assertIsResource($client);
        fwrite($client, "MCP-RELAY-AUTH " . $relay->auth_token() .
            "\r\nGET / HTTP/1.1\r\nHost: localhost\r\n\r\n");
        $relay->poll();
        stream_set_timeout($client, 2);
        $response = stream_get_contents($client);
        self::assertStringContainsString('200 OK', $response);
        self::assertStringContainsString('<body>OK</body>', $response);
        self::assertStringNotContainsString($relay->auth_token(), $response);
        self::assertSame(1, $relay->statistics()['accepted']);
        self::assertSame(1, $relay->statistics()['authenticated']);
        self::assertSame(1, $relay->statistics()['requests']);
        fclose($client);
        $relay->close();
    }

    public function test_private_unix_relay_authenticates_and_removes_socket_on_close(): void {
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('stream_socket_server')) {
            self::markTestSkipped('Unix sockets unavailable.');
        }
        $relay = $this->relay(static function (): array {
            throw new \RuntimeException('forbidden_probe_must_not_reach_upstream');
        });
        $socket = $relay->listen_unix();
        $dir = dirname($socket);
        self::assertTrue(file_exists($socket));
        self::assertTrue(is_dir($dir));
        self::assertSame(0700, fileperms($dir) & 0777);
        self::assertSame(0600, fileperms($socket) & 0777);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client('unix://' . $socket, $errno, $errstr, 2);
        self::assertIsResource($client);
        fwrite($client, "MCP-RELAY-AUTH " . $relay->auth_token() .
            "\r\nGET /wp-admin/ HTTP/1.1\r\nHost: localhost\r\n\r\n");
        $relay->poll();
        stream_set_timeout($client, 2);
        $response = stream_get_contents($client);
        self::assertStringContainsString('403 Forbidden', $response);
        self::assertSame(1, $relay->statistics()['accepted']);
        self::assertSame(1, $relay->statistics()['authenticated']);
        self::assertSame(1, $relay->statistics()['blocked']);
        fclose($client);
        $relay->close();
        self::assertFalse(file_exists($socket));
        self::assertFalse(file_exists($dir));
    }

    public function test_virtio_serial_frames_allow_only_pinned_origin_and_multiple_assets(): void {
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('stream_socket_server')) {
            self::markTestSkipped('Unix sockets unavailable.');
        }
        $relay = $this->relay(static function (string $url): array {
            return array('status'=>200, 'mime'=>'text/html', 'body'=>'<body>OK</body>');
        });
        $path = $relay->listen_unix();
        $errno = 0;
        $error = '';
        $peer = @stream_socket_client('unix://' . $path, $errno, $error, 2);
        self::assertIsResource($peer);
        stream_set_blocking($peer, false);
        $relay->poll_serial();
        foreach (array(
            'GET / HTTP/1.1' => '200 OK',
            'GET /wp-admin/ HTTP/1.1' => '403 Forbidden',
        ) as $line => $expected) {
            $frame = pack('N', strlen($line)) . $line;
            self::assertSame(strlen($frame), fwrite($peer, $frame));
            $buffer = '';
            for ($i = 0; $i < 300; $i++) {
                $relay->poll_serial();
                $chunk = @fread($peer, 8192);
                if (is_string($chunk) && $chunk !== '') {
                    $buffer .= $chunk;
                }
                if (strlen($buffer) >= 4) {
                    $size = unpack('Nbytes', substr($buffer, 0, 4));
                    if (strlen($buffer) >= 4 + $size['bytes']) {
                        self::assertStringContainsString($expected, substr($buffer, 4, $size['bytes']));
                        break;
                    }
                }
                usleep(1000);
            }
            self::assertGreaterThan(4, strlen($buffer));
        }
        self::assertSame(1, $relay->statistics()['accepted']);
        self::assertSame(2, $relay->statistics()['requests']);
        self::assertSame(1, $relay->statistics()['blocked']);
        self::assertSame(2, $relay->statistics()['serial_frames_queued']);
        self::assertSame(2, $relay->statistics()['serial_frames_sent']);
        self::assertGreaterThan(0, $relay->statistics()['serial_bytes_sent']);
        self::assertSame(0, $relay->statistics()['serial_pending_bytes']);
        self::assertSame(strlen('<body>OK</body>'), $relay->statistics()['root_document_bytes']);
        fclose($peer);
        $relay->close();
        self::assertFalse(file_exists($path));
    }

    public function test_private_guest_helper_spawn_marker_is_boolean_and_cleaned(): void {
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('stream_socket_server')) {
            self::markTestSkipped('Unix sockets unavailable.');
        }
        $relay = $this->relay();
        $socket = $relay->listen_unix();
        $marker = dirname($socket) . '/spawned';
        self::assertFalse($relay->helper_spawned());
        self::assertSame(0, file_put_contents($marker, ''));
        chmod($marker, 0600);
        $relay->close();
        self::assertTrue($relay->helper_spawned());
        self::assertFalse(file_exists($marker));
        self::assertFalse(file_exists($socket));
        self::assertFalse(file_exists(dirname($socket)));
    }

    public function test_qemu_native_stderr_maps_to_only_fixed_classes(): void {
        $reflection = new \ReflectionClass(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class);
        $method = $reflection->getMethod('classify_qemu_host_stderr');
        $method->setAccessible(true);
        foreach (array(
            '' => 'none',
            'guestfwd failed to spawn child /private/path/token' => 'guestfwd_spawn',
            'slirp network setup failed for user-net' => 'user_net',
            'socket: permission denied /private/path/token' => 'socket_denied',
            'connect failed /private/path/token' => 'socket_error',
            'resource temporarily unavailable' => 'resource',
            'invalid guest forwarding rule' => 'config',
            '/private/path/TOKEN-DO-NOT-EXPOSE' => 'other',
        ) as $raw => $expected) {
            $result = $method->invoke(null, $raw);
            self::assertSame($expected, $result);
            self::assertStringNotContainsString('TOKEN', $result);
            self::assertStringNotContainsString('/private', $result);
        }
    }

    public function test_empty_relay_has_no_guest_request_timestamps(): void {
        $stats = $this->relay()->statistics();
        self::assertSame(-1, $stats['request_first_ms']);
        self::assertSame(-1, $stats['request_last_ms']);
        self::assertSame(0, $stats['requests_after60s']);
    }

    public function test_diagnostic_counters_reveal_no_urls_html_or_preview_secrets(): void {
        $relay = $this->relay(static function (string $url): array {
            return array('status'=>502, 'mime'=>'text/html', 'body'=>'secret=' . $url);
        });
        self::assertStringContainsString('502 Bad Gateway', $relay->respond('GET / HTTP/1.1'));
        $stats = $relay->statistics();
        self::assertSame(502, $stats['root_upstream_status']);
        self::assertSame(0, $stats['root_document_bytes']);
        self::assertSame(0, $stats['serial_frames_sent']);
        self::assertSame(0, $stats['serial_bytes_sent']);
        self::assertSame(1, $stats['upstream_failures']);
        self::assertSame(1, $stats['requests']);
        self::assertSame(0, $stats['accepted']);
        self::assertSame(0, $stats['authenticated']);
        self::assertGreaterThanOrEqual(0, $stats['request_first_ms']);
        self::assertGreaterThanOrEqual($stats['request_first_ms'], $stats['request_last_ms']);
        self::assertLessThanOrEqual(135000, $stats['request_last_ms']);
        self::assertSame(0, $stats['requests_after60s']);
        self::assertStringNotContainsString('secret', json_encode($stats));
        self::assertStringNotContainsString('example.test', json_encode($stats));
        self::assertStringNotContainsString($relay->auth_token(), json_encode($stats));
    }

    public function test_helper_exit_codes_are_fixed_safe_failure_classes(): void {
        $reflect = new \ReflectionClass(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class);
        $method = $reflect->getMethod('classify_helper_exit');
        $method->setAccessible(true);
        foreach (array(
            20 => 'env_invalid', 21 => 'env_invalid',
            22 => 'addr_invalid', 23 => 'socket_failed',
            24 => 'connect_failed', 25 => 'auth_write_failed',
            26 => 'auth_write_failed', 27 => 'auth_write_failed',
            126 => 'exec_failed', 127 => 'exec_failed',
            28 => 'connect_refused', 29 => 'connect_denied',
            30 => 'connect_unreachable', 31 => 'connect_resource',
            32 => 'connect_addr_unavailable',
            33 => 'socket_denied', 34 => 'socket_resource',
            0 => 'no_accept', 77 => 'exit_other',
        ) as $exit => $expected) {
            self::assertSame($expected, $method->invoke(null, $exit, false, false));
        }
        self::assertSame('signal', $method->invoke(null, 139, true, false));
        self::assertSame('timeout', $method->invoke(null, null, false, true));
    }

    public function test_php_local_tcp_control_returns_only_fixed_status(): void {
        if (!function_exists('stream_socket_server') || !function_exists('stream_socket_client')) {
            self::markTestSkipped('Local sockets unavailable.');
        }
        $reflect = new \ReflectionClass(\CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class);
        $method = $reflect->getMethod('probe_php_loopback');
        $method->setAccessible(true);
        $result = $method->invoke(null);
        self::assertContains($result, array('pass', 'listen_failed', 'connect_failed', 'accept_failed'));
        self::assertSame('pass', $result);
    }

    public function test_listens_only_on_loopback_with_random_port(): void {
        if (!function_exists('stream_socket_server')) {
            self::markTestSkipped('Local loopback sockets unavailable.');
        }
        $relay = $this->relay();
        $port = $relay->listen();
        self::assertGreaterThanOrEqual(1024, $port);
        self::assertLessThanOrEqual(65535, $port);
        $relay->close();
    }

    public function test_root_document_status_is_fail_closed_and_redacted(): void {
        $good = $this->relay(static function (): array {
            return array('status'=>200, 'mime'=>'text/html; charset=UTF-8', 'body'=>'<html>ok</html>');
        });
        self::assertStringContainsString('200 OK', $good->respond('GET / HTTP/1.1'));
        self::assertSame('ok', $good->statistics()['root_document_result']);

        $samples = array(
            array('status'=>503, 'mime'=>'text/html', 'body'=>'down'),
            array('status'=>200, 'mime'=>'text/html'),
            array('status'=>200, 'mime'=>'text/html', 'body'=>''),
            array('status'=>200, 'mime'=>'text/html', 'body'=>str_repeat('x', 2097153)),
            array('status'=>200, 'mime'=>'text/plain', 'body'=>'binary'),
            array('status'=>200, 'mime'=>'text/css', 'body'=>'style{}'),
        );
        $expected = array(
            'upstream_non200', 'invalid_response', 'empty_document',
            'body_too_large', 'mime_unsupported', 'document_not_html',
        );
        $gate = new \ReflectionMethod(
            \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class,
            'root_document_failure'
        );
        $gate->setAccessible(true);
        self::assertNull($gate->invoke(null, $good->statistics()));
        foreach ($samples as $i => $sample) {
            $relay = $this->relay(static function () use ($sample): array {
                return $sample;
            });
            self::assertStringContainsString('502 Bad Gateway', $relay->respond('GET / HTTP/1.1'));
            $stats = $relay->statistics();
            self::assertSame($expected[$i], $stats['root_document_result']);
            $failure = $gate->invoke(null, $stats);
            self::assertFalse($failure['success']);
            self::assertSame('qemu_capture_document_unavailable', $failure['error_code']);
            self::assertStringContainsString('result='.$expected[$i], $failure['warnings'][0]);
            self::assertStringNotContainsString('example.test', json_encode($failure));
            self::assertStringNotContainsString('SENSITIVE', json_encode($failure));
        }
    }

    public function test_root_gate_never_trusts_missing_or_unsanitized_results(): void {
        $gate = new \ReflectionMethod(
            \CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotEngine::class,
            'root_document_failure'
        );
        $gate->setAccessible(true);
        foreach (array(
            array(),
            array('root_document_result'=>'bad/raw/url', 'root_upstream_status'=>999),
            array('root_document_result'=>'ok', 'root_upstream_status'=>502),
        ) as $stats) {
            $failure = $gate->invoke(null, $stats);
            self::assertSame('qemu_capture_document_unavailable', $failure['error_code']);
            self::assertStringNotContainsString('bad/raw/url', json_encode($failure));
        }
    }

    public function test_large_authorized_html_is_gzipped_without_relaxing_uncompressed_bounds(): void {
        if (!function_exists('gzencode') || !function_exists('gzdecode')) {
            self::markTestSkipped('zlib unavailable');
        }
        $body = '<!doctype html><body>' . str_repeat(
            '<!-- WordPress Divi serialized HTML markup: data-controller="mcp">', 5000
        ) . '<p>REAL_PAGE</p></body>';
        self::assertGreaterThan(300000, strlen($body));
        $relay = $this->relay(static function () use ($body): array {
            return array('status'=>200, 'mime'=>'text/html; charset=UTF-8', 'body'=>$body);
        });
        $response = $relay->respond('GET / HTTP/1.1');
        self::assertStringContainsString('HTTP/1.1 200 OK', $response);
        self::assertStringContainsString("\r\nContent-Encoding: gzip\r\n", $response);
        $split = explode("\r\n\r\n", $response, 2);
        self::assertCount(2, $split);
        self::assertSame($body, gzdecode($split[1]));
        self::assertLessThan(30000, strlen($split[1]));
        self::assertStringContainsString('Content-Length: ' . strlen($split[1]), $split[0]);
        $stats = $relay->statistics();
        self::assertSame('ok', $stats['root_document_result']);
        self::assertSame('gzip', $stats['root_content_encoding']);
        self::assertSame(strlen($body), $stats['root_document_bytes']);
        self::assertSame(strlen($split[1]), $stats['root_wire_bytes']);
        self::assertSame(strlen($body), $stats['bytes_served']);
        self::assertStringNotContainsString('SENSITIVE', json_encode($stats));
        self::assertStringNotContainsString('example.test', json_encode($stats));

        // Compression must NEVER make an oversized original document valid.
        $oversized = $this->relay(static function (): array {
            return array('status'=>200, 'mime'=>'text/html',
                'body'=>str_repeat('x', 2097153));
        });
        $rejected = $oversized->respond('GET / HTTP/1.1');
        self::assertStringContainsString('502 Bad Gateway', $rejected);
        self::assertStringNotContainsString('Content-Encoding: gzip', $rejected);
        self::assertSame('body_too_large', $oversized->statistics()['root_document_result']);
    }

}
