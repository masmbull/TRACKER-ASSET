<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — TRACKER-ASSET</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <script>
        (function() {
            try {
                var darkMode = localStorage.getItem('darkMode');
                if (darkMode === 'true') {
                    document.documentElement.classList.add('dark');
                } else {
                    document.documentElement.classList.remove('dark');
                }
            } catch (e) {}
        })();
    </script>
    <style>
        @keyframes fade-in-up {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes fade-in {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes slide-in-right {
            from { opacity: 0; transform: translateX(20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes pulse-glow {
            0%, 100% { box-shadow: 0 0 20px rgba(59, 130, 246, 0.3), 0 0 40px rgba(59, 130, 246, 0.15); }
            50% { box-shadow: 0 0 30px rgba(59, 130, 246, 0.5), 0 0 60px rgba(59, 130, 246, 0.25); }
        }
        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            33% { transform: translateY(-10px) rotate(1deg); }
            66% { transform: translateY(5px) rotate(-1deg); }
        }
        @keyframes shimmer {
            0% { background-position: -200% center; }
            100% { background-position: 200% center; }
        }
        .animate-fade-in-up { animation: fade-in-up 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        .animate-fade-in { animation: fade-in 0.6s ease-out forwards; }
        .animate-slide-in-right { animation: slide-in-right 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        .animate-pulse-glow { animation: pulse-glow 3s ease-in-out infinite; }
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-shimmer { background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1), transparent); background-size: 200% 100%; animation: shimmer 2s infinite; }
        .stagger-1 { animation-delay: 0.1s; opacity: 0; }
        .stagger-2 { animation-delay: 0.2s; opacity: 0; }
        .stagger-3 { animation-delay: 0.3s; opacity: 0; }
        .stagger-4 { animation-delay: 0.4s; opacity: 0; }
        .stagger-5 { animation-delay: 0.5s; opacity: 0; }
        .stagger-6 { animation-delay: 0.6s; opacity: 0; }
        .stagger-7 { animation-delay: 0.7s; opacity: 0; }
        @media (prefers-reduced-motion: reduce) {
            .animate-fade-in-up, .animate-fade-in, .animate-slide-in-right,
            .animate-pulse-glow, .animate-float, .animate-shimmer { animation: none; opacity: 1; }
        }
    </style>
</head>
<body class="min-h-full bg-slate-50 font-sans dark:bg-gray-950" data-mito-logo="{{ asset('images/mito-icon.png') }}">

    {{-- Ambient animated background with depth --}}
    <div class="fixed inset-0 -z-10 overflow-hidden" aria-hidden="true">
        {{-- Base gradient --}}
        <div class="absolute inset-0 bg-gradient-to-br from-slate-100 via-white to-rose-100 dark:from-gray-950 dark:via-gray-950 dark:to-red-950/40"></div>
        
        {{-- Animated aurora blobs --}}
        <div class="absolute -top-40 -right-40 h-96 w-96 rounded-full bg-brand-500/15 blur-3xl animate-float" style="animation-delay: 0s;"></div>
        <div class="absolute top-1/3 -left-32 h-80 w-80 rounded-full bg-orange-400/10 blur-3xl animate-float" style="animation-delay: -2s;"></div>
        <div class="absolute -bottom-40 left-1/3 h-96 w-96 rounded-full bg-red-500/10 blur-3xl animate-float" style="animation-delay: -4s;"></div>
        
        {{-- Subtle grid pattern --}}
        <div class="absolute inset-0 opacity-[0.04]" style="background-image:linear-gradient(rgba(255,255,255,.8) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.8) 1px,transparent 1px);background-size:60px 60px;"></div>
        
        {{-- Radial vignette --}}
        <div class="absolute inset-0 bg-gradient-to-br from-transparent via-transparent to-slate-900/5 dark:to-black/30"></div>
    </div>

    {{-- Top progress bar (shared with app) --}}
    <div id="top-progress" role="progressbar" aria-label="Page loading" aria-valuemin="0" aria-valuemax="100" class="fixed top-0 left-0 right-0 h-1 bg-gradient-to-r from-brand-500 to-brand-400 origin-left scale-x-0 transition-transform duration-300 z-50" style="display: none;">
        <span class="top-progress-orbit" aria-hidden="true"><img src="{{ asset('images/mito-icon.png') }}" alt="" width="24" height="24"></span>
        <span class="top-progress-label" aria-hidden="true">Loading</span>
    </div>

    <div class="relative grid min-h-full lg:grid-cols-2">

        {{-- Brand Panel (Desktop) --}}
        <aside class="login-brand-panel relative hidden overflow-hidden lg:flex lg:flex-col lg:justify-between lg:p-10 lg:px-16">
            {{-- Layered glow background --}}
            <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                <div class="absolute -top-32 -left-32 h-[24rem] w-[24rem] rounded-full bg-brand-500/25 blur-3xl animate-pulse-glow"></div>
                <div class="absolute top-1/4 -right-32 h-[20rem] w-[20rem] rounded-full bg-brand-400/15 blur-3xl animate-pulse-glow" style="animation-delay: -1.5s;"></div>
                <div class="absolute -bottom-40 left-1/4 h-[20rem] w-[20rem] rounded-full bg-indigo-500/15 blur-3xl animate-pulse-glow" style="animation-delay: -3s;"></div>
                <div class="absolute inset-0 opacity-[0.05]" style="background-image:linear-gradient(rgba(255,255,255,.6) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.6) 1px,transparent 1px);background-size:80px 80px;"></div>
            </div>

            {{-- Logo & Brand --}}
            <div class="relative z-10 animate-fade-in-up stagger-1">
                <div class="flex items-center gap-4 mb-2">
                    <div class="relative group">
                        <img src="{{ asset('images/mito-icon.png') }}" alt="MITO Electronic" width="64" height="64"
                             class="h-16 w-16 rounded-2xl shadow-2xl ring-2 ring-white/20 transition-all duration-500 group-hover:scale-110 group-hover:ring-brand-400/50">
                        {{-- Glow ring --}}
                        <div class="absolute inset-0 rounded-2xl bg-gradient-to-br from-brand-500/40 to-brand-400/20 blur-xl opacity-0 group-hover:opacity-100 transition-opacity duration-500 -z-10"></div>
                    </div>
                    <div class="leading-tight">
                        <p class="text-xl font-bold tracking-wide text-white">MITO Electronic</p>
                        <p class="text-sm text-white/60">IT Asset Management</p>
                    </div>
                </div>
            </div>

            {{-- Hero Content --}}
            <div class="relative z-10 max-w-xl animate-fade-in-up stagger-2">
                <div class="mb-8 animate-slide-in-right stagger-3">
                    <span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-white/10 bg-gradient-to-br from-red-500/20 to-orange-400/10 text-red-200 shadow-xl shadow-black/20"><x-fa-icon name="cube" class="text-xl" /></span>
                </div>
                <h1 class="text-4xl sm:text-5xl font-extrabold leading-tight text-white animate-slide-in-right stagger-4">
                    Track every asset,<br><span class="bg-gradient-to-r from-white to-red-200 bg-clip-text text-transparent">from anywhere.</span>
                </h1>
                <p class="mt-6 text-base sm:text-lg leading-relaxed text-white/70 animate-slide-in-right stagger-5">
                    One console for the hardware inventory, the laptops on the floor, and the agents reporting in real-time.
                </p>

                <ul class="mt-10 space-y-4 animate-fade-in stagger-6">
                    @foreach([
                        'Live fleet telemetry from every device',
                        'Push scripts and updates to the fleet',
                        'Audit trail for every asset movement',
                        'Document generation (FAT, BAST, REPAIR, DISPOSAL)',
                    ] as $point)
                        <li class="flex items-center gap-4 text-base text-white/80 group">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/5 text-red-200 shadow-lg transition-all duration-300 group-hover:scale-105 group-hover:bg-white/10">
                                <x-fa-icon name="check" class="text-sm" />
                            </span>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- Footer Copyright (Brand Panel) --}}
            <div class="relative z-10 pt-8 border-t border-white/10 animate-fade-in stagger-7">
                <p class="text-sm text-white/40 text-center">&copy; {{ date('Y') }} MITO Electronic. All rights reserved.</p>
                <p class="mt-1 text-xs text-white/30 text-center">TRACKER-ASSET v{{ config('app.version', '1.0.0') }}</p>
            </div>
        </aside>

        {{-- Form Panel --}}
        <main class="relative flex flex-col items-center justify-center bg-gradient-to-br from-white/85 via-slate-50/90 to-rose-50/90 px-5 py-12 dark:from-gray-950/90 dark:via-gray-950/90 dark:to-red-950/30 sm:px-8 lg:px-12">
            {{-- Glass Card --}}
            <div class="login-card animate-fade-in-up w-full max-w-md rounded-3xl border border-gray-200 bg-white p-8 shadow-2xl sm:p-10 dark:border-gray-700 dark:bg-gray-900">

                {{-- Mobile Brand Header --}}
                <div class="mb-10 text-center lg:hidden animate-fade-in-up stagger-1">
                    <div class="relative inline-block mb-5 group">
                        <img src="{{ asset('images/mito-icon.png') }}" alt="MITO Electronic" width="80" height="80"
                             class="h-20 w-20 rounded-2xl shadow-2xl ring-2 ring-brand-400/30 transition-all duration-500 group-hover:scale-110 group:hover:ring-brand-400/60">
                        <div class="absolute inset-0 rounded-2xl bg-gradient-to-br from-brand-500/40 to-brand-400/20 blur-xl opacity-0 group-hover:opacity-100 transition-opacity duration-500 -z-10"></div>
                    </div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">TRACKER-ASSET</h1>
                    <p class="mt-2 text-base text-gray-500 dark:text-gray-400">IT Asset Management System</p>
                </div>

                {{-- Desktop Form Header --}}
                <div class="mb-10 hidden lg:block animate-fade-in-up stagger-2">
                    <div class="text-center mb-6">
                        <span class="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-600 to-orange-500 text-white shadow-lg shadow-brand-500/25"><x-fa-icon name="shield-halved" class="text-xl" /></span>
                    </div>
                    <h2 class="text-3xl font-extrabold text-center text-gray-900 dark:text-white animate-slide-in-right stagger-3">Welcome Back</h2>
                    <p class="mt-3 text-center text-base text-gray-500 dark:text-gray-400 animate-slide-in-right stagger-4">Sign in to access your dashboard</p>
                </div>

                {{-- Error Alert --}}
                @if ($errors->any())
                    <div class="mb-6 flex items-center gap-3 rounded-xl border border-error-200 bg-error-50 px-5 py-4 text-sm font-medium text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-300 animate-fade-in-up stagger-3" role="alert">
                        <x-icon name="info" class="h-5 w-5 shrink-0" />
                        {{ $errors->first() }}
                    </div>
                @endif

                {{-- Login Form --}}
                <form method="POST" action="/login" class="space-y-6 animate-fade-in-up stagger-4">
                    @csrf
                    
                    {{-- Email Field --}}
                    <div>
                        <label for="email" class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">Email Address</label>
                        <div class="relative group">
                            <div class="pointer-events-none absolute inset-y-0 left-0 pl-4 flex items-center">
                                <x-fa-icon name="envelope" class="text-sm text-gray-400 transition-colors group-focus-within:text-brand-500" />
                            </div>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                                   class="w-full rounded-xl border border-gray-200 bg-white/80 py-4 pl-12 pr-4 text-base text-gray-900 placeholder:text-gray-400 shadow-sm transition-all duration-200 focus:border-brand-400 focus:bg-white focus:ring-4 focus:ring-brand-500/10 focus:outline-none dark:border-gray-700 dark:bg-gray-800/60 dark:text-white dark:placeholder:text-gray-500 dark:focus:bg-gray-800 dark:focus:border-brand-500"
                                   placeholder="you@company.com">
                            <div class="absolute inset-y-0 right-0 pr-4 flex items-center">
                                <span class="text-xs text-gray-400 opacity-0 group-focus-within:opacity-100 transition-opacity">Verified domain</span>
                            </div>
                        </div>
                    </div>

                    {{-- Password Field --}}
                    <div x-data="{ show: false }">
                        <label for="password" class="mb-2 block text-sm font-semibold text-gray-700 dark:text-gray-300">Password</label>
                        <div class="relative group">
                            <div class="pointer-events-none absolute inset-y-0 left-0 pl-4 flex items-center">
                                <x-fa-icon name="lock" class="text-sm text-gray-400 transition-colors group-focus-within:text-brand-500" />
                            </div>
                            <input :type="show ? 'text' : 'password'" id="password" name="password" required autocomplete="current-password"
                                   class="w-full rounded-xl border border-gray-200 bg-white/80 py-4 pl-12 pr-14 text-base text-gray-900 placeholder:text-gray-400 shadow-sm transition-all duration-200 focus:border-brand-400 focus:bg-white focus:ring-4 focus:ring-brand-500/10 focus:outline-none dark:border-gray-700 dark:bg-gray-800/60 dark:text-white dark:placeholder:text-gray-500 dark:focus:bg-gray-800 dark:focus:border-brand-500"
                                   placeholder="Enter your password">
                            <button type="button" @click="show = !show"
                                    class="absolute inset-y-0 right-0 pr-4 flex items-center text-gray-400 transition-colors hover:text-brand-600 dark:hover:text-brand-400 focus:outline-none focus:ring-2 focus:ring-brand-500/50 rounded-r-xl"
                                    :aria-label="show ? 'Hide password' : 'Show password'"
                                    tabindex="0">
                                <x-fa-icon x-show="!show" name="eye" class="text-sm" />
                                <x-fa-icon x-show="show" x-cloak name="eye-slash" class="text-sm" />
                            </button>
                        </div>
                    </div>

                    {{-- Submit Button --}}
                    <button type="submit"
                            class="group relative flex w-full items-center justify-center gap-3 rounded-xl bg-gradient-to-r from-brand-600 via-brand-500 to-brand-600 py-4 text-base font-semibold text-white shadow-xl shadow-brand-500/30 transition-all duration-300 hover:-translate-y-1 hover:from-brand-700 hover:via-brand-600 hover:to-brand-700 hover:shadow-brand-500/40 active:translate-y-0 active:scale-[0.99] disabled:opacity-60 disabled:hover:translate-y-0 disabled:hover:scale-100 focus:outline-none focus:ring-4 focus:ring-brand-500/30 animate-fade-in-up stagger-5">
                        <span class="relative z-10">Sign In</span>
                        <x-fa-icon name="arrow-right" class="relative z-10 text-sm transition-transform group-hover:translate-x-1" />
                        {{-- Shimmer overlay --}}
                        <span class="absolute inset-0 rounded-xl overflow-hidden opacity-0 group-hover:opacity-100 transition-opacity duration-300 animate-shimmer"></span>
                    </button>
                </form>

                {{-- Microsoft SSO --}}
                @if($entraEnabled ?? false)
                    <div class="my-8 animate-fade-in-up stagger-6">
                        <div class="flex items-center gap-4">
                            <div class="flex-1 border-t border-gray-200 dark:border-gray-700"></div>
                            <span class="text-sm font-medium text-gray-400 dark:text-gray-500 whitespace-nowrap">or continue with</span>
                            <div class="flex-1 border-t border-gray-200 dark:border-gray-700"></div>
                        </div>
                        <a href="{{ route('auth.microsoft') }}"
                           class="mt-5 flex w-full items-center justify-center gap-3 rounded-xl border border-gray-200 bg-white/50 py-3.5 text-base font-medium text-gray-700 shadow-sm transition-all duration-200 hover:bg-white hover:border-gray-300 hover:shadow-md hover:-translate-y-0.5 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-200 dark:hover:bg-gray-800 dark:hover:border-gray-600">
                            <svg width="20" height="20" viewBox="0 0 23 23" class="shrink-0"><rect width="11" height="11" fill="#f25022"/><rect x="12" width="11" height="11" fill="#7fba00"/><rect y="12" width="11" height="11" fill="#00a4ef"/><rect x="12" y="12" width="11" height="11" fill="#ffb900"/></svg>
                            Sign in with Microsoft
                        </a>
                    </div>
                @endif

                {{-- Footer Info --}}
                <div class="mt-8 pt-6 border-t border-gray-200/50 dark:border-gray-700/50 animate-fade-in-up stagger-7">
                    <p class="text-center text-sm text-gray-500 dark:text-gray-400">
                        {{ ($entraEnabled ?? false) ? 'Microsoft Entra ID SSO enabled' : 'Local Development Mode' }}
                    </p>
                    <p class="mt-3 text-center text-xs text-gray-400 dark:text-gray-500">
                        &copy; {{ date('Y') }} MITO Electronic. All rights reserved.
                    </p>
                    <p class="mt-1 text-center text-xs text-gray-400 dark:text-gray-500">
                        TRACKER-ASSET v{{ config('app.version', '1.0.0') }}
                    </p>
                </div>
            </div>
        </main>
    </div>
</body>
</html>