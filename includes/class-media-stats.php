<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reports how much disk space wp-content/uploads is using (every generated
 * subsize included). Walking the whole uploads folder can be slow on large
 * media libraries, so the result is cached and only recalculated on demand.
 */
class Carmo_Media_Fix_Media_Stats
{
    private const TRANSIENT_KEY = 'carmo_media_fix_uploads_size';
    private const CACHE_TTL = DAY_IN_SECONDS;

    /**
     * @return array{bytes:int, calculated_at:int}|null
     */
    public static function get_cached_size(): ?array
    {
        $cached = get_transient(self::TRANSIENT_KEY);

        return $cached === false ? null : $cached;
    }

    /**
     * @return array{bytes:int, calculated_at:int}
     */
    public static function refresh(): array
    {
        $data = [
            'bytes' => self::calculate_uploads_size(),
            'calculated_at' => time(),
        ];

        set_transient(self::TRANSIENT_KEY, $data, self::CACHE_TTL);

        return $data;
    }

    private static function calculate_uploads_size(): int
    {
        $upload_dir = wp_get_upload_dir();
        $base_dir = $upload_dir['basedir'] ?? '';

        if ($base_dir === '' || !is_dir($base_dir)) {
            return 0;
        }

        $bytes = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base_dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $bytes += $file->getSize();
            }
        }

        return $bytes;
    }
}
