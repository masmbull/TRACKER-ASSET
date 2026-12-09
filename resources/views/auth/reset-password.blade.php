<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset password — TRACKER-ASSET</title>
    @vite(['resources/js/app.js'])
    {{ \Illuminate\Support\Facades\Vite::fonts('lato') }}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <script>
        try { if (localStorage.getItem('darkMode') === 'true') document.documentElement.classList.add('dark'); } catch(e){}
    </script>
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
        body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:28px 16px;background:#EBEEF3;font-family:"Lato","Segoe UI",ui-sans-serif,system-ui,sans-serif;-webkit-font-smoothing:antialiased;color:#111827;}
        html.dark body{background:#151c2b;color:#f1f5f9;}
        .rp{width:100%;max-width:420px;background:#fff;border-radius:16px;box-shadow:0 18px 40px rgba(17,24,39,.10);padding:36px 34px;}
        html.dark .rp{background:#1b2436;box-shadow:0 18px 40px rgba(0,0,0,.35);}
        .rp-brand{display:flex;align-items:center;gap:12px;margin-bottom:26px;}
        .rp-brand img{width:42px;height:42px;border-radius:9px;}
        .rp-brand strong{display:block;font-size:19px;font-weight:800;letter-spacing:-.02em;}
        .rp-brand span{font-size:11px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#4276E0;}
        h1{font-size:19px;font-weight:800;letter-spacing:-.02em;margin-bottom:6px;}
        p.sub{font-size:13px;color:#6b7280;line-height:1.5;margin-bottom:22px;}
        html.dark p.sub{color:#94a3b8;}
        label{display:block;font-size:12px;font-weight:700;margin-bottom:6px;color:#374151;}
        html.dark label{color:#cbd5e1;}
        input{width:100%;height:44px;border:1px solid #d7dce5;border-radius:9px;padding:0 13px;font-size:14px;font-family:inherit;background:#fff;color:inherit;margin-bottom:14px;}
        input:focus{outline:none;border-color:#4276E0;box-shadow:0 0 0 3px rgba(66,118,224,.15);}
        html.dark input{background:#151c2b;border-color:#334155;}
        button{width:100%;height:46px;border:0;border-radius:9px;background:#4276E0;color:#fff;font-size:14px;font-weight:800;font-family:inherit;cursor:pointer;margin-top:6px;}
        button:hover{background:#3563c4;}
        .err{font-size:12.5px;color:#dc2626;margin-bottom:14px;line-height:1.4;}
        .ok{font-size:13px;color:#166534;background:#ecfdf3;border:1px solid #abefc6;border-radius:9px;padding:11px 13px;margin-bottom:16px;line-height:1.45;}
        .back{display:inline-block;margin-top:18px;font-size:13px;font-weight:700;color:#4276E0;text-decoration:none;}
        .back:hover{text-decoration:underline;}
    </style>
</head>
<body>
    <main class="rp">
        <div class="rp-brand">
            <img src="{{ asset('images/mito-icon.png') }}" alt="">
            <div>
                <strong>TRACKER-ASSET</strong>
                <span>MITO GROUP</span>
            </div>
        </div>

        <h1>Reset your password</h1>
        <p class="sub">Choose a new password for your account.</p>

        @if($errors->any())
            <div class="err">
                @foreach($errors->all() as $error){{ $error }}<br>@endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email">

            <label for="password">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" autofocus>

            <label for="password_confirmation">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">

            <button type="submit">Save new password</button>
        </form>

        <a class="back" href="{{ route('login') }}">← Back to sign in</a>
    </main>
</body>
</html>
