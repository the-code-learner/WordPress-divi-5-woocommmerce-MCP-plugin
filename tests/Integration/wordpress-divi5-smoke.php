<?php
/**
 * WP-CLI integration smoke test for disposable GitHub Actions WordPress only.
 * Product policy: delegate native WordPress user permissions, optionally reduced
 * per user in MCP; no per-client OAuth privilege profiles or mandatory second
 * administrator approval for every mutation. Test the real abilities, not a
 * supplemental client authorization or one-time confirmation layer.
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
    'divi5-woocommerce-mcp/divi-runtime-describe',
    'divi5-woocommerce-mcp/divi-document-get',
    'divi5-woocommerce-mcp/divi-document-validate',
    'divi5-woocommerce-mcp/divi-document-mutate',
) as $ability) {
    mcp_ci_assert(null !== wp_get_ability($ability), 'Missing WordPress ability: ' . $ability);
}
$status = \CodeLearner\Divi5WooCommerceMCP\WordPress\Abilities::get_status();
mcp_ci_assert($status['site_url'] === home_url('/'), 'MCP status is not bound to the current WordPress homepage');
mcp_ci_assert($status['site_host'] === (string) wp_parse_url(home_url('/'), PHP_URL_HOST), 'MCP connected domain mismatch');
mcp_ci_assert($status['wordpress_url'] === site_url('/'), 'MCP WordPress URL mismatch');
mcp_ci_assert($status['mcp_endpoint'] === rest_url('mcp/mcp-oauth-server'), 'MCP OAuth endpoint mismatch');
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

$post_id = wp_insert_post(array(
    'post_type' => 'page',
    'post_status' => 'draft',
    'post_title' => 'Ephemeral MCP native authoring acceptance',
), true);
mcp_ci_assert(is_int($post_id) && $post_id > 0, 'Unable to create disposable draft fixture');

$layout = array(array(
    'type' => 'section',
    'label' => 'CI Section',
    'children' => array(array(
        'type' => 'row',
        'children' => array(array(
            'type' => 'column',
            'children' => array(
                array('type' => 'text', 'label' => 'CI Text', 'content' => '<h2>Divi CI Native Test</h2>'),
                array('type' => 'image', 'label' => 'CI Image', 'attributes' => array('alt' => 'CI image')),
                array('type' => 'button', 'label' => 'CI Button', 'content' => 'Read more', 'attributes' => array('button_url' => 'https://example.org/')),
            ),
        )),
    )),
));
$result = LayoutManager::save_semantic_layout($post_id, $layout);
mcp_ci_assert(!empty($result['success']), 'Divi native layout save failed: ' . wp_json_encode($result));
mcp_ci_assert('draft' === get_post_status($post_id), 'Draft fixture was published unexpectedly');
mcp_ci_assert('on' === get_post_meta($post_id, '_et_pb_use_builder', true), 'Divi builder meta not enabled');

$content = (string) get_post_field('post_content', $post_id);
$found = array();
$walk = static function (array $nodes) use (&$walk, &$found): void {
    foreach ($nodes as $node) {
        if (!empty($node['blockName'])) {
            $found[] = $node['blockName'];
        }
        if (!empty($node['innerBlocks'])) {
            $walk($node['innerBlocks']);
        }
    }
};
$walk(parse_blocks($content));
foreach (array('divi/section', 'divi/row', 'divi/column', 'divi/text', 'divi/button', 'divi/image') as $name) {
    mcp_ci_assert(in_array($name, $found, true), 'Native layout missing: ' . $name);
}
mcp_ci_assert(!in_array('divi/code', $found, true), 'Native test must not use a Code module');

$document = DocumentModel::get($post_id, true);
mcp_ci_assert(!empty($document['success']) && !empty($document['document_token']), 'Document round-trip read failed');
mcp_ci_assert(($document['node_count'] ?? 0) >= 6, 'Native AST is incomplete');

echo 'PASS Native Divi block layout persisted and read back; blocks=' . count($found) . PHP_EOL;
echo 'NOTE Browser Visual Builder editing and screenshot rendering require separate Playwright E2E tests' . PHP_EOL;
