<?php

namespace App\Http\Controllers\PSA;

use App\Http\Controllers\Controller;
use App\Support\Import\PasteImportConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Import lewat copy-paste dari Excel.
 *
 * Browser mengurai teks hasil paste, lalu mengirimnya beberapa baris per request
 * sebagai form biasa (bukan upload file). Tiap baris diumpankan ke Import::model()
 * yang sama dengan jalur upload xlsx, sehingga validasi dan penulisan datanya
 * identik.
 *
 * Tiga aksi, dibedakan lewat field "action":
 *  - start  : membuka log baru (setara event BeforeImport pada jalur xlsx)
 *  - rows   : memproses sekumpulan baris
 *  - finish : menutup log (setara AfterImport) dan mengembalikan tautan log
 */
class PasteImportController extends Controller
{
    /** Batas baris per request, ditegakkan di server. */
    public const MAX_ROWS_PER_REQUEST = 50;

    /** Batas ukuran field payload (karakter), mencegah endpoint dipakai kirim data besar. */
    public const MAX_PAYLOAD_LENGTH = 100000;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function store(Request $request): JsonResponse
    {
        // "menu" diisi dari definisi route (defaults), bukan dari input user.
        $menu = (string)$request->route('menu');
        $config = PasteImportConfig::find($menu);
        abort_if($config === null, 404);

        $action = (string)$request->input('action', 'rows');

        return match ($action) {
            'start' => $this->start($config),
            'finish' => $this->finish($config),
            'rows' => $this->rows($request, $config),
            default => response()->json(['message' => 'Aksi tidak dikenal'], 422),
        };
    }

    private function start(array $config): JsonResponse
    {
        $import = new $config['import']();
        $storage = Storage::disk('log');

        $storage->put($import->logname, '');
        $storage->append($import->logname, now()->format('[Y-m-d H:i:s]') . ' START (paste)');

        return response()->json(['ok' => true]);
    }

    private function finish(array $config): JsonResponse
    {
        $import = new $config['import']();

        Storage::disk('log')->append($import->logname, now()->format('[Y-m-d H:i:s]') . ' FINISH');

        return response()->json([
            'ok' => true,
            'url_log' => asset('storage/log/' . $import->logname),
        ]);
    }

    private function rows(Request $request, array $config): JsonResponse
    {
        $payload = (string)$request->input('payload', '');
        if ($payload === '' || strlen($payload) > self::MAX_PAYLOAD_LENGTH) {
            return response()->json(['message' => 'Payload kosong atau terlalu besar'], 422);
        }

        $rows = json_decode($payload, true);
        if (!is_array($rows) || $rows === [] || !$this->isList($rows)) {
            return response()->json(['message' => 'Format payload tidak valid'], 422);
        }
        if (count($rows) > self::MAX_ROWS_PER_REQUEST) {
            return response()->json([
                'message' => 'Maksimal ' . self::MAX_ROWS_PER_REQUEST . ' baris per request',
            ], 422);
        }

        $expected = count($config['columns']);
        $import = new $config['import']();
        $logname = $import->logname;
        $storage = Storage::disk('log');
        $path = $storage->path($logname);

        $results = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !$this->isList($row) || count($row) !== $expected) {
                $got = is_array($row) ? count($row) : 0;
                $results[] = $this->result('failed', "Jumlah kolom tidak sesuai ({$got} dari {$expected})");
                continue;
            }

            // Semua sel harus berupa teks. Nilai bersarang tidak pernah valid.
            $cells = [];
            foreach ($row as $cell) {
                $cells[] = is_scalar($cell) ? (string)$cell : '';
            }

            $before = is_file($path) ? filesize($path) : 0;
            try {
                $import->model($cells);
            } catch (Throwable $e) {
                // model() menangkap sebagian besar error sendiri; ini jaring pengaman
                // untuk error di luar blok try miliknya.
                Log::error('Paste Import Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
                $storage->append($logname, now()->format('[Y-m-d H:i:s]') . " ERROR {$cells[0]} {$e->getMessage()}");
            }
            clearstatcache(true, $path);
            $after = is_file($path) ? filesize($path) : 0;

            $chunk = $after > $before
                ? (string)file_get_contents($path, false, null, $before, $after - $before)
                : '';

            $results[] = $this->interpret($chunk);
        }

        return response()->json(['results' => $results]);
    }

    /**
     * Terjemahkan baris log yang ditulis model() untuk satu baris data menjadi status.
     * Format log sama di keenam kelas import:
     *   [waktu] SUCESS|SUCCESS {no} {nama}
     *   [waktu] No. {no} : GAGAL, {nama} TERKENA VALIDASI : \n\t-pesan...
     *   [waktu] ERROR {no} {nama} {pesan}
     */
    private function interpret(string $chunk): array
    {
        if (trim($chunk) === '') {
            return $this->result('skipped', 'Dilewati oleh importer (kolom NO bukan angka)');
        }

        if (preg_match('/^\[[^\]]*\]\s+No\.\s+\S+\s*:\s*GAGAL/m', $chunk)) {
            preg_match_all('/^\s*-\s*(.+)$/m', $chunk, $m);
            $reasons = array_map('trim', $m[1] ?? []);

            return $this->result('failed', $reasons ? implode('; ', $reasons) : 'Gagal validasi');
        }

        if (preg_match('/^\[[^\]]*\]\s+ERROR\s+(.*)$/m', $chunk, $m)) {
            return $this->result('error', trim($m[1]));
        }

        if (preg_match('/^\[[^\]]*\]\s+SUC{1,2}ESS\b/m', $chunk)) {
            return $this->result('success', '');
        }

        return $this->result('error', 'Hasil tidak dikenali dari log importer');
    }

    /** Setara array_is_list() (PHP 8.1), karena composer.json hanya mensyaratkan ^8.0.2. */
    private function isList(array $value): bool
    {
        return array_keys($value) === range(0, count($value) - 1) || $value === [];
    }

    private function result(string $status, string $message): array
    {
        return ['status' => $status, 'message' => $message];
    }
}
