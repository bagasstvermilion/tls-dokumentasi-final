# Backup 28 Juli 2026, 11:50

Isi folder ini adalah cadangan kode di sekitar sesi perubahan
**loading dock otomatis** dan **plan date / shift**.

## Struktur

- `sesudah/` — kondisi file **saat backup dibuat** (sudah berisi semua perubahan)
- `sebelum/` — kondisi file **sebelum perubahan sesi itu dimulai**

Untuk memulihkan sebuah file, salin dari folder yang diinginkan ke lokasi
aslinya. Struktur foldernya sudah sama persis dengan struktur proyek.

## Tingkat keakuratan `sebelum/`

Tidak semua file punya tingkat kepastian yang sama. Ini penting diketahui
sebelum memakainya.

### Dijamin akurat — diambil langsung dari git

File-file ini masih bersih (belum dimodifikasi) saat sesi dimulai, jadi
versi di commit `fa62af5` adalah persis kondisi pra-sesi:

- `application/config/autoload.php`
- `application/controllers/Cs.php`
- `application/controllers/Monitor.php`

### Hasil rekonstruksi — sudah diverifikasi, tapi bukan dari git

File-file ini **sudah punya perubahan yang belum di-commit** sebelum sesi
dimulai, jadi git tidak menyimpan kondisi pra-sesinya. Versi di sini dibuat
dengan membalik satu per satu perubahan yang dilakukan selama sesi:

- `application/controllers/Security.php`
- `application/controllers/Warehouse.php`
- `application/views/body/security/security.php`
- `application/views/body/warehouse/index.php`

Verifikasi yang sudah dilakukan pada keempatnya:

1. Lolos `php -l` (tidak ada syntax error)
2. Nol sisa jejak perubahan sesi — dicek untuk `shift_date`, `shift_bounds`,
   `shift_range`, `MAX_DOCK`, `_resolve_dock`, `_dock_terpakai`,
   `_antrean_penghalang`, `dock-badge`, `dock-riwayat`, `Plan Date`,
   `Aktif Sekarang`, `updateShiftRange`, `saveStatusInstantly`, `updateDockCell`
3. Kode asli kembali muncul — `date('Y-m-d')`, `checkDoubleDock`,
   `saveDockOrStatusInstantly`, `Hari Ini`, `📅 Tanggal`, `rowStyleLock`
4. Diff `sebelum/` vs `sesudah/` hanya berisi perubahan sesi, tidak ada
   perubahan lain yang ikut terbawa

## File yang tidak ada di `sebelum/`

`application/helpers/shift_helper.php` adalah file **baru** yang dibuat pada
sesi ini. Sebelumnya tidak ada, jadi tidak ada versi lamanya. Untuk kembali
ke kondisi awal, file itu cukup dihapus (dan entri `'shift'` dicabut dari
`autoload.php`).

## Perubahan database

Selain kode, ada beberapa perubahan data. Skrip pemulihannya ada di folder
scratchpad sesi, bukan di sini:

- `rollback_dock_warisan.sql` — nilai `loading_dock` pada baris berstatus
  `Waiting` yang dikosongkan
- `rollback_dock_nonloading.sql` — `loading_dock` pada baris `Finish` yang
  sempat dikosongkan lalu dipulihkan
- `rollback_data_uji_28jul.sql` — data uji `truck_logs`, `cs_history`, dan
  `cs_upload_log` untuk tanggal 2026-07-28 yang dihapus

## Catatan penting

Jangan pakai `git checkout <file>` untuk memulihkan file di kelompok
"rekonstruksi". Perintah itu akan melempar file ke commit `fa62af5` dan
**menghapus pekerjaan yang belum di-commit** — termasuk yang sudah ada
sebelum sesi ini. Salin manual dari folder ini jauh lebih aman.
