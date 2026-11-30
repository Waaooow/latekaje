<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="/images/favicon.png">
    <title>Mode Perawatan — LATEKAJE TJKT</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
            background: radial-gradient(circle at top, #13233d 0%, #0b1220 65%, #070d19 100%);
            color: #f8fafc;
        }
        .card {
            width: 100%;
            max-width: 480px;
            background: #0f172a;
            border: 1px solid #1e3a5f;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .accent {
            height: 5px;
            background: linear-gradient(90deg, #22d3ee 0%, #3b82f6 50%, #f59e0b 100%);
        }
        .inner {
            padding: 2rem 1.75rem 1.75rem;
            text-align: center;
        }
        .logo {
            height: 44px;
            width: auto;
            border-radius: 8px;
            margin-bottom: 1.1rem;
        }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: rgba(245, 158, 11, 0.16);
            border: 1px solid rgba(245, 158, 11, 0.45);
            color: #fcd34d;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            margin-bottom: 1rem;
        }
        h1 {
            font-size: 1.45rem;
            font-weight: 800;
            color: #ffffff;
            margin-bottom: 0.65rem;
            line-height: 1.25;
        }
        .desc {
            font-size: 0.94rem;
            line-height: 1.6;
            color: #cbd5e1;
            margin-bottom: 1.35rem;
        }
        .info-box {
            background: rgba(30, 41, 59, 0.75);
            border: 1px solid #233554;
            border-radius: 12px;
            padding: 0.85rem 1rem;
            font-size: 0.82rem;
            color: #94a3b8;
            line-height: 1.5;
            margin-bottom: 1.4rem;
        }
        .info-box strong { color: #e2e8f0; }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.65rem;
            justify-content: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0.65rem 1.15rem;
            border-radius: 10px;
            font-size: 0.86rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: opacity 0.15s ease, transform 0.15s ease;
        }
        .btn:hover { opacity: 0.92; }
        .btn-primary {
            background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%);
            color: #ffffff;
        }
        .btn-ghost {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(148, 163, 184, 0.28);
            color: #e2e8f0;
        }
        .footer {
            border-top: 1px solid #1e293b;
            padding: 0.85rem 1.25rem;
            font-size: 0.76rem;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="accent"></div>
        <div class="inner">
            <img src="/images/logo.png" alt="LATEKAJE" class="logo">
            <div>
                <span class="pill">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    Mode Perawatan Aktif
                </span>
            </div>
            <h1>Sistem Sedang Dalam Perawatan</h1>
            <p class="desc">
                {{ $maintenanceMessage ?? 'Sistem LATEKAJE TJKT sedang dalam pemeliharaan berkala. Silakan kembali beberapa saat lagi.' }}
            </p>

            <div class="info-box">
                @if(!empty($isAuthenticatedNonBypass))
                    Anda saat ini masuk dengan akun non-pengelola. Selama perawatan berlangsung, akses sementara hanya dibuka untuk <strong>Super Admin, KKK, dan Toolman</strong>.
                @else
                    Akses sementara dibuka khusus untuk <strong>Super Admin, KKK (Ketua Jurusan), dan Toolman</strong>. Untuk peminjaman mendesak, silakan hubungi petugas di <strong>Ruang Gudang TJKT</strong>.
                @endif
            </div>

            <div class="actions">
                <a href="{{ url('/') }}" class="btn btn-primary">Muat Ulang</a>

                @if(!empty($isAuthenticatedNonBypass))
                    <form method="POST" action="{{ url('/admin/logout') }}" style="display:inline;">
                        @csrf
                        <button type="submit" class="btn btn-ghost">Keluar &amp; Masuk Pengelola</button>
                    </form>
                @else
                    <a href="{{ url('/admin/login') }}" class="btn btn-ghost">Masuk Pengelola</a>
                @endif
            </div>
        </div>
        <div class="footer">
            LATEKAJE v4 &middot; Inventaris &amp; Peminjaman Alat TJKT — SMK Walisongo Pecangaan
        </div>
    </div>
</body>
</html>
