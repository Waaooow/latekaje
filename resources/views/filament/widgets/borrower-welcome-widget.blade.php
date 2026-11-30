<x-filament-widgets::widget>
    <div class="lk-borrower-hero">
        <div class="lk-borrower-hero-top">
            <div class="lk-borrower-identity">
                <div class="lk-borrower-badges">
                    <span class="lk-pill lk-pill-amber">{{ $memberTypeLabel }}</span>
                    @if (filled($borrowerGroup))
                        <span class="lk-pill lk-pill-info">{{ $borrowerGroup }}</span>
                    @endif
                    @if (filled($userCode))
                        <span class="lk-pill lk-pill-neutral">ID: {{ $userCode }}</span>
                    @endif
                </div>
                <h2 class="lk-borrower-title">{{ $greeting }}, {{ $userName }}</h2>
                <p class="lk-borrower-sub">
                    Portal Peminjaman Mandiri Jurusan TJKT — scan QR alat lewat kamera HP untuk meminjam, mengecek detail, atau mengembalikan perangkat praktik.
                </p>
            </div>

            <div class="lk-borrower-actions">
                <a href="{{ $borrowUrl }}" class="lk-btn lk-btn-primary lk-borrower-cta">
                    <x-filament::icon icon="heroicon-o-qr-code" class="h-5 w-5" />
                    <span>Pinjam Alat</span>
                </a>
                <a href="{{ $scanLookupUrl }}" class="lk-btn lk-btn-secondary lk-borrower-cta">
                    <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-5 w-5" />
                    <span>Cek Alat (Scan QR)</span>
                </a>
                <a href="{{ $loansIndexUrl }}" class="lk-btn lk-btn-secondary lk-borrower-cta">
                    <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-5 w-5" />
                    <span>Semua Riwayat</span>
                </a>
            </div>
        </div>

        @if ($overdueLoan && $overdueReturnUrl)
            <div class="lk-borrower-alert lk-borrower-alert--danger">
                <div class="lk-borrower-alert-body">
                    <strong>Ada pinjaman yang perlu segera dikembalikan:</strong>
                    <span>
                        {{ $overdueLoan->displayCode() }} — {{ $overdueLoan->itemsSummary() }}
                        @if ($overdueLoan->isLongTerm() && $overdueLoan->due_at)
                            (jatuh tempo {{ $overdueLoan->due_at->format('d M Y') }})
                        @elseif ($overdueLoan->tanggal_pinjam)
                            (dipinjam {{ $overdueLoan->tanggal_pinjam->diffForHumans() }})
                        @endif
                    </span>
                </div>
                <a href="{{ $overdueReturnUrl }}" class="lk-btn lk-btn-primary lk-btn-sm">
                    Kembalikan Sekarang
                </a>
            </div>
        @elseif ($pendingVerificationCount > 0)
            <div class="lk-borrower-alert lk-borrower-alert--info">
                <div class="lk-borrower-alert-body">
                    <strong>{{ $pendingVerificationCount }} pengembalian menunggu verifikasi Toolman.</strong>
                    <span>Pastikan perangkat sudah diletakkan di meja loket Gudang TJKT agar segera diperiksa dan dilepas dari tanggungan Anda.</span>
                </div>
            </div>
        @endif

        <div class="lk-borrower-stats">
            <div class="lk-borrower-stat {{ $activeCount > 0 ? 'is-warning' : 'is-clean' }}">
                <span class="lk-borrower-stat-label">Sedang Dipinjam</span>
                <strong class="lk-borrower-stat-value">{{ number_format($activeCount) }}</strong>
                <span class="lk-borrower-stat-note">
                    {{ $activeCount > 0 ? 'Tanggungan aktif saat ini' : 'Tidak ada tanggungan aktif' }}
                </span>
            </div>

            <div class="lk-borrower-stat {{ $pendingCount > 0 ? 'is-info' : '' }}">
                <span class="lk-borrower-stat-label">Menunggu ACC / Verifikasi</span>
                <strong class="lk-borrower-stat-value">{{ number_format($pendingCount) }}</strong>
                <span class="lk-borrower-stat-note">
                    {{ $pendingApprovalCount }} ACC · {{ $pendingVerificationCount }} verifikasi fisik
                </span>
            </div>

            <div class="lk-borrower-stat is-success">
                <span class="lk-borrower-stat-label">Riwayat Selesai</span>
                <strong class="lk-borrower-stat-value">{{ number_format($returnedCount) }}</strong>
                <span class="lk-borrower-stat-note">Peminjaman telah dikembalikan</span>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
