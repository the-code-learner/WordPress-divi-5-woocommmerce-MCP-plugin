<?php
/**
 * Research-only acceptance on a disposable, real WordPress container.
 * No real screenshot: a deliberately invalid signed request must be
 * rejected by the real worker after WordPress bootstrap and authorization.
 * Never deploy this fixture or run it against a real site.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MCP_CI_LOCAL_WORKER') !== '1' ||
    !is_file('/var/www/html/wp-load.php')) { exit(64); }
$_SERVER['DOCUMENT_ROOT'] = '/var/www/html';
require '/var/www/html/wp-load.php';
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuScreenshotJobs as Jobs;
use CodeLearner\Divi5WooCommerceMCP\Divi\QemuRuntimeStore as Store;

if (home_url('/') !== 'http://127.0.0.1:8080/' ||
    get_option('blogname') !== 'MCP isolated CI' || is_multisite()) { exit(65); }
$owner = get_user_by('login', 'ci-admin');
if (!$owner) { exit(66); }
wp_set_current_user((int)$owner->ID);
if (!current_user_can('manage_options')) { exit(67); }
$post = wp_insert_post(array('post_title'=>'CLI bootstrap fixture','post_status'=>'draft',
    'post_type'=>'page','post_author'=>(int)$owner->ID),true);
if (!is_int($post) || $post<1 || !current_user_can('edit_post',$post)) { exit(68); }
$base=dirname(dirname(Store::private_bundle_root(ABSPATH)));
$site=hash('sha256',home_url('/').':'.get_current_blog_id());
$dir=$base.'/capture-jobs-'.$site;
umask(0077);
if (is_link($base) || is_link($dir) || (!is_dir($dir) && !mkdir($dir,0700)) ||
    !chmod($dir,0700) || file_exists($dir.'/state.json')) { exit(69); }
function make_job(string $dir,string $site,int $owner,int $post,bool $local): string {
    $id=bin2hex(random_bytes(16));
    $state=array('id'=>$id,'site'=>$site,'owner'=>$owner,'post_id'=>$post,
        'created'=>time(),'phase'=>'pending',
        'request'=>array('post_id'=>$post,'width'=>1,'height'=>100,
            'full_page'=>false,'javascript'=>false));
    if ($local) $state['local_dispatch_at']=time();
    $encoded=json_encode($state,JSON_UNESCAPED_SLASHES);
    $signed=json_encode(array('state'=>$state,'hmac'=>hash_hmac('sha256',$encoded,wp_salt('auth'))),JSON_UNESCAPED_SLASHES);
    if (file_put_contents($dir.'/state.json.tmp',$signed,LOCK_EX)!==strlen($signed) ||
        !chmod($dir.'/state.json.tmp',0600) ||
        !rename($dir.'/state.json.tmp',$dir.'/state.json')) { exit(70); }
    return $id;
}
function rejected(array $status): bool {
    return ($status['state']??null)==='failed' && ($status['error_code']??null)==='forbidden'
        && ($status['worker_stage']??null)==='worker_finished' && ($status['worker_lock_held']??null)===false
        && ($status['image_available']??true)===false;
}
function report_case(string $name,array $state): void {
    // Fixed labels only, no environment values, WordPress paths or credentials.
    $phase=$state['state']??'unknown';
    if (!in_array($phase,array('pending','running','failed','completed','stalled','expired'),true)) $phase='unknown';
    echo $name.' state='.$phase.' worker_entered='.(int)is_int($state['started_at']??null)
        .' correct_rejection='.(int)rejected($state).PHP_EOL;
}
// Positive control: the real CLI entry receives the normal container
// environment, including Docker's already configured database settings.
$id=make_job($dir,$site,(int)$owner->ID,$post,true);
$entry=DIVI5_WC_MCP_DIR.'src/Divi/capture-worker-cli.php';
$spec=array(0=>array('file','/dev/null','r'),1=>array('file','/dev/null','w'),2=>array('file','/dev/null','w'));
$proc=proc_open(array('/usr/bin/timeout','--kill-after=3s','20s',PHP_BINARY,
    '-d','register_argc_argv=1','-f',$entry,'--',rtrim(ABSPATH,'/'),$id),$spec,$pipes,null,null,array('bypass_shell'=>true));
$rc=is_resource($proc)?proc_close($proc):-1;
$control=Jobs::status($id);
report_case('REAL_WP_CLI_INHERITED_ENV',$control);
if ($rc!==0 || !rejected($control)) { exit(71); }
// Confirm a fixed DB-only environment is enough, independent of the
// asynchronous shell. This control distinguishes env from detachment.
$id=make_job($dir,$site,(int)$owner->ID,$post,true);
$env=array('PATH'=>'/usr/bin:/bin','LANG'=>'C');
foreach (array('WORDPRESS_DB_HOST','WORDPRESS_DB_NAME','WORDPRESS_DB_USER',
    'WORDPRESS_DB_PASSWORD','WORDPRESS_DB_CHARSET','WORDPRESS_DB_COLLATE',
    'WORDPRESS_TABLE_PREFIX') as $key) {
    $value=getenv($key);
    if (is_string($value) && strlen($value)<=8192) $env[$key]=$value;
}
$proc=proc_open(array('/usr/bin/timeout','--kill-after=3s','20s',PHP_BINARY,
    '-d','register_argc_argv=1','-f',$entry,'--',rtrim(ABSPATH,'/'),$id),$spec,$pipes,null,$env,array('bypass_shell'=>true));
$rc=is_resource($proc)?proc_close($proc):-1;
$control=Jobs::status($id);
report_case('REAL_WP_CLI_DB_ONLY_ENV',$control);
if ($rc!==0 || !rejected($control)) { exit(73); }
// Real public dispatcher uses its production restricted child environment.
$id=make_job($dir,$site,(int)$owner->ID,$post,false);
$dispatch=Jobs::dispatch_local($id);
echo 'REAL_WP_DISPATCH_REQUESTED='.(int)(($dispatch['local_dispatch']??null)==='requested').PHP_EOL;
$deadline=microtime(true)+20;
do {
    usleep(200000);
    $status=Jobs::status($id);
} while (in_array($status['state']??'',array('pending','running'),true) && microtime(true)<$deadline);
report_case('REAL_WP_CLI_PRODUCTION_ENV',$status);
if (!rejected($status)) { exit(72); }
echo "REAL_WORDPRESS_LOCAL_CAPTURE_BOOTSTRAP_PASS\n";
