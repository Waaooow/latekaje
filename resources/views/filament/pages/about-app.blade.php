<x-filament-panels::page>
    <div class="lk-about-shell">
        {{-- 1. HERO IDENTITAS APLIKASI --}}
        <div class="lk-card lk-about-hero">
            <div class="lk-about-brand">
                <img src="/images/logo.png" alt="Logo LATEKAJE" class="lk-about-logo" />
                <div>
                    <div class="lk-about-badges">
                        <span class="lk-pill lk-pill-amber">{{ __('common.about_version', ['version' => \App\Filament\Pages\AboutApp::APP_VERSION]) }}</span>
                        <span class="lk-pill lk-pill-info">Jurusan TJKT · SMK Walisongo Pecangaan</span>
                    </div>
                    <h2 class="lk-about-title">LATEKAJE — Layanan Inventaris & Peminjaman Alat TJKT</h2>
                    <p class="lk-about-lead">
                        {{ __('common.about_body') }}
                        Dirancang khusus untuk ketertiban aset laboratorium, bengkel fiber optik, ruang server, serta kemudahan peminjaman harian maupun proyek PJBL bagi siswa, guru, dan karyawan.
                    </p>
                </div>
            </div>
        </div>

        {{-- 2. MODUL & FITUR UTAMA --}}
        <div class="lk-card">
            <h3 class="lk-card-title">Modul & Kemampuan Utama v4</h3>
            <p class="lk-card-sub">Seluruh siklus pengelolaan barang jurusan dari pengadaan sampai servis tercatat secara terpadu.</p>

            <div class="lk-about-grid">
                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">01</span>
                        <strong>Inventaris 3 Klasifikasi & 9 Kategori TJKT</strong>
                    </div>
                    <p>
                        Memisahkan <strong>Unit Satuan ber-QR</strong> (<code>TJKT-&lt;KAT&gt;-####</code>),
                        <strong>Wadah Pinjam Massal</strong> (1 QR/kontainer berbasis qty), dan
                        <strong>Bahan Habis Pakai (BHP)</strong> dengan peringatan stok menipis. Mendukung status <em>Terpasang Tetap</em> (ruangan / komponen dalam PC) &amp; <em>Afkir</em>.
                    </p>
                </div>

                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">02</span>
                        <strong>Barang Masuk & Sumber Anggaran</strong>
                    </div>
                    <p>
                        Mencatat batch pengadaan baru maupun inventaris lama (BOS, Banpem, Komite, CSR) dalam 1 form rombongan lengkap dengan galeri foto fisik privat, pembuatan kode QR otomatis, detail unit/BHP per batch, serta pembatalan batch secara atomik.
                    </p>
                </div>

                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">03</span>
                        <strong>Cetak Stiker QR Multi-Printer</strong>
                    </div>
                    <p>
                        5 preset monokrom (<code>#000000</code>, header <code>INVENTARIS TJKT</code>) untuk pita thermal <strong>Brother PT-P750W</strong> (12mm &amp; 24mm Putih/Kuning) maupun cetak hemat di kertas <strong>A4 / F4 / A3</strong> dengan Offset Slot, Export <strong>Excel (<code>.xlsx</code>) &amp; CSV P-touch Editor</strong>, pelacakan status cetak, serta opsi tampilkan lokasi.
                    </p>
                </div>

                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">04</span>
                        <strong>Keranjang Pinjam 1 Layar & Kit 1× Scan</strong>
                    </div>
                    <p>
                        Peminjaman cepat gaya keranjang (<code>scan → scan → Pinjam</code>) ramah <strong>USB 2D QR Scanner</strong> dan <strong>Kamera HP</strong> tanpa PIN 6 digit. Dapat mencampur Unit Satuan, <strong>Kit Custom 1× Scan</strong> (<code>TJKT-KIT-####</code>), dan Wadah Massal, mendukung mode <strong>Harian</strong> vs <strong>Jangka Panjang (PJBL)</strong> serta <strong>ACC Selektif</strong> alat kritis.
                    </p>
                </div>

                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">05</span>
                        <strong>Pengembalian Parsial, Foto Kamera & Tiket Servis</strong>
                    </div>
                    <p>
                        Mendukung pengembalian penuh maupun parsial bertahap. Mode mandiri mewajibkan scan ulang QR &amp; foto bukti langsung dari kamera HP menuju <strong>Antrean Verifikasi KKK/Toolman</strong>. Kerusakan barang otomatis membuka <strong>Tiket Servis</strong> (<code>SRVS-YYYY-####</code>) dan mengkarantina unit ke Gudang TJKT.
                    </p>
                </div>

                <div class="lk-about-feature">
                    <div class="lk-about-feature-head">
                        <span class="lk-pill lk-pill-amber">06</span>
                        <strong>Akun Terpadu, Tata Kelola & Audit Log</strong>
                    </div>
                    <p>
                        Satu pintu <strong>Akun &amp; Pengguna</strong> dengan domain <code>@smkw9jepara.sch.id</code>, login NIS/NIP + password awal <code>DDMMYYYY</code>, delegasi sementara KKK → Toolman, penyimpanan foto privat terproteksi, dan <strong>Audit Log permanen</strong> (<em>append-only</em>) berbasis peran.
                    </p>
                </div>
            </div>
        </div>

        {{-- 3. ALUR CEPAT PENGGUNAAN & STRUKTUR PERAN --}}
        <div class="lk-about-two-col">
            <div class="lk-card">
                <h3 class="lk-card-title">Panduan Singkat Penggunaan</h3>
                <ol class="lk-about-steps">
                    <li>
                        <strong>Login Akun Sekolah</strong> — Siswa, Guru, &amp; Karyawan masuk memakai <strong>NIS / NIP</strong> (atau email <code>@smkw9jepara.sch.id</code>) dengan password awal tanggal lahir format <code>DDMMYYYY</code>, lalu ubah password pada menu Profil.
                    </li>
                    <li>
                        <strong>Pinjam Alat di Keranjang 1 Layar</strong> — Buka <em>Peminjaman → Pinjam Alat</em>, scan QR Unit / Kit / Wadah Massal (USB Scanner atau Kamera HP). Alat rutin langsung aktif; alat kritis &amp; PJBL menunggu ACC KKK/Toolman.
                    </li>
                    <li>
                        <strong>Pengembalian (Penuh / Parsial)</strong> — Klik <em>Kembalikan</em>, scan ulang QR barang yang dikembalikan. Peminjam mandiri wajib mengambil foto bukti kamera langsung lalu menunggu verifikasi fisik oleh Toolman/KKK.
                    </li>
                    <li>
                        <strong>Penanganan Kerusakan</strong> — Bila alat bermasalah saat kembali atau cek rutin, ubah kondisi/buka <em>Tiket Kerusakan &amp; Servis</em> agar unit otomatis dikarantina hingga selesai diperbaiki atau diajukan Afkir.
                    </li>
                </ol>
            </div>

            <div class="lk-card">
                <h3 class="lk-card-title">Struktur Peran & Kewenangan</h3>
                <div class="lk-about-table-wrap">
                    <table class="lk-about-table">
                        <thead>
                            <tr>
                                <th>Peran</th>
                                <th>Cakupan Kewenangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><span class="lk-pill lk-pill-danger">Super Admin</span></td>
                                <td>Administrasi sistem penuh, ACL, pengaturan notifikasi/WA, tutup paksa darurat, &amp; seluruh audit log.</td>
                            </tr>
                            <tr>
                                <td><span class="lk-pill lk-pill-amber">KKK (Ketua Jurusan)</span></td>
                                <td>Pengelolaan master inventaris, sumber anggaran &amp; pengadaan, delegasi ke Toolman, ACC alat kritis/PJBL, verifikasi kembali, persetujuan Afkir, &amp; laporan manajerial.</td>
                            </tr>
                            <tr>
                                <td><span class="lk-pill lk-pill-info">Toolman (Teknisi)</span></td>
                                <td>Operasional harian Gudang TJKT, input pinjam/kembali cepat, ACC kritis &amp; verifikasi foto, kelola Kit/Wadah/BHP, cetak QR, servis tiket, serta kelola peminjam &amp; rotasi Admin Prakerin.</td>
                            </tr>
                            <tr>
                                <td><span class="lk-pill lk-pill-success">Admin Prakerin</span></td>
                                <td>Membantu operasional loket (input pinjam/kembali reguler, pendataan unit/BHP, cetak QR) tanpa wewenang ACC kritis, verifikasi, hapus permanen, maupun data anggaran.</td>
                            </tr>
                            <tr>
                                <td><span class="lk-pill" style="background:var(--lk-code-bg);color:var(--lk-text);">Peminjam</span></td>
                                <td>Siswa, Guru, &amp; Karyawan: cek riwayat pinjaman sendiri, pinjam mandiri via HP, dan pengembalian mandiri wajib QR &amp; foto kamera.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- 4. INFORMASI INSTITUSI & TEKNIS --}}
        <div class="lk-card">
            <h3 class="lk-card-title">Informasi Sistem & Pengembang</h3>
            <div class="lk-about-meta-grid">
                <div class="lk-about-meta-item">
                    <span class="lk-about-meta-label">Satuan Pendidikan</span>
                    <strong>SMK Walisongo Pecangaan — Jepara</strong>
                </div>
                <div class="lk-about-meta-item">
                    <span class="lk-about-meta-label">Program / Konsentrasi Keahlian</span>
                    <strong>Teknik Jaringan Komputer dan Telekomunikasi (TJKT)</strong>
                </div>
                <div class="lk-about-meta-item">
                    <span class="lk-about-meta-label">Pengelola & Pengembang</span>
                    <strong>Jurusan TJKT · LTFN Project</strong>
                </div>
                <div class="lk-about-meta-item">
                    <span class="lk-about-meta-label">Ruang Layanan Terkelola</span>
                    <strong>Gudang TJKT, Kantor TJKT, Lab TJKT, Lab KKPI, Lab FO, &amp; Server Room</strong>
                </div>

                @if ($this->showTechnicalInfo)
                    @foreach ($this->technicalSpecs as $label => $value)
                        <div class="lk-about-meta-item">
                            <span class="lk-about-meta-label">{{ $label }}</span>
                            <strong>{{ $value }}</strong>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
