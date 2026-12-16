<?php
/**
 * Exercise the production asynchronous job state machine with deterministic
 * WP and screenshot seams. No real network, browser, or site mutation.
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Security {
    final class DelegatedPermissions {
        public static function can(string $capability, int $object_id = 0): bool {
            return $GLOBALS['test_allowed'] && $GLOBALS['test_user'] > 0
                && ($capability === 'manage_options' || ($capability === 'edit_post' && $object_id === 259));
        }
    }
}
namespace CodeLearner\Divi5WooCommerceMCP\Divi {
    final class QemuRuntimeStore {
        public static function source(): string { return 'persistent_verified'; }
        public static function private_bundle_root(string $root): string {
            return dirname(rtrim($root, '/')) . '/.divi5-mcp-runtime/bundles/' . str_repeat('a',64);
        }
    }
    final class ScreenshotRenderer {
        public static function render(int $post, int $width, bool $full, ?int $height, string $format, ?int $quality, bool $js, string $capture_path = 'auto', string $preset = 'custom', string $anchor = ''): array {
            ++$GLOBALS['test_render_calls'];
            $GLOBALS['test_capture_path']=$capture_path;
            $GLOBALS['test_geometry']=array($preset,$width,$height,$full);
            $GLOBALS['test_anchor']=$anchor;
            $GLOBALS['test_render_owner'] = $GLOBALS['test_user'];
            QemuCaptureProgress::report('qemu_poll',array('requests'=>3,'guest_boot'=>1,'private_url'=>'never expose'));
            if (isset($GLOBALS['test_job_id'])) {
                $GLOBALS['test_running_status'] = QemuScreenshotJobs::status($GLOBALS['test_job_id']);
            }
            if ($GLOBALS['test_fail_render']) {
                return array('success'=>false,'error_code'=>'qemu_capture_guest_failed',
                    'warnings'=>array('qemu_capture_diagnostic:v10;cdp_error=ack_timeout;cdp_stage=capture',
                        'secret URL must not be stored',
                        'qemu_root_document:v1;result=upstream_non200;upstream_http=403;requests=1',
                        'qemu_root_document:v1;result=unknown;upstream_http=-1;requests=0',
                        'qemu_root_document:v1;result=private;upstream_http=403;requests=1',
                        'qemu_root_document:v1;result=ok;upstream_http=999;requests=1',
                        'qemu_root_document:v1;result=ok;upstream_http=200;requests=129',
                        'qemu_root_document:v1;result=ok;upstream_http=200;requests=1;secret=leak'));
            }
            return array('success'=>true,'render_method'=>'qemu-chromium159-restricted-wordpress' . ($js ? '' : '-css-only'),
                'image_base64'=>'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZsAAAAASUVORK5CYII=',
                'image_width'=>1,'image_height'=>1,'image_byte_size'=>68,'anchor_applied'=>$anchor!=='','page_url'=>'private signed preview URL');
        }
    }
}
namespace {
    use CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs as Jobs;
    $local_child = defined('MCP_LOCAL_WORKER_FIXTURE_ROOT');
    $root = $local_child ? MCP_LOCAL_WORKER_FIXTURE_ROOT :
        sys_get_temp_dir() . '/divi-capture-smoke-' . bin2hex(random_bytes(6));
    if (!$local_child) { mkdir($root . '/public_html', 0700, true); }
    define('ABSPATH', $root . '/public_html/');
    define('DIVI5_WC_MCP_DIR', dirname(__DIR__,2) . '/');
    $_SERVER['DOCUMENT_ROOT'] = ABSPATH;
    $GLOBALS['test_user'] = $local_child ? 0 : 17;
    $GLOBALS['test_allowed'] = true;
    $GLOBALS['test_render_calls'] = 0;
    $GLOBALS['test_fail_render'] = false;
    $GLOBALS['test_events'] = array();
    function home_url(string $path): string { return (defined('MCP_LOCAL_WRONG_SITE') ? 'http://test.invalid' : 'https://test.invalid') . $path; }
    function get_current_blog_id(): int { return 1; }
    function is_multisite(): bool { return false; }
    function get_current_user_id(): int { return $GLOBALS['test_user']; }
    function wp_set_current_user(int $id): void { $GLOBALS['test_user'] = $id; }
    function wp_salt(string $scheme): string { return str_repeat(defined('MCP_LOCAL_WRONG_SALT') ? 'different' : 'secret',8); }
    function wp_schedule_single_event(int $at, string $hook, array $args): bool {
        $GLOBALS['test_events'][] = array($at,$hook,$args);
        return true;
    }
    function spawn_cron(): bool { return $GLOBALS['test_cron_spawn'] ?? true; }
    function wp_next_scheduled(string $hook, array $args) {
        if (!empty($GLOBALS['test_cron_missing'])) { return false; }
        foreach ($GLOBALS['test_events'] as $event) {
            if ($event[1] === $hook && $event[2] === $args) { return $event[0]; }
        }
        return false;
    }
    function get_transient(string $name) {
        return $name === 'doing_cron' ? ($GLOBALS['test_cron_lock'] ?? false) : false;
    }
    function check(bool $ok, string $message): void {
        if (!$ok) { throw new \RuntimeException($message); }
    }
    require_once dirname(__DIR__,2) . '/src/Divi/QemuScreenshotJobs.php';
    if ($local_child) { return; }
    try {
        $args = array('post_id'=>259,'width'=>390,'height'=>360,'full_page'=>false);
        check(Jobs::start(array_merge($args,array('width'=>1)))['error_code']==='capture_invalid_request','width validation');
        check(Jobs::start(array_merge($args,array('post_id'=>260)))['error_code']==='forbidden','post permission');
        $job = Jobs::start($args);
        check($job['state']==='pending' && $GLOBALS['test_render_calls']===0,'start must not render');
        $id = $job['job_id'];
        $GLOBALS['test_job_id'] = $id;
        check(count($GLOBALS['test_events'])===2,'run and cleanup scheduled');
        check($job['cron_dispatch']==='requested','spawn request outcome');
        $pending = Jobs::status($id);
        check($pending['cron_evidence']['run_event']==='due'
            && $pending['cron_evidence']['cron_lock']==='absent','pending schedule evidence');
        $GLOBALS['test_cron_lock'] = (string)(time()-25) . '.123456';
        $GLOBALS['test_cron_missing'] = true;
        $evidence = Jobs::status($id)['cron_evidence'];
        check($evidence['run_event']==='missing' && $evidence['cron_lock']==='present'
            && $evidence['cron_lock_age_seconds']>=23 && $evidence['cron_lock_age_seconds']<=27
            && strpos(json_encode($evidence), $GLOBALS['test_cron_lock'])===false,'bounded cron evidence without token');
        unset($GLOBALS['test_cron_lock'],$GLOBALS['test_cron_missing']);
        check(Jobs::start($args)['error_code']==='capture_job_busy','duplicate pending job');
        check(Jobs::result($id)['state']==='pending','pending result');
        $GLOBALS['test_user']=18;
        check(Jobs::status($id)['error_code']==='invalid_or_unauthorized_job','wrong owner status');
        check(Jobs::result($id)['error_code']==='invalid_or_unauthorized_job','wrong owner result');
        $GLOBALS['test_user']=0;
        Jobs::run(str_repeat('b',32));
        check($GLOBALS['test_render_calls']===0,'wrong worker ID');
        Jobs::run($id);
        check($GLOBALS['test_render_calls']===1 && $GLOBALS['test_render_owner']===17 && $GLOBALS['test_user']===0,'worker identity and restore');
        $running=$GLOBALS['test_running_status'];
        check($running['state']==='running' && $running['worker_stage']==='qemu_poll' && $running['heartbeat_at']>0 && $running['worker_lock_held']===true,'live signed heartbeat and lock evidence');
        check($running['worker_progress']===array('requests'=>3,'guest_boot'=>1),'only fixed numeric heartbeat fields');
        unset($GLOBALS['test_job_id']);
        Jobs::run($id);
        check($GLOBALS['test_render_calls']===1,'duplicate worker ignored');
        $GLOBALS['test_user']=17;
        $status=Jobs::status($id);
        check($status['state']==='completed' && !isset($status['image_base64']),'lightweight completed status');
        check($status['worker_stage']==='worker_finished' && $status['worker_lock_held']===false,'completed worker released lock');
        $result=Jobs::result($id);
        check($result['success'] && $result['image_base64']!=='' && !isset($result['page_url']),'PNG result only');
        $part=Jobs::result($id,0,16);
        check(!isset($part['image_base64']) && strlen($part['image_base64_chunk'])===16,'bounded chunk');
        $joined=$part['image_base64_chunk'];
        while ($part['next_offset']!==null) {
            $part=Jobs::result($id,$part['next_offset'],16);
            $joined.=$part['image_base64_chunk'];
        }
        check($joined===$result['image_base64'] && hash('sha256',$joined)===$part['encoded_sha256'],'reassembled exact PNG');
        check(Jobs::result($id,1,16)['error_code']==='capture_invalid_chunk','misaligned offset');
        check(Jobs::result($id,0,262148)['error_code']==='capture_invalid_chunk','oversized chunk');
        $GLOBALS['test_allowed']=false;
        check(Jobs::result($id)['error_code']==='invalid_or_unauthorized_job','revoked permission result');
        $GLOBALS['test_allowed']=true;
        $dir=dirname(ABSPATH) . '/.divi5-mcp-runtime/capture-jobs-' . hash('sha256',home_url('/') . ':1');
        // dirname() handles a trailing slash as expected on Linux.
        $dir=$root . '/.divi5-mcp-runtime/capture-jobs-' . hash('sha256',home_url('/') . ':1');
        $signed=json_decode(file_get_contents($dir.'/state.json'),true);
        $first_path=$dir.'/history-'.$signed['state']['history_slot'].'.result.json';
        $original=file_get_contents($first_path);
        file_put_contents($first_path,'tampered');
        check(Jobs::result($id)['error_code']==='capture_result_invalid','result digest verified');
        file_put_contents($first_path,$original);
        $GLOBALS['test_cron_spawn']=false;
        $next=Jobs::start($args);
        unset($GLOBALS['test_cron_spawn']);
        check($next['state']==='pending' && $next['job_id']!==$id && $next['cron_dispatch']==='not_requested','new job replaces old; spawn refusal is not worker failure');
        check(Jobs::status($id)['state']==='completed' && Jobs::result($id)['image_base64']===$result['image_base64'],'old PNG retained during next job');
        $GLOBALS['test_allowed']=false;
        Jobs::run($next['job_id']);
        $GLOBALS['test_allowed']=true;
        check(Jobs::status($next['job_id'])['error_code']==='forbidden','permission checked in worker');
        check($GLOBALS['test_render_calls']===1,'revoked job never renders');
        // Simulate WP-Cron consuming the run event without entering run().
        $recover=Jobs::start($args);
        $rid=$recover['job_id'];
        check(Jobs::requeue($rid)['error_code']==='capture_requeue_cooldown','initial cooldown');
        $age_job=static function (int $attempts=0) use ($dir): void {
            $signed=json_decode(file_get_contents($dir.'/state.json'),true);
            $signed['state']['created']=time()-60;
            $signed['state']['last_requeue']=time()-20;
            $signed['state']['requeue_count']=$attempts;
            $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
            file_put_contents($dir.'/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
        };
        $age_job();
        $GLOBALS['test_user']=18;
        check(Jobs::requeue($rid)['error_code']==='invalid_or_unauthorized_job','wrong owner recovery');
        $GLOBALS['test_user']=17;
        check(Jobs::requeue($rid)['error_code']==='capture_requeue_not_needed','existing event cannot requeue');
        $GLOBALS['test_cron_missing']=true;
        $GLOBALS['test_cron_lock']=(string)time();
        check(Jobs::requeue($rid)['error_code']==='capture_requeue_not_needed','cron lock respected');
        unset($GLOBALS['test_cron_lock']);
        $before=Jobs::status($rid);
        $requeued=Jobs::requeue($rid);
        check($requeued['job_id']===$rid && $requeued['requeue_count']===1 && $requeued['expires_at']===$before['expires_at'],'same job and expiry');
        check(Jobs::requeue($rid)['error_code']==='capture_requeue_cooldown','repeat recovery cooldown');
        $age_job(2);
        check(Jobs::requeue($rid)['error_code']==='capture_requeue_limit','bounded recovery');
        unset($GLOBALS['test_cron_missing']);
        Jobs::run($rid);
        Jobs::run($rid);
        check($GLOBALS['test_render_calls']===2 && Jobs::status($rid)['state']==='completed','recovered job rendered once');
        $GLOBALS['test_fail_render']=true;
        $failed=Jobs::start($args);
        Jobs::run($failed['job_id']);
        $status=Jobs::status($failed['job_id']);
        check($status['state']==='failed' && $status['error_code']==='qemu_capture_guest_failed','structured browser failure');
        check($status['warnings']===array('qemu_capture_diagnostic:v10;cdp_error=ack_timeout;cdp_stage=capture',
            'qemu_root_document:v1;result=upstream_non200;upstream_http=403;requests=1',
            'qemu_root_document:v1;result=unknown;upstream_http=-1;requests=0'),'preserve only exact bounded root diagnostics');
        $signed=json_decode(file_get_contents($dir . '/state.json'),true);
        $signed['state']['created']=time()-901;
        $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
        file_put_contents($dir . '/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
        check(Jobs::status($failed['job_id'])['state']==='expired','expiry enforced');
        Jobs::cleanup($failed['job_id']);
        check(!file_exists($dir.'/state.json') && !file_exists($dir.'/result.json'),'expired job cleanup');
        $GLOBALS['test_fail_render']=false;
        $css=Jobs::start(array_merge($args,array('javascript'=>false)));
        Jobs::run($css['job_id']);
        $css_result=Jobs::result($css['job_id']);
        check($css_result['success'] && $css_result['javascript_enabled']===false
            && $css_result['render_method']==='qemu-chromium159-restricted-wordpress-css-only','CSS-only real PNG accepted');
        // Actual detached PHP process, not a parent cron callback.
        file_put_contents(ABSPATH . 'wp-load.php', '<?php define("MCP_LOCAL_WORKER_FIXTURE_ROOT",'
            . var_export($root,true) . '); require ' . var_export(__FILE__,true) . ';');
        check(Jobs::start(array_merge($args,array('dispatch_mode'=>'invalid')))['error_code']==='capture_invalid_request','invalid dispatch mode');
        check(Jobs::start(array_merge($args,array('capture_path'=>'invalid')))['error_code']==='capture_invalid_request','invalid capture path');
        check(Jobs::start(array_merge($args,array('capture_path'=>'view','full_page'=>true)))['error_code']==='capture_invalid_request','fullpage view rejected');
        $selected=Jobs::start(array_merge($args,array('capture_path'=>'view')));
        Jobs::run($selected['job_id']);
        check($GLOBALS['test_capture_path']==='view','selected path survives signed job');
        check(Jobs::start(array_merge($args,array('capture_path'=>'beginframe','full_page'=>true)))['error_code']==='capture_invalid_request','fullpage beginframe rejected');
        $explicit=Jobs::start(array_merge($args,array('capture_path'=>'beginframe')));
        Jobs::run($explicit['job_id']);
        check($GLOBALS['test_capture_path']==='beginframe','explicit frame selection survives signed job');
        foreach (array(
            'mobile_screen'=>array(390,844,false),
            'laptop_screen'=>array(1366,768,false),
            'mobile_full_page'=>array(390,844,true),
            'laptop_full_page'=>array(1366,768,true)
        ) as $preset=>$geometry) {
            $named=Jobs::start(array('post_id'=>259,'preset'=>$preset));
            check($named['success'] && $named['preset']===$preset,'named preset admission');
            Jobs::run($named['job_id']);
            check($GLOBALS['test_geometry']===array_merge(array($preset),$geometry),'signed named preset geometry');
            check(Jobs::result($named['job_id'])['preset']===$preset,'named preset result');
        }
        check(Jobs::start(array('post_id'=>259,'preset'=>'custom'))['error_code']==='capture_invalid_request','custom requires width');
        check(Jobs::start(array('post_id'=>259,'preset'=>'invalid'))['error_code']==='capture_invalid_request','unknown preset rejected');
        check(Jobs::start(array('post_id'=>259,'preset'=>'mobile_screen','anchor'=>'https://example.test/'))['error_code']==='capture_invalid_request','URL anchor rejected');
        check(Jobs::start(array('post_id'=>259,'preset'=>'mobile_screen','anchor'=>'#bad id'))['error_code']==='capture_invalid_request','invalid anchor rejected');
        $anchored=Jobs::start(array('post_id'=>259,'preset'=>'mobile_screen','anchor'=>'#section-2'));
        Jobs::run($anchored['job_id']);
        check($GLOBALS['test_anchor']==='section-2','normalized anchor survives signed job');
        check(Jobs::result($anchored['job_id'])['anchor_applied']===true,'anchor proof survives result');
        $local=Jobs::start($args);
        $lid=$local['job_id'];
        Jobs::run($lid,true);
        check(Jobs::status($lid)['state']==='pending','local worker requires signed dispatch');
        $GLOBALS['test_user']=18;
        check(Jobs::dispatch_local($lid)['error_code']==='invalid_or_unauthorized_job','wrong owner local dispatch');
        $GLOBALS['test_user']=17;
        $launch=Jobs::dispatch_local($lid);
        check(($launch['local_dispatch']??null)==='requested','detached PHP launch');
        $deadline=microtime(true)+12;
        do {
            usleep(100000);
            $observed=Jobs::status($lid);
        } while ((in_array($observed['state'],array('pending','running'),true) ||
            ($observed['state']==='completed' && ($observed['worker_lock_held']??true))) && microtime(true)<$deadline);
        check($observed['state']==='completed' && $observed['worker_lock_held']===false
            && is_int($observed['local_dispatch_at']),'real local worker completed: '.json_encode(array('state'=>$observed['state'],'lock'=>$observed['worker_lock_held']??null,'error'=>$observed['error_code']??null,'local'=>$observed['local_evidence']??array())));
        check(Jobs::result($lid)['success'],'local worker result');
        $calls=$GLOBALS['test_render_calls'];
        Jobs::run($lid);
        check($GLOBALS['test_render_calls']===$calls,'late cron cannot duplicate local capture');
        $events_before=count($GLOBALS['test_events']);
        $local_only=Jobs::start(array_merge($args,array('dispatch_mode'=>'local','capture_path'=>'surface')));
        $local_only_id=$local_only['job_id'];
        check(($local_only['local_dispatch']??null)==='requested' &&
            $local_only['cron_dispatch']==='not_requested','explicit local-only dispatch');
        check(count($GLOBALS['test_events'])===$events_before+1 &&
            $GLOBALS['test_events'][$events_before][1]==='divi5_wc_mcp_capture_job_cleanup','local-only schedules cleanup, not run');
        $deadline=microtime(true)+12;
        do {
            usleep(100000);
            $observed=Jobs::status($local_only_id);
        } while ((in_array($observed['state'],array('pending','running'),true) ||
            ($observed['state']==='completed' && ($observed['worker_lock_held']??true))) && microtime(true)<$deadline);
        check($observed['state']==='completed' && $observed['worker_lock_held']===false &&
            is_int($observed['local_dispatch_at']),'real local-only worker completed without cron: '.json_encode(array('state'=>$observed['state'],'lock'=>$observed['worker_lock_held']??null,'error'=>$observed['error_code']??null,'local'=>$observed['local_evidence']??array())));
        $deadline=microtime(true)+3;
        do {
            usleep(100000);
            $observed=Jobs::status($local_only_id);
            $e=$observed['local_evidence']??array();
        } while (($e['exit_class']??'unknown')==='unknown' && microtime(true)<$deadline);
        check(!empty($e['shell_entered']) && !empty($e['php_entered']) &&
            !empty($e['wp_loaded']) && !empty($e['worker_returned']) &&
            $e['exit_class']==='clean','complete local bootstrap evidence');
        // Simulate WordPress aborting before it returns from wp-load.php.
        // This is a private disposable fixture, no real credentials.
        file_put_contents(ABSPATH.'wp-load.php','<?php exit(0);');
        $broken=Jobs::start(array_merge($args,array('dispatch_mode'=>'local')));
        $deadline=microtime(true)+5;
        do {
            usleep(100000);
            $observed=Jobs::status($broken['job_id']);
            $e=$observed['local_evidence']??array();
        } while (($e['exit_class']??'unknown')==='unknown' && microtime(true)<$deadline);
        check($observed['state']==='pending' && $e['shell_entered'] && $e['php_entered'] &&
            !$e['wp_loaded'] && !$e['worker_returned'] &&
            $e['exit_class']==='clean','bootstrap abort classified without logs');
        $stub = '<?php define("MCP_LOCAL_WORKER_FIXTURE_ROOT",' . var_export($root,true) .
            '); require ' . var_export(__FILE__,true) . ';';
        foreach (array('MCP_LOCAL_WRONG_SITE'=>'worker_web_site_mismatch',
            'MCP_LOCAL_WRONG_SALT'=>'worker_signature_rejected') as $flag=>$expected) {
            // Expire only the disposable signed fixture, never a live job.
            $age_job();
            $signed=json_decode(file_get_contents($dir.'/state.json'),true);
            $signed['state']['created']=time()-301;
            $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
            file_put_contents($dir.'/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
            file_put_contents(ABSPATH.'wp-load.php','<?php define('.var_export($flag,true).',true);'.substr($stub,5));
            $rejected=Jobs::start(array_merge($args,array('dispatch_mode'=>'local')));
            $deadline=microtime(true)+5;
            do {
                usleep(100000);
                $observed=Jobs::status($rejected['job_id']);
                $e=$observed['local_evidence']??array();
            } while (($e['exit_class']??'unknown')==='unknown' && microtime(true)<$deadline);
            check($observed['state']==='pending' && $e['wp_loaded'] && $e['worker_returned'] &&
                $e['exit_class']===$expected,'fixed admission reason: '.$expected);
        }
        // Expire the last disposable pending job, then fill ten successful slots.
        $signed=json_decode(file_get_contents($dir.'/state.json'),true);
        $signed['state']['created']=time()-901;
        $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
        file_put_contents($dir.'/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
        Jobs::cleanup($signed['state']['id']);
        $ids=array();
        for($i=0;$i<11;++$i) {
            $job=Jobs::start($args);
            check($job['success'],'history fixture admitted');
            $ids[]=$job['job_id'];
            Jobs::run($job['job_id']);
            check(Jobs::result($job['job_id'])['success'],'history fixture completed');
        }
        $history=Jobs::history();
        check($history['retention_limit']===10 && array_column($history['items'],'job_id')===array_reverse(array_slice($ids,1)),'ten newest in exact completion order');
        check(Jobs::result($ids[0])['error_code']==='invalid_or_unauthorized_job','eleventh evicts oldest');
        check(count(glob($dir.'/history-*.result.json'))===10,'ten disk slots');
        $signed=json_decode(file_get_contents($dir.'/state.json'),true);
        $signed['state']['created']=time()-901;
        $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
        file_put_contents($dir.'/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
        Jobs::cleanup($ids[10]);
        check(!file_exists($dir.'/state.json') && Jobs::status($ids[10])['retained']===true && Jobs::result($ids[10])['success'],'completed PNG survives active job cleanup');
        $GLOBALS['test_fail_render']=true;
        $failed=Jobs::start($args);
        Jobs::run($failed['job_id']);
        $GLOBALS['test_fail_render']=false;
        check(array_column(Jobs::history()['items'],'job_id')===array_reverse(array_slice($ids,1)),'failed job does not evict');
        $GLOBALS['test_user']=18;
        check(Jobs::history()['items']===array() && Jobs::result($ids[10])['error_code']==='invalid_or_unauthorized_job','history owner isolation');
        $GLOBALS['test_user']=17;
        $GLOBALS['test_allowed']=false;
        check(Jobs::history()['error_code']==='forbidden' && Jobs::result($ids[10])['error_code']==='invalid_or_unauthorized_job','history live permission check');
        $GLOBALS['test_allowed']=true;
        echo "SCREENSHOT_HISTORY_TEN_PASS\n";
        echo "LOCAL_ADMISSION_REASON_PASS\n";
        echo "LOCAL_BOOTSTRAP_EVIDENCE_PASS\n";
        echo "LOCAL_ONLY_CAPTURE_WORKER_PASS\n";
        echo "DETACHED_PHP_CAPTURE_WORKER_PASS\n";
        $_SERVER['DOCUMENT_ROOT']=$root;
        check(Jobs::start($args)['error_code']==='capture_private_storage_unavailable','webroot refusal');
        echo "ASYNC_SCREENSHOT_JOB_LIFECYCLE_PASS\n";
    } finally {
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $entry){if($entry->isDir()&&!$entry->isLink()){rmdir($entry->getPathname());}else{unlink($entry->getPathname());}}
        rmdir($root);
    }
}
