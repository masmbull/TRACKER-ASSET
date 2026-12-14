<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in — TRACKER-ASSET</title>
    @vite(['resources/js/app.js'])
    {{ \Illuminate\Support\Facades\Vite::fonts('lato') }}
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <script>
        try { if (localStorage.getItem('darkMode') === 'true') document.documentElement.classList.add('dark'); } catch(e){}
    </script>
    <style>
/* ── RESET ── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;font-family:"Lato","Segoe UI",ui-sans-serif,system-ui,sans-serif;-webkit-font-smoothing:antialiased;}
body{background:#EBEEF3;}
html.dark body{background:#151c2b;}

/* ── SHELL ── */
.lp{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:28px 16px;}

/* ── HEADER ── */
.lp-hd{display:flex;align-items:center;gap:14px;margin-bottom:22px;width:100%;max-width:980px;}
.lp-hd img{width:52px;height:52px;border-radius:10px;box-shadow:0 2px 12px rgba(66,118,224,.25);flex-shrink:0;}
.lp-hd-name{font-size:26px;font-weight:800;letter-spacing:-.025em;line-height:1.1;color:#111827;}
html.dark .lp-hd-name{color:#f1f5f9;}
.lp-hd-org{font-size:12px;font-weight:600;letter-spacing:.07em;text-transform:uppercase;color:#4276E0;margin-top:3px;}

/* ── CARD ── */
.lp-card{width:100%;max-width:980px;min-height:460px;background:#fff;border:1px solid #d8dce6;border-radius:8px;box-shadow:0 4px 32px rgba(16,24,40,.10),0 1px 4px rgba(16,24,40,.06);display:flex;overflow:hidden;}
html.dark .lp-card{background:#1e2638;border-color:#2a3349;}

/* ── LEFT ── */
.lp-l{flex:1.1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:24px;padding:48px 44px;background:#f4f6fa;border-right:1px solid #e2e6ee;}
html.dark .lp-l{background:#192033;border-color:#2a3349;}
.lp-tagline{font-size:20px;font-weight:800;color:#111827;text-align:center;line-height:1.35;max-width:320px;letter-spacing:-.01em;}
html.dark .lp-tagline{color:#e2e8f0;}
.lp-svg{width:100%;max-width:340px;}
.lp-feats{list-style:none;display:flex;flex-direction:column;gap:9px;width:100%;max-width:320px;margin-top:4px;}
.lp-feats li{display:flex;align-items:center;gap:9px;font-size:13px;color:#4b5563;line-height:1.4;}
html.dark .lp-feats li{color:#94a3b8;}
.lp-feats li svg{flex-shrink:0;color:#4276E0;}

/* ── RIGHT ── */
.lp-r{width:380px;flex-shrink:0;display:flex;flex-direction:column;justify-content:center;padding:52px 44px;}

/* error/status */
.lp-err{font-size:13px;color:#dc2626;margin-bottom:16px;min-height:18px;line-height:1.4;}
html.dark .lp-err{color:#f87171;}
.lp-ok{color:#16a34a !important;}
html.dark .lp-ok{color:#4ade80 !important;}

/* ── EMAIL FIELD with domain dropdown ── */
.lp-email-wrap{
    display:flex;align-items:center;
    border-bottom:1.5px solid #cdd2dc;
    padding:9px 0 7px;
    margin-bottom:6px;
    transition:border-color .15s;
    gap:0;
}
.lp-email-wrap:focus-within{border-bottom-color:#4276E0;}
html.dark .lp-email-wrap{border-color:#3a4560;}
html.dark .lp-email-wrap:focus-within{border-color:#4276E0;}

.lp-email-icon{flex-shrink:0;color:#9ba5b4;margin-right:11px;transition:color .15s;}
.lp-email-wrap:focus-within .lp-email-icon{color:#4276E0;}

.lp-email-local{
    flex:1;min-width:0;
    border:none;outline:none;background:transparent;
    font-size:15px;color:#111827;font-family:inherit;padding:0;
}
.lp-email-local::placeholder{color:#b2bac6;}
html.dark .lp-email-local{color:#e2e8f0;}
html.dark .lp-email-local::placeholder{color:#4a5568;}

/* @ separator */
.lp-at{
    flex-shrink:0;font-size:15px;color:#9ba5b4;
    padding:0 4px 0 2px;user-select:none;
}

/* ── CUSTOM DOMAIN PILL ── */
.lp-domain{
    position:relative;flex-shrink:0;
}
.lp-domain-btn{
    display:inline-flex;align-items:center;gap:5px;
    background:#EEF4FD;border:1px solid #BFD3FD;border-radius:20px;
    padding:3px 8px 3px 10px;
    font-size:13px;font-weight:700;color:#264CA0;
    cursor:pointer;user-select:none;
    transition:background .12s,border-color .12s;
    white-space:nowrap;
}
.lp-domain-btn:hover{background:#DCE7FE;border-color:#93B2FA;}
html.dark .lp-domain-btn{background:rgba(66,118,224,.18);border-color:rgba(100,141,245,.35);color:#93B2FA;}
html.dark .lp-domain-btn:hover{background:rgba(66,118,224,.28);}
.lp-domain-btn svg{transition:transform .15s;}
.lp-domain-btn.open svg{transform:rotate(180deg);}

/* dropdown panel */
.lp-domain-menu{
    position:absolute;right:0;top:calc(100% + 6px);
    min-width:150px;
    background:#fff;
    border:1px solid #E3E4E9;border-radius:6px;
    box-shadow:0 8px 24px rgba(16,24,40,.12),0 2px 6px rgba(16,24,40,.06);
    overflow:hidden;
    z-index:100;
}
html.dark .lp-domain-menu{background:#1e2638;border-color:#2a3349;box-shadow:0 8px 28px rgba(0,0,0,.35);}

.lp-domain-opt{
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    padding:9px 14px;
    font-size:13px;font-weight:600;color:#374151;
    cursor:pointer;
    transition:background .1s;
}
.lp-domain-opt:hover{background:#F5F8FF;}
html.dark .lp-domain-opt{color:#D0D5DD;}
html.dark .lp-domain-opt:hover{background:rgba(66,118,224,.12);}
.lp-domain-opt.selected{color:#264CA0;background:#EEF4FD;}
html.dark .lp-domain-opt.selected{color:#93B2FA;background:rgba(66,118,224,.18);}
.lp-domain-opt-check{color:#4276E0;flex-shrink:0;}
html.dark .lp-domain-opt-check{color:#648DF5;}

/* domain error hint */
.lp-domain-err{
    display:none;font-size:12px;color:#dc2626;
    margin-bottom:14px;margin-top:4px;
}
html.dark .lp-domain-err{color:#f87171;}
.lp-domain-err.show{display:block;}

/* ── PASSWORD FIELD ── */
.lp-pw-wrap{
    display:flex;align-items:center;gap:11px;
    border-bottom:1.5px solid #cdd2dc;
    padding:9px 0 7px;margin-bottom:22px;
    transition:border-color .15s;position:relative;
}
.lp-pw-wrap:focus-within{border-bottom-color:#4276E0;}
html.dark .lp-pw-wrap{border-color:#3a4560;}
html.dark .lp-pw-wrap:focus-within{border-color:#4276E0;}
.lp-pw-icon{flex-shrink:0;color:#9ba5b4;transition:color .15s;}
.lp-pw-wrap:focus-within .lp-pw-icon{color:#4276E0;}
.lp-pw-input{
    flex:1;border:none;outline:none;background:transparent;
    font-size:15px;color:#111827;font-family:inherit;padding:0;
}
.lp-pw-input::placeholder{color:#b2bac6;}
html.dark .lp-pw-input{color:#e2e8f0;}
html.dark .lp-pw-input::placeholder{color:#4a5568;}
.lp-pw-toggle{
    flex-shrink:0;background:none;border:none;padding:0;cursor:pointer;
    color:#9ba5b4;display:flex;align-items:center;
    transition:color .15s;
}
.lp-pw-toggle:hover{color:#4276E0;}
html.dark .lp-pw-toggle{color:#64748b;}
html.dark .lp-pw-toggle:hover{color:#4276E0;}

/* ── FORGOT PASSWORD LINK ── */
.lp-forgot{
    font-size:13px;color:#9ba5b4;text-decoration:none;white-space:nowrap;
    transition:color .15s;background:none;border:none;cursor:pointer;
    font-family:inherit;padding:0;
}
.lp-forgot:hover{color:#4276E0;}

/* ── ACTION ROW + PRIMARY BUTTON ── */
/* The row puts Sign in and Forgot Password? on one line, button first.
   Without these rules .lp-btn fell back to the browser's default button
   (about 43x18 px) and the row was a plain block. */
.lp-row{display:flex;align-items:center;justify-content:space-between;gap:12px;}
.lp-btn{
    display:inline-flex;align-items:center;justify-content:center;
    height:40px;padding:0 22px;border:none;border-radius:4px;
    background:#4276E0;color:#fff;font-family:inherit;font-size:14px;font-weight:700;
    cursor:pointer;white-space:nowrap;
    transition:background .15s,opacity .15s;
}
.lp-btn:hover{background:#3563c4;}
.lp-btn:disabled{opacity:.65;cursor:progress;}

/* ── PANEL SLIDE SYSTEM ── */
.lp-panels{
    position:relative;
    overflow:hidden;
    /* height animates when panel changes */
    transition:height .38s cubic-bezier(.4,0,.2,1);
}
.lp-panel{
    width:100%;
    transition:opacity .28s ease, transform .38s cubic-bezier(.4,0,.2,1);
}
/* login panel */
.lp-panels.login .lp-panel-login{
    opacity:1;transform:translateX(0);
    position:relative;pointer-events:all;
}
.lp-panels.login .lp-panel-forgot{
    opacity:0;transform:translateX(40px);
    position:absolute;top:0;left:0;right:0;pointer-events:none;
}
/* forgot panel */
.lp-panels.forgot .lp-panel-login{
    opacity:0;transform:translateX(-40px);
    position:absolute;top:0;left:0;right:0;pointer-events:none;
}
.lp-panels.forgot .lp-panel-forgot{
    opacity:1;transform:translateX(0);
    position:relative;pointer-events:all;
}

/* error spacer (keeps layout stable when no error) */
.lp-err-spacer{margin-bottom:16px;min-height:18px;}

/* ── BACK BUTTON ── */
.lp-back-btn{
    display:inline-flex;align-items:center;gap:5px;
    background:none;border:none;cursor:pointer;font-family:inherit;
    font-size:13px;font-weight:600;color:#4276E0;padding:0;
    margin-bottom:24px;
    transition:gap .15s;
}
.lp-back-btn:hover{gap:2px;}
html.dark .lp-back-btn{color:#648DF5;}

/* ── FORGOT HEADER ── */
.lp-forgot-head{margin-bottom:22px;}
.lp-forgot-icon{
    width:44px;height:44px;border-radius:10px;
    background:#EEF4FD;
    display:flex;align-items:center;justify-content:center;
    color:#4276E0;margin-bottom:14px;
}
html.dark .lp-forgot-icon{background:rgba(66,118,224,.18);color:#648DF5;}
.lp-forgot-title{font-size:18px;font-weight:800;color:#111827;letter-spacing:-.02em;margin-bottom:6px;}
html.dark .lp-forgot-title{color:#f1f5f9;}
.lp-forgot-sub{font-size:13px;color:#6b7280;line-height:1.5;}
html.dark .lp-forgot-sub{color:#94a3b8;}

/* ── SUCCESS STATE ── */
.lp-forgot-success{
    display:flex;flex-direction:column;align-items:center;
    text-align:center;padding:16px 0 8px;gap:14px;
}
.lp-forgot-success-icon{
    width:56px;height:56px;border-radius:50%;
    background:#ECFDF3;color:#16a34a;
    display:flex;align-items:center;justify-content:center;
}
html.dark .lp-forgot-success-icon{background:rgba(22,163,74,.15);color:#4ade80;}
.lp-forgot-success-text{font-size:14px;font-weight:600;color:#111827;line-height:1.5;}
html.dark .lp-forgot-success-text{color:#e2e8f0;}
.lp-forgot-success-hint{font-size:12px;color:#9ba5b4;line-height:1.5;}

/* ── ADMIN NOTE ── */
.lp-forgot-admin-note{
    display:flex;align-items:flex-start;gap:6px;
    margin-top:14px;font-size:12px;color:#9ba5b4;line-height:1.5;
}
.lp-forgot-admin-note svg{flex-shrink:0;margin-top:1px;}
html.dark .lp-forgot-admin-note{color:#64748b;}

/* ── SPINNER ── */
@keyframes lp-spin{to{transform:rotate(360deg);}}
.lp-spin{animation:lp-spin .7s linear infinite;}

/* ── MOTION ──
   Entrance and feedback animations. Everything is short (≤ .6s) and
   transform/opacity only, so it cannot shift the layout, and the whole set is
   switched off below for prefers-reduced-motion. */
@keyframes lp-card-in{from{opacity:0;transform:translateY(16px) scale(.985);}to{opacity:1;transform:none;}}
@keyframes lp-rise{from{opacity:0;transform:translateY(9px);}to{opacity:1;transform:none;}}
@keyframes lp-shake{10%,90%{transform:translateX(-1px);}20%,80%{transform:translateX(2px);}30%,50%,70%{transform:translateX(-3px);}40%,60%{transform:translateX(3px);}}
@keyframes lp-pop{0%{transform:scale(.4);opacity:0;}70%{transform:scale(1.08);}100%{transform:scale(1);opacity:1;}}
@keyframes lp-draw{to{stroke-dashoffset:0;}}
@keyframes lp-float{0%,100%{transform:translateY(0);}50%{transform:translateY(-6px);}}

.lp-hd{animation:lp-rise .45s ease-out both;}
.lp-card{animation:lp-card-in .55s cubic-bezier(.2,.8,.2,1) both;}
.lp-ft{animation:lp-rise .5s ease-out .15s both;}
.lp-l .lp-svg{animation:lp-float 7s ease-in-out infinite;}
.lp-tagline{animation:lp-rise .5s ease-out .1s both;}
.lp-feats li{animation:lp-rise .5s ease-out both;}
.lp-feats li:nth-child(1){animation-delay:.18s;}
.lp-feats li:nth-child(2){animation-delay:.24s;}
.lp-feats li:nth-child(3){animation-delay:.30s;}
.lp-feats li:nth-child(4){animation-delay:.36s;}
.lp-r{animation:lp-rise .5s ease-out .08s both;}

/* A rejected sign-in shakes instead of just turning red: the movement is what
   the eye catches, the colour only confirms it. */
.lp-err{animation:lp-shake .45s ease-in-out .1s both;}
.lp-ok{animation:none;}
.lp-shake{animation:lp-shake .4s ease-in-out;}

/* The success mark draws itself and pops in, so "sent" reads as an event. */
.lp-forgot-success-icon{animation:lp-pop .45s cubic-bezier(.2,.8,.2,1) both;}
.lp-forgot-success-icon path,.lp-forgot-success-icon polyline{
    stroke-dasharray:1;stroke-dashoffset:1;pathLength:1;
    animation:lp-draw .55s ease-out .2s forwards;
}
.lp-forgot-success-text{animation:lp-rise .4s ease-out .25s both;}
.lp-forgot-success-hint{animation:lp-rise .4s ease-out .32s both;}

/* Primary button: a light sweep on hover, and a press that gives a little. */
.lp-btn{position:relative;overflow:hidden;}
.lp-btn::after{
    content:"";position:absolute;top:0;bottom:0;left:-70%;width:45%;
    background:linear-gradient(100deg,transparent,rgba(255,255,255,.35),transparent);
    transform:skewX(-18deg);transition:left .45s ease;pointer-events:none;
}
.lp-btn:hover::after{left:125%;}
.lp-btn:active{transform:translateY(1px);}

/* Icons react to focus, so the field feels alive before anything is typed. */
.lp-email-icon,.lp-pw-icon{transition:color .15s,transform .15s;}
.lp-email-wrap:focus-within .lp-email-icon,
.lp-pw-wrap:focus-within .lp-pw-icon{transform:scale(1.1);}

/* Caps Lock warning under the password field. */
.lp-caps{
    display:none;align-items:center;gap:5px;
    font-size:11.5px;font-weight:600;color:#b45309;
    margin:-14px 0 14px;
}
.lp-caps.show{display:flex;}
html.dark .lp-caps{color:#fbbf24;}

/* Respect the operating system's reduced-motion setting. */
@media (prefers-reduced-motion:reduce){
    *,*::before,*::after{
        animation-duration:.001ms !important;
        animation-iteration-count:1 !important;
        transition-duration:.001ms !important;
    }
}

/* ── DIVIDER ── */
.lp-div{display:flex;align-items:center;gap:12px;margin:24px 0 18px;}
.lp-div::before,.lp-div::after{content:"";flex:1;height:1px;background:#e2e6ee;}
html.dark .lp-div::before,html.dark .lp-div::after{background:#2a3349;}
.lp-div span{font-size:11px;font-weight:700;color:#b2bac6;letter-spacing:.06em;}

/* ── MICROSOFT SSO ── */
.lp-ms{
    display:flex;align-items:center;justify-content:center;gap:10px;
    width:100%;height:40px;border:1.5px solid #d8dce6;border-radius:4px;
    background:#fff;font-size:14px;font-weight:600;font-family:inherit;
    color:#111827;text-decoration:none;cursor:pointer;
    transition:border-color .15s,background .15s,color .15s;
}
.lp-ms:hover{border-color:#4276E0;background:#f0f5ff;color:#2F5FC4;}
html.dark .lp-ms{background:#192033;border-color:#2a3349;color:#cbd5e0;}
html.dark .lp-ms:hover{border-color:#4276E0;background:rgba(66,118,224,.12);}

/* ── FOOTER ── */
.lp-ft{margin-top:20px;font-size:12px;color:#9ba5b4;text-align:center;width:100%;max-width:980px;}

/* ── DARK TOGGLE ── */
.lp-dm{
    position:fixed;top:16px;right:16px;z-index:20;
    display:inline-grid;place-items:center;
    width:34px;height:34px;border-radius:5px;
    border:1px solid #d8dce6;background:#fff;
    color:#9ba5b4;cursor:pointer;transition:border-color .15s,color .15s;
}
.lp-dm:hover{border-color:#4276E0;color:#4276E0;}
html.dark .lp-dm{background:#1e2638;border-color:#2a3349;color:#94a3b8;}
html.dark .lp-dm:hover{border-color:#4276E0;color:#4276E0;}

/* ── RESPONSIVE ── */
@media(max-width:720px){
    .lp-card{flex-direction:column;min-height:0;}
    .lp-l{padding:32px 28px;border-right:none;border-bottom:1px solid #e2e6ee;}
    .lp-svg{max-width:220px;}
    .lp-r{width:100%;padding:36px 28px;}
    .lp-tagline{font-size:17px;}
}
@media(max-width:420px){
    .lp-hd-name{font-size:21px;}
    .lp-r{padding:28px 20px;}
    .lp-btn{padding:0 22px;}
}
    </style>
</head>

<body x-data="{dm:JSON.parse(localStorage.getItem('darkMode')||'false')}"
      x-init="$watch('dm',v=>{localStorage.setItem('darkMode',JSON.stringify(v));document.documentElement.classList.toggle('dark',v)});document.documentElement.classList.toggle('dark',dm)">

{{-- Dark toggle --}}
<button class="lp-dm" type="button" @click="dm=!dm" :title="dm?'Light mode':'Dark mode'">
    <svg x-show="!dm" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
    <svg x-show="dm" x-cloak width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
</button>

<div class="lp">

    {{-- Header --}}
    <div class="lp-hd">
        <img src="{{ asset('images/mito-icon.png') }}" alt="MITO">
        <div>
            <div class="lp-hd-name">TRACKER-ASSET</div>
            <div class="lp-hd-org">MITO Group · IT Asset Operations Platform</div>
        </div>
    </div>

    {{-- Card --}}
    <div class="lp-card">

        {{-- LEFT — illustration --}}
        <div class="lp-l">
            <div class="lp-tagline">Unified IT Asset Management &amp;<br>Endpoint Operations</div>

            <svg class="lp-svg" viewBox="0 0 360 250" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <circle cx="180" cy="125" r="58" fill="#4276E0" opacity=".06"/>
                <circle cx="180" cy="125" r="44" fill="#4276E0" opacity=".09"/>
                <circle cx="180" cy="125" r="30" fill="#4276E0" opacity=".14"/>
                <circle cx="180" cy="125" r="24" fill="#4276E0"/>
                <rect x="170" y="115" width="20" height="4"  rx="1.5" fill="#fff"/>
                <rect x="170" y="122" width="20" height="4"  rx="1.5" fill="#fff"/>
                <rect x="170" y="129" width="20" height="4"  rx="1.5" fill="#fff"/>
                <circle cx="186" cy="117" r="1.4" fill="#93d85a"/>
                <circle cx="186" cy="124" r="1.4" fill="#93d85a"/>
                <circle cx="186" cy="131" r="1.4" fill="#fbbf24"/>
                <line x1="180" y1="101" x2="180" y2="56"  stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <line x1="159" y1="111" x2="82"  y2="78"  stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <line x1="159" y1="139" x2="78"  y2="186" stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <line x1="180" y1="149" x2="180" y2="202" stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <line x1="201" y1="111" x2="278" y2="78"  stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <line x1="201" y1="139" x2="282" y2="186" stroke="#4276E0" stroke-width="1.5" stroke-dasharray="5 3.5" opacity=".45"/>
                <circle cx="180" cy="56"  r="4.5" fill="#4276E0" opacity=".35"/>
                <circle cx="82"  cy="78"  r="4.5" fill="#4276E0" opacity=".35"/>
                <circle cx="78"  cy="186" r="4.5" fill="#4276E0" opacity=".35"/>
                <circle cx="180" cy="202" r="4.5" fill="#4276E0" opacity=".35"/>
                <circle cx="278" cy="78"  r="4.5" fill="#4276E0" opacity=".35"/>
                <circle cx="282" cy="186" r="4.5" fill="#4276E0" opacity=".35"/>
                <rect x="38"  y="44"  width="42" height="28" rx="3.5" fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <rect x="38"  y="44"  width="42" height="7"  rx="3.5" fill="#4276E0" opacity=".25"/>
                <rect x="55"  y="72"  width="8"  height="6"  fill="#dde3ef"/>
                <rect x="50"  y="78"  width="18" height="2.5" rx="1.2" fill="#dde3ef"/>
                <rect x="280" y="44"  width="42" height="28" rx="3.5" fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <rect x="280" y="44"  width="42" height="7"  rx="3.5" fill="#4276E0" opacity=".25"/>
                <rect x="297" y="72"  width="8"  height="6"  fill="#dde3ef"/>
                <rect x="292" y="78"  width="18" height="2.5" rx="1.2" fill="#dde3ef"/>
                <rect x="34"  y="175" width="40" height="26" rx="3"   fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <rect x="34"  y="175" width="40" height="7"  rx="3"   fill="#4276E0" opacity=".25"/>
                <rect x="30"  y="201" width="48" height="4"  rx="2"   fill="#dde3ef"/>
                <rect x="286" y="175" width="40" height="26" rx="3"   fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <rect x="286" y="175" width="40" height="7"  rx="3"   fill="#4276E0" opacity=".25"/>
                <rect x="282" y="201" width="48" height="4"  rx="2"   fill="#dde3ef"/>
                <rect x="166" y="28"  width="28" height="44" rx="4"   fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <circle cx="180" cy="66" r="3"   fill="#dde3ef"/>
                <rect x="171" y="34"  width="18" height="26" rx="2"   fill="#f0f4ff"/>
                <rect x="162" y="190" width="36" height="44" rx="4"   fill="#fff" stroke="#4276E0" stroke-width="1.5" opacity=".9"/>
                <circle cx="180" cy="228" r="3.5" fill="#dde3ef"/>
                <rect x="167" y="197" width="26" height="26" rx="2"   fill="#f0f4ff"/>
            </svg>

            <ul class="lp-feats">
                <li><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"/></svg>Asset register, audit &amp; mismatch review</li>
                <li><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"/></svg>Live Windows fleet &amp; remote scan</li>
                <li><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"/></svg>FAT / BAST document generation</li>
                <li><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"/></svg>Transfers, repairs &amp; asset lifecycle</li>
            </ul>
        </div>

        {{-- RIGHT — sign-in + forgot password (animated slide) --}}
        <div class="lp-r" x-data="lpRight()" x-cloak>

            {{-- ══ PANEL WRAPPER — clips both panels ══ --}}
            <div class="lp-panels" :class="view">

                {{-- ── PANEL: Sign in ── --}}
                <div class="lp-panel lp-panel-login">

                    {{-- Error / status --}}
                    @if($errors->any())
                        <div class="lp-err">
                            @foreach($errors->all() as $e){{ $e }}<br>@endforeach
                        </div>
                    @elseif(session('status'))
                        <div class="lp-err lp-ok">{{ session('status') }}</div>
                    @else
                        <div class="lp-err-spacer"></div>
                    @endif

                    <form method="POST" action="{{ route('login') }}" data-no-busy id="login-form">
                        @csrf

                        {{-- Email --}}
                        <div class="lp-email-wrap" id="email-wrap"
                             x-data="{
                                open: false,
                                domain: 'mito.co.id',
                                domains: ['mito.co.id','stein.co.id'],
                                pick(d){ this.domain = d; this.open = false; syncEmail(); }
                             }"
                             @click.outside="open = false">
                            <svg class="lp-email-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                            </svg>
                            <input id="email-local" type="text" class="lp-email-local"
                                   autocomplete="off" spellcheck="false"
                                   placeholder="username or full email"
                                   @input="syncEmail()"
                                   value="{{ old('email') ? (str_contains(old('email'), '@') ? old('email') : explode('@', old('email'))[0]) : '' }}">
                            <span class="lp-at">@</span>
                            <div class="lp-domain">
                                <button type="button" class="lp-domain-btn" :class="open && 'open'"
                                        @click.prevent="open = !open">
                                    <span x-text="domain"></span>
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                                <div class="lp-domain-menu" x-show="open" x-cloak
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                                     x-transition:leave-end="opacity-0 scale-95 -translate-y-1">
                                    <template x-for="d in domains" :key="d">
                                        <div class="lp-domain-opt" :class="d === domain && 'selected'" @click="pick(d)">
                                            <span x-text="d"></span>
                                            <svg x-show="d === domain" class="lp-domain-opt-check" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            <input type="hidden" name="email" id="email-hidden" value="{{ old('email', '') }}">
                        </div>
                        <div class="lp-domain-err" id="email-err">Please enter your username.</div>

                        {{-- Password --}}
                        <div class="lp-pw-wrap">
                            <svg class="lp-pw-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            <input id="password-input" class="lp-pw-input" type="password"
                                   name="password" required autocomplete="current-password"
                                   placeholder="Password">
                            <button type="button" class="lp-pw-toggle" id="pw-toggle" aria-label="Show or hide password">
                                <svg id="eye-off" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                                    <line x1="1" y1="1" x2="23" y2="23"/>
                                </svg>
                                <svg id="eye-on" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" style="display:none;">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>

                        <div class="lp-caps" id="caps-hint">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 4 5 11h4v5h6v-5h4L12 4Z"/><path d="M8 20h8"/></svg>
                            Caps Lock is on
                        </div>

                        <div class="lp-row">
                            <button type="submit" class="lp-btn" id="signin-btn">Sign in</button>
                            <button type="button" class="lp-forgot" @click="toForgot()">Forgot Password?</button>
                        </div>
                    </form>

                    <div class="lp-div"><span>OR</span></div>
                    <a href="{{ route('auth.microsoft') }}" class="lp-ms">
                        <svg width="17" height="17" viewBox="0 0 21 21" xmlns="http://www.w3.org/2000/svg">
                            <rect x="0"  y="0"  width="10" height="10" fill="#F25022"/>
                            <rect x="11" y="0"  width="10" height="10" fill="#7FBA00"/>
                            <rect x="0"  y="11" width="10" height="10" fill="#00A4EF"/>
                            <rect x="11" y="11" width="10" height="10" fill="#FFB900"/>
                        </svg>
                        Sign in with Microsoft
                    </a>
                </div>{{-- /.lp-panel-login --}}

                {{-- ── PANEL: Forgot password ── --}}
                <div class="lp-panel lp-panel-forgot">
                    <button type="button" class="lp-back-btn" @click="toLogin()">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m15 18-6-6 6-6"/></svg>
                        Back to sign in
                    </button>

                    <div class="lp-forgot-head">
                        <div class="lp-forgot-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                        </div>
                        <h2 class="lp-forgot-title">Reset your password</h2>
                        <p class="lp-forgot-sub">Enter your email and we'll send reset instructions.</p>
                    </div>

                    {{-- Success state --}}
                    <div class="lp-forgot-success" x-show="sent" x-cloak>
                        <div class="lp-forgot-success-icon">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </div>
                        <p class="lp-forgot-success-text">If that email exists in our system, you'll receive reset instructions shortly.</p>
                        <p class="lp-forgot-success-hint">Didn't receive it? Contact your IT administrator to reset your password manually.</p>
                    </div>

                    {{-- Form state --}}
                    <div x-show="!sent">
                        <div class="lp-email-wrap" style="margin-bottom:6px;">
                            <svg class="lp-email-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
                            </svg>
                            <input x-ref="forgotEmail" type="email" class="lp-email-local"
                                   placeholder="your@email.com"
                                   x-model="forgotEmailVal"
                                   @keydown.enter.prevent="submitForgot()">
                        </div>
                        <div class="lp-domain-err" :class="forgotErr && 'show'" x-text="forgotErr"></div>

                        <button type="button" class="lp-btn" style="width:100%;margin-top:8px;"
                                @click="submitForgot()" :disabled="forgotLoading">
                            <span x-show="!forgotLoading">Send reset link</span>
                            <span x-show="forgotLoading" x-cloak style="display:flex;align-items:center;gap:8px;">
                                <svg class="lp-spin" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                Sending…
                            </span>
                        </button>

                        <p class="lp-forgot-admin-note">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 8v4m0 4h.01"/></svg>
                            Can't reach your inbox? Ask your IT administrator to reset your password.
                        </p>
                    </div>
                </div>{{-- /.lp-panel-forgot --}}

            </div>{{-- /.lp-panels --}}
        </div>{{-- /.lp-r --}}
    </div>{{-- /.lp-card --}}

    <p class="lp-ft">© {{ date('Y') }} MITO Group · TRACKER-ASSET v{{ config('app.version', '1.0') }}</p>
</div>

<script>
// Sign-in / forgot-password panel switcher.
//
// Lives outside the IIFE below on purpose: Alpine evaluates x-data="lpRight()"
// against the global scope, so a function declared inside that closure would
// be invisible and every button in the right panel would do nothing.
function lpRight() {
    return {
        view: 'login',
        sent: false,
        forgotEmailVal: '',
        forgotErr: '',
        forgotLoading: false,

        toForgot() {
            this.animateHeight(() => {
                this.view = 'forgot';
                this.sent = false;
                this.forgotErr = '';
            });
            this.$nextTick(() => this.$refs.forgotEmail?.focus());
        },

        toLogin() {
            this.animateHeight(() => {
                this.view = 'login';
                this.forgotErr = '';
            });
        },

        // The panels overlap (the hidden one is absolute), so the container's
        // height jumps the moment the view changes. Pin the current height,
        // swap the panels, then animate to the new one and hand the height
        // back to the layout when it is done.
        animateHeight(swap) {
            const box = this.$el.querySelector('.lp-panels');
            if (!box) { swap(); return; }

            const from = box.offsetHeight;
            box.style.height = from + 'px';
            swap();

            this.$nextTick(() => {
                const selector = this.view === 'forgot' ? '.lp-panel-forgot' : '.lp-panel-login';
                const panel = box.querySelector(selector);
                box.style.height = (panel ? panel.offsetHeight : 0) + 'px';
                window.setTimeout(() => { box.style.height = ''; }, 420);
            });
        },

        async submitForgot() {
            const email = (this.forgotEmailVal || '').trim();

            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.forgotErr = 'Please enter a valid email address.';
                return;
            }

            this.forgotErr = '';
            this.forgotLoading = true;

            try {
                const response = await fetch(@json(route('password.email')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({ email }),
                });

                if (response.status === 429) {
                    this.forgotErr = 'Too many attempts. Please wait a minute and try again.';
                    return;
                }

                if (!response.ok) {
                    throw new Error('request failed');
                }

                // The server answers the same for every address, so showing the
                // success state here cannot reveal whether the account exists.
                this.sent = true;
            } catch (e) {
                this.forgotErr = 'Could not send the reset email. Please try again.';
            } finally {
                this.forgotLoading = false;
            }
        },
    };
}
</script>

<script>
(function () {
    'use strict';

    const localInput  = document.getElementById('email-local');
    const hiddenEmail = document.getElementById('email-hidden');
    const emailErr    = document.getElementById('email-err');
    const form        = document.getElementById('login-form');
    const pwInput     = document.getElementById('password-input');
    const pwToggle    = document.getElementById('pw-toggle');
    const eyeOff      = document.getElementById('eye-off');
    const eyeOn       = document.getElementById('eye-on');
    const signinBtn   = document.getElementById('signin-btn');

    const DOMAINS = ['mito.co.id', 'stein.co.id'];

    // syncEmail is called by Alpine x-data and also by this script
    window.syncEmail = function () {
        const raw    = localInput.value.trim();
        // If user typed a full email (contains @), use as-is
        if (raw.includes('@')) {
            hiddenEmail.value = raw;
            return;
        }
        const domainBtn = document.querySelector('.lp-domain-btn span');
        const domain = domainBtn ? domainBtn.textContent.trim() : 'mito.co.id';
        hiddenEmail.value = raw ? (raw + '@' + domain) : '';
    };

    // Pre-fill from old() if validation bounced
    const oldEmail = hiddenEmail.value.trim();
    if (oldEmail && oldEmail.includes('@')) {
        const [local, domain] = oldEmail.split('@');
        localInput.value = local;
        // Alpine will handle domain pill once it boots
        if (DOMAINS.includes(domain)) {
            // Store for Alpine to pick up
            window._lpOldDomain = domain;
        }
    }

    // Validation
    function validateEmail() {
        const raw = localInput.value.trim();
        if (!raw) {
            emailErr.textContent = 'Please enter your username or email.';
            emailErr.classList.add('show');
            localInput.focus();
            return false;
        }
        // Full email typed — valid, skip further checks
        if (raw.includes('@')) {
            emailErr.classList.remove('show');
            return true;
        }
        // Username only — no spaces allowed
        if (/\s/.test(raw)) {
            emailErr.textContent = 'Username must not contain spaces.';
            emailErr.classList.add('show');
            localInput.focus();
            return false;
        }
        emailErr.classList.remove('show');
        return true;
    }

    localInput.addEventListener('blur', () => {
        if (localInput.value.trim()) emailErr.classList.remove('show');
    });

    // Re-run the shake every time, even when the class is still on from a
    // previous attempt: removing it, forcing a reflow and adding it back is
    // what restarts a CSS animation.
    function shake(el) {
        el.classList.remove('lp-shake');
        void el.offsetWidth;
        el.classList.add('lp-shake');
    }

    form.addEventListener('submit', function (e) {
        window.syncEmail();
        if (!validateEmail()) {
            e.preventDefault();
            shake(document.getElementById('email-wrap'));
            return;
        }
        window.syncEmail();
        signinBtn.disabled = true;
        signinBtn.textContent = 'Signing in…';
    });

    // Caps Lock is the classic reason a correct password is rejected, and the
    // browser tells us about it without reading what was typed.
    const capsHint = document.getElementById('caps-hint');
    const showCaps = (e) => {
        try { capsHint.classList.toggle('show', e.getModifierState('CapsLock')); } catch (ignored) {}
    };
    pwInput.addEventListener('keydown', showCaps);
    pwInput.addEventListener('keyup', showCaps);
    pwInput.addEventListener('blur', () => capsHint.classList.remove('show'));

    // Password show / hide
    pwToggle.addEventListener('click', function () {
        const isHidden = pwInput.type === 'password';
        pwInput.type   = isHidden ? 'text' : 'password';
        eyeOff.style.display = isHidden ? 'none' : '';
        eyeOn.style.display  = isHidden ? ''     : 'none';
        pwToggle.title = isHidden ? 'Hide password' : 'Show password';
        pwInput.focus();
    });
})();
</script>

</body>
</html>
