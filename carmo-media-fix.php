<?php
/**
 * Plugin Name: Carmo Media Fix
 * Plugin URI: https://github.com/carmopereira/carmo-media-fix
 * Description: Lists every registered image size (system, theme and plugins) and lets you disable the ones you don't need generated on upload.
 * Author: carmopereira
 * Author URI: https://profiles.wordpress.org/carmopereira/
 * Version:           1.0.8
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: carmo-media-fix
 * Domain Path: /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('CARMO_MEDIA_FIX_OPTION', 'carmo_media_fix_disabled_crops');

require_once __DIR__ . '/includes/class-crop-registry.php';
require_once __DIR__ . '/includes/class-media-stats.php';
require_once __DIR__ . '/includes/class-orphan-scanner.php';
require_once __DIR__ . '/includes/class-admin-page.php';
require_once __DIR__ . '/includes/class-cli-command.php';

Carmo_Media_Fix_Crop_Registry::init();
Carmo_Media_Fix_Admin_Page::init();
