<?php
/** Disposable WordPress only. No renderer or live site, inert invalid request. */
declare(strict_types=1);
if (PHP_SAPI!=='cli' || getenv('MCP_CI_LOCAL_WORKER')!=='1' ||
    !is_file('/var/www/html/wp-load.php')) { exit(64); }
define('MCP_CI_WEB_CONTEXT',true);
$_SERVER['DOCUMENT_ROOT']='/var/www/html';
$_SERVER['HTTPS']='on';
$_SERVER['HTTP_HOST']='127.0.0.1:8080';
$_SERVER['SERVER_NAME']='127.0.0.1';
$_SERVER['SERVER_PORT']='8080';
require '/var/www/html/wp-load.php';
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs as Jobs;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore as Store;
if (get_option('home')!=='http://127.0.0.1:8080' ||
    home_url('/')!=='https://127.0.0.1:8080/' ||
    get_option('blogname')!=='MCP isolated CI' || !is_ssl() || is_multisite()) { exit(65); }
$owner=get_user_by('login','ci-admin');
if (!$owner) { exit(66); }
wp_set_current_user((int)$owner->ID);
$post=wp_insert_post(array('post_title'=>'Inert HTTPS admission fixture','post_type'=>'page',
    'post_status'=>'draft','post_author'=>(int)$owner->ID),true);
if (!is_int($post) || $post<1 || !current_user_can('manage_options')) { exit(67); }
$base=dirname(dirname(Store::private_bundle_root(ABSPATH)));
$site=hash('sha256',home_url('/').':'.get_current_blog_id());
$dir=$base.'/capture-jobs-'.$site;
umask(0077);
if (!is_dir($dir) && !mkdir($dir,0700)) { exit(68); }
if (file_exists($dir.'/state.json') || is_link($dir)) { exit(69); }
function job(string $dir,string $site,int $owner,int $post,bool $local): string {
    $id=bin2hex(random_bytes(16));
    $state=array('id'=>$id,'site'=>$site,'owner'=>$owner,'post_id'=>$post,
        'created'=>time(),'phase'=>'pending','request'=>array('post_id'=>$post,
        'width'=>1,'height'=>100,'full_page'=>false,'javascript'=>false));
    if ($local) $state['local_dispatch_at']=time();
    $encoded=json_encode($state,JSON_UNESCAPED_SLASHES);
    $signed=json_encode(array('state'=>$state,'hmac'=>hash_hmac('sha256',$encoded,wp_salt('auth'))),JSON_UNESCAPED_SLASHES);
    if (file_put_contents($dir.'/state.json',$signed)!==strlen($signed)) { exit(70); }
    return $id;
}
$id=job($dir,$site,(int)$owner->ID,$post,true);
$evidence=$dir.'/local-'.$id;
if (!mkdir($evidence,0700)) { exit(71); }
$entry=DIVI5_WC_MCP_DIR.'src/Divi/capture-worker-cli.php';
$spec=array(0=>array('file','/dev/null','r'),1=>array('file','/dev/null','w'),2=>array('file','/dev/null','w'));
// Original CLI transport context: no HTTPS flag, same DB configuration.
$proc=proc_open(array('/usr/bin/timeout','--kill-after=3s','20s',PHP_BINARY,
    '-d','register_argc_argv=1','-f',$entry,'--',rtrim(ABSPATH,'/'),$id,$evidence),
    $spec,$pipes,null,null,array('bypass_shell'=>true));
$rc=is_resource($proc)?proc_close($proc):-1;
$s=Jobs::status($id);
echo 'HTTPS_CONTEXT_MISMATCH exit='.$rc.' pending='.(int)(($s['state']??null)==='pending').PHP_EOL;
if ($rc!==79 || ($s['state']??null)!=='pending' || !is_file($evidence.'/wp_loaded')) { exit(72); }
// HTTPS alone does not recreate a host-dependent WordPress configuration.
$id=job($dir,$site,(int)$owner->ID,$post,true);
$evidence=$dir.'/local-'.$id;
if (!mkdir($evidence,0700)) { exit(75); }
$env=getenv();
$env['MCP_CAPTURE_REQUEST_HTTPS']='1';
foreach (array('MCP_CAPTURE_HOME_HOST','MCP_CAPTURE_HOME_PORT','MCP_CAPTURE_HOME_AUTHORITY') as $key) unset($env[$key]);
$proc=proc_open(array('/usr/bin/timeout','--kill-after=3s','20s',PHP_BINARY,
    '-d','register_argc_argv=1','-f',$entry,'--',rtrim(ABSPATH,'/'),$id,$evidence),
    $spec,$pipes,null,$env,array('bypass_shell'=>true));
$rc=is_resource($proc)?proc_close($proc):-1;
$s=Jobs::status($id);
echo 'HTTPS_ONLY_HOST_MISMATCH exit='.$rc.' pending='.(int)(($s['state']??null)==='pending').PHP_EOL;
if ($rc!==79 || ($s['state']??null)!=='pending' || !is_file($evidence.'/wp_loaded')) { exit(76); }
// Production dispatcher reconstructs validated origin; HMAC/site checks unchanged.
$id=job($dir,$site,(int)$owner->ID,$post,false);
$dispatch=Jobs::dispatch_local($id);
if (($dispatch['local_dispatch']??null)!=='requested') { exit(73); }
$deadline=microtime(true)+20;
do {
    usleep(200000);
    $s=Jobs::status($id);
} while (in_array($s['state']??'',array('pending','running'),true) && microtime(true)<$deadline);
echo 'HTTPS_CONTEXT_FIXED state='.($s['state']??'unknown').' worker_entered='.(int)is_int($s['started_at']??null)
    .' expected_rejection='.(int)(($s['error_code']??null)==='forbidden').PHP_EOL;
if (($s['state']??null)!=='failed' || ($s['error_code']??null)!=='forbidden' ||
    ($s['worker_lock_held']??null)!==false || !is_int($s['started_at']??null)) { exit(74); }
// Real detached CLI rejection checks. Each starts from the same authorized
// inert job shape; altered fields must never trigger a capture or context change.
global $wpdb;
$identity=hash('sha256',json_encode(array(realpath(ABSPATH),(string)get_current_blog_id(),
    $wpdb->prefix,(string)DB_NAME,(string)DB_HOST),JSON_UNESCAPED_SLASHES));
$context=array('installation'=>$identity,'home'=>home_url('/'),'site_url'=>site_url('/'));
foreach (array('tampered_hmac'=>74,'foreign_installation'=>79,
    'foreign_home'=>79,'invalid_site_url'=>79,'wrong_job_id'=>76,
    'missing_dispatch'=>77) as $case=>$expected) {
    $id=job($dir,$site,(int)$owner->ID,$post,true);
    $signed=json_decode(file_get_contents($dir.'/state.json'),true);
    $signed['state']['local_context']=$context;
    if ($case==='foreign_installation') $signed['state']['local_context']['installation']=str_repeat('a',64);
    if ($case==='foreign_home') $signed['state']['local_context']['home']='https://different.invalid/';
    if ($case==='invalid_site_url') $signed['state']['local_context']['site_url']='https://user:pass@127.0.0.1:8080/';
    if ($case==='wrong_job_id') $signed['state']['id']=bin2hex(random_bytes(16));
    if ($case==='missing_dispatch') unset($signed['state']['local_dispatch_at']);
    $signed['hmac']=hash_hmac('sha256',json_encode($signed['state'],JSON_UNESCAPED_SLASHES),wp_salt('auth'));
    if ($case==='tampered_hmac') $signed['state']['local_context']['home']='https://different.invalid/';
    file_put_contents($dir.'/state.json',json_encode($signed,JSON_UNESCAPED_SLASHES));
    $evidence=$dir.'/local-'.$id;
    if (!mkdir($evidence,0700)) exit(80);
    $proc=proc_open(array('/usr/bin/timeout','--kill-after=3s','20s',PHP_BINARY,
        '-d','register_argc_argv=1','-f',$entry,'--',rtrim(ABSPATH,'/'),$id,$evidence),
        $spec,$pipes,null,$env,array('bypass_shell'=>true));
    $rc=is_resource($proc)?proc_close($proc):-1;
    $after=json_decode(file_get_contents($dir.'/state.json'),true);
    if ($rc!==$expected || ($after['state']['phase']??null)!=='pending'
        || isset($after['state']['started']) || !is_file($evidence.'/wp_loaded')
        || !is_file($evidence.'/worker_returned')) {
        echo 'SIGNED_CONTEXT_REJECTION_FAIL case='.$case.' rc='.$rc.PHP_EOL; exit(81);
    }
    echo 'SIGNED_CONTEXT_REJECTION_PASS case='.$case.' rc='.$rc.PHP_EOL;
}
echo "REAL_WP_SIGNED_LOCAL_CONTEXT_PASS\n";
