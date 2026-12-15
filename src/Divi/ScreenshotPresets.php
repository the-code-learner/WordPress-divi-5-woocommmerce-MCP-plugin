<?php
/**
 * Named PNG screenshot geometries. Custom keeps legacy behavior.
 *
 * @package Divi5WooCommerceMCP
 */
declare(strict_types=1);

namespace CodeLearner\Divi5WooCommerceMCP\Divi;

final class ScreenshotPresets {
    public const FULL_PAGE_LIMIT = 6000;
    public const NAMES = array('custom', 'mobile_screen', 'laptop_screen', 'mobile_full_page', 'laptop_full_page');

    /** Fixed geometry wins over optional custom width/height/full_page fields. */
    public static function resolve(array $input): ?array {
        $preset = $input['preset'] ?? 'custom';
        if (!is_string($preset) || !in_array($preset, self::NAMES, true)) {
            return null;
        }
        $input['preset'] = $preset;
        if ($preset === 'custom') {
            return isset($input['width']) ? $input : null;
        }
        if (($input['format'] ?? 'png') !== 'png') {
            return null;
        }
        $mobile = strpos($preset, 'mobile_') === 0;
        $full = substr($preset, -10) === '_full_page';
        $input['width'] = $mobile ? 390 : 1366;
        $input['height'] = $mobile ? 844 : 768;
        $input['full_page'] = $full;
        $input['capture_path'] = $input['capture_path'] ?? 'auto';
        if (!$full && $input['capture_path'] === 'auto') {
            $input['capture_path'] = 'beginframe';
        }
        return $input;
    }
}
