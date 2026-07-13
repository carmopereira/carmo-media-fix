<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings > Media Crops page: lists every registered image size grouped by
 * origin, with a checkbox to disable each one.
 */
class Carmo_Media_Fix_Admin_Page
{
    private const PAGE_SLUG = 'carmo-media-fix';
    private const NONCE_ACTION = 'carmo_media_fix_save_crops';
    private const NONCE_NAME = 'carmo_media_fix_nonce';
    private const REFRESH_NONCE_ACTION = 'carmo_media_fix_refresh_size';
    private const REFRESH_NONCE_NAME = 'carmo_media_fix_refresh_size_nonce';
    private const ORPHAN_NONCE_ACTION = 'carmo_media_fix_scan_orphans';
    private const ORPHAN_NONCE_NAME = 'carmo_media_fix_scan_orphans_nonce';

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'register_page']);
        add_action('admin_init', [self::class, 'maybe_save']);
        add_action('admin_init', [self::class, 'maybe_refresh_size']);
        add_action('admin_init', [self::class, 'maybe_scan_orphans']);
    }

    public static function register_page(): void
    {
        add_options_page(
            __('Media Crops', 'carmo-media-fix'),
            __('Media Crops', 'carmo-media-fix'),
            'manage_options',
            self::PAGE_SLUG,
            [self::class, 'render_page']
        );
    }

    public static function maybe_save(): void
    {
        if (!isset($_POST[self::NONCE_NAME]) || !current_user_can('manage_options')) {
            return;
        }

        check_admin_referer(self::NONCE_ACTION, self::NONCE_NAME);

        $disabled = isset($_POST['carmo_media_fix_disabled'])
            ? array_map('sanitize_key', (array) wp_unslash($_POST['carmo_media_fix_disabled']))
            : [];

        update_option(CARMO_MEDIA_FIX_OPTION, array_values(array_unique($disabled)));

        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-success is-dismissible"><p>' .
                esc_html__('Settings saved.', 'carmo-media-fix') .
                '</p></div>';
        });
    }

    public static function maybe_refresh_size(): void
    {
        if (!isset($_POST[self::REFRESH_NONCE_NAME]) || !current_user_can('manage_options')) {
            return;
        }

        check_admin_referer(self::REFRESH_NONCE_ACTION, self::REFRESH_NONCE_NAME);

        Carmo_Media_Fix_Media_Stats::refresh();

        // Redirect so reloading the page never resubmits the form.
        wp_safe_redirect(admin_url('options-general.php?page=' . self::PAGE_SLUG));
        exit;
    }

    public static function maybe_scan_orphans(): void
    {
        if (!isset($_POST[self::ORPHAN_NONCE_NAME]) || !current_user_can('manage_options')) {
            return;
        }

        check_admin_referer(self::ORPHAN_NONCE_ACTION, self::ORPHAN_NONCE_NAME);

        Carmo_Media_Fix_Orphan_Scanner::scan();

        // Redirect so reloading the page never resubmits the form.
        wp_safe_redirect(admin_url('options-general.php?page=' . self::PAGE_SLUG));
        exit;
    }

    public static function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $groups = Carmo_Media_Fix_Crop_Registry::get_grouped_sizes();
        $disabled = Carmo_Media_Fix_Crop_Registry::get_disabled_sizes();
        $stats = Carmo_Media_Fix_Media_Stats::get_cached_size() ?? Carmo_Media_Fix_Media_Stats::refresh();
        $orphans = Carmo_Media_Fix_Orphan_Scanner::get_cached();

        $labels = [
            'system' => __('System', 'carmo-media-fix'),
            'theme' => __('Theme', 'carmo-media-fix'),
            'plugin' => __('Plugins', 'carmo-media-fix'),
        ];

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Media Crops', 'carmo-media-fix'); ?></h1>
            <p>
                <?php esc_html_e('Disable the image sizes (crops) you don\'t want generated whenever a new file is uploaded to the media library.', 'carmo-media-fix'); ?>
            </p>
            <form method="post">
                <?php wp_nonce_field(self::NONCE_ACTION, self::NONCE_NAME); ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th style="width:90px;"><?php esc_html_e('Disable', 'carmo-media-fix'); ?></th>
                            <th><?php esc_html_e('Name', 'carmo-media-fix'); ?></th>
                            <th><?php esc_html_e('Width', 'carmo-media-fix'); ?></th>
                            <th><?php esc_html_e('Height', 'carmo-media-fix'); ?></th>
                            <th><?php esc_html_e('Crop', 'carmo-media-fix'); ?></th>
                        </tr>
                    </thead>
                    <?php foreach ($groups as $key => $sizes) : ?>
                        <tbody>
                            <tr>
                                <th colspan="5" style="background:#f0f0f1;">
                                    <?php echo esc_html($labels[$key]); ?>
                                </th>
                            </tr>
                            <?php if (empty($sizes)) : ?>
                                <tr>
                                    <td colspan="5">
                                        <em><?php esc_html_e('No sizes registered.', 'carmo-media-fix'); ?></em>
                                    </td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($sizes as $name => $size) : ?>
                                    <tr>
                                        <td>
                                            <input
                                                type="checkbox"
                                                name="carmo_media_fix_disabled[]"
                                                value="<?php echo esc_attr($name); ?>"
                                                <?php checked(in_array($name, $disabled, true)); ?>
                                            />
                                        </td>
                                        <td><code><?php echo esc_html($name); ?></code></td>
                                        <td><?php echo esc_html((string) $size['width']); ?></td>
                                        <td><?php echo esc_html((string) $size['height']); ?></td>
                                        <td>
                                            <?php echo $size['crop']
                                                ? esc_html__('Yes', 'carmo-media-fix')
                                                : esc_html__('No', 'carmo-media-fix'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    <?php endforeach; ?>
                </table>
                <?php submit_button(__('Save changes', 'carmo-media-fix')); ?>
            </form>

            <hr />

            <h2><?php esc_html_e('Media disk usage', 'carmo-media-fix'); ?></h2>
            <p>
                <?php
                printf(
                    /* translators: %s: human readable size, e.g. "1.24 GB" */
                    esc_html__('Total size of the uploads folder (all sizes included): %s', 'carmo-media-fix'),
                    '<strong>' . esc_html(size_format($stats['bytes'], 2)) . '</strong>'
                );
                ?>
                <br />
                <small>
                    <?php
                    printf(
                        /* translators: %s: date and time */
                        esc_html__('Calculated on %s. The value is cached for 24h.', 'carmo-media-fix'),
                        esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $stats['calculated_at']))
                    );
                    ?>
                </small>
            </p>
            <form method="post">
                <?php wp_nonce_field(self::REFRESH_NONCE_ACTION, self::REFRESH_NONCE_NAME); ?>
                <?php submit_button(__('Recalculate now', 'carmo-media-fix'), 'secondary', 'submit', false); ?>
            </form>

            <hr />

            <h2><?php esc_html_e('Delete and regenerate all images (WP-CLI)', 'carmo-media-fix'); ?></h2>
            <p>
                <?php esc_html_e('Disabling a crop here only prevents it from being generated on future uploads — it does not delete files that already exist. To clean everything up and regenerate only the sizes that are still active, run this on the server (via SSH, from the WordPress root):', 'carmo-media-fix'); ?>
            </p>
            <div style="background:#fcf0f1;border-left:4px solid #d63638;padding:12px 16px;max-width:800px;margin-bottom:16px;">
                <strong style="color:#d63638;">
                    <?php esc_html_e('Warning:', 'carmo-media-fix'); ?>
                </strong>
                <?php esc_html_e('always take a full backup (database + files, including wp-content/uploads) before running these commands. "wp media regenerate" deletes the existing image files before recreating them, and that action cannot be undone.', 'carmo-media-fix'); ?>
            </div>
            <pre style="background:#1e1e1e;color:#d4d4d4;padding:16px;overflow:auto;max-width:800px;"><code># 1. Regenerate ALL sizes for ALL images
#    (deletes each size's old file first, then creates the new one)
wp media regenerate --yes

# 2. Regenerate only some sizes (e.g. after disabling "large" and "1536x1536")
wp media regenerate --yes --image_size=thumbnail,medium,medium_large

# 3. Regenerate only what's missing, without touching what already exists
wp media regenerate --yes --only-missing

# 4. Confirm the names/dimensions of every registered size
wp media image-size list

# 5. Regenerate only a specific folder (e.g. uploads/2024/06)
#    "wp media regenerate" has no folder flag, but it accepts a list of IDs,
#    so filter first with "wp post list" and pipe the IDs through xargs
wp post list --post_type=attachment --year=2024 --monthnum=6 --field=ID | xargs wp media regenerate --yes

#    Alternative if the folder isn't year/month (filters by the actual file path)
wp post list --post_type=attachment --meta_key=_wp_attached_file --meta_compare=LIKE --meta_value='2024/06/%' --field=ID | xargs wp media regenerate --yes</code></pre>
            <p>
                <em>
                    <?php esc_html_e('"wp media regenerate" already removes each size\'s old file before generating the new one, so there\'s no need to delete anything by hand first. Requires WP-CLI installed on the server.', 'carmo-media-fix'); ?>
                </em>
            </p>

            <hr />

            <h2><?php esc_html_e('Orphaned files', 'carmo-media-fix'); ?></h2>
            <p>
                <?php esc_html_e('Scans wp-content/uploads for image files that don\'t belong to any media library attachment (neither as the original nor as one of its generated sizes). This is informational only — nothing is deleted from this page.', 'carmo-media-fix'); ?>
            </p>
            <p>
                <?php esc_html_e('To delete these files, use the WP-CLI command (always back up before using --yes):', 'carmo-media-fix'); ?>
            </p>
            <pre style="background:#1e1e1e;color:#d4d4d4;padding:16px;overflow:auto;max-width:800px;"><code># Dry run: just lists what would be deleted and how much space it would free
wp carmo-media-fix delete-orphans

# Actually delete the orphaned files (back up first!)
wp carmo-media-fix delete-orphans --yes</code></pre>

            <?php if ($orphans === null) : ?>
                <p><em><?php esc_html_e('No scan has been run yet.', 'carmo-media-fix'); ?></em></p>
            <?php else : ?>
                <p>
                    <?php
                    printf(
                        /* translators: 1: number of orphaned files, 2: human readable total size, 3: date and time */
                        esc_html__('%1$d orphaned file(s) found, totaling %2$s. Last scan: %3$s.', 'carmo-media-fix'),
                        (int) $orphans['total_count'],
                        esc_html(size_format($orphans['total_bytes'], 2)),
                        esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $orphans['scanned_at']))
                    );
                    ?>
                </p>

                <?php if (!empty($orphans['files'])) : ?>
                    <p>
                        <em>
                            <?php esc_html_e('These files may be images you placed manually in the uploads folder without going through the media library — always double-check before deleting any of them.', 'carmo-media-fix'); ?>
                        </em>
                    </p>
                    <table class="widefat striped" style="max-width:800px;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Path (relative to uploads/)', 'carmo-media-fix'); ?></th>
                                <th style="width:120px;"><?php esc_html_e('Size', 'carmo-media-fix'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orphans['files'] as $orphan) : ?>
                                <tr>
                                    <td><code><?php echo esc_html($orphan['path']); ?></code></td>
                                    <td><?php echo esc_html(size_format($orphan['size'], 2)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (!empty($orphans['truncated'])) : ?>
                        <p>
                            <em>
                                <?php
                                printf(
                                    /* translators: %d: number of files shown */
                                    esc_html__('Showing only the first %d files; the actual total found is higher.', 'carmo-media-fix'),
                                    count($orphans['files'])
                                );
                                ?>
                            </em>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>

            <form method="post" style="margin-top:12px;">
                <?php wp_nonce_field(self::ORPHAN_NONCE_ACTION, self::ORPHAN_NONCE_NAME); ?>
                <?php submit_button(__('Scan for orphaned files', 'carmo-media-fix'), 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }
}
