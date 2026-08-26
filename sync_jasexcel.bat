@echo off
title Auto-Sync DailyTrans JASEXCEL ke Local Apache (with Fallback)
color 0A

:: Lokasi sumber (Network Drive K: ke server JASEXCEL)
set SOURCE_DIR="K:\JASEXCEL"
set SOURCE_FILE="dailyTrans.xlsx"

:: Lokasi tujuan (folder lokal htdocs Apache)
set DEST_DIR="C:\xampp\htdocs\papertechtls\uplod\excel"
set DEST_FILE="C:\xampp\htdocs\papertechtls\uplod\excel\dailyTrans.xlsx"

:LOOP
for /f "delims=" %%T in ('powershell -NoProfile -Command "Get-Date -Format \"yyyy-MM-dd HH:mm:ss\""') do set NOW=%%T

echo [%NOW%] Mencoba menyalin file terbaru...

:: /R:3 = retry 3x kalau gagal (misal file lagi di-lock)
:: /W:2 = tunggu 2 detik antar retry
:: /XO  = jangan copy kalau file tujuan sudah sama/lebih baru (hemat I/O)
robocopy %SOURCE_DIR% %DEST_DIR% %SOURCE_FILE% /R:3 /W:2 /NFL /NDL /NJH /NJS
set ROBOCOPY_EXIT=%ERRORLEVEL%

:: Robocopy exit code 0-7 dianggap SUKSES (bukan error fatal)
:: 8 atau lebih = ada masalah serius (network putus, permission, dst)
if %ROBOCOPY_EXIT% LSS 8 (
    echo [%NOW%] BERHASIL sync.
) else (
    echo [%NOW%] ⚠ GAGAL sync - exit code %ROBOCOPY_EXIT%. Kemungkinan K: putus atau file terkunci.
    echo [%NOW%] File lokal TIDAK diubah, tetap pakai data terakhir yang berhasil.
)

echo [%NOW%] Selesai. Menunggu 5 detik...
echo ---------------------------------------------------

timeout /t 5 /nobreak >nul
goto LOOP