<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Helper Hari Operasional (Shift Date)
 *
 * Hari operasional di TLS TIDAK sama dengan hari kalender. CS mengunggah file
 * rencana muatan setiap sore jam 17:00, dan file itu berlaku sampai jam 16:59
 * keesokan harinya. Artinya satu shift melewati tengah malam:
 *
 *     Shift "27 Jul"  =  27 Jul 17:00  s/d  28 Jul 16:59
 *
 * Label shift memakai tanggal hari file diunggah, sama dengan tanggal yang
 * ditulis CS di dalam Excel (kolom tanggal_jadwal).
 *
 * Kalau sistem memakai date('Y-m-d') biasa, tepat tengah malam semuanya pecah:
 * nomor antrean reset ke 1, penguncian FIFO bocor, dan slot loading dock
 * dihitung ulang dari nol sehingga dua truk bisa diarahkan ke dock yang sama.
 * Semua query yang mencakup "hari kerja" harus memakai shift_date(), bukan date().
 */

// Jam mulai shift (0-23). Ubah di sini kalau jadwal upload CS berubah.
if (!defined('SHIFT_START_HOUR')) {
    define('SHIFT_START_HOUR', 17);
}

if (!function_exists('shift_date')) {
    /**
     * Petakan sebuah waktu ke tanggal shift-nya.
     *
     * Caranya menggeser waktu mundur sebanyak SHIFT_START_HOUR jam, sehingga
     * jam 17:00 jatuh tepat di tengah malam semu. Semua waktu dari 17:00
     * sampai 16:59 besoknya menghasilkan tanggal yang sama.
     *
     * @param  int|string|null $ts Timestamp unix, string tanggal, atau null (sekarang)
     * @return string          Tanggal shift dalam format Y-m-d
     */
    function shift_date($ts = null)
    {
        if ($ts === null) {
            $ts = time();
        } elseif (!is_numeric($ts)) {
            $ts = strtotime($ts);
        }

        return date('Y-m-d', $ts - (SHIFT_START_HOUR * 3600));
    }
}

if (!function_exists('shift_range_text')) {
    /**
     * Rentang shift dalam bentuk teks siap tampil di layar.
     * Contoh: "27 Jul 17:00 → 28 Jul 16:59"
     *
     * Dipakai di dropdown Plan Date supaya operator tahu sampai kapan
     * sebuah plan date berlaku, tanpa perlu paham konsep shift.
     *
     * @param  string $shift_date Tanggal shift (Y-m-d)
     * @return string
     */
    function shift_range_text($shift_date)
    {
        $b = shift_bounds($shift_date);

        return date('d M H:i', strtotime($b['start']))
            . ' → '
            . date('d M H:i', strtotime($b['end']));
    }
}

if (!function_exists('shift_bounds')) {
    /**
     * Rentang waktu nyata sebuah tanggal shift.
     * Berguna untuk laporan atau query yang menyaring berdasarkan created_at.
     *
     * @param  string $shift_date Tanggal shift (Y-m-d)
     * @return array  ['start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s']
     */
    function shift_bounds($shift_date)
    {
        $start = strtotime($shift_date . ' +' . SHIFT_START_HOUR . ' hours');

        return [
            'start' => date('Y-m-d H:i:s', $start),
            'end'   => date('Y-m-d H:i:s', $start + 86399), // 23:59:59 setelah mulai
        ];
    }
}
