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

    public function test_default_policy_has_no_approved_hosts(): void {
        self::assertFalse(ExternalScreenshotPolicy::root('https://example.org/'));
        self::assertSame(array('status'=>0),ExternalScreenshotPolicy::fetch('https://example.org/'));
    }
}
