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
        html,body{height:100%;}
        body{
            min-height:100vh;display:flex;align-items:center;justify-content:center;padding:28px 16px;
            background:radial-gradient(1200px 600px at 50% -10%,#E3EBFA 0%,#EBEEF3 45%,#EBEEF3 100%);
            font-family:"Lato","Segoe UI",ui-sans-serif,system-ui,sans-serif;
            -webkit-font-smoothing:antialiased;color:#111827;
        }
        html.dark body{
            background:radial-gradient(1200px 600px at 50% -10%,#1b2740 0%,#151c2b 45%,#151c2b 100%);
            color:#f1f5f9;
        }

        /* ── shell ── */
        .rp-shell{width:100%;max-width:440px;}

        .rp-brand{display:flex;align-items:center;gap:13px;margin-bottom:20px;}
        .rp-brand img{width:46px;height:46px;border-radius:10px;box-shadow:0 2px 12px rgba(66,118,224,.25);}
        .rp-brand strong{display:block;font-size:21px;font-weight:800;letter-spacing:-.02em;line-height:1.1;}
        .rp-brand span{font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#4276E0;}

        .rp{
            background:#fff;border:1px solid #d8dce6;border-radius:10px;
            box-shadow:0 18px 44px rgba(16,24,40,.12),0 2px 6px rgba(16,24,40,.05);
            padding:34px 32px 28px;
            animation:rp-card-in .55s cubic-bezier(.2,.8,.2,1) both;
        }
        html.dark .rp{background:#1b2436;border-color:#2a3349;box-shadow:0 18px 44px rgba(0,0,0,.4);}

        .rp-icon{
            width:44px;height:44px;border-radius:10px;background:#EEF4FD;color:#4276E0;
            display:flex;align-items:center;justify-content:center;margin-bottom:14px;
            animation:rp-pop .5s cubic-bezier(.2,.8,.2,1) both;
        }
        html.dark .rp-icon{background:rgba(66,118,224,.18);color:#648DF5;}

        h1{font-size:19px;font-weight:800;letter-spacing:-.02em;margin-bottom:6px;animation:rp-rise .45s ease-out .05s both;}
        p.sub{font-size:13px;color:#6b7280;line-height:1.5;margin-bottom:22px;animation:rp-rise .45s ease-out .1s both;}
        html.dark p.sub{color:#94a3b8;}

        .err{
            font-size:12.5px;color:#dc2626;line-height:1.45;
            background:#FEF3F2;border:1px solid #FECDCA;border-radius:8px;
            padding:10px 12px;margin-bottom:16px;
            animation:rp-shake .45s ease-in-out;
        }
        html.dark .err{background:rgba(240,68,56,.1);border-color:rgba(240,68,56,.3);color:#f87171;}

        /* ── fields: same underline language as the login page ── */
        .rp-field{
            display:flex;align-items:center;gap:10px;
            border-bottom:1.5px solid #cdd2dc;
            padding:10px 0 8px;margin-bottom:18px;
            transition:border-color .15s;
            animation:rp-rise .45s ease-out both;
        }
        .rp-field:nth-of-type(1){animation-delay:.14s;}
        .rp-field:nth-of-type(2){animation-delay:.2s;}
        .rp-field:nth-of-type(3){animation-delay:.26s;}
        .rp-field:focus-within{border-bottom-color:#4276E0;}
        html.dark .rp-field{border-color:#3a4560;}
        html.dark .rp-field:focus-within{border-color:#4276E0;}

        .rp-field .f-icon{flex-shrink:0;color:#9ba5b4;transition:color .15s,transform .15s;}
        .rp-field:focus-within .f-icon{color:#4276E0;transform:scale(1.1);}

        .rp-field input{
            flex:1;min-width:0;border:none;outline:none;background:transparent;
            font-size:15px;color:#111827;font-family:inherit;padding:0;height:26px;
        }
        .rp-field input::placeholder{color:#b2bac6;}
        html.dark .rp-field input{color:#e2e8f0;}
        html.dark .rp-field input::placeholder{color:#4a5568;}

        .f-toggle{
            flex-shrink:0;background:none;border:none;padding:0;cursor:pointer;
            color:#9ba5b4;display:flex;align-items:center;transition:color .15s;
        }
        .f-toggle:hover{color:#4276E0;}

        .hint{font-size:11.5px;font-weight:600;margin:-12px 0 14px;line-height:1.4;display:none;}
        .hint.show{display:block;animation:rp-rise .25s ease-out;}
        .hint.bad{color:#dc2626;}
        .hint.good{color:#16a34a;}
        html.dark .hint.bad{color:#f87171;}
        html.dark .hint.good{color:#4ade80;}

        /* ── strength meter ── */
        .strength{margin:-10px 0 16px;}
        .strength-track{height:5px;border-radius:999px;background:#e5e9f0;overflow:hidden;}
        html.dark .strength-track{background:#2a3349;}
        .strength-fill{
            height:100%;width:0;border-radius:999px;background:#ef4444;
            transition:width .35s cubic-bezier(.2,.8,.2,1),background-color .35s;
        }
        .strength-label{display:flex;justify-content:space-between;margin-top:5px;font-size:11px;font-weight:700;color:#9ba5b4;min-height:14px;}

        .submit{
            width:100%;height:44px;border:0;border-radius:6px;
            background:#4276E0;color:#fff;font-size:14px;font-weight:800;font-family:inherit;
            cursor:pointer;margin-top:4px;position:relative;overflow:hidden;
            transition:background .15s,transform .1s;
            display:inline-flex;align-items:center;justify-content:center;gap:8px;
        }
        .submit:hover{background:#3563c4;}
        .submit:active{transform:translateY(1px);}
        .submit:disabled{opacity:.7;cursor:progress;}
        .submit::after{
            content:"";position:absolute;top:0;bottom:0;left:-70%;width:45%;
            background:linear-gradient(100deg,transparent,rgba(255,255,255,.35),transparent);
            transform:skewX(-18deg);transition:left .45s ease;pointer-events:none;
        }
        .submit:hover::after{left:125%;}

        .back{
            display:inline-flex;align-items:center;gap:5px;margin-top:18px;
            font-size:13px;font-weight:700;color:#4276E0;text-decoration:none;transition:gap .15s;
        }
        .back:hover{gap:2px;text-decoration:underline;}

        .spin{animation:rp-spin .7s linear infinite;}
        @keyframes rp-spin{to{transform:rotate(360deg);}}

        /* ── motion ── */
        @keyframes rp-card-in{from{opacity:0;transform:translateY(16px) scale(.985);}to{opacity:1;transform:none;}}
        @keyframes rp-rise{from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:none;}}
        @keyframes rp-pop{0%{transform:scale(.4);opacity:0;}70%{transform:scale(1.08);}100%{transform:scale(1);opacity:1;}}
        @keyframes rp-shake{10%,90%{transform:translateX(-1px);}20%,80%{transform:translateX(2px);}30%,50%,70%{transform:translateX(-3px);}40%,60%{transform:translateX(3px);}}

        @media (prefers-reduced-motion:reduce){
            *,*::before,*::after{
                animation-duration:.001ms !important;
                animation-iteration-count:1 !important;
                transition-duration:.001ms !important;
            }
        }
    </style>
</head>
<body>
    <div class="rp-shell">
        <div class="rp-brand">
            <img src="{{ asset('images/mito-icon.png') }}" alt="MITO">
            <div>
                <strong>TRACKER-ASSET</strong>
                <span>MITO Group · IT Asset Operations</span>
            </div>
        </div>

        <main class="rp">
            <div class="rp-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
            </div>

            <h1>Reset your password</h1>
            <p class="sub">Choose a new password for your account.</p>

            @if($errors->any())
                <div class="err" role="alert">
                    @foreach($errors->all() as $error){{ $error }}<br>@endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('password.store') }}" id="reset-form">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="rp-field">
                    <svg class="f-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
                    </svg>
                    <input id="email" type="email" name="email" value="{{ old('email', $email) }}" placeholder="Email"
                           required autocomplete="email">
                </div>

                <div class="rp-field">
                    <svg class="f-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <input id="password" type="password" name="password" placeholder="New password"
                           required autocomplete="new-password" autofocus>
                    <button type="button" class="f-toggle" data-toggle="password" aria-label="Show or hide password">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                            <line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
                    </button>
                </div>

                <div class="strength" id="strength" hidden>
                    <div class="strength-track"><div class="strength-fill" id="strength-fill"></div></div>
                    <div class="strength-label"><span>Password strength</span><span id="strength-text">–</span></div>
                </div>

                <div class="rp-field">
                    <svg class="f-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><path d="m9 16 2 2 4-4"/>
                    </svg>
                    <input id="password_confirmation" type="password" name="password_confirmation"
                           placeholder="Confirm new password" required autocomplete="new-password">
                    <button type="button" class="f-toggle" data-toggle="password_confirmation" aria-label="Show or hide password">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                            <line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
                    </button>
                </div>

                <div class="hint" id="match-hint"></div>

                <button type="submit" class="submit" id="submit-btn">Save new password</button>
            </form>

            <a class="back" href="{{ route('login') }}">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m15 18-6-6 6-6"/></svg>
                Back to sign in
            </a>
        </main>
    </div>

    <script>
    (function () {
        'use strict';

        const pw       = document.getElementById('password');
        const confirm  = document.getElementById('password_confirmation');
        const meter    = document.getElementById('strength');
        const fill     = document.getElementById('strength-fill');
        const label    = document.getElementById('strength-text');
        const match    = document.getElementById('match-hint');
        const form     = document.getElementById('reset-form');
        const submit   = document.getElementById('submit-btn');

        // One toggle per field: the eye icon flips the input between password
        // and text and keeps focus, so the operator can check what they typed.
        document.querySelectorAll('.f-toggle[data-toggle]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.toggle);
                if (!input) return;
                input.type = input.type === 'password' ? 'text' : 'password';
                btn.style.color = input.type === 'text' ? '#4276E0' : '';
                input.focus();
            });
        });

        // Strength: five independent signals, so "P@ss1" scores low no matter
        // how many character classes it touches.
        function score(value) {
            if (!value) return 0;
            let points = 0;
            if (value.length >= 8) points++;
            if (value.length >= 12) points++;
            if (/[a-z]/.test(value) && /[A-Z]/.test(value)) points++;
            if (/\d/.test(value)) points++;
            if (/[^A-Za-z0-9]/.test(value)) points++;
            return points;
        }

        const levels = [
            { text: 'Sangat lemah', color: '#ef4444' },
            { text: 'Sangat lemah', color: '#ef4444' },
            { text: 'Lemah',        color: '#f97316' },
            { text: 'Sedang',       color: '#eab308' },
            { text: 'Kuat',         color: '#22c55e' },
            { text: 'Sangat kuat',  color: '#16a34a' },
        ];

        function renderStrength() {
            const value = pw.value;
            meter.hidden = value.length === 0;
            if (!value) return;

            const level = levels[score(value)];
            fill.style.width = (score(value) / 5 * 100) + '%';
            fill.style.backgroundColor = level.color;
            label.textContent = level.text;
            label.style.color = level.color;
        }

        function renderMatch() {
            match.classList.remove('show', 'bad', 'good');

            if (!confirm.value) return;

            if (confirm.value !== pw.value) {
                match.textContent = 'Passwords do not match.';
                match.classList.add('show', 'bad');
            } else {
                match.textContent = 'Passwords match.';
                match.classList.add('show', 'good');
            }
        }

        pw.addEventListener('input', () => { renderStrength(); renderMatch(); });
        confirm.addEventListener('input', renderMatch);

        form.addEventListener('submit', () => {
            submit.disabled = true;
            submit.innerHTML = '<svg class="spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Saving…';
        });
    })();
    </script>
</body>
</html>
