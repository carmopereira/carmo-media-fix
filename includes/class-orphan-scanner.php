<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds image files under wp-content/uploads that aren't referenced by any
 * attachment (neither as the original nor as one of its generated subsizes).
 * Read-only: it only reports paths, it never deletes anything.
 */
class Carmo_Media_Fix_Orphan_Scanner
{
    private const TRANSIENT_KEY = 'carmo_media_fix_orphans';
    private const CACHE_TTL = DAY_IN_SECONDS;
    private const DISPLAY_LIMIT = 500;

    /**
     * @return array{files: array<int, array{path:string, size:int}>, total_count:int, total_bytes:int, truncated:bool, scanned_at:int}|null
     */
    public static function get_cached(): ?array
    {
        $cached = get_transient(self::TRANSIENT_KEY);

        return $cached === false ? null : $cached;
    }

    /**
     * @return array{files: array<int, array{path:string, size:int}>, total_count:int, total_bytes:int, truncated:bool, scanned_at:int}
     */
    public static function scan(): array
    {
        $result = [
            'files' => [],
            'total_count' => 0,
            'total_bytes' => 0,
            'truncated' => false,
            'scanned_at' => time(),
        ];

        foreach (self::iterate_orphans() as $orphan) {
            $result['total_count']++;
            $result['total_bytes'] += $orphan['size'];

            if (count($result['files']) < self::DISPLAY_LIMIT) {
                $result['files'][] = $orphan;
            } else {
                $result['truncated'] = true;
            }
        }

        set_transient(self::TRANSIENT_KEY, $result, self::CACHE_TTL);

        return $result;
    }

    public static function get_uploads_basedir(): string
    {
        $upload_dir = wp_get_upload_dir();

        return $upload_dir['basedir'] ?? '';
    }

    /**
     * Walks wp-content/uploads and yields every orphaned image file, with no
     * cap on how many are returned — used by the WP-CLI delete command, where
     * the admin-page display limit doesn't apply.
     *
     * @return Generator<array{path:string, size:int}>
     */
    public static function iterate_orphans(): Generator
    {
        $base_dir = self::get_uploads_basedir();

        if ($base_dir === '' || !is_dir($base_dir)) {
            return;
        }

        $known_files = self::get_known_files();
        $image_extensions = wp_get_ext_types()['image'] ?? [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base_dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            if (!in_array(strtolower($file->getExtension()), $image_extensions, true)) {
                continue;
            }

            $relative_path = ltrim(str_replace($base_dir, '', $file->getPathname()), '/\\');

            if (isset($known_files[$relative_path])) {
                continue;
            }

            yield [
                'path' => $relative_path,
                'size' => $file->getSize(),
            ];
        }
    }

    /**
     * Builds the set of file paths (relative to uploads/) that belong to a real
     * attachment: the original file, every registered subsize, and any
     * alternate-mime (e.g. webp/avif) source of those subsizes.
     *
     * @return array<string, true>
     */
    private static function get_known_files(): array
    {
        $known = [];

        $attachment_ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        foreach ($attachment_ids as $attachment_id) {
            $file = get_post_meta($attachment_id, '_wp_attached_file', true);

            if (!$file) {
                continue;
            }

            $known[$file] = true;

            $dir = dirname($file);
            $prefix = $dir === '.' ? '' : $dir . '/';
            $metadata = wp_get_attachment_metadata($attachment_id);

            foreach ($metadata['sizes'] ?? [] as $size) {
                if (!empty($size['file'])) {
                    $known[$prefix . $size['file']] = true;
                }

                foreach ($size['sources'] ?? [] as $source) {
                    if (!empty($source['file'])) {
                        $known[$prefix . $source['file']] = true;
                    }
                }
            }

            if (!empty($metadata['original_image'])) {
                $known[$prefix . $metadata['original_image']] = true;
            }
        }

        return $known;
    }
}
