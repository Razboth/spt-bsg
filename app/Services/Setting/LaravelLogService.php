<?php

namespace App\Services\Setting;

use Illuminate\Support\Collection;

/**
 * Membaca file log Laravel (storage/logs/*.log) untuk ditampilkan di menu Log Error.
 */
class LaravelLogService
{
    /** Hanya bagian akhir file yang dibaca, supaya file log besar tidak menghabiskan memori. */
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_DETAIL_BYTES = 256 * 1024;

    private const HEADER = '/^\[(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})[^\]]*\] ([\w-]+)\.(\w+): ?(.*)/s';

    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= storage_path('logs');
    }

    /**
     * Nama file log, yang terakhir diubah paling atas.
     */
    public function files(): array
    {
        return collect(glob($this->directory . '/*.log') ?: [])
            ->sortByDesc(fn ($path) => filemtime($path))
            ->map(fn ($path) => basename($path))
            ->values()
            ->all();
    }

    /**
     * Daftar entri log, terbaru paling atas. `offset` = posisi byte entri di dalam file.
     */
    public function entries(string $file, int $maxBytes = self::MAX_BYTES): Collection
    {
        $handle = $this->open($file);
        if (!$handle) {
            return collect();
        }

        $start = max(0, fstat($handle)['size'] - $maxBytes);
        fseek($handle, $start);
        if ($start > 0) {
            fgets($handle); // baris pertama kemungkinan terpotong
        }

        $entries = [];
        $current = null;
        while (true) {
            $offset = ftell($handle);
            $line = fgets($handle);
            if ($line === false) {
                break;
            }

            if ($header = $this->parseHeader($line)) {
                if ($current) {
                    $entries[] = $current;
                }
                $current = $header + ['offset' => $offset, 'body' => $header['message']];
            } elseif ($current) {
                $current['body'] .= $this->clean($line);
            }
        }
        if ($current) {
            $entries[] = $current;
        }
        fclose($handle);

        return collect($entries)->reverse()->values();
    }

    /**
     * Satu entri lengkap beserta stack trace, atau null jika tidak ada.
     */
    public function find(string $file, int $offset): ?array
    {
        $handle = $this->open($file);
        if (!$handle) {
            return null;
        }

        fseek($handle, $offset);
        $line = fgets($handle);
        $entry = $line === false ? null : $this->parseHeader($line);
        if ($entry) {
            $entry['body'] = $entry['message'];
            while (strlen($entry['body']) < self::MAX_DETAIL_BYTES) {
                $line = fgets($handle);
                if ($line === false || $this->parseHeader($line)) {
                    break;
                }
                $entry['body'] .= $this->clean($line);
            }
        }
        fclose($handle);

        return $entry;
    }

    /**
     * Hanya file yang ada di daftar files() yang boleh dibuka (mencegah path traversal).
     *
     * @return resource|null
     */
    private function open(string $file)
    {
        if (!in_array($file, $this->files(), true)) {
            return null;
        }

        return fopen($this->directory . '/' . $file, 'r') ?: null;
    }

    private function parseHeader(string $line): ?array
    {
        if (!preg_match(self::HEADER, $line, $match)) {
            return null;
        }

        return [
            'datetime' => $match[1] . ' ' . $match[2],
            'env' => $match[3],
            'level' => strtolower($match[4]),
            'message' => $this->clean($match[5]),
        ];
    }

    /** Buang byte non UTF-8 agar respons JSON tidak gagal. */
    private function clean(string $value): string
    {
        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }
}
