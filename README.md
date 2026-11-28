# Autonime – Automatic Import Anime (GwiGwi)

Plugin WordPress untuk gwigwi.com: import anime dari AniList (manual & terjadwal), halaman daftar dan halaman single anime, kartu anime di artikel, widget Anime Terkait, dan terjemahan bahasa Indonesia.

## Update otomatis

Plugin memeriksa rilis terbaru di repo ini (`Update URI` di header plugin). Setiap rilis baru muncul sebagai "Update tersedia" di **Dashboard → Plugins**, dan bisa diupdate otomatis dengan **Enable auto-updates**.

## Cara merilis versi baru

1. Naikkan versi di `autonime.php` (baris `Version:` dan `PXA_VERSION`), mis. `2.0.1`.
2. Commit dan push ke branch `main`.
3. GitHub Actions otomatis membuat tag `v2.0.1` dan rilis berisi `autonime.zip`. Situs akan melihatnya dalam ±6 jam, atau langsung lewat tautan **Cek update** di halaman Plugins.

Push tanpa menaikkan versi tidak membuat rilis baru.
