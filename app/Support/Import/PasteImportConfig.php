<?php

namespace App\Support\Import;

use App\Imports\PSA\AgentImport;
use App\Imports\PSA\BoosterImport;
use App\Imports\PSA\CustomerImport;
use App\Imports\PSA\SalesRatioImport;
use App\Imports\PSA\SalesTargetAccountImport;
use App\Imports\PSA\SalesTargetActivityImport;

/**
 * Definisi kolom untuk import lewat copy-paste dari Excel.
 *
 * Urutan dan jumlah kolom HARUS sama persis dengan template Excel dan dengan
 * indeks $row[n] yang dibaca kelas import, karena data yang di-paste diumpankan
 * ke Import::model() sebagai array posisional.
 *
 * Tipe kolom:
 *  - number  : angka bulat wajib (nomor urut)
 *  - text    : teks apa adanya
 *  - date    : tanggal, dinormalisasi di browser menjadi Y-m-d
 *  - decimal : angka, pemisah ribuan/desimal dinormalisasi di browser
 *  - percent : persen, dikirim seperti tampilannya (kelas import membuang '%')
 *
 * 'unused' => true : kolom tidak dibaca kelas import, tapi harus tetap ada
 * supaya posisi kolom setelahnya tidak bergeser.
 */
class PasteImportConfig
{
    public static function all(): array
    {
        return [
            'psa/agents' => [
                'import' => AgentImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('NIP'),
                    self::col('NAMA'),
                    self::col('TANGGAL LAHIR', 'date'),
                    self::col('TEMPAT LAHIR'),
                    self::col('NOMOR HP'),
                    self::col('EMAIL'),
                    self::col('JENIS KELAMIN'),
                    self::col('NOMOR KTP'),
                    self::col('ALAMAT'),
                    self::col('POSISI'),
                    self::col('TIPE PEGAWAI'),
                    self::col('ATASAN'),
                    self::col('UNIT KERJA'),
                    self::col('TANGGAL MASUK', 'date'),
                    self::col('TANGGAL KELUAR', 'date'),
                    self::col('STATUS PEGAWAI'),
                    self::col('PANGKAT'),
                ],
            ],

            'psa/customers' => [
                'import' => CustomerImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('KATEGORI'),
                    self::col('NAMA'),
                    self::col('PIC'),
                    self::col('NOMOR HP/TELP'),
                    self::col('EMAIL'),
                    self::col('ALAMAT'),
                    self::col('SALES - NIP'),
                    self::col('SALES - NAMA'),
                ],
            ],

            'psa/agent-boosters' => [
                'import' => BoosterImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('KODE'),
                    self::col('NAMA'),
                    self::col('POSISI', 'text', true),
                    self::col('BULAN'),
                    self::col('TAHUN'),
                    self::col('CUSTOMER'),
                    self::col('PRODUK'),
                    self::col('NILAI', 'decimal'),
                ],
            ],

            'psa/sales-ratio' => [
                'import' => SalesRatioImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('TANGGAL', 'date'),
                    self::col('SALES'),
                    self::col('CUSTOMER'),
                    self::col('PRODUK'),
                    self::col('NOMINAL', 'decimal'),
                ],
            ],

            'psa/agent-sales-target-account' => [
                'import' => SalesTargetAccountImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('NIK'),
                    self::col('NAMA'),
                    self::col('JABATAN', 'text', true),
                    self::col('JOB GROUP', 'text', true),
                    self::col('PRODUK'),
                    self::col('TARGET CABANG RKAP', 'decimal'),
                    self::col('JUMLAH BULAN', 'decimal'),
                    self::col('KOMPOSISI TARGET', 'percent'),
                    self::col('TARGET TAHUNAN', 'text', true),
                    self::col('TARGET BULANAN', 'decimal'),
                ],
            ],

            'psa/agent-sales-target-activity' => [
                'import' => SalesTargetActivityImport::class,
                'columns' => [
                    self::col('NO', 'number'),
                    self::col('NIK'),
                    self::col('NAMA'),
                    self::col('JABATAN', 'text', true),
                    self::col('AKTIFITAS'),
                    self::col('JUMLAH BULAN', 'decimal'),
                    self::col('TARGET TAHUNAN', 'decimal'),
                    self::col('TARGET BULANAN', 'decimal', true),
                ],
            ],
        ];
    }

    /**
     * Konfigurasi untuk satu menu, atau null bila menu tidak mendukung paste-import.
     * Kunci menu berbentuk "modul/menu", sama dengan keluaran menu_path().
     */
    public static function find(?string $menu): ?array
    {
        return self::all()[trim((string)$menu, '/')] ?? null;
    }

    private static function col(string $label, string $type = 'text', bool $unused = false): array
    {
        return ['label' => $label, 'type' => $type, 'unused' => $unused];
    }
}
