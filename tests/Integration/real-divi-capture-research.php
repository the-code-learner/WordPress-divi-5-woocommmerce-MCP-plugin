<?php
/** Disposable real WordPress/Divi capture; never package or deploy this test. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MCP_CI_REAL_DIVI_CAPTURE') !== '1' ||
    !is_file('/var/www/html/wp-load.php')) { exit(64); }
define('DISABLE_WP_CRON',true);
$_SERVER['DOCUMENT_ROOT']='/var/www/html';
$_SERVER['HTTP_HOST']='wordpress';
require '/var/www/html/wp-load.php';
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeAutoInstaller as Installer;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore as Store;
use CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer as Renderer;
if (home_url('/') !== 'http://wordpress/' ||
    get_option('blogname') !== 'MCP isolated CI' ||
    get_template() !== 'Divi' || is_multisite()) { exit(65); }
$owner=get_user_by('login','ci-admin');
if (!$owner) { exit(66); }
wp_set_current_user((int)$owner->ID);
if (!current_user_can('manage_options')) { exit(67); }
if (($argv[1]??'')==='install') {
    for ($i=0;$i<150;++$i) {
        clearstatcache();
        Installer::tick();
        $s=get_option('divi5_wc_mcp_runtime_install_state',array());
        if (($s['phase']??'')==='retry_pending') {
            echo "REAL_WP_RUNTIME_INSTALL_FAILED\n"; exit(68);
        }
        if (($s['phase']??'')==='ready') break;
    }
    if (Store::source()!=='persistent_verified' || Store::verified_file_count()!==61) { exit(69); }
    echo "REAL_WP_PINNED_RUNTIME_READY files=61\n";
    exit(0);
}
$status=$argv[1]??'';
$path=$argv[2]??'';
if (!in_array($status,array('publish','draft'),true) ||
    !in_array($path,array('view','beginframe'),true) ||
    Store::source()!=='persistent_verified') { exit(70); }
// Allow only the fixed disposable WordPress container's own hostname
// in the test process. No production filter, no arbitrary private IP.
add_filter('http_request_host_is_external',static function($allowed,$host) {
    return $host==='wordpress' ? true : $allowed;
},10,2);
$marker='<div id="mcp-research-pixel" style="position:fixed;top:170px;left:180px;width:40px;height:40px;background:#d30000;z-index:2147483647;"></div>';
$post=wp_insert_post(array('post_title'=>'Chromium real Divi research fixture',
    'post_status'=>$status,'post_type'=>'page','post_author'=>(int)$owner->ID,
    'post_content'=>'<!-- wp:html -->'.$marker.'<section><h2>Real Divi frontend</h2><p>Disposable page content.</p></section><!-- /wp:html -->'),true);
if (!is_int($post) || $post<1 || !current_user_can('edit_post',$post)) { exit(71); }
$fetches=0;
$bad_auth=false;
$started=microtime(true);
add_filter('http_request_args',static function($args,$url) use ($post,$owner,&$fetches,&$bad_auth,$started) {
    $parts=wp_parse_url($url);
    parse_str((string)($parts['query']??''),$q);
    if (!isset($q['_divi_mcp_screenshot'])) return $args;
    ++$fetches;
    $remaining=(int)($q['_divi_mcp_ss_exp']??0)-time();
    $elapsed=(int)(microtime(true)-$started);
    $bad_auth=$bad_auth || $remaining<55 || $remaining>60 || $elapsed<40
        || (int)($q['_divi_mcp_ss_user']??0)!==(int)$owner->ID
        || (int)($q['_divi_mcp_ss_post']??0)!==$post;
    printf("REAL_HTTP_PREVIEW_TIMING elapsed=%d remaining=%d owner_match=%d post_match=%d\n",
        $elapsed,$remaining,(int)((int)($q['_divi_mcp_ss_user']??0)===(int)$owner->ID),
        (int)((int)($q['_divi_mcp_ss_post']??0)===$post));
    return $args;
},10,2);
try {
    $result=Renderer::render($post,390,false,360,'png',null,false,$path);
    foreach (($result['warnings']??array()) as $warning) {
        if (is_string($warning) && strlen($warning)<=4096 &&
            preg_match('/^qemu_capture_diagnostic:v10;[a-zA-Z0-9_=;.-]+$/D',$warning)) {
            echo "REAL_DIVI_SAFE_DIAGNOSTIC ".$warning.PHP_EOL;
        }
    }
    if ($fetches!==1 || $bad_auth || !in_array('qemu_capture_diagnostic:v10;boot_retry=1;first_vm_reaped=1',$result['warnings']??array(),true)) {
        echo 'REAL_HTTP_PREVIEW_RECOVERY_EVIDENCE_FAILED fetches='.$fetches.PHP_EOL; exit(76);
    }
    if (empty($result['success'])) {
        $code=$result['error_code']??'unknown';
        echo 'REAL_DIVI_CAPTURE_FAILED code='.(is_string($code)&&preg_match('/^[a-z0-9_]{1,80}$/D',$code)?$code:'unknown').PHP_EOL;
        exit(72);
    }
    if (($result['render_method']??null)!=='qemu-chromium159-restricted-wordpress-css-only') { exit(73); }
    $png=base64_decode($result['image_base64']??'',true);
    if (!is_string($png) || strlen($png)<33 || strlen($png)>26214400 ||
        substr($png,0,8)!=="\x89PNG\r\n\x1a\n") { exit(74); }
    umask(0077);
    if (file_put_contents('/tmp/mcp-'.$status.'-'.$path.'.png',$png)!==strlen($png)) { exit(75); }
    printf("REAL_DIVI_PNG_CAPTURED status=%s path=%s bytes=%d\n",$status,$path,strlen($png));
} finally {
    wp_delete_post($post,true);
}
