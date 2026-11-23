{{--
    Halaman MANDIRI: tanpa sidebar, topbar, dan pemilih toko — kartu di tengah dengan
    gaya yang sama seperti halaman login (auth/login.blade.php). Dipakai untuk halaman
    yang harus diselesaikan dulu sebelum aplikasi bisa dipakai, mis. wajib ganti
    password sementara (akun/password.blade.php).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - Glacier</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('images/favicon-512.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/favicon-180.png') }}">
    <link rel="stylesheet" href="{{ asset('css/bootstrap-icons.css') }}">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

        :root {
            --teal-900: #00384a;
            --teal-800: #004f5f;
            --teal-700: #006275;
            --teal-300: #38c5d8;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            padding: 32px 16px;
            background:
                radial-gradient(circle at 85% 10%, rgba(56,197,216,.18) 0%, transparent 40%),
                #eef4f5;
        }

        .card {
            background: #ffffff;
            border-radius: 20px;
            padding: 40px 36px;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 10px 40px rgba(0,98,117,.10), 0 2px 8px rgba(0,0,0,.04);
            border: 1px solid #e6eef0;
        }

        .brand {
            display: flex; align-items: center; gap: 10px;
            font-size: 1.15rem; font-weight: 800; color: var(--teal-800);
            margin-bottom: 26px;
        }
        /* Logo Glacier berwarna PUTIH (dibuat untuk panel teal di halaman login) —
           di kartu putih ia diberi alas teal supaya terlihat. */
        .brand .logo-tile {
            width: 42px; height: 42px; border-radius: 12px; flex: none;
            background: linear-gradient(155deg, var(--teal-700), var(--teal-900));
            display: flex; align-items: center; justify-content: center;
        }
        .brand .brand-logo { height: 30px; width: auto; display: block; object-fit: contain; }
        .brand .ico {
            width: 38px; height: 38px; border-radius: 11px; background: #e6f4f6;
            display: flex; align-items: center; justify-content: center; font-size: 1.2rem;
        }

        .card-title {
            font-size: 1.5rem; font-weight: 800;
            color: #0f172a; margin-bottom: 4px; letter-spacing: -.01em;
        }
        .card-sub { font-size: .88rem; color: #64748b; margin-bottom: 20px; }
        .card-sub .uname { color: #94a3b8; }

        .note {
            display: flex; gap: 10px; align-items: flex-start;
            background: #fff8e6; border: 1.5px solid #fde3a7; color: #7a4b00;
            border-radius: 11px; padding: 12px 14px;
            font-size: .84rem; line-height: 1.5; margin-bottom: 22px;
        }
        .note i { font-size: 1.1rem; line-height: 1.2; }

        label {
            display: block;
            font-size: .82rem; font-weight: 600; color: #334155;
            margin-bottom: 7px;
        }
        .field { margin-bottom: 18px; }

        .input-wrap { position: relative; }
        .input-wrap .lead-ico {
            position: absolute; left: 13px; top: 50%; transform: translateY(-50%);
            color: #94a3b8; font-size: 1rem; pointer-events: none;
        }
        .input-wrap:focus-within .lead-ico { color: var(--teal-700); }

        input[type="password"],
        input[type="text"] {
            width: 100%;
            background: #f7f9fa;
            border: 1.5px solid #e2e8f0;
            border-radius: 11px;
            padding: 12px 44px 12px 42px;
            font-family: inherit; font-size: .92rem; color: #0f172a;
            outline: none;
            transition: border-color .18s, box-shadow .18s, background .18s;
        }
        input::placeholder { color: #b6c1cc; }
        input:focus {
            border-color: var(--teal-700);
            box-shadow: 0 0 0 3.5px rgba(0,98,117,.13);
            background: #fff;
        }
        input.is-invalid { border-color: #ef4444 !important; }
        .invalid-msg { font-size: .78rem; color: #ef4444; margin-top: 5px; }

        .eye-btn {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            background: none; border: none; cursor: pointer;
            color: #94a3b8; font-size: 1rem; padding: 0; line-height: 1;
            transition: color .15s;
        }
        .eye-btn:hover { color: var(--teal-700); }

        .btn-utama {
            width: 100%; padding: 13px; margin-top: 6px;
            background: linear-gradient(135deg, var(--teal-700), var(--teal-800));
            color: #fff; border: none; border-radius: 12px;
            font-family: inherit; font-size: .95rem; font-weight: 700; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            box-shadow: 0 6px 18px rgba(0,98,117,.25);
            transition: filter .18s, transform .1s;
        }
        .btn-utama:hover  { filter: brightness(1.08); }
        .btn-utama:active { transform: scale(.985); }

        .btn-keluar {
            width: 100%; padding: 11px; margin-top: 12px;
            background: #fff; color: #64748b;
            border: 1.5px solid #e2e8f0; border-radius: 12px;
            font-family: inherit; font-size: .88rem; font-weight: 600; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            transition: border-color .15s, color .15s;
        }
        .btn-keluar:hover { border-color: #cbd5e1; color: #334155; }

        @media (max-width: 480px) {
            .card { padding: 32px 22px; }
        }
    </style>
</head>
<body>

<div class="card">
    <div class="brand">
        @if(file_exists(public_path('images/logo.png')))
            <span class="logo-tile"><img src="{{ asset('images/logo.png') }}" alt="Glacier" class="brand-logo"></span> Glacier
        @else
            <span class="ico">❄️</span> Glacier
        @endif
    </div>

    @yield('content')
</div>

@stack('scripts')
</body>
</html>
