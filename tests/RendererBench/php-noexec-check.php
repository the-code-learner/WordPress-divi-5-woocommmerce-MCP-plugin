<?php
/**
 * Process-free PHP renderer contract test for disposable CI.
 *
 * Run:
 * php -d disable_functions=exec,shell_exec,proc_open,proc_close,proc_get_status,system,passthru,popen \
 *    tests/RendererBench/php-noexec-check.php [output-directory]
 *
 * @package Divi5WooCommerceMCP
 */

declare(strict_types=1);

require dirname( __DIR__, 2 ) . '/src/Divi/PhpWireframePreview.php';

use CodeLearner\Divi5WooCommerceMCP\Divi\PhpWireframePreview;

$directory = isset( $argv[1] ) ? $argv[1] : sys_get_temp_dir();
if ( ! is_dir( $directory ) || ! is_writable( $directory ) ) {
    fwrite( STDERR, "Output directory missing or not writable.\n" );
    exit( 1 );
}
foreach ( array( 'exec', 'shell_exec', 'proc_open', 'proc_get_status', 'system', 'passthru', 'popen' ) as $fn ) {
    if ( function_exists( $fn ) ) {
        fwrite( STDERR, "Process launcher unexpectedly enabled: {$fn}\n" );
        exit( 1 );
    }
}
$attr = static function ( string $name, string $text ): array {
    $root = 'divi/button' === $name ? 'button' : 'content';
    return array(
        'blockName'   => $name,
        'attrs'       => array(
            $root => array(
                'innerContent' => array(
                    'desktop' => array( 'value' => 'button' === $root ? array( 'text' => $text ) : $text ),
                ),
            ),
        ),
        'innerBlocks' => array(),
    );
};
$fixture = array(
    array(
        'blockName' => 'divi/placeholder',
        'innerBlocks' => array(
            array(
                'blockName'   => 'divi/section',
                'attrs'       => array(
                    'module' => array(
                        'decoration' => array(
                            'background' => array( 'desktop' => array( 'value' => array( 'color' => '#D30000' ) ) ),
                        ),
                    ),
                ),
                'innerBlocks' => array(
                    array(
                        'blockName'   => 'divi/row',
                        'attrs'       => array(
                            'module' => array(
                                'decoration' => array( 'sizing' => array( 'desktop' => array( 'value' => array( 'width' => '90%' ) ) ) ),
                            ),
                        ),
                        'innerBlocks' => array(
                            array(
                                'blockName'   => 'divi/column',
                                'innerBlocks' => array(
                                    $attr( 'divi/text', 'BRANDS THAT KISS.' ),
                                    $attr( 'divi/button', 'GET IN TOUCH' ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
        ),
    ),
);
foreach ( array( 390, 768, 1440 ) as $width ) {
    $preview = PhpWireframePreview::layout_diagram( $fixture, $width, 800, 'No native processes' );
    if ( true !== ( $preview['success'] ?? false )
        || 'approximate_only' !== ( $preview['visual_fidelity'] ?? null )
        || false !== ( $preview['is_browser_screenshot'] ?? true )
        || 0 !== ( $preview['network_requests'] ?? -1 )
        || ! isset( $preview['results'] )
        || "\x89PNG\r\n\x1a\n" !== substr( $preview['results'], 0, 8 )
    ) {
        fwrite( STDERR, "No-exec PHP raster contract failed at {$width} px.\n" );
        exit( 1 );
    }
    $filename = $directory . "/php-process-free-{$width}x800.png";
    if ( false === file_put_contents( $filename, $preview['results'] ) ) {
        fwrite( STDERR, "Unable to write process-free PNG.\n" );
        exit( 1 );
    }
    printf( "%s: PNG %d bytes; explicitly approximate_only and no browser\n", basename( $filename ), strlen( $preview['results'] ) );
}
