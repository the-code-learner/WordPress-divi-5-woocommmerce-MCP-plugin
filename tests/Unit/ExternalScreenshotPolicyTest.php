<?php
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Tests\Unit;

use CodeLearner\Divi5WooCommerceMCP\Divi\ExternalScreenshotPolicy;
use PHPUnit\Framework\TestCase;

final class ExternalScreenshotPolicyTest extends TestCase {
    public function test_rejects_ambiguous_authorities_and_non_https(): void {
        foreach (array('http://example.org/', 'https://127.0.0.1/', 'https://169.254.169.254/',
            'https://[::1]/', 'https://localhost/', 'https://x.internal/', 'https://example.org:8443/',
            'https://user@example.org/', 'https://example.org@evil.org/', 'https://example.org./',
            'https://example.org\\@evil.org/', "https://example.org/\n", 'https://example.org/#x',
            'https://2130706433/', 'https://0x7f000001/', 'https://127.1/', 'https://example.org?x=1') as $url) {
            self::assertNull(ExternalScreenshotPolicy::host($url),$url);
        }
        self::assertSame('example.org',ExternalScreenshotPolicy::host('https://example.org/'));
        self::assertSame('example.org',ExternalScreenshotPolicy::host('https://example.org:443/assets/style.css'));
    }

    public function test_ip_policy_excludes_non_global_destinations(): void {
        foreach (array('0.0.0.0','10.1.2.3','100.64.0.1','127.0.0.1','169.254.169.254','172.16.0.1',
            '192.0.0.1','192.0.2.1','192.168.1.1','192.88.99.1','198.18.0.1','198.51.100.1','203.0.113.1',
            '224.0.0.1','240.0.0.1','255.255.255.255','::1','::ffff:127.0.0.1','2606:4700::1111') as $ip) {
            self::assertFalse(ExternalScreenshotPolicy::public_ipv4($ip),$ip);
        }
        self::assertTrue(ExternalScreenshotPolicy::public_ipv4('1.1.1.1'));
        self::assertTrue(ExternalScreenshotPolicy::public_ipv4('93.184.216.34'));
    }

    public function test_transport_failure_categories_never_expose_raw_errors(): void {
        foreach (array(6=>'dns',28=>'timeout',60=>'tls',7=>'transport',23=>'transport') as $errno=>$expected) {
            self::assertSame($expected,ExternalScreenshotPolicy::transport_failure($errno,false));
        }
        self::assertSame('size',ExternalScreenshotPolicy::transport_failure(23,true));
    }

    public function test_public_homepages_need_no_preconfigured_hosts(): void {
        foreach (array('https://example.org/', 'https://www.awwwards.com/', 'https://monument.tv') as $url) {
            self::assertTrue(ExternalScreenshotPolicy::root($url),$url);
        }
        foreach (array('http://example.org/', 'https://127.0.0.1/', 'https://example.internal/',
            'https://example.org:8443/', 'https://example.org/other', 'https://example.org/?q=1') as $url) {
            self::assertFalse(ExternalScreenshotPolicy::root($url),$url);
        }
        self::assertTrue(ExternalScreenshotPolicy::allowed('https://example.org/assets/style.css'));
        self::assertSame(array('status'=>0),ExternalScreenshotPolicy::fetch('https://127.0.0.1/'));
    }
}
