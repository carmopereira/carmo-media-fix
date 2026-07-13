<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * `wp carmo-media-fix delete-orphans` — deletes image files under
 * wp-content/uploads that aren't referenced by any attachment.
 */
class Carmo_Media_Fix_CLI_Command
{
    /**
     * Lists (dry run) or deletes orphaned image files in wp-content/uploads.
     *
     * Without --yes this only lists what would be deleted; nothing is ever
     * removed unless --yes is passed explicitly. Make sure you have a full
     * backup (database + wp-content/uploads) before using --yes: deleted
     * files cannot be recovered.
     *
     * ## OPTIONS
     *
     * [--yes]
     * : Actually delete the files instead of just listing them.
     *
     * ## EXAMPLES
     *
     *     # Dry run: see what would be deleted and how much space it frees
     *     wp carmo-media-fix delete-orphans
     *
     *     # Delete them for real (backup first!)
     *     wp carmo-media-fix delete-orphans --yes
     *
     * @when after_wp_load
     *
     * @param string[] $args
     * @param array<string, mixed> $assoc_args
     */
    public function delete_orphans(array $args, array $assoc_args): void
    {
        $confirmed = !empty($assoc_args['yes']);
        $base_dir = Carmo_Media_Fix_Orphan_Scanner::get_uploads_basedir();

        $count = 0;
        $bytes = 0;

        foreach (Carmo_Media_Fix_Orphan_Scanner::iterate_orphans() as $orphan) {
            $count++;
            $bytes += $orphan['size'];

            if (!$confirmed) {
                WP_CLI::log($orphan['path'] . ' (' . size_format($orphan['size'], 2) . ')');
                continue;
            }

            $file_path = $base_dir . '/' . $orphan['path'];
            wp_delete_file($file_path);

            if (!file_exists($file_path)) {
                WP_CLI::log('Deleted: ' . $orphan['path']);
            } else {
                WP_CLI::warning('Could not delete: ' . $orphan['path']);
            }
        }

        if ($count === 0) {
            WP_CLI::success('No orphaned files found.');

            return;
        }

        if (!$confirmed) {
            WP_CLI::log('');
            WP_CLI::warning(sprintf(
                '%d orphaned file(s) found, totaling %s. Nothing was deleted (dry run) — run again with --yes to delete them.',
                $count,
                size_format($bytes, 2)
            ));

            return;
        }

        WP_CLI::success(sprintf(
            '%d orphaned file(s) deleted, freeing %s.',
            $count,
            size_format($bytes, 2)
        ));
    }
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('carmo-media-fix delete-orphans', [Carmo_Media_Fix_CLI_Command::class, 'delete_orphans']);
}
