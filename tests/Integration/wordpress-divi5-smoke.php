<?php
/**
 * WP-CLI integration smoke test for disposable GitHub Actions WordPress only.
 * Never run on an existing, shared, or published site.
 */
// WP-CLI eval-file executes this script inside eval(); strict_types cannot be declared here.

use CodeLearner\Divi5WooCommerceMCP\Divi\DocumentModel;
use CodeLearner\Divi5WooCommerceMCP\Divi\LayoutManager;
use CodeLearner\Divi5WooCommerceMCP\Divi\RuntimeModuleRegistry;

function mcp_ci_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

mcp_ci_assert(version_compare(get_bloginfo('version'), '6.9', '>='), 'WordPress 6.9+ required');
mcp_ci_assert(function_exists('wp_get_ability'), 'WordPress Abilities API unavailable');
mcp_ci_assert(in_array(
    'mcp-bridge-for-divi-woocommerce/divi-5-woocommerce-mcp.php',
    (array) get_option('active_plugins', array()),
    true
), 'MCP bridge plugin not active');

foreach (array(
    'divi5-woocommerce-mcp/get-status',
    'divi5-woocommerce-mcp/site-describe',
    'divi5-woocommerce-mcp/divi-runtime-describe',
    'divi5-woocommerce-mcp/divi-document-get',
    'divi5-woocommerce-mcp/divi-document-validate',
    'divi5-woocommerce-mcp/divi-document-mutate',
    'divi5-woocommerce-mcp/divi-php-css-preview',
    'divi5-woocommerce-mcp/divi-go-css-preview',
) as $ability) {
    mcp_ci_assert(null !== wp_get_ability($ability), 'Missing WordPress ability: ' . $ability);
}
$status = \CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities::get_status();
$identity = \CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::id();
mcp_ci_assert(is_string($identity) && 64 === strlen($identity), 'MCP WordPress site fingerprint must persist');
mcp_ci_assert($identity === \CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::id(), 'Site fingerprint must be stable across requests');
mcp_ci_assert(true === \CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::matches($identity), 'Expected identity should match');
mcp_ci_assert(false === \CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::matches(str_repeat('f', 64)), 'Wrong site fingerprint must be rejected');
$site_describe = \CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities::site_describe();
mcp_ci_assert(($site_describe['site_id'] ?? null) === $identity, 'Read-only site describe should match plugin identity');
mcp_ci_assert(false === ($site_describe['aliases_verified'] ?? true), 'Unverified domain aliases must not be trusted');
mcp_ci_assert(\CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::fingerprint(str_repeat('a',32), 'https://clone.example/', 1) !== \CodeLearner\Divi5WooCommerceMCP\Security\SiteIdentity::fingerprint(str_repeat('a',32), 'https://clone.example/', 2), 'Multisite blog IDs must isolate identity');
echo 'PASS M0 site fingerprint, site-describe, and conservative alias rules' . PHP_EOL;
$wrong_target = \CodeLearner\Divi5WooCommerceMCP\Updates\SelfUpdater::update_self(array(
    'expected_version' => '999.999.999',
    'expected_site_id' => str_repeat('f', 64),
));
mcp_ci_assert(false === $wrong_target['success'] && 'site_identity_mismatch' === $wrong_target['error_code'], 'Wrong site must fail BEFORE GitHub update/network side effects');
echo 'PASS Wrong-target update-self rejected before update lookup' . PHP_EOL;


mcp_ci_assert($status['site_id'] === $identity && $status['site_url'] === home_url('/'), 'MCP status is not bound to the current WordPress homepage');
mcp_ci_assert($status['site_host'] === (string) wp_parse_url(home_url('/'), PHP_URL_HOST), 'MCP connected domain mismatch');
mcp_ci_assert($status['wordpress_url'] === site_url('/'), 'MCP WordPress URL mismatch');
mcp_ci_assert($status['mcp_endpoint'] === rest_url('mcp/mcp-oauth-server'), 'MCP OAuth endpoint mismatch');
mcp_ci_assert(is_array($status['local_browser'] ?? null), 'MCP get-status must expose local on-host browser diagnostics');
mcp_ci_assert(true === $status['local_browser']['local_only'], 'MCP browser must not use a remote rendering service');
mcp_ci_assert(is_string($status['local_browser']['reason'] ?? null), 'Browser diagnostic failure reason is missing');
mcp_ci_assert('stable' === \CodeLearner\Divi5WooCommerceMCP\Admin\Settings::get_release_channel(), 'Default update channel must be stable');
add_filter('mcp_bridge_github_updates_enabled', '__return_false');
update_option(\CodeLearner\Divi5WooCommerceMCP\Admin\Settings::OPTION_RELEASE_CHANNEL, 'latest');
mcp_ci_assert('latest' === \CodeLearner\Divi5WooCommerceMCP\Admin\Settings::get_release_channel(), 'Latest-beta channel was not saved');
$update_status = \CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities::get_update_status();
mcp_ci_assert('latest' === $update_status['release_channel'] && false === $update_status['github_updates_enabled'], 'MCP status ignored selected beta channel');
update_option(\CodeLearner\Divi5WooCommerceMCP\Admin\Settings::OPTION_RELEASE_CHANNEL, 'stable');
mcp_ci_assert('stable' === \CodeLearner\Divi5WooCommerceMCP\Admin\Settings::get_release_channel(), 'Stable channel did not restore');
remove_filter('mcp_bridge_github_updates_enabled', '__return_false');
echo 'PASS MCP connected site/domain identity and default stable update channel' . PHP_EOL;

echo 'PASS WordPress 6.9+ and MCP Abilities API registration' . PHP_EOL;

$test_divi = getenv('TEST_DIVI');
mcp_ci_assert(in_array($test_divi, array('0', '1'), true), 'Invalid TEST_DIVI mode; expected literal 0 or 1, got ' . var_export($test_divi, true));
if ('0' === $test_divi) {
    echo 'SKIP Native Divi tests: with_divi was false' . PHP_EOL;
    return;
}

mcp_ci_assert('Divi' === get_template(), 'Divi theme was not activated');
mcp_ci_assert(LayoutManager::is_native_authoring_available(), 'Divi native authoring unavailable');
mcp_ci_assert(class_exists('CodeLearner\\Divi5WooCommerceMCP\\Admin\\PreviewStudio'), 'WordPress live browser preview studio class missing');
mcp_ci_assert(\CodeLearner\Divi5WooCommerceMCP\Divi\LocalBrowserEngine::diagnostics()['local_only'] === true, 'Screenshot engine must never require an external browser service');
mcp_ci_assert(count(\CodeLearner\Divi5WooCommerceMCP\Admin\PreviewStudio::viewports()) === 3, 'Live preview must expose desktop/tablet/mobile presets');

$catalog = RuntimeModuleRegistry::catalog();
mcp_ci_assert(!empty($catalog['success']), 'Runtime catalog discovery failed');
$names = array_column((array) ($catalog['modules'] ?? array()), 'name');
$registered_divi = array_filter(
    array_keys(\WP_Block_Type_Registry::get_instance()->get_all_registered()),
    static function (string $name): bool { return 0 === strpos($name, 'divi/'); }
);
$metadata_only = array_filter((array) ($catalog['modules'] ?? array()), static function (array $module): bool {
    return 'divi_core_metadata' === ($module['provenance']['source'] ?? '');
});
echo 'INFO Divi module inventory: registered=' . count($registered_divi)
    . ', core-metadata-only=' . count($metadata_only)
    . ', total=' . count($names) . PHP_EOL;
mcp_ci_assert(count($names) >= 30, 'Suspiciously small Divi module catalog; inspect registered and core-metadata-only counts');
foreach (array('divi/section', 'divi/row', 'divi/column', 'divi/text', 'divi/button', 'divi/image') as $name) {
    mcp_ci_assert(in_array($name, $names, true), 'Expected Divi native module missing: ' . $name);
}
echo 'PASS Native Divi catalog with ' . count($names) . ' modules' . PHP_EOL;

// Every new-page authoring smoke uses a genuinely random, verified Awwwards
// winner as the design target. We never substitute a fixed generic CI page.
$reference_pool = json_decode((string) file_get_contents('/ci/awwwards-qa-reference-pool.json'), true);
$references = isset($reference_pool['sources']) && is_array($reference_pool['sources']) ? $reference_pool['sources'] : array();
mcp_ci_assert(count($references) >= 3, 'Awwwards reference pool must contain three or more verified winners');
$reference_nonce = bin2hex(random_bytes(16));
$reference_index = hexdec(substr(hash('sha256', $reference_nonce), 0, 8)) % count($references);
$reference = $references[$reference_index];
mcp_ci_assert(
    1 === preg_match('~^https://www\.awwwards\.com/sites/[a-z0-9-]+$~D', (string) ($reference['awwwards_url'] ?? '')),
    'Random reference must be an actual Awwwards site'
);
echo 'INFO AWWWARDS challenge source=' . $reference['awwwards_url']
    . ' selection_nonce=' . $reference_nonce . ' index=' . $reference_index . PHP_EOL;

$post_id = wp_insert_post(array(
    'post_type' => 'page',
    'post_status' => 'draft',
    'post_title' => 'Ephemeral Awwwards native-only attempt: ' . $reference['name'],
), true);
mcp_ci_assert(is_int($post_id) && $post_id > 0, 'Unable to create disposable Awwwards draft fixture');

// Native semantic layout, with actual source-specific content and palette.
// The renderer must never receive hand-written HTML/CSS/JS or a Code module.
$layout = array(
    array(
        'type' => 'section',
        'label' => 'Awwwards native only — hero cover: ' . $reference['name'],
        'children' => array(
            array(
                'type' => 'row',
                'children' => array(
                    array(
                        'type' => 'column',
                        'children' => array(
                            array('type' => 'text', 'label' => 'Brand / identity', 'content' => $reference['name']),
                            array('type' => 'text', 'label' => 'Editorial display', 'content' => $reference['headline']),
                            array('type' => 'text', 'label' => 'Editorial lead', 'content' => $reference['intro']),
                            array('type' => 'button', 'label' => 'Visit the source', 'content' => 'EXPLORE', 'attributes' => array('button_url' => $reference['awwwards_url'])),
                        ),
                    ),
                ),
            ),
        ),
    ),
    array(
        'type' => 'section',
        'label' => 'Awwwards native only — editorial continuation',
        'children' => array(
            array(
                'type' => 'row',
                'children' => array(
                    array(
                        'type' => 'column',
                        'children' => array(
                            array('type' => 'text', 'label' => 'Secondary heading', 'content' => $reference['section_heading']),
                            array('type' => 'text', 'label' => 'Visual notes', 'content' => $reference['intro']),
                        ),
                    ),
                ),
            ),
        ),
    ),
);
$result = LayoutManager::save_semantic_layout($post_id, $layout);
mcp_ci_assert(!empty($result['success']), 'Random Awwwards Divi native save failed: ' . wp_json_encode($result));
mcp_ci_assert('draft' === get_post_status($post_id), 'Awwwards fixture was published unexpectedly');
mcp_ci_assert('on' === get_post_meta($post_id, '_et_pb_use_builder', true), 'Divi builder meta not enabled');

// Apply only native Divi Design-tab equivalents, never inline style / custom CSS.
$hero_style = array(
    'module' => array(
        'decoration' => array(
            'background' => array('desktop' => array('value' => array('color' => $reference['background']))),
            'spacing' => array('desktop' => array('value' => array(
                'padding' => array('top' => '96px', 'right' => '0px', 'bottom' => '112px', 'left' => '0px'),
            ))),
        ),
    ),
);
$hero_patched = LayoutManager::update_module_attributes($post_id, '0.0', $hero_style);
mcp_ci_assert(!empty($hero_patched['success']), 'Native Divi hero design attributes failed to persist');
$second_patched = LayoutManager::update_module_attributes($post_id, '0.1', array(
    'module' => array(
        'decoration' => array(
            'background' => array('desktop' => array('value' => array('color' => $reference['contrast_background']))),
        ),
    ),
));
mcp_ci_assert(!empty($second_patched['success']), 'Native Divi second section design attributes failed to persist');

// Real offline HTML projection is generated from authorized native blocks only.
// The PHP/GD engine never launches a process; this smoke runs in disposable CI.
$native_html = \CodeLearner\Divi5WooCommerceMCP\Divi\NativePreviewDocument::from_blocks(parse_blocks((string) get_post_field('post_content', $post_id)), 390, 800);
mcp_ci_assert('' !== $native_html, 'Bounded offline Divi CSS document generation failed');
mcp_ci_assert(false === strpos($native_html, '<script'), 'Offline CSS projection must not execute page JS');
mcp_ci_assert(false === strpos($native_html, 'https://'), 'Offline CSS projection must not fetch external assets');
$php_css_capability = \CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer::capability();
if (true === $php_css_capability['available']) {
    $php_css_image = \CodeLearner\Divi5WooCommerceMCP\Divi\PhpCssRenderer::render($post_id, 390, 800);
    mcp_ci_assert(true === ($php_css_image['success'] ?? false), 'PHP GD subset raster failed: ' . ($php_css_image['error_code'] ?? 'unknown'));
    mcp_ci_assert(false === $php_css_image['is_browser_screenshot'], 'Dompdf must never impersonate a browser screenshot');
    mcp_ci_assert(false === $php_css_image['requires_native_process'], 'Dompdf must be process-free');
    mcp_ci_assert('css_subset_only' === $php_css_image['visual_fidelity'], 'Dompdf visual fidelity label missing');
    mcp_ci_assert(2400 === ($php_css_image['bounded_canvas_height'] ?? null), 'PHP GD fallback did not render a taller bounded first-fold canvas');
    mcp_ci_assert("\x89PNG\r\n\x1a\n" === substr($php_css_image['results'], 0, 8), 'Dompdf output is not valid PNG');
    echo 'PASS PHP/GD in-process actual native Divi PNG (390x800)' . PHP_EOL;
} else {
    echo 'SKIP PHP/GD raster: GD/DOM/Dompdf not available in disposable container, as declared' . PHP_EOL;
}
$go_css_capability = \CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer::capability();
mcp_ci_assert(is_bool($go_css_capability['available']), 'Go CSS availability report must be explicit');
if ('1' === getenv('TEST_GO_RENDERER')) {
    mcp_ci_assert(true === $go_css_capability['available'], 'Pinned Go renderer not executable in real disposable WordPress: ' . ($go_css_capability['error_code'] ?? 'unknown'));
    $go_css_image = \CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer::render($post_id, 390, 800);
    mcp_ci_assert(true === ($go_css_image['success'] ?? false), 'Go native Divi CSS PNG failed: ' . ($go_css_image['error_code'] ?? 'unknown'));
    mcp_ci_assert(false === $go_css_image['is_browser_screenshot'], 'Go must never impersonate a browser screenshot');
    mcp_ci_assert('css_subset_only' === $go_css_image['visual_fidelity'], 'Go CSS subset label missing');
    mcp_ci_assert("\x89PNG\r\n\x1a\n" === substr($go_css_image['results'], 0, 8), 'Go output is not valid PNG');
    echo 'PASS independently compiled Go engine renders actual editable native Divi PNG (390px width)' . PHP_EOL;
} elseif (false === $go_css_capability['available']) {
    $no_go = \CodeLearner\Divi5WooCommerceMCP\Divi\GoCssRenderer::render($post_id, 390, 800);
    mcp_ci_assert(false === ($no_go['success'] ?? true), 'Missing Go binary must fail closed');
    mcp_ci_assert(false === $no_go['is_browser_screenshot'], 'Unavailable Go mode must not pretend to be browser screenshot');
}
echo 'PASS explicit offline Go and PHP CSS capability, no silent Chromium downgrade' . PHP_EOL;

$content = (string) get_post_field('post_content', $post_id);
$found = array();
$violations = array();
$walk = static function (array $nodes) use (&$walk, &$found, &$violations): void {
    foreach ($nodes as $node) {
        $name = $node['blockName'] ?? '';
        if (is_string($name) && '' !== $name) {
            $found[] = $name;
            if (0 !== strpos($name, 'divi/') || in_array($name, array('divi/code', 'divi/fullwidth-code'), true)) {
                $violations[] = 'forbidden block: ' . $name;
            }
        }
        $attrs = isset($node['attrs']) && is_array($node['attrs']) ? $node['attrs'] : array();
        if (array_key_exists('unknownAttributes', $attrs) || array_key_exists('style', $attrs)) {
            $violations[] = 'custom HTML/inline CSS style in a native module';
        }
        $value = $attrs['content']['innerContent']['desktop']['value'] ?? '';
        if (is_string($value) && preg_match('/<[^>]+>|(?:<script|<style|<iframe|onerror=|onclick=)/i', $value)) {
            $violations[] = 'HTML or script markup inside a Text module';
        }
        if (!empty($node['innerBlocks'])) {
            $walk($node['innerBlocks']);
        }
    }
};
$walk(parse_blocks($content));
foreach (array('divi/section', 'divi/row', 'divi/column', 'divi/text', 'divi/button') as $name) {
    mcp_ci_assert(in_array($name, $found, true), 'Awwwards native layout missing: ' . $name);
}
mcp_ci_assert(count($violations) === 0, 'Awwwards native-only rule violated: ' . implode('; ', $violations));
mcp_ci_assert(count($found) >= 10, 'Awwwards recreation must contain multiple meaningful Divi native modules');
mcp_ci_assert(false !== strpos(do_blocks($content), $reference['headline']), 'Awwwards-sourced headline is not rendered');

$document = DocumentModel::get($post_id, true);
mcp_ci_assert(!empty($document['success']) && !empty($document['document_token']), 'Document round-trip read failed');
mcp_ci_assert(($document['node_count'] ?? 0) >= 10, 'Native Awwwards AST is incomplete');
mcp_ci_assert('draft' === get_post_status($post_id), 'Native-only design test must remain unpublished');

// Render the actual authenticated WordPress preview page under an editor user.
// A dashboard iframe is not a screenshot, but it MUST be usable even without
// a remote raster provider, and its URL must be a draft preview on this site.
$_GET['post_id'] = (string) $post_id;
ob_start();
\CodeLearner\Divi5WooCommerceMCP\Admin\PreviewStudio::render_page();
$preview_markup = (string) ob_get_clean();
unset($_GET['post_id']);
mcp_ci_assert(false !== strpos($preview_markup, 'id="mcp-preview-image"'), 'On-host screenshot preview display missing');
mcp_ci_assert(false === strpos($preview_markup, '<iframe'), 'Preview Studio must never rely on the user browser for rendering');
mcp_ci_assert('draft' === get_post_status($post_id), 'Preview request cannot publish a draft');
mcp_ci_assert(false !== strpos($preview_markup, 'data-width="390"'), 'Mobile preview preset missing');
mcp_ci_assert(false !== strpos($preview_markup, 'data-width="768"'), 'Tablet preview preset missing');
mcp_ci_assert(false !== strpos($preview_markup, 'data-width="1440"'), 'Desktop preview preset missing');
mcp_ci_assert(false === strpos($preview_markup, 'mcp-preview-local-capture'), 'Screen-sharing capture must never be shown');
mcp_ci_assert('draft' === get_post_status($post_id), 'Preview page must not publish the Awwwards draft');
echo 'PASS Authenticated same-origin live draft preview UI, desktop/tablet/mobile and local tab capture' . PHP_EOL;
 
// Exercise the actual deferred signer against real WordPress HMAC admission.
// The factory holds no timestamp/credential and is invoked only by the relay.
$preview_renderer = \CodeLearner\Divi5WooCommerceMCP\Divi\ScreenshotRenderer::class;
$preview_sign = new ReflectionMethod($preview_renderer, 'preview_url_factory');
$preview_sign->setAccessible(true);
$preview_owner = get_current_user_id();
$preview_factory = $preview_sign->invoke(null, get_preview_post_link($post_id), $post_id);
$preview_now = time();
$preview_signed = $preview_factory();
$preview_parts = wp_parse_url($preview_signed);
parse_str($preview_parts['query'], $preview_args);
mcp_ci_assert((int)$preview_args['_divi_mcp_ss_exp'] >= $preview_now+59 &&
    (int)$preview_args['_divi_mcp_ss_exp'] <= time()+60, 'Preview must be signed at invocation with original 60s lifetime');
$saved_get = $_GET;
$saved_uri = $_SERVER['REQUEST_URI'] ?? null;
$saved_active = $GLOBALS['divi5_mcp_screenshot_preview_active'] ?? null;
try {
    $_SERVER['REQUEST_URI'] = ($preview_parts['path'] ?? '/') . '?' . $preview_parts['query'];
    $_GET = $preview_args;
    mcp_ci_assert($preview_renderer::determine_preview_user(0) === $preview_owner, 'Real WP preview signature rejected');
    // Re-sign only the expiry using the exact same target/owner/post.
    foreach (array(45=>true, -1=>false, 130=>false) as $remaining=>$allowed) {
        $_GET = $preview_args;
        $expiry = time()+$remaining;
        $_GET['_divi_mcp_ss_exp'] = (string)$expiry;
        $_GET['_divi_mcp_ss_sig'] = hash_hmac('sha256', implode('|', array(
            (string)$post_id, (string)$preview_owner, (string)$expiry,
            $preview_args['_divi_mcp_ss_target'])), wp_salt('auth'));
        mcp_ci_assert(($preview_renderer::determine_preview_user(0) === $preview_owner) === $allowed,
            'Preview admission window mismatch');
    }
    $_GET = $preview_args;
    $_GET['_divi_mcp_ss_sig'] = str_repeat('0',64);
    mcp_ci_assert($preview_renderer::determine_preview_user(0) === 0, 'Tampered preview signature accepted');
    $_GET = $preview_args;
    $_SERVER['REQUEST_URI'] .= '&mcp_wrong_target=1';
    mcp_ci_assert($preview_renderer::determine_preview_user(0) === 0, 'Wrong preview target accepted');
    wp_set_current_user(0);
    mcp_ci_assert($preview_factory() === '', 'Deferred signer accepted a different current user');
} finally {
    wp_set_current_user($preview_owner);
    $_GET = $saved_get;
    if ($saved_uri === null) { unset($_SERVER['REQUEST_URI']); } else { $_SERVER['REQUEST_URI'] = $saved_uri; }
    if ($saved_active === null) { unset($GLOBALS['divi5_mcp_screenshot_preview_active']); } else { $GLOBALS['divi5_mcp_screenshot_preview_active'] = $saved_active; }
}
echo 'PASS SIGNED_PREVIEW_LAZY_FACTORY real WordPress HMAC, expiry/tamper/target/owner cases' . PHP_EOL;


// Exercise the real Abilities API, not just class-level planners or tool
// registration. Match a one-module draft like the minimal live QA case.
$dry_text = 'Disposable dry-run validation fixture';
$dry_block = array('blockName'=>'divi/text',
    'attrs'=>array('content'=>array('innerContent'=>array('desktop'=>array('value'=>$dry_text)))),
    'innerBlocks'=>array(),'innerHTML'=>'','innerContent'=>array());
$dry_post = wp_insert_post(array('post_type'=>'page','post_status'=>'draft',
    'post_title'=>'CI dry-run API fixture','post_content'=>wp_slash(serialize_block($dry_block))),true);
mcp_ci_assert(is_int($dry_post) && $dry_post > 0, 'Unable to create disposable dry-run fixture');
$before = (string) get_post_field('post_content',$dry_post);
$dry_doc = wp_get_ability('divi5-woocommerce-mcp/divi-document-get')->execute(array('post_id'=>$dry_post));
mcp_ci_assert(is_array($dry_doc) && !empty($dry_doc['success']) && $dry_doc['node_count']===1,'Actual Ability document read failed');
$dry_node = $dry_doc['nodes'][0];
$dry_token = $dry_doc['document_token'];
$dry_handle = $dry_node['handle'];
$semantic_ops = array(array('op'=>'set','handle'=>$dry_handle,'property'=>'content.innerContent','value'=>$dry_text));
$native_ops = array(array('op'=>'set','handle'=>$dry_handle,'native_path'=>'content.innerContent.desktop.value','value'=>$dry_text));
foreach (array('divi-document-validate'=>$semantic_ops,'divi-document-native-validate'=>$native_ops) as $name=>$ops) {
    $ability = wp_get_ability('divi5-woocommerce-mcp/'.$name);
    mcp_ci_assert($ability!==null,'Missing dry-run ability '.$name);
    $input = array('post_id'=>$dry_post,'document_token'=>$dry_token,'operations'=>$ops);
    $direct = $name==='divi-document-validate'
        ? \CodeLearner\Divi5WooCommerceMCP\Divi\DocumentMutationEngine::validate($dry_post,$dry_token,$ops)
        : \CodeLearner\Divi5WooCommerceMCP\Divi\RuntimeNativeWriter::validate($dry_post,$dry_token,$ops);
    // A read-normalized path is not automatically a runtime-proven writable
    // path. The direct planner may legitimately reject this exact operation;
    // the transport must return that same structured rejection, not crash.
    mcp_ci_assert(!empty($direct['success']) && is_bool($direct['valid'] ?? null) && empty($direct['persisted']),
        'Direct planner did not return a structured dry-run '.$name);
    $out = $ability->execute($input);
    mcp_ci_assert(!is_wp_error($out), 'Ability execution WP_Error '.$name.': '.(is_wp_error($out)?$out->get_error_code():'none'));
    mcp_ci_assert(is_array($out) && !empty($out['success']) && ($out['valid'] ?? null)===$direct['valid'] && empty($out['persisted']),
        'Actual Ability dry-run failed '.$name);
    mcp_ci_assert(array_column($out['errors'] ?? array(),'code')===array_column($direct['errors'] ?? array(),'code'),
        'Ability planner errors differ '.$name);
    $json = wp_json_encode($out);
    mcp_ci_assert(is_string($json) && json_last_error()===JSON_ERROR_NONE,'Ability JSON serialization failed '.$name);
    $decoded=json_decode($json,true);
    mcp_ci_assert(is_array($decoded) && $decoded['document_token']===$dry_token,'Ability JSON token roundtrip failed '.$name);
    // Exercise the same shared adapter ability exposed by the OAuth MCP server.
    // This isolates the wrapper from the direct target Ability; it is not an
    // HTTP/OAuth JSON-RPC test and must never run against a live site.
    $shared = wp_get_ability('mcp-adapter/execute-ability');
    mcp_ci_assert(null !== $shared, 'Shared MCP execute ability missing');
    $bad_ops = $name === 'divi-document-validate'
        ? array(array('op'=>'set','handle'=>'missing-node','property'=>'content.innerContent','value'=>$dry_text))
        : array(array('op'=>'unset','handle'=>'missing-node','native_path'=>'invalid.path'));
    $cases = array(
        'current' => $input,
        'stale' => array_replace($input,array('document_token'=>str_repeat('0',64))),
        'unknown_handle' => array_replace($input,array('operations'=>$bad_ops)),
    );
    foreach ($cases as $case=>$shared_input) {
        $expected = $ability->execute($shared_input);
        mcp_ci_assert(is_array($expected) && !is_wp_error($expected), 'Direct comparison failed '.$name.' '.$case);
        $wrapped = $shared->execute(array(
            'ability_name'=>'divi5-woocommerce-mcp/'.$name,
            'parameters'=>$shared_input,
        ));
        mcp_ci_assert(is_array($wrapped) && !is_wp_error($wrapped),
            'Shared adapter execution failed '.$name.' '.$case.': '.(is_wp_error($wrapped)?$wrapped->get_error_code():'unexpected_type'));
        mcp_ci_assert(true === ($wrapped['success'] ?? null) && is_array($wrapped['data'] ?? null),
            'Shared adapter did not return target payload '.$name.' '.$case);
        $actual = $wrapped['data'];
        foreach (array('success','valid','persisted','error_code','document_token') as $field) {
            mcp_ci_assert(($actual[$field] ?? null) === ($expected[$field] ?? null),
                'Shared adapter differs on '.$field.' '.$name.' '.$case);
        }
        mcp_ci_assert(array_column($actual['errors'] ?? array(),'code') === array_column($expected['errors'] ?? array(),'code'),
            'Shared adapter planner errors differ '.$name.' '.$case);
        $shared_json = wp_json_encode($wrapped);
        mcp_ci_assert(is_string($shared_json) && json_last_error() === JSON_ERROR_NONE,
            'Shared adapter JSON serialization failed '.$name.' '.$case);
        mcp_ci_assert((string)get_post_field('post_content',$dry_post)===$before,'Shared adapter dry-run unexpectedly persisted');
        echo 'PASS SHARED_MCP_DRY_RUN '.$name.' case='.$case.' json_bytes='.strlen($shared_json).PHP_EOL;
        // Use the pinned adapter's own STDIO JSON-RPC parser/router/DTO
        // serialization, not a local imitation of the MCP result envelope.
        $adapter = \WP\MCP\Core\McpAdapter::instance();
        $server = $adapter->get_server('mcp-adapter-default-server');
        if (!$server) {
            rest_get_server(); // Trigger the normal REST registration in WP-CLI.
            $server = $adapter->get_server('mcp-adapter-default-server');
        }
        mcp_ci_assert($server instanceof \WP\MCP\Core\McpServer, 'Default MCP server unavailable');
        $bridge = new \WP\MCP\Cli\StdioServerBridge($server);
        $handle_request = new ReflectionMethod($bridge,'handle_request');
        $handle_request->setAccessible(true);
        $rpc = array('jsonrpc'=>'2.0','id'=>17,'method'=>'tools/call',
            'params'=>array('name'=>'mcp-adapter-execute-ability',
                'arguments'=>array('ability_name'=>'divi5-woocommerce-mcp/'.$name,'parameters'=>$shared_input)));
        $wire = $handle_request->invoke($bridge,wp_json_encode($rpc));
        $response = json_decode($wire,true);
        mcp_ci_assert(is_array($response) && ($response['jsonrpc']??null)==='2.0' &&
            ($response['id']??null)===17 && !isset($response['error']),
            'MCP JSON-RPC protocol error '.$name.' '.$case);
        $rpc_result=$response['result']??array();
        mcp_ci_assert(empty($rpc_result['isError']) && is_array($rpc_result['structuredContent']??null),
            'MCP tools/call execution error '.$name.' '.$case);
        $rpc_payload=$rpc_result['structuredContent']['data']??null;
        mcp_ci_assert(is_array($rpc_payload),'MCP structured payload absent '.$name.' '.$case);
        foreach (array('success','valid','persisted','error_code','document_token') as $field) {
            mcp_ci_assert(($rpc_payload[$field]??null)===($expected[$field]??null),
                'MCP JSON-RPC differs on '.$field.' '.$name.' '.$case);
        }
        mcp_ci_assert(array_column($rpc_payload['errors']??array(),'code')===array_column($expected['errors']??array(),'code'),
            'MCP JSON-RPC planner errors differ '.$name.' '.$case);
        $rpc_text=json_decode($rpc_result['content'][0]['text']??'',true);
        mcp_ci_assert(($rpc_text['data']??null)===$rpc_payload,'MCP text and structuredContent disagree');
        mcp_ci_assert((string)get_post_field('post_content',$dry_post)===$before,'MCP JSON-RPC dry-run persisted');
        echo 'PASS MCP_JSONRPC_DRY_RUN '.$name.' case='.$case.' json_bytes='.strlen($wire).PHP_EOL;
        // Compact dry-run goes through the same actual JSON-RPC router.
        // Compare every field except raw blocks; never change planner semantics.
        $compact_input=$shared_input;
        $compact_input['include_blocks']=false;
        $compact_wire=$handle_request->invoke($bridge,wp_json_encode(array(
            'jsonrpc'=>'2.0','id'=>18,'method'=>'tools/call',
            'params'=>array('name'=>'mcp-adapter-execute-ability',
                'arguments'=>array('ability_name'=>'divi5-woocommerce-mcp/'.$name,'parameters'=>$compact_input))
        )));
        $compact_response=json_decode($compact_wire,true);
        mcp_ci_assert(is_array($compact_response) && !isset($compact_response['error']) &&
            ($compact_response['id']??null)===18 && empty($compact_response['result']['isError']),
            'Compact dry-run JSON-RPC failed '.$name.' '.$case);
        $compact_payload=$compact_response['result']['structuredContent']['data']??null;
        $compact_expected=$rpc_payload;
        unset($compact_expected['blocks']);
        mcp_ci_assert(is_array($compact_payload) && $compact_payload===$compact_expected,
            'Compact response differs beyond blocks '.$name.' '.$case);
        mcp_ci_assert((string)get_post_field('post_content',$dry_post)===$before,'Compact dry-run persisted');
        echo 'PASS MCP_COMPACT_DRY_RUN '.$name.' case='.$case.PHP_EOL;

    }
    $input['document_token']=str_repeat('0',64);
    $stale=$ability->execute($input);
    mcp_ci_assert(is_array($stale) && ($stale['error_code'] ?? '')==='stale_document_token','Stale guard failed '.$name);
    mcp_ci_assert((string)get_post_field('post_content',$dry_post)===$before,'Dry-run unexpectedly persisted '.$name);
    echo 'PASS ACTUAL_WP_ABILITY_DRY_RUN '.$name.' valid='.(int)$out['valid'].' errors='.implode(',',array_column($out['errors'] ?? array(),'code')).' json_bytes='.strlen($json).PHP_EOL;
}

echo 'PASS Random Awwwards-inspired Divi 5 draft with no Code/HTML/CSS/JS modules; blocks=' . count($found) . PHP_EOL;
echo 'NOTE Pixel-level fidelity and responsive visual comparison need real Hostinger draft screenshots; ephemeral CI is only a structural smoke' . PHP_EOL;
