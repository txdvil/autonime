# Autonime – Automatic Import Anime (GwiGwi)

Plugin WordPress untuk gwigwi.com: import anime dari AniList (manual & terjadwal), halaman daftar dan halaman single anime, kartu anime di artikel, widget Anime Terkait, dan terjemahan bahasa Indonesia.

## Kartu anime di dalam artikel

- **Editor blok:** tambah blok **Kartu Anime**, cari judul, klik *Tambah*. Urutan dan label diatur di panel kanan.
- **Editor klasik / Text Editor Elementor:** tombol **Sisipkan Anime** di samping *Add Media*.
- **Manual:** `[anime_card id="123"]` atau `[anime_card id="123,456" judul="Anime Musim Ini"]`.

Kalau anime belum ada di database, cari di AniList langsung dari kotak pencarian lalu klik **Impor** (pakai proses import yang sama dengan Auto Import). Anime disimpan sebagai draft, atau langsung terbit kalau opsi *Langsung terbitkan* dicentang.

Anime yang sudah disisipkan tidak diulang di kartu akhir artikel. Hanya anime berstatus terbit yang tampil ke pengunjung.

## Kelengkapan data

- Kotak **Kelengkapan Data** di layar edit anime, peringatan di draft yang data pentingnya kosong, dan kolom **Data** di daftar anime.
- Tombol **Isi data kosong otomatis**: tarik ulang dari AniList, lalu sisanya dari MyAnimeList (Jikan). Hanya kolom kosong yang diisi.
- Menu **Anime API → Kelengkapan Data**: daftar draft yang belum lengkap, isi massal, dan jadwal otomatis (2× sehari).

## Update otomatis

Plugin memeriksa rilis terbaru di repo ini (`Update URI` di header plugin). Setiap rilis baru muncul sebagai "Update tersedia" di **Dashboard → Plugins**, dan bisa diupdate otomatis dengan **Enable auto-updates**.

## Cara merilis versi baru

1. Naikkan versi di `autonime.php` (baris `Version:` dan `PXA_VERSION`), mis. `2.0.1`.
2. Commit dan push ke branch `main`.
3. GitHub Actions otomatis membuat tag `v2.0.1` dan rilis berisi `autonime.zip`. Situs akan melihatnya dalam ±6 jam, atau langsung lewat tautan **Cek update** di halaman Plugins.

Push tanpa menaikkan versi tidak membuat rilis baru.
