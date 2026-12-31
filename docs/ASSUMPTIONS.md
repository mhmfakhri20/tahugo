# Asumsi Implementasi

Catatan keputusan untuk hal yang tidak diatur PRD (lihat aturan di `CLAUDE.md`). Setiap entri menyebut fase dan alasannya. Bila tim/pemilik memutuskan lain, ubah di sini dan di kode.

## F0 — Setup

| # | Asumsi | Alasan |
|---|---|---|
| F0-1 | Kolom `email` & `email_verified_at` dihapus dari `users`; tabel `password_reset_tokens` dihapus. | §9 PRD tidak mencantumkan email; login memakai username (AUTH-1). |
| F0-2 | Fitur **lupa password via email dimatikan** (`fortify.features = []`). Password lupa → pemilik yang mereset (AUTH-5, UI di F1). | Tanpa email tidak ada kanal pengiriman tautan reset. |
| F0-3 | Username tidak peka huruf besar/kecil (`fortify.lowercase_usernames = true`, bawaan). Username disimpan huruf kecil. | Memudahkan staf berliterasi digital rendah. |
| F0-4 | Tabel `locations` (migrasi + model + seed) dibuat di F0, tanpa UI. CRUD outlet tetap di F1. | `users.location_id` butuh FK ke `locations`. |
| F0-5 | User **tidak bisa menghapus akunnya sendiri**; form hapus akun starter kit dihapus. User hanya bisa mengubah nama, no. HP, password, dan tampilan. Username/peran/outlet hanya diubah pemilik. | AUTH-5: tanpa hapus permanen, user dikelola pemilik. |
| F0-6 | Login user nonaktif ditolak dengan pesan "Akun Anda dinonaktifkan. Hubungi pemilik."; user yang dinonaktifkan saat sesi berjalan langsung di-logout pada request berikutnya (middleware `EnsureUserIsActive`). | AUTH-5 `is_active`. |
| F0-7 | URL area per peran: `/owner`, `/outlet`, `/warehouse`. `/` dan `/dashboard` mengarahkan user ke beranda perannya (`Role::homeRoute()`). | AUTH-2. Kode/URL berbahasa Inggris sesuai konvensi. |
| F0-8 | Akses area dikunci dengan Gate `access-owner`, `access-outlet`, `access-warehouse` (middleware `can:`). `outlet_staff` tanpa `location_id` ditolak (403). Isolasi per data (BR-7) akan memakai Policy di fase fitur. | AUTH-3, AUTH-4. |
| F0-9 | Menu yang fiturnya belum dibangun membuka halaman "Fitur ini sedang disiapkan" (`pages/coming-soon.blade.php`). | Supaya navigasi §11 lengkap sejak awal. |
| F0-10 | Owner & admin gudang memakai sidebar (laci di HP). Penjaga outlet memakai **bottom navigation** 5 menu; menu "Profil" membuka halaman profil yang juga berisi Bantuan, Ubah password, Tampilan, dan tombol Keluar. | §11 PRD. |
| F0-11 | Label bottom navigation berukuran 12px (ikon 24px, area sentuh ≥ 64px). Teks lain ≥ 16px. | 5 menu harus muat di lebar 360px ("Pengeluaran" tidak muat di 16px). |
| F0-12 | Koordinat, alamat, dan jam operasional outlet di seed = `null`. | `[TBD]` PRD §12/§15-2. Wajib diisi sebelum fitur absensi (F3) dipakai. |
| F0-13 | Akun dev (`owner`, `outlet_fji`, `outlet_bkk`, `gudang`, password `password`) hanya di-seed bila `APP_ENV` bukan `production` (`DevUserSeeder`). | §12 PRD. |
| F0-14 | Ditambah enum `LocationType` (warehouse/outlet) di luar daftar §8. | Dipakai kolom `locations.type`. |
| F0-15 | Teks UI Indonesia ditulis langsung di view baru; string bawaan starter kit yang masih memakai `__()` diterjemahkan di `lang/id.json`. Pesan validasi & login di `lang/id/*.php`. | Locale `id`. |
| F0-17 | Setiap area peran (`/owner/*`, `/outlet/*`, `/warehouse/*`) diakhiri route catch-all yang berada di balik Gate. URL apa pun di area peran lain → 403 (termasuk URL yang tidak ada); URL tak dikenal di area sendiri → 404. | Konsisten dengan acceptance criteria AUTH (403) dan mencegah menebak URL yang ada dari beda 403/404. |
| F0-16 | Logout otomatis saat idle memakai `SESSION_LIFETIME` bawaan (120 menit). Throttle login 5×/menit per username+IP (bawaan). | AUTH-6 (prioritas S). Nilai bisa disesuaikan lewat `.env`. |

## Design system "tahugo."

| # | Asumsi | Alasan |
|---|---|---|
| DS-1 | Ramp warna `zinc-*` Tailwind ditimpa dengan nada hangat (50 `#FBF7EE` … 200 = border, 500 = muted, 800 = text, 950 `#1C1915`). Kode aplikasi tetap hanya memakai token (`bg-canvas`, `text-muted`, dst.). | Komponen internal Flux memakai `zinc-*`; dengan ramp hangat, label/menu/border Flux otomatis sesuai tema tanpa override satu per satu. |
| DS-2 | Palet **mode gelap** diturunkan sendiri: canvas `#1C1915`, surface `#26221D`, border `#3A342C`, text `#F3EDE2`, muted `#A89E8F`, soft `#3D331C`, brown `#C49A6C`, primary tetap `#F4C542`, warna status sedikit lebih terang. | Design system hanya berisi palet terang; user memilih tetap menyediakan versi gelap. |
| DS-3 | Mode terang menjadi bawaan (`class="dark"` paksa dihapus). Mode gelap/ikuti HP dipilih lewat Pengaturan > Tampilan. | Sesuai design system; pilihan tetap disediakan. |
| DS-4 | "Pusat bantuan" (mockup login) dan widget metrik/grafik/tabel (mockup dashboard pemilik) tidak dibuat di F0; diganti empty state "segera hadir". | Belum ada halaman tujuan; widget dashboard termasuk F6 dan tidak boleh memakai data karangan. |
| DS-5 | Label login "Username" (bukan "Username atau email"); teks bantuan "Hubungi pemilik untuk mendapatkan akun." tanpa tautan. | Login hanya pakai username dan reset lewat pemilik (F0-1, F0-2). |
| DS-6 | Token radius Tailwind ditimpa: `md` = 8px, `lg` = 14px, `xl`/`2xl` = 20px. | Tombol/input Flux memakai `rounded-lg` dan kartu `rounded-xl`, jadi radius 8/14/20 berlaku otomatis. |
| DS-7 | Salam beranda (`x-greeting`) mengikuti jam Asia/Jakarta: pagi 04.00–10.59, siang 11.00–14.59, sore 15.00–17.59, malam di luar itu. | Mockup memakai "Selamat siang, …"; pembagian jam mengikuti kebiasaan umum. |
| DS-8 | Top bar desktop pemilik/gudang hanya berisi breadcrumb "Workspace / {peran}", judul halaman, dan menu profil. Lonceng notifikasi, pemilih cabang, indikator "Semua data tersinkron", dan "Pusat bantuan" dari mockup tidak dibuat. | Fitur tersebut belum ada di PRD/fase saat ini; tidak boleh menambah fitur. |
| DS-9 | Tombol **Keluar** ada di bawah sidebar (sesuai mockup); profil + menu akun pindah ke top bar kanan. Pemilik: Pengaturan dikelompokkan di "Lainnya". | Mockup dashboard pemilik/gudang. Menu tetap mengikuti §11 PRD. |
| DS-10 | Penjaga outlet tetap memakai bottom navigation, walau mockup outlet di `docs/design/penjaga_outlet` berformat desktop dengan sidebar. | CLAUDE.md: outlet mobile-first (NFR-1), mengalahkan mockup. |
| DS-11 | Komponen `x-metric-card` dibuat tetapi belum dipakai; dashboard pemilik F0 tanpa kartu metrik. | Keputusan pemilik proyek: data metrik baru ada di F6. |
| DS-12 | Layout auth `card` & `split` bawaan starter kit dihapus (tidak dipakai, memakai warna Tailwind bawaan). | Semua halaman wajib memakai token. |
| DS-13 | Toast flash (`x-flash`) hanya membaca `session('success')`. `session('status')` dari Fortify berisi kode (mis. `password-updated`) dan hanya ditampilkan di halaman auth lewat `x-auth-session-status`. | Mencegah kode teknis tampil ke pengguna. |

## F1 — Master data, manajemen user, policies

| # | Asumsi | Alasan |
|---|---|---|
| F1-1 | Satuan bahan (`items.unit`) berupa teks bebas (maks 20 karakter); form menyarankan pcs, kg, gram, pack, liter, sachet. | MD-2 menyebut "dll.", jadi daftar satuan tidak tertutup. |
| F1-2 | Harga di **keempat kanal wajib** diisi (boleh Rp0). Produk placeholder di-seed dengan harga Rp0 di semua kanal dan resep kosong. | Keputusan pemilik proyek; harga & resep asli `[TBD]` §15-1. |
| F1-3 | Master data dan user **tidak pernah dihapus**; hanya diaktifkan/nonaktifkan (`is_active`). | AUTH-5 dan menjaga riwayat transaksi/ledger. |
| F1-4 | Pemilik tidak bisa menonaktifkan akunnya sendiri atau mengubah perannya sendiri. Karena itu selalu ada minimal satu pemilik aktif. | Mencegah terkunci dari sistem. |
| F1-5 | Penjaga outlet wajib ditautkan ke **outlet aktif** (bukan gudang). Peran lain otomatis tanpa lokasi. Mengaktifkan kembali penjaga yang outletnya nonaktif ditolak. | AUTH-3, BR-7. |
| F1-6 | Outlet yang masih punya penjaga aktif tidak bisa dinonaktifkan atau diubah menjadi gudang. | Penjaga tanpa outlet aktif tidak bisa bekerja (F0-8). |
| F1-7 | Reset password oleh pemilik langsung mengeluarkan user dari semua perangkat (sesi di tabel `sessions` dihapus, `remember_token` diganti). | AUTH-5; mencegah sesi lama tetap aktif. |
| F1-8 | Validasi input memakai `validate()` di komponen Livewire + aturan bisnis di Service (`app/Services`), bukan FormRequest. | Form di Livewire tidak lewat HTTP controller; FormRequest tetap dipakai bila nanti ada controller. |
| F1-9 | Akses **baca** untuk peran lain sudah disiapkan di Policy: bahan & produk (semua peran), lokasi (admin gudang semua, penjaga hanya outletnya), kategori pengeluaran (penjaga). Halamannya dibuat di F2–F5. | Dipakai stok, kasir, dan pengeluaran. |
| F1-10 | Perubahan user/harga/BOM **belum** dicatat ke audit log. | Audit log (AUD-1) dijadwalkan di F7. |
| F1-11 | Nama bahan, nama produk, nama kategori pengeluaran, kode lokasi, dan username harus unik. Kode lokasi disimpan huruf besar (maks 10 huruf/angka). | Menghindari data ganda; kode dipakai di nomor transaksi (POS-7). |
| F1-12 | Radius absen 10–5.000 m (default 100). Jam buka/tutup dan target omzet hanya untuk outlet; jam tutup harus setelah jam buka (outlet lewat tengah malam belum didukung). | MD-1; jam operasional asli `[TBD]`. |
| F1-13 | Seeder master data memakai `firstOrCreate`, sehingga menjalankan seeder ulang tidak menimpa harga/data yang sudah diubah pemilik. Master data juga di-seed di production (bukan akun). | §12; aman dijalankan berulang. |
| F1-14 | Stok minimum disimpan per lokasi (`item_min_stocks`); dikosongkan = tidak diawasi di lokasi itu. | MD-2. |
| F1-15 | Notifikasi hasil aksi di halaman Livewire memakai event browser `notify` → toast melayang (`x-flash`), sedangkan setelah redirect memakai `session('success')`. | Sesuai desain toast tahugo. dan tidak perlu memuat ulang halaman. |
| F1-16 | Kategori pengeluaran bisa dinonaktifkan tanpa dialog konfirmasi (dampaknya kecil dan bisa dibalik); aksi nonaktifkan lainnya selalu memakai dialog. | NFR-1: konfirmasi untuk aksi berdampak. |

## F2 — Persediaan

| # | Asumsi | Alasan |
|---|---|---|
| F2-1 | `App\Services\StockService` adalah satu-satunya kode yang menulis `stock_balances`/`stock_movements`. Semua mutasi di dalam DB transaction, baris saldo dikunci (`lockForUpdate`) berurutan (lokasi, bahan) untuk mencegah deadlock. Aritmetika qty memakai bcmath skala 3 (`App\Support\Qty`), tanpa float. | §6.6, NFR-6, BR-3. |
| F2-2 | Stok minus hanya boleh lewat `adjustment` oleh pemilik; tipe lain yang membuat saldo < 0 ditolak dengan pesan berisi nama bahan, lokasi, stok tersedia, dan jumlah dibutuhkan. | BR-2 (sampai `[TBD]` POS-6 diputuskan). |
| F2-3 | Kolom tambahan di `stock_requests` di luar §9: `rejected_by/rejected_at`, `ship_note`, `receive_note`, `cancelled_by/cancelled_at`. | INV-8: setiap perubahan status mencatat siapa & kapan; INV-6/INV-7 butuh catatan. |
| F2-4 | Satu permintaan bisa berisi **banyak bahan** (`stock_request_items`). Field "tanggal dibutuhkan" dan "prioritas" pada desain *Permintaan stok* **tidak dibuat**. | §9 tidak memuat kolom tersebut; tidak menambah fitur di luar PRD. |
| F2-5 | Gudang asal permintaan = gudang aktif pertama (id terkecil). Bila kelak ada lebih dari satu gudang, pemilihan gudang perlu ditambahkan. | Saat ini hanya ada 1 gudang (§1). |
| F2-6 | Nomor permintaan `REQ-DDMMYY-XXX`, urut per hari (zona Asia/Jakarta), dibuat di dalam transaksi + indeks UNIQUE. Nomor pembelian ditampilkan `PB-000001` dari id (tidak disimpan). | Permintaan tim; PRD tidak mengatur nomor pembelian. |
| F2-7 | Pemilik menyetujui dengan qty boleh diubah (0 = bahan dicoret, minimal satu bahan > 0). Permintaan buatan pemilik langsung `approved` dan pemilik memilih outlet tujuan. Penjaga selalu mengajukan untuk outletnya sendiri (outlet dari payload diabaikan). | INV-5, BR-7. Persetujuan oleh **pemilik**, bukan admin gudang (teks contoh di desain diabaikan). |
| F2-8 | Kirim: qty kirim ≤ qty disetujui dan ≤ stok gudang; bila kurang dari disetujui, catatan wajib. Terima: qty terima ≥ 0, boleh berbeda (lebih/kurang) dari qty kirim; bila berbeda, catatan wajib. Selisih (`qty_received − qty_shipped`) ditampilkan sebagai badge "Selisih" di detail, verifikasi, pengiriman, dan daftar permintaan outlet. | INV-6, INV-7, BR-8. |
| F2-9 | Pembatalan: pemilik boleh membatalkan permintaan `pending`/`approved`; pengaju boleh membatalkan miliknya selama `pending`. Setelah `shipped` tidak bisa dibatalkan. | INV-8 menyebut status `cancelled` tanpa aturan. |
| F2-10 | Waste: penjaga hanya di outletnya, admin gudang hanya di gudang; tidak boleh membuat stok minus; alasan wajib. Adjustment: pemilik, arah tambah/kurangi + alasan wajib, dari menu **Stok**. | INV-9, §6.6. |
| F2-11 | Pemilik mendapat menu sidebar baru **Stok** (monitor stok lintas lokasi + penyesuaian + kartu stok). Permintaan bahan ditangani di menu **Verifikasi** (tab Pengeluaran menyusul di F5); menu Verifikasi memberi badge jumlah permintaan menunggu. | INV-1/INV-2 (pemilik melihat semua lokasi) dan desain *Manajemen cabang*; §11 tidak menyediakan menu stok untuk pemilik. |
| F2-12 | Status stok: **Habis** bila qty ≤ 0; **Stok menipis** bila qty < minimum lokasi; selain itu **Aman**. Bahan tanpa minimum dan tanpa saldo di suatu lokasi tidak dimunculkan di widget "Stok menipis". | INV-1. |
| F2-13 | Foto nota pembelian opsional, `image` (jpg/png/webp) ≤ 5 MB, disimpan di disk privat `local` (`storage/app/private/purchases`), dilayani route `purchases/{purchase}/receipt` untuk pemilik & admin gudang. Belum ada resize di sisi klien; helper kamera/kompresi dibangun bersama absensi (F3). | NFR-4; NFR-3 menyusul. |
| F2-14 | ~~TODO CASH-7~~ **Selesai di F5** (lihat F5-8): pembelian otomatis tercatat sebagai pengeluaran usaha. | — |
| F2-15 | Admin gudang bisa melihat stok outlet (pilih lokasi di Stok Gudang) tetapi hanya baca. Daftar pembelian hanya ada di area gudang; pemilik boleh melihat foto nota lewat route foto. | INV-1. Laporan persediaan (REP-5) ada di F6. |
| F2-16 | Seeder dev (`StockSeeder`, hanya non-production) mengisi saldo awal **placeholder** lewat `adjustment` bercatatan "Saldo awal (placeholder)" dan stok minimum placeholder. Idempoten: lokasi yang sudah punya ledger dilewati. | §12; data asli `[TBD]`. |

## F3 — Shift & absensi

| # | Asumsi | Alasan |
|---|---|---|
| F3-1 | **Absen masuk wajib sebelum buka shift** (bukan sekadar peringatan). Buka shift ditolak bila user belum absen masuk hari ini atau sudah absen pulang. | `[TBD]` BR-5 / §15-5. Keputusan tim F3; bisa dilonggarkan di `ShiftService::open()`. |
| F3-2 | **Dua penjaga dalam satu shift:** satu outlet hanya punya satu shift terbuka. Penjaga kedua cukup absen masuk dan otomatis tertaut ke shift yang sedang buka. Penjaga boleh absen pulang lebih dulu selama masih ada rekan yang hadir; penjaga terakhir harus **menutup shift dulu** sebelum absen pulang. Penutupan shift boleh dilakukan penjaga mana pun di outlet itu. | `[TBD]` §15-5. |
| F3-3 | Maksimal satu absen masuk dan satu absen pulang per user per hari (hari = tanggal WIB). Outlet yang buka lewat tengah malam belum didukung (lihat F1-12). | Sederhana dan cukup untuk jam operasional sekarang. |
| F3-4 | Tanda `late` bila absen masuk **lewat** jam buka standar (toleransi 0 menit); `early_leave` bila absen pulang **sebelum** jam tutup standar. Jumlah menit disimpan di `flags` (`late_minutes`, `early_minutes`). Outlet tanpa jam standar → tanpa tanda. | ATT-5. Toleransi bisa ditambah bila pemilik meminta. |
| F3-5 | Absen ditolak bila: koordinat outlet kosong ("Lokasi outlet belum diatur pemilik"), akurasi GPS > radius (diminta coba lagi), atau jarak Haversine (dihitung di server) > radius. Percobaan yang ditolak **tidak disimpan** (foto tidak ikut tersimpan). | ATT-2, BR-5. |
| F3-6 | Outlet absen = **selalu outlet user** (tidak ada parameter outlet di request). | BR-7: penjaga outlet A tidak bisa absen ke outlet B. |
| F3-7 | Waktu absen, buka, dan tutup shift = `now()` server (Asia/Jakarta). Klien hanya mengirim lat/lng/akurasi + foto. | ATT-3. |
| F3-8 | Foto dikompres di browser (canvas, sisi terpanjang ≤ 1280 px, JPEG kualitas 0,8). Server tetap memvalidasi `image`, jpg/jpeg/png/webp, ≤ 5 MB, dan menyimpan file apa adanya di disk privat `local` (`attendances/Y/m/…`, `shifts/Y/m/…`). | ATT-4, NFR-3, NFR-4. |
| F3-9 | Foto absen hanya bisa dibuka pemilik dan orang di foto itu (rekan satu outlet pun tidak). Foto tutup shift: pemilik dan penjaga yang menutup shift. | ATT-4, NFR-5. |
| F3-10 | **Retensi foto absen 90 hari** (`attendance:prune`, dijadwalkan harian 02.00). Hanya file foto yang dihapus; baris absen (waktu, lokasi, jarak, tanda) tetap. Foto tutup shift **tidak** ikut dihapus karena bukan data pribadi wajah dan menjadi bukti kas. | `[TBD]` NFR-5 / §15-7 (usulan 90 hari). Server production perlu cron `php artisan schedule:run` tiap menit. |
| F3-11 | `expected_cash` sementara = `opening_cash`. Penjualan tunai offline (F4) dan pemasukan/pengeluaran tunai (F5) ditambahkan di `ShiftService::expectedCash()` (ditandai `TODO(F4)`/`TODO(F5)`). Laporan Harian Outlet (REP-2/SHF-4) dibuat di F6. | Tabel penjualan & kas belum ada. |
| F3-12 | Koreksi shift tertutup oleh pemilik (SHF-5) **belum dibuat**; dibangun di F7 bersama audit log. Saat ini shift tertutup tidak bisa diubah siapa pun lewat aplikasi. | AUD-1 ada di F7; koreksi tanpa audit log melanggar SHF-5. |
| F3-13 | Middleware `EnsureOpenShift` (alias `open-shift`) mengarahkan ke Beranda dengan pesan "Buka shift dulu…" (JSON: 409). Shift lama (hari sebelumnya) yang lupa ditutup tetap dianggap terbuka; Beranda menampilkan peringatan dan penjaga harus menutupnya dulu. | BR-4. |
| F3-14 | **Keterbatasan — fake GPS:** browser tidak bisa mendeteksi aplikasi pemalsu lokasi (mock location). Mitigasi: selfie langsung + akurasi GPS disimpan + tautan peta di rekap pemilik untuk dicek manual. | Batas platform web (tanpa aplikasi native, §5.2). |
| F3-15 | **Keterbatasan — kamera langsung:** halaman memakai `getUserMedia` tanpa pilihan galeri. Fallback `<input capture>` hanya *petunjuk* ke browser: di Chrome Android membuka kamera, tetapi di desktop masih bisa memilih file. EXIF (waktu asli foto) hilang setelah kompresi canvas, jadi keaslian foto tidak bisa dibuktikan server. Kamera & GPS butuh HTTPS (kecuali `localhost`). | ATT-1, NFR-2. |
| F3-16 | Panduan izin kamera/lokasi (ATT-6) berupa daftar langkah ber-ikon (gembok → Izin → Izinkan → Muat ulang), bukan tangkapan layar. | Tangkapan layar berbeda tiap versi Chrome/HP; ikon tetap sederhana. |
| F3-17 | Rekap pemilik tidak memuat jadwal shift, filter "shift", dan tombol "Ekspor rekap" dari mockup *Monitoring kehadiran*. "Tidak hadir" diganti **"Belum absen hari ini"** = penjaga aktif yang belum absen masuk hari ini. | Jadwal shift tidak ada di PRD; ekspor (REP-7) di F7. |
| F3-18 | Koordinat outlet di seed tetap `null` (F0-12). Sebelum absensi dipakai, pemilik mengisi titik lokasi & jam di Pengaturan > Outlet. | `[TBD]` §15-2; tidak mengarang data asli. |

## F4 — Kasir/POS, BOM & void

| # | Asumsi | Alasan |
|---|---|---|
| F4-1 | **QRIS tetap dibuat** sebagai metode bayar offline, tetapi tidak dihitung ke kas fisik dan tanpa uang diterima/kembalian. Bila outlet ternyata tidak memakai QRIS, cukup sembunyikan tombolnya. | `[TBD]` §15-6; §6.3 sudah mengatur QRIS tidak masuk kas. |
| F4-2 | Stok bahan tidak cukup → transaksi **ditolak** seluruhnya (header, item, ledger di-rollback) dengan pesan berisi nama bahan, stok tersedia, dan kebutuhan. Opsi "izinkan stok minus" tidak dibuat. | POS-6 default, BR-2; `[TBD]` §15-3. |
| F4-3 | Harga & total **selalu dihitung ulang di server** dari `product_prices`; browser hanya mengirim `product_id` + `qty`. `sale_items.unit_price` = snapshot harga kanal saat transaksi. `subtotal = total` (tanpa diskon/pajak). | POS-5; diskon & pajak di luar ruang lingkup (§5.2). |
| F4-4 | Produk tidak bisa dijual di suatu kanal bila harganya **Rp0 atau tidak ada**; produk tanpa resep tidak bisa dijual di semua kanal ("Resep belum diatur"). Kartu juga ditandai "Stok bahan kurang" bila stok outlet tidak cukup untuk 1 unit. | Harga placeholder Rp0 (F1-2) berarti belum diatur; tanpa BOM stok tidak bisa dikurangi (BR-1). |
| F4-5 | Keranjang disimpan di browser (Alpine), bukan di server, supaya ketukan cepat di 4G. Keranjang hilang bila halaman ditutup. "Simpan pesanan", pelanggan, catatan pesanan, diskon/pajak, pencarian & tab kategori dari mockup *Point of sale* tidak dibuat; metode "Transfer" dari mockup *Checkout* tidak dibuat. | NFR-3; hanya Tunai/QRIS di PRD (POS-3). |
| F4-6 | Alur tercepat transaksi offline tunai: ketuk produk → **Bayar** → **Uang pas** → **Selesaikan** = 4 ketukan. Tombol cepat uang: Uang pas, 10rb, 20rb, 50rb, 100rb. | POS-9 (≤ 5 ketukan). |
| F4-7 | Nomor `{KODE}-{YYYYMMDD}-{0001}`: 4 digit, urut per outlet per hari WIB, tidak di-reset oleh void. Nomor dihitung di dalam kunci baris outlet (`lockForUpdate`) + indeks UNIQUE, sehingga 2 penjaga yang menyimpan bersamaan tidak mendapat nomor sama. | POS-7. |
| F4-8 | Transaksi menyimpan `shift_id` shift terbuka outlet; baris shift dikunci saat menyimpan sehingga tidak bisa bersamaan dengan tutup shift. | BR-4. |
| F4-9 | **Void** hanya oleh penjaga outlet yang sama, hanya untuk transaksi di shift yang masih buka, alasan wajib (min. 3 huruf), dengan dialog konfirmasi. Stok dikembalikan dengan **membalik baris `sale_out` di ledger** (bukan menghitung ulang dari resep terkini). Nomor transaksi void tetap terpakai. Void/koreksi oleh pemilik dan pencatatan audit log dibuat di F7 (`TODO(F7, AUD-1)` di `SaleService::void()`). | POS-8, BR-1, BR-6. |
| F4-10 | `expected_cash` = kas awal + Σ penjualan **offline tunai berstatus selesai**. Pemasukan/pengeluaran tunai menyusul di F5. Ringkasan tutup shift menampilkan jumlah transaksi, omzet per kanal, tunai vs QRIS, dan bahan terpakai (dari ledger). Laporan Harian Outlet lengkap (REP-2) dibuat di F6. | §6.3, SHF-3/4. |
| F4-11 | Riwayat transaksi (menu dari tombol "Riwayat" di Kasir) hanya menampilkan transaksi **shift yang sedang buka** di outlet user. Riwayat lintas hari untuk pemilik ada di laporan (F6). | POS-8, BR-7. |
| F4-12 | Seeder dev `PosPlaceholderSeeder` (tidak jalan di production) mengisi **harga & resep placeholder** hanya bila harga masih Rp0 dan resep kosong; saldo awal placeholder outlet dinaikkan (tahu 500, bumbu 3.000 g, saus 80, kemasan besar 60). Angka ini bukan data asli. | §12, `[TBD]` §15-1. |

## F5 — Arus kas: pengeluaran & verifikasi

| # | Asumsi | Alasan |
|---|---|---|
| F5-1 | **Foto nota pengeluaran wajib diambil dari kamera langsung** (komponen kamera F3, kompres di browser, disk privat). Tidak ada pilihan galeri di halaman penjaga. Keterbatasan atribut `capture` sama dengan F3-15. | `[TBD]` CASH-1 / §15-4; mencegah nota lama/palsu dari galeri (P3). |
| F5-2 | Pengeluaran penjaga selalu terikat ke shift terbuka outletnya (baris shift dikunci saat menyimpan), berstatus `pending`. Sumber dana hanya **Kas outlet** (default) atau **Uang pribadi**. Tanggal pengeluaran = waktu server (field tanggal dari mockup tidak dibuat). | CASH-1, BR-4. |
| F5-3 | Penjaga boleh **mengubah/menghapus** pengeluaran **miliknya** selama masih `pending` **dan** shift masih buka. Setelah disetujui/ditolak atau shift ditutup → terkunci. Rekan satu outlet tidak bisa mengubah milik orang lain. "Simpan draf" dari mockup tidak dibuat. | BR-6, BR-7. |
| F5-4 | **Pemasukan lain** (CASH-2): tunai, keterangan wajib, terikat shift, langsung `approved` (tanpa verifikasi, karena menambah tanggungan kas penjaga). Bisa dihapus pencatatnya selama shift buka. | CASH-2 tidak meminta verifikasi. |
| F5-5 | Nomor tampilan `EXP-000123` / `INC-000123` dibentuk dari id (tidak disimpan), seperti nomor pembelian (F2-6). | §9 tidak memuat kolom nomor. |
| F5-6 | Verifikasi hanya oleh **pemilik**, hanya untuk pengeluaran outlet `pending`; tolak wajib alasan (min. 3 huruf). Pengeluaran yang sudah diverifikasi tidak bisa diverifikasi ulang. Pencatatan audit log ditandai `TODO(F7, AUD-1)` di `CashService::verify()`. | CASH-3, BR-6. |
| F5-7 | **Pengeluaran usaha** (CASH-6) oleh pemilik atau admin gudang: tanpa shift, lokasi & kategori opsional, foto nota opsional (boleh file), langsung `approved` dengan `fund_source = business`. Halaman: tombol "Pengeluaran usaha" di Verifikasi (pemilik) dan Pembelian (admin gudang). | CASH-6; §11 tidak menyediakan menu khusus. |
| F5-8 | **CASH-7:** setiap pembelian bahan membuat `cash_entries` keluar (`business`, `approved`, `source` = purchase, lokasi gudang) di **transaksi DB yang sama**; bila salah satu gagal semuanya batal. Pembelian lama diisi lewat `php artisan cash:backfill-purchases` (idempoten, `created_at` mengikuti pembelian). | CASH-7, NFR-6. |
| F5-9 | `expected_cash` = kas awal + penjualan offline tunai + pemasukan lain − pengeluaran **kas outlet** berstatus bukan `rejected`. Pengeluaran **uang pribadi** tidak mengurangi kas dan ditampilkan sebagai **"Talangan penjaga"** (penggantiannya di luar sistem). | §6.3. |
| F5-10 | `expected_cash`/`variance` disimpan apa adanya saat tutup shift. Karena verifikasi bisa terjadi setelahnya, ringkasan menampilkan **"Selisih setelah verifikasi"** = kas fisik − kas seharusnya dihitung ulang sekarang (pengeluaran yang kemudian ditolak menambah kekurangan). Tampil di kolom "Setelah verifikasi" pada Absensi → Ringkasan shift (pemilik). | CASH-5, T6. |
| F5-11 | Daftar Pengeluaran penjaga bisa dibuka **tanpa shift** (untuk melihat pengeluaran ditolak 14 hari terakhir beserta alasannya, label "Harus dipertanggungjawabkan"); halaman catat/ubah tetap di balik `EnsureOpenShift`. | CASH-5, BR-4. |
| F5-12 | Badge menu Verifikasi = permintaan bahan pending + pengeluaran outlet pending. Widget dashboard: per outlet jumlah & nominal pending, plus total pengeluaran outlet hari ini (bukan yang ditolak). | §11, REP-1. |
| F5-13 | Seeder dev `CashEntrySeeder`: 3 pengeluaran usaha **placeholder** (sewa, listrik, gaji) + backfill pembelian. Contoh pengeluaran outlet tidak di-seed karena butuh shift nyata; data 14 hari dibuat di `DemoSeeder` (F6). Kategori default MD-5 sudah di-seed sejak F1. | §12. |

## F6 — Dashboard & laporan

| # | Asumsi | Alasan |
|---|---|---|
| F6-1 | Semua angka laporan & dashboard berasal dari `App\Services\ReportService` (query agregat SQL). Transaksi `void` selalu dikecualikan dari omzet. | REP-1..6; satu sumber angka. |
| F6-2 | **Batas hari = WIB.** Kolom waktu disimpan dalam zona aplikasi (`Asia/Jakarta`), jadi `DATE(created_at)` dan rentang `startOfDay–endOfDay` WIB sudah sesuai kalender WIB (transaksi 23.30 WIB masuk hari itu). Periode laporan memakai `App\Support\Period`. | §8 zona waktu. |
| F6-3 | **Omzet** = Σ `sales.total` berstatus selesai. Penjualan platform dihitung **bruto**; potongan komisi GoFood/GrabFood/ShopeeFood belum dicatat (keterbatasan). | Komisi tidak ada di PRD. |
| F6-4 | **HPP outlet** = bahan terpakai (ledger `sale_out` + `sale_void_in` milik penjualan pada periode) × `items.last_purchase_price` **saat laporan dibuka** (bukan harga historis) → angka HPP periode lama bisa berubah bila harga beli berubah. Void otomatis mengurangi HPP. | Tabel `items` hanya menyimpan harga terakhir (§9). |
| F6-5 | **Laba kotor outlet** = omzet − HPP − pengeluaran outlet **disetujui** (kas outlet & uang pribadi). Pengeluaran menunggu/ditolak tidak dihitung. | Permintaan F6. |
| F6-6 | **Laba-rugi usaha (REP-4)** = omzet + pemasukan lain − (pengeluaran outlet disetujui + pengeluaran usaha disetujui). Pembelian bahan masuk **sekali** lewat cash entry CASH-7; HPP tidak dikurangkan lagi di laba-rugi usaha (pembelian sudah menjadi biaya bahan). Saat memfilter satu cabang, hanya pengeluaran usaha berlokasi cabang itu yang dihitung (pembelian gudang hanya di "Semua cabang"). | Mencegah hitung ganda. |
| F6-7 | Persentase (kontribusi, pertumbuhan, progres target) dibulatkan 1 desimal. Pertumbuhan dibanding **periode sebelumnya yang sama panjang**; bila periode sebelumnya Rp0 ditampilkan "Belum ada pembanding". | REP-6. |
| F6-8 | Progres target = omzet **1 s.d. tanggal akhir periode pada bulan itu** ÷ `locations.monthly_target`. Target kosong → "Target belum diatur". | REP-6, `[TBD]` §15-9. |
| F6-9 | Dashboard: kartu "Pengeluaran outlet" = pengeluaran outlet hari ini kecuali yang ditolak; "Selisih kas shift" = Σ selisih shift yang **ditutup hari ini** (nilai saat tutup). Mockup "Transaksi terbaru", "Item inventori", "Unduh ringkasan", dan pemilih tanggal tidak dibuat (ekspor = F7). | REP-1, desain. |
| F6-10 | Laporan Harian Outlet = satu laporan per **shift** (bisa dibuka saat shift masih buka sebagai laporan sementara), siap cetak lewat CSS print. Pemilik melihat semua; penjaga melihat shift outletnya (termasuk shift rekan satu outlet); admin gudang tidak. | REP-2, SHF-4, BR-7. |
| F6-11 | Laporan persediaan dipakai bersama pemilik (tab Laporan) & admin gudang (menu Laporan Persediaan). Kolom "Total qty" di mutasi per tipe menjumlahkan semua bahan dengan satuan berbeda, jadi hanya indikasi; rincian per bahan lewat kartu stok. | REP-5. |
| F6-12 | Grafik memakai Chart.js 4 (`resources/js/charts.js`), warna dari token CSS; grafik `aria-hidden` dan selalu disertai angka/tabel di sebelahnya. | REP-8, aksesibilitas. |
| F6-13 | `DemoSeeder` (sejak revisi demo **dipanggil `DatabaseSeeder` bila `SEED_DEMO_DATA=true`**, default true di `.env.example`, false di `phpunit.xml`; tetap bisa dijalankan terpisah; ditolak di production, tidak jalan dua kali): 14 hari + hari ini (shift masih buka) untuk tiap outlet aktif, semuanya lewat service dengan jam disimulasikan (`Date::setTestNow`). Bila koordinat/jam/target outlet kosong, diisi **placeholder** (FJI target Rp15.000.000, BKK tanpa target agar kedua keadaan terlihat). Foto absen/nota = PNG 1×1. | §12; `[TBD]` §15-2/15-9. |

## F7a — Audit log, ekspor, bantuan, hardening

| # | Asumsi | Alasan |
|---|---|---|
| F7a-1 | `audit_logs` mengikuti §9 ditambah kolom `location_id` (filter outlet di halaman audit) dan `user_agent`. Hanya ada `created_at`. Model `AuditLog` menolak `update`/`delete` dan tidak ada route ubah/hapus (append-only). | AUD-1/2. |
| F7a-2 | Log ditulis lewat `AuditService::log()` (helper `audit()`) **di dalam DB transaction aksinya**: aksi batal → log batal; log gagal → aksi batal. Nilai lama/baru hanya field yang berubah; `password`, `remember_token`, `*token*`, `*secret*`, `two_factor_*` selalu dibuang. Reset password hanya mencatat `password_changed: true`; login gagal hanya mencatat username yang dicoba. | AUD-1, NFR-4, NFR-5. |
| F7a-3 | Aksi yang dicatat: login/gagal/logout, void transaksi, tutup & koreksi shift, setujui/tolak pengeluaran, setujui/tolak/kirim/terima permintaan stok, penyesuaian & waste stok, tambah/ubah produk (harga per kanal & resep), tambah/ubah/aktif/nonaktif lokasi, tambah/ubah/aktif/nonaktif/reset password pengguna. Perubahan bahan baku & kategori pengeluaran tidak dicatat. | Daftar AUD-1. |
| F7a-4 | **Koreksi shift oleh pemilik** (SHF-5) dibuat minimal: hanya kas fisik yang bisa dikoreksi, alasan wajib, selisih dihitung ulang, kas seharusnya tersimpan tidak berubah; tombol "Koreksi kas fisik" di Laporan Harian Outlet. | SHF-5/BR-6; tertunda dari F3-12. |
| F7a-5 | Ekspor memakai **maatwebsite/excel 4.0** (PhpSpreadsheet 5) dan **barryvdh/laravel-dompdf 3.1** — keduanya mendukung Laravel 13 / PHP 8.5 (dicek `composer show -a`). Versi 4 mewajibkan interface penanda `Export`. Di Windows, constraint composer memakai `~` karena `^` dimakan `composer.bat`. | REP-7, §8. |
| F7a-6 | Excel: tiap laporan multi-sheet, header tebal, angka rupiah tetap **numerik** dengan format `"Rp"#,##0`. Nama file `laporan-{jenis}_{KODE|semua}_{dari}_{sampai}.xlsx`. Ekspor memakai filter & Gate/Policy yang sama dengan halamannya (validasi lewat `ReportFilterRequest`). | REP-7, NFR-4. |
| F7a-7 | PDF (Laporan Harian Outlet & Laba-Rugi) memakai view khusus `resources/views/pdf/*` ber-CSS inline yang meniru tampilan cetak F6, karena dompdf tidak bisa memproses Tailwind. | REP-7. |
| F7a-8 | **Logout idle (AUTH-6)**: pemilik & admin gudang 60 menit, penjaga outlet **600 menit (10 jam)** agar kasir tidak terputus di tengah shift (`config/tahugo.php`, env `IDLE_TIMEOUT_*`). `SESSION_LIFETIME` default dinaikkan ke 600 menit supaya tidak lebih pendek dari batas idle. | AUTH-6. |
| F7a-9 | Upload direview: semua foto (absen, tutup shift, nota pembelian/pengeluaran) divalidasi `image`, `mimes:jpg,jpeg,png,webp`, `max:5120`, disimpan dengan nama acak (`store()`) di disk privat `local` (`storage/app/private`), dan hanya dilayani controller ber-Policy. Tidak ada salinan di disk publik. | NFR-4. |
| F7a-10 | Validasi input Livewire tetap memakai `validate()` + aturan bisnis di Service (F1-8); FormRequest dipakai pada controller (ekspor). Semua model memakai `#[Fillable]` (diuji). Throttle login 5×/menit per username+IP. `Model::preventLazyLoading()` aktif di non-production. | NFR-4, NFR-7. |
| F7a-11 | Halaman error 403/404/419/429/500/503 berbahasa Indonesia memakai layout tanpa query DB/Livewire. | NFR-1. |
| F7a-12 | Bantuan: isi per peran di `app/Support/HelpContent.php` (dipakai halaman `/help`) dan `docs/USER_GUIDE.md` dibuat dari sumber yang sama. Panduan **hanya teks** (tanpa gambar, keputusan tim): tiap tugas berisi "Kapan", langkah bernomor yang menyebut nama tombol persis, dan "Perhatikan"; ditambah ringkasan urutan kerja per peran dan 9 masalah umum. Penjaga membuka Bantuan dari halaman Akun dan tautan di Beranda (bottom nav tetap 5 menu). | NFR-8, §11. |
| F7a-13 | Seeder dev (`DevUserSeeder`, `StockSeeder`, `PosPlaceholderSeeder`, `CashEntrySeeder`) kini juga punya guard production sendiri, selain di `DatabaseSeeder`; `DemoSeeder` sudah sejak F6. | NFR-4. |
| F7a-14 | `composer audit` & `npm audit` saat F7a: 0 kerentanan. | NFR-4. |

## F7b — Persiapan deploy (Render)

| # | Asumsi | Alasan |
|---|---|---|
| F7b-1 | Foto absen, foto tutup shift, nota pengeluaran, dan nota pembelian disimpan di disk `filesystems.uploads_disk` (env `UPLOADS_DISK`): `local` di laptop & test, `s3` (Supabase Storage (S3-compatible), bucket **privat**) di production. File selalu disajikan lewat controller yang memeriksa Policy (`Storage::disk()->response()`), tidak pernah lewat URL publik bucket. | Filesystem Render tidak permanen; NFR-4/5 (foto hanya untuk yang berhak). |
| F7b-2 | `FILESYSTEM_DISK` (disk default) tetap `local` di production, sehingga file upload sementara Livewire tetap disimpan di container lalu dipindah ke Supabase Storage saat disimpan. Bucket tidak perlu CORS. | Solusi paling sederhana; upload sementara memang boleh hilang. |
| F7b-3 | Composer dikunci ke `config.platform.php = 8.4.1` karena image Docker memakai PHP 8.4, sedangkan laptop memakai PHP 8.5. | Mencegah `composer update` menarik paket yang butuh PHP 8.5. |

## Pekerjaan lanjutan

Hal yang sengaja belum dibuat atau masih `[TBD]`, untuk fase berikut / setelah UAT:

1. **Deployment (F7b)**: hosting, domain, HTTPS, cron scheduler, `APP_ENV=production`, backup database & storage.
2. **Void oleh pemilik** untuk transaksi di shift yang sudah ditutup (F4-9); sekarang hanya koreksi kas fisik shift (F7a-4).
3. **Komisi platform** GoFood/GrabFood/ShopeeFood belum dicatat; omzet platform masih bruto (F6-3).
4. **HPP historis**: HPP memakai harga beli terakhir, bukan harga saat bahan dipakai (F6-4).
5. **Audit perubahan bahan baku & kategori pengeluaran** belum dicatat (F7a-3).
6. Data asli `[TBD]` PRD §15: produk, harga, resep, koordinat & jam outlet, QRIS, retensi foto, target omzet.
7. Outlet yang buka melewati tengah malam (F1-12, F3-3).

## Revisi data demo

| # | Asumsi | Alasan |
|---|---|---|
| D-1 | `php artisan migrate:fresh --seed` langsung menghasilkan data demo (14 hari + hari ini) agar aplikasi bisa didemokan tanpa langkah tambahan. Data bersifat relatif terhadap waktu seed, jadi seed ulang sebelum presentasi. | Permintaan tim; PRD §12 tetap terpenuhi karena `DemoSeeder` masih kelas terpisah. |
| D-2 | Hari ini: penjaga outlet **belum absen dan belum buka shift**; stok outlet sudah diisi ulang. Urutan demo: Absen masuk (selfie + GPS) → Buka shift → Kasir → … Kartu "hari ini" di dashboard pemilik bernilai 0 sampai ada transaksi. Absen hanya diterima di dalam radius titik outlet, padahal koordinat demo adalah placeholder. Sebelum presentasi, pemilik mengisi koordinat outlet dengan lokasi tempat demo (bila perlu radius diperbesar, maks. 5.000 m) di *Pengaturan › Outlet & gudang*. Kamera & GPS butuh HTTPS/localhost. | Permintaan tim: fitur absen foto ikut diperagakan. Data tidak boleh di masa depan. |
| D-3 | Antrean demo dibiarkan terbuka: 2 permintaan menunggu persetujuan pemilik, 1 permintaan disetujui menunggu dikirim gudang, 1 kiriman menunggu dikonfirmasi outlet, serta pengeluaran 2 hari terakhir masih menunggu verifikasi. | Setiap peran punya sesuatu untuk ditunjukkan. |
| D-4 | Foto absen, nota, dan kondisi outlet di data demo adalah gambar placeholder buatan GD (wajah berinisial, nota, gerobak), bukan foto asli. | Tidak boleh mengarang data asli; 1×1 piksel sebelumnya tampil sebagai kotak merah. |
| D-5 | **Demo di Render (pilihan B):** database production `tahugo` (TiDB) **sementara dipakai untuk demo/UAT**. Data demo diisi dari laptop dengan `php artisan db:seed --env=demo --force` (file `.env.demo`, di-`.gitignore`; foto langsung ke Supabase Storage lewat `UPLOADS_DISK=s3`). Selama masa demo: akun demo memakai password bersama tim (bukan `password`), dan database **tidak boleh** dipakai untuk transaksi asli. H-1 presentasi: `migrate:fresh --seed --env=demo` + hapus folder foto lama di Supabase Storage. **Go-live:** `migrate:fresh --env=render` (tanpa seed) → seeder master dengan `--class` → buat akun owner asli → kosongkan bucket Supabase Storage → hapus `.env.demo` → ganti password TiDB. | `DemoSeeder` menolak berjalan di `production`, jadi dijalankan dari laptop dengan environment `demo`. Pengaman `DB::prohibitDestructiveCommands` tidak aktif di environment itu, sehingga perintah penghapus hanya dijalankan sesuai jadwal di atas. |
| D-6 | **Variasi data demo** (untuk presentasi): jumlah transaksi per hari = 22 × faktor hari (akhir pekan lebih ramai, Senin paling sepi) × faktor outlet (FJI 1,25; BKK 0,85) × tren naik 1,5%/hari ± 15%. Transaksi menumpuk di jam ramai (11–14 dan 16–19). Komposisi kanal per outlet (BKK lebih banyak lewat platform); paket lebih laris di akhir pekan. **2 penjaga per outlet** (`outlet_fji2`, `outlet_bkk2`, hanya di seeder dev) bergantian shift; hari ini selalu giliran penjaga pertama. ~20% terlambat, ~10% pulang cepat (masing-masing minimal sekali). **1 hari libur per outlet** (FJI 9 hari lalu, BKK 5 hari lalu). Pembelian gudang dipecah per pemasok dengan harga ±8%; pengeluaran usaha (sewa, listrik, internet, gaji mingguan) dicatat pemilik di dalam periode. Target omzet placeholder BKK Rp10.000.000. Semua nama, nominal, dan pemasok adalah placeholder `(demo)`. | Data demo sebelumnya terlalu seragam sehingga dashboard, tren, kinerja outlet, dan absensi kurang terlihat bedanya saat presentasi. |
