<?php
// phpcs:disable -- Private, bounded screenshot job lifecycle; security regression tested separately.
/**
 * One asynchronous real-browser screenshot job per WordPress site.
 * WP-Cron runs the existing authenticated ScreenshotRenderer, not a new
 * renderer. Never persist a signed preview URL, cookie, or OAuth token.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

use CodeLearner\Divi5WooCommerceMCP\Security\DelegatedPermissions;

require_once __DIR__ . '/QemuCaptureProgress.php';
require_once __DIR__ . '/ScreenshotPresets.php';
require_once __DIR__ . '/ExternalScreenshotPolicy.php';

final class QemuScreenshotJobs {
    private const RUN = 'divi5_wc_mcp_capture_job_run';
    private const CLEAN = 'divi5_wc_mcp_capture_job_cleanup';
    private const TTL = 900;
    private const PENDING_LIMIT = 300;
    private const RUNNING_LIMIT = 240;
    private const MAX_REQUEUES = 2;
    private const REQUEUE_INTERVAL = 15;
    private const MAX_RESULT = 36700160;
    private const HISTORY_LIMIT = 10;

    public static function hooks(): void {
        add_action(self::RUN, array(self::class, 'run'));
        add_action(self::CLEAN, array(self::class, 'cleanup'));
    }

    private static function error(string $code): array {
        return array('success' => false, 'error_code' => $code, 'error_message' => null);
    }

    private static function authorized(int $post): bool {
        return DelegatedPermissions::can('manage_options')
            && DelegatedPermissions::can('edit_post', $post) && $post > 0;
    }

    private static function authorized_state(array $s): bool {
        if (($s['request']['source_type']??'internal')==='external') {
            return $s['post_id']===0 && DelegatedPermissions::can('manage_options')
                && ExternalScreenshotPolicy::root($s['request']['url']??'');
        }
        return self::authorized($s['post_id']);
    }

    private static function valid_id(string $id): bool {
        return preg_match('/^[a-f0-9]{32}$/D', $id) === 1;
    }

    private static function site_key(): string {
        return hash('sha256', home_url('/') . ':' . get_current_blog_id());
    }

    /** Independent installation identity, not a request URL or header. */
    private static function installation_identity(): ?string {
        global $wpdb;
        $root=realpath((string)ABSPATH);
        if (!is_string($root) || !is_object($wpdb) || !is_string($wpdb->prefix??null)
            || !defined('DB_NAME') || !defined('DB_HOST')) { return null; }
        $parts=array($root,(string)get_current_blog_id(),$wpdb->prefix,(string)DB_NAME,(string)DB_HOST);
        $encoded=json_encode($parts,JSON_UNESCAPED_SLASHES);
        return is_string($encoded)?hash('sha256',$encoded):null;
    }

    private static function context_url($url): bool {
        if (!is_string($url) || strlen($url)>2048 || preg_match('/[\\x00-\\x20\\x7f]/',$url)
            || strpos($url,chr(92))!==false || substr($url,-1)!=='/') { return false; }
        $p=parse_url($url);
        return is_array($p) && in_array($p['scheme']??'',array('http','https'),true)
            && is_string($p['host']??null) && strlen($p['host'])<=253
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]*$/D',$p['host'])
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['query']) && !isset($p['fragment'])
            && (!isset($p['port']) || ($p['port']>=1 && $p['port']<=65535));
    }

    /** CLI-only, authenticated context recovery. No URL from argv or MCP. */
    public static function run_local_context(string $id,string $evidence): int {
        if (PHP_SAPI!=='cli' || !self::valid_id($id) || !defined('ABSPATH')
            || !function_exists('is_multisite') || is_multisite()) { return 70; }
        $runtime=QemuRuntimeStore::private_bundle_root((string)ABSPATH);
        if ($runtime==='') { return 71; }
        $base=dirname(dirname($runtime));
        $dir=dirname($evidence);
        $name=basename($dir);
        if (dirname($dir)!==$base || !preg_match('/^capture-jobs-([a-f0-9]{64})$/D',$name,$match)
            || $evidence!==$dir.'/local-'.$id || realpath($evidence)!==$evidence) { return 71; }
        foreach (array($base,$dir,$evidence) as $path) {
            $mode=@fileperms($path);
            if (is_link($path) || !is_dir($path) || !is_int($mode) || ($mode&0077)!==0) { return 71; }
        }
        // Verify the exact directory's signed state first, without changing WP context.
        $reason=null;
        $s=self::read_state($dir,$reason,$match[1]);
        if ($s===null) { return $reason??73; }
        if (!hash_equals($s['id'],$id) || self::phase($s,time())!=='pending') { return 76; }
        if (!is_int($s['local_dispatch_at']??null)) { return 77; }
        $context=$s['local_context']??null;
        // Legacy signed jobs may run only when the original native identity matches.
        if (!is_array($context)) { return hash_equals($match[1],self::site_key())?self::run($id,true):79; }
        $installation=self::installation_identity();
        if ($installation===null || !is_string($context['installation']??null)
            || !hash_equals($installation,$context['installation'])
            || !self::context_url($context['home']??null) || !self::context_url($context['site_url']??null)
            || !hash_equals($match[1],hash('sha256',$context['home'].':'.get_current_blog_id()))) { return 79; }
        // These are the dispatcher-authenticated effective WP options, never
        // arbitrary caller URLs. Scope the restoration to this CLI invocation.
        $home=static function() use ($context):string { return rtrim($context['home'],'/'); };
        $site=static function() use ($context):string { return rtrim($context['site_url'],'/'); };
        $previous=get_current_user_id();
        $https=$_SERVER['HTTPS']??null;
        wp_set_current_user($s['owner']);
        if (!self::authorized_state($s)) { wp_set_current_user($previous); return 79; }
        $_SERVER['HTTPS']=strpos($context['home'],'https://')===0?'on':'off';
        add_filter('option_home',$home,PHP_INT_MAX);
        add_filter('option_siteurl',$site,PHP_INT_MAX);
        try {
            // Fail closed on any remaining plugin filters or scheme mismatch.
            if (home_url('/')!==$context['home'] || site_url('/')!==$context['site_url']
                || self::directory(false)!==$dir) { return 79; }
            // Normal run rechecks the signed state, job ID, lock and permissions.
            return self::run($id,true);
        } finally {
            remove_filter('option_home',$home,PHP_INT_MAX);
            remove_filter('option_siteurl',$site,PHP_INT_MAX);
            if ($https===null) { unset($_SERVER['HTTPS']); } else { $_SERVER['HTTPS']=$https; }
            wp_set_current_user($previous);
        }
    }

    /** A fixed sibling of the canonical WP root, never an upload or URL. */
    private static function directory(bool $create): ?string {
        if (!defined('ABSPATH')) { return null; }
        $runtime = QemuRuntimeStore::private_bundle_root((string) ABSPATH);
        if ($runtime === '') { return null; }
        $base = dirname(dirname($runtime));
        // Refuse storage underneath the actual web server document root,
        // including subdirectory WordPress installations.
        $web = isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])
            ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        if (is_string($web) && ($base === $web
            || strpos($base . '/', rtrim($web, '/') . '/') === 0)) { return null; }
        $site = self::site_key();
        $dir = $base . '/capture-jobs-' . $site;
        foreach (array($base, $dir) as $path) {
            if (is_link($path)) { return null; }
            if (!is_dir($path) && (!$create || !@mkdir($path, 0700))) { return null; }
            if ($create && !@chmod($path, 0700)) { return null; }
            clearstatcache(true, $path);
            $mode = @fileperms($path);
            if (!is_int($mode) || ($mode & 0077) !== 0 || !is_dir($path)) { return null; }
        }
        return $dir;
    }

    private static function lock(string $dir) {
        $path = $dir . '/job.lock';
        if (is_link($path) || (file_exists($path) && !is_file($path))) { return null; }
        $handle = @fopen($path, 'c+b');
        if (!$handle) { return null; }
        if (!@chmod($path, 0600) || !flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        return $handle;
    }

    private static function unlock($handle): void {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /** Read-only nonblocking lock observation. Never unlink or break a lock. */
    private static function lock_held(string $dir): ?bool {
        $path = $dir . '/job.lock';
        if (is_link($path) || !is_file($path)) { return null; }
        $handle = @fopen($path, 'r+b');
        if (!$handle) { return null; }
        $would_block = 0;
        $acquired = flock($handle, LOCK_EX | LOCK_NB, $would_block);
        if ($acquired) { flock($handle, LOCK_UN); }
        fclose($handle);
        return $acquired ? false : ($would_block ? true : null);
    }

    private static function atomic_write(string $path, string $data): bool {
        $tmp = $path . '.tmp';
        if (is_link($path) || is_link($tmp)
            || (file_exists($path) && !is_file($path))
            || (file_exists($tmp) && !is_file($tmp))) { return false; }
        $old = umask(0077);
        try {
            if (@file_put_contents($tmp, $data, LOCK_EX) !== strlen($data)
                || !@chmod($tmp, 0600) || !@rename($tmp, $path)) {
                @unlink($tmp);
                return false;
            }
            return true;
        } finally { umask($old); }
    }

    private static function read_state(string $dir, ?int &$reason = null, ?string $expected_site = null, ?int $slot = null): ?array {
        $reason = 73;
        $path = $slot === null ? $dir . '/state.json' : self::history_path($dir,$slot,'state');
        if (!is_file($path) || is_link($path) || @filesize($path) > 32768) { return null; }
        $raw = @file_get_contents($path);
        $signed = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($signed) || !isset($signed['state'], $signed['hmac'])
            || !is_array($signed['state']) || !is_string($signed['hmac'])) { return null; }
        $reason = 74;
        $encoded = json_encode($signed['state'], JSON_UNESCAPED_SLASHES);
        $secret = wp_salt('auth');
        if (!is_string($encoded) || strlen($secret) < 32
            || !hash_equals(hash_hmac('sha256', $encoded, $secret), $signed['hmac'])) { return null; }
        $reason = 75;
        $s = $signed['state'];
        return isset($s['id'], $s['owner'], $s['post_id'], $s['created'], $s['phase'])
            && is_string($s['id']) && self::valid_id($s['id'])
            && is_int($s['owner']) && $s['owner'] > 0 && is_int($s['post_id']) && ($s['post_id'] > 0 || ($s['post_id']===0 && ($s['request']['source_type']??'')==='external'))
            && is_int($s['created']) && is_string($s['phase'])
            && ($s['site'] ?? '') === ($expected_site ?? self::site_key()) ? $s : null;
    }

    private static function save_state(string $dir, array $state, ?int $slot = null): bool {
        $encoded = json_encode($state, JSON_UNESCAPED_SLASHES);
        $secret = wp_salt('auth');
        if (!is_string($encoded) || strlen($secret) < 32) { return false; }
        $signed = json_encode(array('state' => $state,
            'hmac' => hash_hmac('sha256', $encoded, $secret)), JSON_UNESCAPED_SLASHES);
        return is_string($signed) && self::atomic_write($slot === null ? $dir . '/state.json' : self::history_path($dir,$slot,'state'), $signed);
    }


    // Fixed slots bound the number of retained files even after a crash.
    // The signed state authenticates the owner, site, sequence and PNG digest.
    private static function history_path(string $dir, int $slot, string $kind): string {
        return $dir . '/history-' . $slot . '.' . $kind . '.json';
    }

    private static function history_states(string $dir): array {
        $states=array();
        for ($i=0;$i<self::HISTORY_LIMIT;++$i) {
            $reason=null;
            $s=self::read_state($dir,$reason,null,$i);
            if ($s===null || $s['phase']!=='completed' || ($s['history_slot']??null)!==$i ||
                !is_int($s['history_seq']??null) || $s['history_seq']<1 ||
                !is_string($s['result_sha256']??null) ||
                !preg_match('/^[a-f0-9]{64}$/D',$s['result_sha256'])) { continue; }
            $path=self::history_path($dir,$i,'result');
            if (is_link($path) || !is_file($path) || @filesize($path)>self::MAX_RESULT) { continue; }
            $states[]=$s;
        }
        usort($states,static function(array $a,array $b): int { return $b['history_seq'] <=> $a['history_seq']; });
        return $states;
    }

    private static function retained_state(string $dir,string $id): ?array {
        foreach (self::history_states($dir) as $s) {
            if (hash_equals($s['id'],$id)) { return $s; }
        }
        return null;
    }

    // Only called under the existing exclusive worker lock. Publish result
    // first, then its signed metadata; a torn write is rejected by digest.
    private static function retain(string $dir,array &$s,string $json): bool {
        if (strlen($json)>self::MAX_RESULT || $s['phase']!=='completed' ||
            !hash_equals($s['result_sha256'],hash('sha256',$json))) { return false; }
        $states=self::history_states($dir);
        foreach ($states as $known) {
            if ($known['id']===$s['id']) { $s=$known; return true; }
        }
        $used=array_column($states,'history_slot');
        $slot=null;
        for ($i=0;$i<self::HISTORY_LIMIT;++$i) {
            if (!in_array($i,$used,true)) { $slot=$i; break; }
        }
        if ($slot===null) { $slot=$states[count($states)-1]['history_slot']; }
        $next=$s;
        $next['history_slot']=$slot;
        $next['history_seq']=($states[0]['history_seq']??0)+1;
        if (!self::atomic_write(self::history_path($dir,$slot,'result'),$json) ||
            !self::save_state($dir,$next,$slot)) { return false; }
        $s=$next;
        return true;
    }

    // Migrate a verified pre-history result on replacement or job cleanup.
    private static function retain_legacy(string $dir,?array $s): bool {
        if ($s===null || $s['phase']!=='completed' || isset($s['history_slot'])) { return true; }
        $path=$dir.'/result.json';
        if (!is_file($path) || is_link($path) || @filesize($path)>self::MAX_RESULT) { return true; }
        $json=@file_get_contents($path);
        if (!is_string($json) || !is_string($s['result_sha256']??null) ||
            !hash_equals($s['result_sha256'],hash('sha256',$json))) { return true; }
        return self::retain($dir,$s,$json);
    }

    public static function history(): array {
        if (!DelegatedPermissions::can('manage_options')) { return self::error('forbidden'); }
        $dir=self::directory(false);
        $items=array();
        if ($dir!==null) {
            $states=self::history_states($dir);
            $current=self::read_state($dir);
            if ($current!==null && $current['phase']==='completed' && !isset($current['history_slot']) &&
                self::phase($current,time())==='completed') { array_unshift($states,$current); }
            foreach (array_slice($states,0,self::HISTORY_LIMIT) as $s) {
                if (!self::owned($s,$s['id'])) { continue; }
                $items[]=array('job_id'=>$s['id'],'post_id'=>$s['post_id'],'source_type'=>$s['request']['source_type']??'internal','url'=>$s['request']['url']??null,
                    'finished_at'=>$s['finished']??null,'preset'=>$s['request']['preset']??'custom',
                    'image_width'=>$s['image_width']??null,'image_height'=>$s['image_height']??null,
                    'image_byte_size'=>$s['image_byte_size']??null,
                    'javascript_enabled'=>$s['request']['javascript']??null,
                    'full_page_truncated'=>$s['full_page_truncated']??null,
                    'anchor_applied'=>$s['anchor_applied']??null);
            }
        }
        return array('success'=>true,'items'=>$items,'retention_limit'=>self::HISTORY_LIMIT,
            'error_code'=>null,'error_message'=>null);
    }

    private static function phase(array $s, int $now): string {
        if ($s['phase']==='completed' && isset($s['history_slot'])) { return 'completed'; }
        if ($now >= $s['created'] + self::TTL) { return 'expired'; }
        if ($s['phase'] === 'pending' && $now >= $s['created'] + self::PENDING_LIMIT) { return 'stalled'; }
        if ($s['phase'] === 'running' && $now >= (int) ($s['started'] ?? $s['created']) + self::RUNNING_LIMIT) {
            return 'stalled';
        }
        return $s['phase'];
    }

    private static function public_state(array $s): array {
        $phase = self::phase($s, time());
        $failed = in_array($phase, array('failed', 'stalled', 'expired'), true);
        return array('success' => !$failed, 'job_id' => $s['id'], 'post_id' => $s['post_id'],
            'source_type'=>$s['request']['source_type']??'internal','url'=>$s['request']['url']??null,
            'state' => $phase, 'created_at' => $s['created'],
            'local_dispatch_at' => $s['local_dispatch_at'] ?? null,
            'requeue_count' => min(self::MAX_REQUEUES, max(0, (int)($s['requeue_count'] ?? 0))),
            'started_at' => $s['started'] ?? null, 'finished_at' => $s['finished'] ?? null,
            'heartbeat_at' => $s['heartbeat_at'] ?? null, 'worker_stage' => $s['worker_stage'] ?? null,
            'worker_progress' => $s['worker_progress'] ?? array(),
            'fatal_observed' => $s['fatal_observed'] ?? false,
            'expires_at' => $phase==='completed' && isset($s['history_slot']) ? null : $s['created'] + self::TTL,
            'retained' => $phase==='completed' && isset($s['history_slot']),
            'image_available' => $phase === 'completed',
            'preset' => $s['request']['preset'] ?? 'custom',
            'full_page_truncated' => $s['full_page_truncated'] ?? null,
            'anchor_applied' => $s['anchor_applied'] ?? null,
            'image_width' => $s['image_width'] ?? null, 'image_height' => $s['image_height'] ?? null,
            'image_byte_size' => $s['image_byte_size'] ?? null,
            'error_code' => $phase === 'stalled' ? 'capture_worker_stalled' :
                ($phase === 'expired' ? 'capture_job_expired' : ($s['error_code'] ?? null)),
            'error_message' => null, 'warnings' => $s['warnings'] ?? array());
    }

    private static function input(array $args): ?array {
        $args = ScreenshotPresets::resolve($args);
        if ($args === null) { return null; }
        $external=($args['source_type']??'internal')==='external';
        $url=$external ? ($args['url']??null) : null;
        if ($external && (!is_string($url) || !ExternalScreenshotPolicy::root($url))) { return null; }
        $post = $external ? 0 : ($args['post_id'] ?? null);
        $width = $args['width'] ?? null;
        $full = $args['full_page'] ?? true;
        $height = $args['height'] ?? null;
        $js = $args['javascript'] ?? true;
        $path = $args['capture_path'] ?? 'auto';
        if (!is_int($post) || (!$external && $post < 1) || !is_int($width) || $width < 240 || $width > 4096
            || !is_bool($full) || !is_bool($js) || ($args['format'] ?? 'png') !== 'png'
            || !in_array($path,array('auto','surface','view','screencast','beginframe'),true)
            || ($full && !in_array($path,array('auto','surface'),true))
            || ($height !== null && (!is_int($height) || $height < 100 || $height > 8192))) {
            return null;
        }
        return array('post_id' => $post, 'width' => $width, 'full_page' => $full,
            'height' => $full && $args['preset'] === 'custom' ? null : ($height ?? 900), 'javascript' => $js, 'capture_path' => $path, 'preset' => $args['preset'], 'anchor' => $args['anchor'], 'source_type'=>$external?'external':'internal', 'url'=>$url);
    }

    public static function start(array $args): array {
        // The local ability can never select an external target.
        unset($args['source_type'],$args['url']);
        return self::start_request($args);
    }

    public static function start_external(array $args): array {
        if (!DelegatedPermissions::can('manage_options') || !is_string($args['url']??null)
            || !ExternalScreenshotPolicy::root($args['url'])) { return self::error('external_capture_not_allowed'); }
        if (!in_array($args['preset']??null,array('mobile_screen','laptop_screen','mobile_full_page','laptop_full_page'),true)) { return self::error('capture_invalid_request'); }
        $args['dispatch_mode']=$args['dispatch_mode']??'local';
        $args['source_type']='external';
        return self::start_request($args);
    }

    private static function start_request(array $args): array {
        $request = self::input($args);
        $dispatch_mode = $args['dispatch_mode'] ?? 'cron';
        if (!in_array($dispatch_mode,array('cron','local'),true)) { return self::error('capture_invalid_request'); }
        if ($request === null) { return self::error('capture_invalid_request'); }
        if (!self::authorized_state(array('post_id'=>$request['post_id'],'request'=>$request))) { return self::error('forbidden'); }
        if (QemuRuntimeStore::source() !== 'persistent_verified') {
            return self::error('render_engine_unavailable');
        }
        $dir = self::directory(true);
        if ($dir === null) { return self::error('capture_private_storage_unavailable'); }
        $lock = self::lock($dir);
        if (!$lock) { return self::error('capture_job_busy'); }
        try {
            $previous = self::read_state($dir);
            if ($previous !== null && in_array(self::phase($previous, time()), array('pending', 'running'), true)) {
                return self::error('capture_job_busy');
            }
            if ($previous !== null) { self::record_abandoned_capture($dir,$previous); }
            // Preserve a legacy result before replacing its active job.
            if (!self::retain_legacy($dir,$previous)) { return self::error('capture_result_write_failed'); }
            if (is_link($dir . '/result.json')
                || (file_exists($dir . '/result.json') && !@unlink($dir . '/result.json'))) {
                return self::error('capture_private_storage_unavailable');
            }
            if ($previous !== null) { self::clear_local_evidence($dir,$previous['id']); }
            $id = bin2hex(random_bytes(16));
            $state = array('id' => $id, 'site' => self::site_key(), 'owner' => get_current_user_id(),
                'post_id' => $request['post_id'], 'created' => time(), 'phase' => 'pending',
                'request' => $request);
            if (!self::save_state($dir, $state)) { return self::error('capture_state_write_failed'); }
            if (true !== wp_schedule_single_event(time() + self::TTL, self::CLEAN, array($id))
                || ($dispatch_mode === 'cron' && true !== wp_schedule_single_event(time(), self::RUN, array($id)))) {
                $state['phase'] = 'failed'; $state['error_code'] = 'capture_schedule_failed';
                $state['started']=$state['created']; $state['finished']=time();
                if (self::save_state($dir, $state)) { self::record_capture_telemetry($state); }
                return self::error('capture_schedule_failed');
            }
        } catch (\Throwable $e) {
            return self::error('capture_start_failed');
        } finally { self::unlock($lock); }
        if ($dispatch_mode === 'local') {
            $out = self::dispatch_local($id);
            if (($out['success'] ?? false) !== true) {
                // Preserve the signed pending job and its ID for explicit recovery.
                $out = array_merge(self::public_state($state),array('local_dispatch'=>'unavailable',
                    'local_dispatch_error'=>$out['error_code'] ?? 'capture_local_worker_unavailable'));
            }
            $out['cron_dispatch']='not_requested';
            return $out;
        }
        // WordPress spawns a separate HTTP cron request (nonblocking).
        // A busy/disabled loopback may delay execution; status stays pending.
        $dispatch = 'unavailable';
        try {
            if (function_exists('spawn_cron')) {
                $dispatch = @spawn_cron() ? 'requested' : 'not_requested';
            }
        } catch (\Throwable $e) { $dispatch = 'error'; }
        $out = self::public_state($state);
        // Only the dispatch outcome, not a claim that the worker started.
        $out['cron_dispatch'] = $dispatch;
        return $out;
    }

    /** Explicit owner-authorized recovery of a consumed, never-started event.
     * Same signed job, original TTL, no new renderer or forced cron unlock.
     */
    public static function requeue(string $id): array {
        $dir = self::directory(false);
        $s = $dir === null ? null : self::read_state($dir);
        if (!self::owned($s, $id)) { return self::error('invalid_or_unauthorized_job'); }
        $lock = self::lock($dir);
        if (!$lock) { return self::error('capture_job_busy'); }
        try {
            $s = self::read_state($dir);
            if (!self::owned($s, $id)) { return self::error('invalid_or_unauthorized_job'); }
            if (self::phase($s, time()) !== 'pending' || isset($s['started'])) {
                return self::public_state($s);
            }
            $count = (int)($s['requeue_count'] ?? 0);
            if ($count >= self::MAX_REQUEUES) { return self::error('capture_requeue_limit'); }
            if (time() - (int)($s['last_requeue'] ?? $s['created']) < self::REQUEUE_INTERVAL) {
                return self::error('capture_requeue_cooldown');
            }
            $evidence = self::cron_evidence($id);
            if ($evidence['run_event'] !== 'missing' || $evidence['cron_lock'] !== 'absent') {
                return self::error('capture_requeue_not_needed');
            }
            // Persist attempt before scheduling so concurrent callers cannot
            // bypass the bound. The existing worker lock and signed phase
            // still prevent a second render if cron races with recovery.
            $s['requeue_count'] = $count + 1;
            $s['last_requeue'] = time();
            if (!self::save_state($dir, $s)) { return self::error('capture_state_write_failed'); }
            if (true !== wp_schedule_single_event(time(), self::RUN, array($id))) {
                return self::error('capture_schedule_failed');
            }
        } catch (\Throwable $e) {
            return self::error('capture_schedule_failed');
        } finally { self::unlock($lock); }
        $out = self::public_state($s);
        $dispatch = 'unavailable';
        try {
            if (function_exists('spawn_cron')) {
                $dispatch = @spawn_cron() ? 'requested' : 'not_requested';
            }
        } catch (\Throwable $e) { $dispatch = 'error'; }
        $out['cron_dispatch'] = $dispatch;
        return $out;
    }

    /** Private, fixed milestone files, never native stdout or stderr. */
    private static function local_evidence_dir(string $dir, string $id): string {
        return $dir . '/local-' . $id;
    }

    private static function local_evidence(string $dir, string $id): array {
        $path=self::local_evidence_dir($dir,$id);
        $out=array('shell_entered'=>false,'php_entered'=>false,'wp_loaded'=>false,
            'worker_returned'=>false,'exit_class'=>'unknown');
        if (is_link($path) || !is_dir($path)) { return $out; }
        foreach (array('shell_entered','php_entered','wp_loaded','worker_returned') as $marker) {
            $file=$path.'/'.$marker;
            $out[$marker]=is_file($file) && !is_link($file)
                && @file_get_contents($file,false,null,0,2)==='1';
        }
        $file=$path.'/exit';
        if (is_file($file) && !is_link($file)) {
            $rc=@file_get_contents($file,false,null,0,5);
            if (is_string($rc) && preg_match('/^[0-9]{1,3}$/D',$rc)) {
                $n=(int)$rc;
                $out['exit_class']=$n===0?'clean':($n===124||$n===137?'timeout':
                    ($n===126||$n===127?'exec_failed':($n===64||$n===65||$n===66?'bootstrap_rejected':(array(70=>'worker_input_rejected',71=>'worker_directory_unavailable',72=>'worker_lock_unavailable',73=>'worker_state_unreadable',74=>'worker_signature_rejected',75=>'worker_state_identity_rejected',76=>'worker_job_not_pending',77=>'worker_dispatch_missing',78=>'worker_initial_write_failed',79=>'worker_web_site_mismatch')[$n]??'other'))));
            }
        }
        return $out;
    }

    private static function clear_local_evidence(string $dir,string $id): void {
        $path=self::local_evidence_dir($dir,$id);
        if (is_link($path) || !is_dir($path)) { return; }
        foreach (array('shell_entered','php_entered','wp_loaded','worker_returned','exit') as $marker) {
            $file=$path.'/'.$marker;
            if (is_file($file) && !is_link($file)) { @unlink($file); }
        }
        @rmdir($path);
    }

    /** One explicit detached local launch for the same signed pending job.
     * No caller-supplied executable, command, path, owner or URL. Cron may
     * race this request, but the original state/lock admits only one render.
     */
    public static function dispatch_local(string $id): array {
        $dir = self::directory(false);
        $s = $dir === null ? null : self::read_state($dir);
        if (!self::owned($s, $id)) { return self::error('invalid_or_unauthorized_job'); }
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('proc_open') ||
            !function_exists('is_multisite') || is_multisite()) {
            return self::error('capture_local_worker_unavailable');
        }
        $root = realpath((string)ABSPATH);
        $entry = __DIR__ . '/capture-worker-cli.php';
        $php = null;
        $version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $candidates = array(PHP_BINDIR . '/php', '/usr/bin/php' . $version,
            '/opt/alt/php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '/usr/bin/php',
            '/usr/bin/php', '/usr/local/bin/php');
        if (PHP_SAPI === 'cli') { array_unshift($candidates, PHP_BINARY); }
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) { $php = $candidate; break; }
        }
        $timeout = is_executable('/usr/bin/timeout') ? '/usr/bin/timeout' :
            (is_executable('/bin/timeout') ? '/bin/timeout' : null);
        if (!is_string($root) || !is_file($root . '/wp-load.php') ||
            !is_file($entry) || is_link($entry) || $php === null || $timeout === null ||
            !is_executable('/bin/sh')) { return self::error('capture_local_worker_unavailable'); }
        $lock = self::lock($dir);
        if (!$lock) { return self::error('capture_job_busy'); }
        try {
            $s = self::read_state($dir);
            if (!self::owned($s, $id)) { return self::error('invalid_or_unauthorized_job'); }
            if (self::phase($s, time()) !== 'pending' || isset($s['started'])) {
                return self::public_state($s);
            }
            if (isset($s['local_dispatch_at'])) { return self::error('capture_local_worker_already_requested'); }
            $evidence=self::local_evidence_dir($dir,$id);
            if (file_exists($evidence) || is_link($evidence) ||
                !@mkdir($evidence,0700) || !@chmod($evidence,0700)) {
                return self::error('capture_local_worker_unavailable');
            }
            $installation=self::installation_identity();
            if ($installation!==null && function_exists('site_url')) {
                $home=home_url('/'); $site=site_url('/');
                if (!self::context_url($home) || !self::context_url($site)
                    || !hash_equals($s['site'],hash('sha256',$home.':'.get_current_blog_id()))) {
                    self::clear_local_evidence($dir,$id);
                    return self::error('capture_local_worker_unavailable');
                }
                $s['local_context']=array('installation'=>$installation,'home'=>$home,'site_url'=>$site);
            }
            $s['local_dispatch_at'] = time();
            if (!self::save_state($dir, $s)) {
                self::clear_local_evidence($dir,$id);
                return self::error('capture_state_write_failed');
            }
        } finally { self::unlock($lock); }
        $command = '( umask 077; set -C; printf 1 > ' . escapeshellarg($evidence . '/shell_entered')
            . ' ; ' . escapeshellarg($timeout)
            . ' --signal=TERM --kill-after=5s 210s ' . escapeshellarg($php)
            . ' -d register_argc_argv=1 -f ' . escapeshellarg($entry) . ' -- '
            . escapeshellarg($root) . ' ' . escapeshellarg($id) . ' ' . escapeshellarg($evidence)
            . ' ; rc=$?; printf "%s" "$rc" > ' . escapeshellarg($evidence . '/exit')
            . ' ) </dev/null >/dev/null 2>&1 &';
        $descriptors = array(0=>array('file','/dev/null','r'),
            1=>array('file','/dev/null','w'),2=>array('file','/dev/null','w'));
        // Some installations resolve DB configuration from process environment
        // in wp-config.php. Keep only fixed WordPress keys in the local child.
        // Never put values in command text, job state or diagnostics.
        $env = array('PATH'=>'/usr/bin:/bin','LANG'=>'C');
        // Fixed transport context derived by WordPress, not from caller input.
        // wp_salt and signed site identity remain independently verified.
        if (function_exists('is_ssl') && is_ssl()) { $env['MCP_CAPTURE_REQUEST_HTTPS']='1'; }
        // Recreate only the validated effective home origin, never an arbitrary
        // request Host header, path, cookie, proxy header or query string.
        $home = parse_url(home_url('/'));
        if (is_array($home) && in_array($home['scheme']??'',array('http','https'),true)
            && !isset($home['user']) && !isset($home['pass']) && isset($home['host'])
            && is_string($home['host']) && strlen($home['host'])<=253
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.-]*$/D',$home['host'])) {
            $port = $home['port']??($home['scheme']==='https'?443:80);
            if (is_int($port) && $port>=1 && $port<=65535) {
                $env['MCP_CAPTURE_HOME_HOST']=$home['host'];
                $env['MCP_CAPTURE_HOME_PORT']=(string)$port;
                $env['MCP_CAPTURE_HOME_AUTHORITY']=$home['host'].(isset($home['port'])?':'.$port:'');
            }
        }
        foreach (array('WORDPRESS_DB_HOST','WORDPRESS_DB_NAME','WORDPRESS_DB_USER',
            'WORDPRESS_DB_PASSWORD','WORDPRESS_DB_CHARSET','WORDPRESS_DB_COLLATE',
            'WORDPRESS_TABLE_PREFIX') as $key) {
            $value = getenv($key);
            if (is_string($value) && strlen($value) <= 8192) { $env[$key] = $value; }
        }
        $exit = -1;
        try {
            $proc = @proc_open(array('/bin/sh','-c',$command), $descriptors, $pipes, $root,
                $env, array('bypass_shell'=>true));
            if (is_resource($proc)) { $exit = @proc_close($proc); }
        } catch (\Throwable $e) { /* Launch outcome only. */ }
        $out = self::public_state($s);
        $out['local_dispatch'] = $exit === 0 ? 'requested' : 'launch_failed';
        return $out;
    }

    private static function safe_code($code): string {
        return is_string($code) && preg_match('/^[a-z0-9_]{1,80}$/D', $code)
            ? $code : 'capture_render_failed';
    }

    private static function safe_warnings($warnings): array {
        $safe = array();
        foreach (is_array($warnings) ? $warnings : array() as $warning) {
            if (is_string($warning) && strlen($warning) <= 4096
                && (preg_match('/^qemu_capture_diagnostic:v[0-9]+;[a-zA-Z0-9_=;.-]+$/D', $warning)
                    || preg_match('/^qemu_root_document:v1;result=(?:not_requested|upstream_non200|invalid_response|empty_document|body_too_large|mime_unsupported|document_not_html|relay_budget_exceeded|preview_authorization_denied|ok|unknown);upstream_http=(?:-1|[1-5][0-9]{2});requests=(?:[0-9]|[1-9][0-9]|1[01][0-9]|12[0-8])$/D', $warning))) {
                $safe[] = $warning;
                if (count($safe) >= 4) { break; }
            }
        }
        return $safe;
    }

    /** Only the scheduled ID, never a URL/path/owner supplied by a caller. */
    public static function run(string $id, bool $local = false): int {
        if (!self::valid_id($id) || ($local && PHP_SAPI !== 'cli')) { return 70; }
        $dir = self::directory(false);
        if ($dir === null) { return 71; }
        $lock = self::lock($dir);
        if ($local) {
            for ($i=0; !$lock && $i<30; ++$i) {
                usleep(100000);
                $lock = self::lock($dir);
            }
        }
        if (!$lock) {
            if (!$local) { wp_schedule_single_event(time() + 5, self::RUN, array($id)); }
            return 72;
        }
        $previous_user = get_current_user_id();
        $armed = false;
        $reserve = null;
        try {
            $reason = null;
            $s = self::read_state($dir,$reason);
            if ($s === null) { return $reason ?? 73; }
            if (!hash_equals($s['id'], $id) || self::phase($s, time()) !== 'pending') { return 76; }
            if ($local && !is_int($s['local_dispatch_at'] ?? null)) { return 77; }
            $s['phase'] = 'running'; $s['started'] = time();
            $s['heartbeat_at'] = $s['started']; $s['worker_stage'] = 'worker_authorization';
            if (!self::save_state($dir, $s)) { return 78; }
            $armed = true;
            $reserve = str_repeat('r', 131072);
            register_shutdown_function(static function () use (&$armed,&$reserve,&$s,$dir,$lock): void {
                $reserve = null;
                if (!$armed || !is_resource($lock)) { return; }
                $last = error_get_last();
                if (is_array($last) && in_array($last['type'] ?? 0,
                    array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR),true)) {
                    $s['phase'] = 'failed'; $s['finished'] = time();
                    $s['error_code'] = 'capture_worker_fatal'; $s['fatal_observed'] = true;
                    if (self::save_state($dir,$s)) { self::record_capture_telemetry($s); }
                }
                // External SIGKILL cannot run this handler. Preserve the last
                // signed heartbeat and let the existing watchdog report stalled.
            });
            QemuCaptureProgress::observe(static function (string $stage,array $counts) use (&$s,$dir): void {
                $s['heartbeat_at'] = time(); $s['worker_stage'] = $stage;
                if ($counts !== array()) { $s['worker_progress'] = $counts; }
                self::save_state($dir,$s);
            });
            // Revalidate the initiating user and policy at execution time.
            wp_set_current_user($s['owner']);
            $request = self::input($s['request'] ?? array());
            if ($request === null || $request['post_id'] !== $s['post_id'] || !self::authorized_state($s)) {
                $result = self::error('forbidden');
            } else {
                QemuCaptureProgress::report('renderer_enter');
                if ($request['source_type']==='external') {
                    $result=self::render_external($request);
                } else {
                    $result = ScreenshotRenderer::render($request['post_id'], $request['width'],
                        $request['full_page'], $request['height'], 'png', null, $request['javascript'], $request['capture_path'], $request['preset'], $request['anchor']);
                }
            }
            QemuCaptureProgress::report('renderer_returned');
            $s['warnings'] = self::safe_warnings($result['warnings'] ?? array());
            $s['finished'] = time();
            $s['phase'] = 'failed';
            $s['error_code'] = self::safe_code($result['error_code'] ?? null);
            if (!empty($result['success'])) {
                QemuCaptureProgress::report('result_store');
                // Return only validated image bytes and bounded public metadata,
                // never a preview URL or arbitrary renderer exception text.
                $png = $result['image_base64'] ?? null;
                $method = ($request['source_type']==='external'?'qemu-chromium159-restricted-external':'qemu-chromium159-restricted-wordpress') . ($request['javascript'] ? '' : '-css-only');
                if (($result['render_method'] ?? '') === $method
                    && is_string($png) && strlen($png) <= 35000000 && substr($png, 0, 11) === 'iVBORw0KGgo'
                    && isset($result['image_width'], $result['image_height'], $result['image_byte_size'])
                    && is_int($result['image_width']) && is_int($result['image_height'])
                    && is_int($result['image_byte_size'])) {
                    $payload = array('success' => true, 'job_id' => $id, 'post_id' => $s['post_id'],
                        'source_type'=>$request['source_type'],'url'=>$request['url'],
                        'type' => 'image', 'encoding' => 'base64', 'mimeType' => 'image/png',
                        'image_base64' => $png, 'image_width' => $result['image_width'],
                        'image_height' => $result['image_height'], 'image_byte_size' => $result['image_byte_size'],
                        'image_file' => 'divi-' . $s['post_id'] . '-' . $id . '.png',
                        'render_method' => $method, 'javascript_enabled' => $request['javascript'],
                        'preset' => $request['preset'],
                        'full_page_truncated' => ($result['full_page_truncated'] ?? false) === true,
                        'anchor_applied' => ($result['anchor_applied'] ?? false) === true,
                        'error_code' => null, 'error_message' => null);
                    $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
                    if (is_string($json) && strlen($json) <= self::MAX_RESULT) {
                        $s['phase'] = 'completed'; $s['error_code'] = null;
                        $s['result_sha256'] = hash('sha256', $json);
                        $s['image_width'] = $result['image_width'];
                        $s['image_height'] = $result['image_height'];
                        $s['image_byte_size'] = $result['image_byte_size'];
                        $s['full_page_truncated'] = $payload['full_page_truncated'];
                        $s['anchor_applied'] = $payload['anchor_applied'];
                        $s['worker_stage']='worker_finished'; $s['heartbeat_at']=time();
                        if (!self::retain($dir,$s,$json)) {
                            $s['phase']='failed'; $s['error_code']='capture_result_write_failed';
                        }
                    } else { $s['error_code'] = 'capture_result_write_failed'; }
                } else { $s['error_code'] = 'capture_result_invalid'; }
            }
            $s['worker_stage'] = 'worker_finished'; $s['heartbeat_at'] = time();
            if (self::save_state($dir, $s)) { self::record_capture_telemetry($s); }
        } catch (\Throwable $e) {
            if (isset($s) && is_array($s) && $s['id'] === $id) {
                $s['phase'] = 'failed'; $s['finished'] = time(); $s['error_code'] = 'capture_worker_failed';
                if (self::save_state($dir, $s)) { self::record_capture_telemetry($s); }
            }
        } finally {
            $armed = false;
            $reserve = null;
            QemuCaptureProgress::observe(null);
            wp_set_current_user($previous_user);
            self::unlock($lock);
        }
        return 0;
    }

    /** Under the existing job lock, persist a single terminal marker before reporting abandonment. */
    private static function record_abandoned_capture(string $dir,array &$state): void {
        if (!in_array($state['phase'],array('pending','running'),true)
            || !in_array(self::phase($state,time()),array('stalled','expired'),true)) { return; }
        $terminal=$state;
        $terminal['phase']='failed';
        $terminal['started']=$terminal['started']??$terminal['created'];
        $terminal['finished']=time();
        $terminal['error_code']='capture_worker_stalled';
        if (self::save_state($dir,$terminal)) {
            $state=$terminal;
            self::record_capture_telemetry($terminal);
        }
    }

    private static function record_capture_telemetry(array $state): void {
        // Standalone integration fixtures need not load the WordPress telemetry subsystem.
        if (class_exists(\CodeLearner\Divi5WooCommerceMCP\Telemetry\CaptureDiagnostic::class)) {
            \CodeLearner\Divi5WooCommerceMCP\Telemetry\CaptureDiagnostic::record($state);
        }
    }

    private static function render_external(array $request): array {
        $relay=QemuSameOriginRelay::external($request['url']);
        $result=(new QemuScreenshotEngine())->render_with_relay($request+array('format'=>'png'),$relay);
        if (empty($result['success'])) { return $result; }
        $png=$result['image_data']??null;
        $info=is_string($png)?@getimagesizefromstring($png):false;
        if (!is_array($info) || $info[2]!==IMAGETYPE_PNG || strlen($png)>26214400
            || $info[0]!==$request['width'] || $info[0]*$info[1]>100000000) { return self::error('capture_result_invalid'); }
        $result['image_base64']=base64_encode($png);
        $result['image_width']=$info[0]; $result['image_height']=$info[1]; $result['image_byte_size']=strlen($png);
        $result['render_method']='qemu-chromium159-restricted-external'.($request['javascript']?'':'-css-only');
        unset($result['image_data']);
        return $result;
    }

    private static function owned(?array $state, string $id): bool {
        return $state !== null && self::valid_id($id) && hash_equals($state['id'], $id)
            && $state['owner'] === get_current_user_id() && self::authorized_state($state);
    }

    /** Read-only bounded evidence for a job which has never begun.
     * A stale/missing event or cron lock is not permission to clear it.
     * Never return the WordPress cron token, URL, or other scheduled hooks.
     */
    private static function cron_evidence(string $id): array {
        $now = time();
        $out = array('automatic_spawn_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
            'alternate_cron' => defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON,
            'run_event' => 'unknown', 'due_age_seconds' => null,
            'cron_lock' => 'unknown', 'cron_lock_age_seconds' => null);
        try {
            if (function_exists('wp_next_scheduled')) {
                $next = wp_next_scheduled(self::RUN, array($id));
                if ($next === false) {
                    $out['run_event'] = 'missing';
                } elseif (is_int($next) && $next > 0) {
                    $out['run_event'] = $next <= $now ? 'due' : 'future';
                    $out['due_age_seconds'] = max(0, min(self::TTL, $now - $next));
                }
            }
            if (function_exists('get_transient')) {
                $lock = get_transient('doing_cron');
                if ($lock === false || $lock === '') {
                    $out['cron_lock'] = 'absent';
                } elseif ((is_string($lock) || is_float($lock) || is_int($lock))
                    && is_numeric($lock) && (float)$lock > 0 && is_finite((float)$lock)) {
                    $age = max(0.0, $now - (float)$lock);
                    $out['cron_lock'] = 'present';
                    $out['cron_lock_age_seconds'] = (int)min(self::TTL, $age);
                }
            }
        } catch (\Throwable $e) { /* Evidence only: status remains available. */ }
        return $out;
    }

    public static function status(string $id): array {
        $dir = self::directory(false);
        $s = $dir === null ? null : self::read_state($dir);
        $historical=false;
        if ($dir!==null && self::valid_id($id) && ($s===null || $s['id']!==$id || isset($s['history_slot']))) {
            $current=$s;
            $s=self::retained_state($dir,$id);
            $historical=$current===null || $current['id']!==$id;
        }
        if (!self::owned($s, $id)) { return self::error('invalid_or_unauthorized_job'); }
        $out = self::public_state($s);
        $out['worker_lock_held'] = self::lock_held($dir);
        if (!$historical && isset($s['local_dispatch_at'])) { $out['local_evidence']=self::local_evidence($dir,$id); }
        if ($s['phase'] === 'pending' && !isset($s['started'])) {
            $out['cron_evidence'] = self::cron_evidence($id);
        }
        return $out;
    }

    public static function result(string $id, ?int $offset = null, ?int $limit = null): array {
        if (($offset !== null && ($offset < 0 || $offset % 4 !== 0))
            || ($limit !== null && ($limit < 4 || $limit > 262144 || $limit % 4 !== 0))) {
            return self::error('capture_invalid_chunk');
        }
        $dir = self::directory(false);
        if ($dir === null || !self::valid_id($id)) { return self::error('invalid_or_unauthorized_job'); }
        $retained=self::retained_state($dir,$id);
        if ($retained!==null) {
            if (!self::owned($retained,$id)) { return self::error('invalid_or_unauthorized_job'); }
            return self::read_result(self::history_path($dir,$retained['history_slot'],'result'),$retained,$id,$offset,$limit);
        }
        $s=self::read_state($dir);
        if (!self::owned($s,$id) || isset($s['history_slot'])) { return self::error('invalid_or_unauthorized_job'); }
        if (self::phase($s,time())!=='completed') { return self::public_state($s); }
        $lock=self::lock($dir);
        if (!$lock) { return self::error('capture_job_busy'); }
        try {
            $s=self::read_state($dir);
            if (!self::owned($s,$id) || isset($s['history_slot'])) { return self::error('invalid_or_unauthorized_job'); }
            if (self::phase($s,time())!=='completed') { return self::public_state($s); }
            return self::read_result($dir.'/result.json',$s,$id,$offset,$limit);
        } finally { self::unlock($lock); }
    }

    private static function read_result(string $path,array $s,string $id,?int $offset,?int $limit): array {
        if (!is_file($path) || is_link($path) || @filesize($path) > self::MAX_RESULT) {
            return self::error('capture_result_unavailable');
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || !isset($s['result_sha256'])
            || !hash_equals($s['result_sha256'], hash('sha256', $raw))) {
            return self::error('capture_result_invalid');
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload) || ($payload['job_id'] ?? '') !== $id
            || !is_string($payload['image_base64'] ?? null)) {
            return self::error('capture_result_invalid');
        }
        if ($offset === null && $limit === null) { return $payload; }
        $encoded = $payload['image_base64'];
        $total = strlen($encoded);
        $offset = $offset ?? 0;
        $limit = $limit ?? 262144;
        if ($offset >= $total) { return self::error('capture_invalid_chunk'); }
        $chunk = substr($encoded, $offset, $limit);
        unset($payload['image_base64'], $payload['type']);
        $next = $offset + strlen($chunk);
        $payload['image_base64_chunk'] = $chunk;
        $payload['encoded_offset'] = $offset;
        $payload['encoded_total_bytes'] = $total;
        $payload['encoded_sha256'] = hash('sha256', $encoded);
        $payload['next_offset'] = $next < $total ? $next : null;
        return $payload;
    }

    public static function cleanup(string $id): void {
        if (!self::valid_id($id)) { return; }
        $dir = self::directory(false);
        if ($dir === null) { return; }
        $lock = self::lock($dir);
        if (!$lock) { wp_schedule_single_event(time() + 60, self::CLEAN, array($id)); return; }
        try {
            $s = self::read_state($dir);
            if ($s !== null && hash_equals($s['id'], $id) && time()>=$s['created']+self::TTL) {
                self::record_abandoned_capture($dir,$s);
                if (!self::retain_legacy($dir,$s)) { wp_schedule_single_event(time()+60,self::CLEAN,array($id)); return; }
                self::clear_local_evidence($dir,$id);
                foreach (array('result.json', 'result.json.tmp', 'state.json.tmp', 'state.json') as $file) {
                    if (is_file($dir . '/' . $file) && !is_link($dir . '/' . $file)) { @unlink($dir . '/' . $file); }
                }
            }
        } finally { self::unlock($lock); }
    }

    private function __construct() {}
}
