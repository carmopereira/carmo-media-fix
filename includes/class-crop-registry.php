<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Discovers registered image sizes, groups them by origin (system/theme/plugin)
 * and skips the ones the admin disabled when WordPress generates subsizes.
 */
class Carmo_Media_Fix_Crop_Registry
{
    // Sizes WP core registers itself: thumbnail/medium/medium_large/large are core
    // options (not add_image_size()), while 1536x1536/2048x2048 are added via
    // add_image_size() from wp-includes/media.php before any theme/plugin code runs,
    // so they must be hardcoded here instead of relying on the theme/plugin heuristic below.
    private const CORE_SIZE_NAMES = ['thumbnail', 'medium', 'medium_large', 'large', '1536x1536', '2048x2048'];

    /** @var array<string, array{width:int,height:int,crop:bool}> */
    private static array $theme_snapshot = [];

    public static function init(): void
    {
        // Themes register their custom sizes by (or during) after_setup_theme, while
        // plugins conventionally do it on init. A late snapshot here — after any
        // theme-hooked after_setup_theme callback has run, but before init fires —
        // lets get_grouped_sizes() tell the two apart later in the request.
        add_action('after_setup_theme', [self::class, 'snapshot_theme_sizes'], PHP_INT_MAX);

        add_filter('intermediate_image_sizes_advanced', [self::class, 'filter_disabled_sizes']);
    }

    public static function snapshot_theme_sizes(): void
    {
        self::$theme_snapshot = self::get_additional_sizes();
    }

    /**
     * @return array{system: array<string,array>, theme: array<string,array>, plugin: array<string,array>}
     */
    public static function get_grouped_sizes(): array
    {
        $groups = [
            'system' => [],
            'theme' => [],
            'plugin' => [],
        ];

        foreach (self::get_core_sizes() as $name => $size) {
            $groups['system'][$name] = $size;
        }

        foreach (self::get_additional_sizes() as $name => $size) {
            if (in_array($name, self::CORE_SIZE_NAMES, true)) {
                $groups['system'][$name] = $size;
                continue;
            }

            $origin = array_key_exists($name, self::$theme_snapshot) ? 'theme' : 'plugin';
            $groups[$origin][$name] = $size;
        }

        return $groups;
    }

    /**
     * @return string[]
     */
    public static function get_disabled_sizes(): array
    {
        return (array) get_option(CARMO_MEDIA_FIX_OPTION, []);
    }

    /**
     * Removes any admin-disabled size right before WordPress generates subsizes
     * for a newly uploaded attachment.
     *
     * @param array<string, mixed> $sizes
     * @return array<string, mixed>
     */
    public static function filter_disabled_sizes(array $sizes): array
    {
        foreach (self::get_disabled_sizes() as $name) {
            unset($sizes[$name]);
        }

        return $sizes;
    }

    /**
     * @return array<string, array{width:int,height:int,crop:bool}>
     */
    private static function get_core_sizes(): array
    {
        $sizes = [];

        foreach (['thumbnail', 'medium', 'medium_large', 'large'] as $name) {
            $sizes[$name] = [
                'width' => (int) get_option("{$name}_size_w"),
                'height' => (int) get_option("{$name}_size_h"),
                'crop' => $name === 'thumbnail' ? (bool) get_option('thumbnail_crop') : false,
            ];
        }

        return array_merge($sizes, self::get_core_big_sizes());
    }

    /**
     * 1536x1536/2048x2048 are registered via add_image_size() like any other size,
     * so their real dimensions live in $_wp_additional_image_sizes; read them from there.
     *
     * @return array<string, array{width:int,height:int,crop:bool}>
     */
    private static function get_core_big_sizes(): array
    {
        $all = self::get_additional_sizes();
        $sizes = [];

        foreach (['1536x1536', '2048x2048'] as $name) {
            if (isset($all[$name])) {
                $sizes[$name] = $all[$name];
            }
        }

        return $sizes;
    }

    /**
     * @return array<string, array{width:int,height:int,crop:bool}>
     */
    private static function get_additional_sizes(): array
    {
        global $_wp_additional_image_sizes;

        $sizes = [];

        foreach ((array) $_wp_additional_image_sizes as $name => $size) {
            $sizes[$name] = [
                'width' => (int) ($size['width'] ?? 0),
                'height' => (int) ($size['height'] ?? 0),
                'crop' => !empty($size['crop']),
            ];
        }

        return $sizes;
    }
}
