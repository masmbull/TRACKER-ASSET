<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#2e3139">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>@yield('title', 'TRACKER-ASSET')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Alias must match bunny() in vite.config.js, familyToSlug('Lato'). --}}
    {{ \Illuminate\Support\Facades\Vite::fonts('lato') }}
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/mito-icon.png') }}">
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
    @stack('styles')
</head>
<body
    data-mito-logo="{{ asset('images/mito-icon.png') }}"
    x-data="{ darkMode: JSON.parse(localStorage.getItem('darkMode') || 'false') }"
    x-init="$watch('darkMode', v => { localStorage.setItem('darkMode', JSON.stringify(v)); document.documentElement.classList.toggle('dark', v) }); document.documentElement.classList.toggle('dark', darkMode)"
    class="font-sans"
>
    <!-- Endpoint Central paints a flat canvas: the ambient aurora layer that
         used to sit here is gone (see app.css, ambient background system). -->

    <!-- Thin top progress bar: shown during navigations and async posts.
         CSS-only animation, zero layout shift, non-blocking. -->
    <div id="top-progress" role="progressbar" aria-label="Page loading" aria-valuemin="0" aria-valuemax="100" aria-valuetext=""></div>

    <!-- Toast stack: non-blocking notices, filled by app.js. -->
    <div id="toast-stack" aria-live="polite"></div>

    <!-- Page Wrapper -->
    {{-- h-screen + overflow-hidden, not min-h-screen: the page itself must not
         scroll, or the sidebar scrolls away with the content. The viewport is
         locked and the content column owns the only scrollbar. --}}
    {{-- Page surface uses body background (var(--bg-page)) from app.css --}}
    {{-- Two-tier shell, matching Endpoint Central: a full-width dark module bar
         on top, then a white contextual rail beside the scrolling content. --}}
    <div class="app-frame flex h-screen flex-col overflow-hidden">

        <!-- Sidebar -->
        @php
            $route = request()->route()->getName();

            // Section matching, not string equality.
            //
            // The menu wrote `$route === 'templates.*'`, which is a comparison,
            // not a pattern: "templates.index" === "templates.*" is false for
            // every page that exists, so none of those entries ever lit up. The
            // exact match is kept first so a section named for one route still
            // resolves without Str at all.
            $isSection = fn (string $pattern): bool => $route === $pattern
                || \Illuminate\Support\Str::is($pattern, (string) $route);
            $activeRouteAliases = [
                'assets.index' => ['assets.show', 'assets.create', 'assets.edit', 'assets.audit', 'assets.audit.device', 'assets.transfer', 'assets.repair.create', 'assets.import', 'barcode.form'],
                'assets.qr.sheet' => ['assets.qr'],
                'documents.index' => ['documents.preview', 'documents.download', 'documents.edit', 'documents.update', 'documents.create', 'documents.generate'],
                'templates.index' => ['templates.create', 'templates.show'],
                'reports.index' => ['reports.export'],
                'transfers.index' => ['transfers.create', 'transfers.show', 'transfers.edit'],
                'ike-bast.inspection.index' => ['ike-bast.inspection.create', 'ike-bast.inspection.show'],
                'agent.fleet' => ['agent.index', 'agent.commands', 'agent.releases', 'agent.fingerprint', 'agent.promote'],
                'users.index' => ['users.create', 'users.edit'],
            ];
            // Two-tier navigation. The dark top bar carries the modules
            // (Endpoint Central calls them Home / Inventory / Admin ...), and
            // the white rail underneath carries only the current module's
            // own views - so a user always knows which module they are in.
            $modules = [
                'home' => [
                    'label' => 'Home',
                    'icon'  => 'dashboard',
                    'rail'  => [
                        ['label' => 'Overview', 'items' => [
                            ['route' => 'dashboard', 'label' => 'Dashboard'],
                            ['route' => 'activity.index', 'label' => 'Activity Log', 'gate' => 'view-activity-log'],
                        ]],
                    ],
                ],
                'inventory' => [
                    'label' => 'Inventory',
                    'icon'  => 'inventory',
                    'rail'  => [
                        ['label' => 'Views', 'items' => [
                            ['route' => 'assets.index', 'label' => 'Assets'],
                            // Its own entry, not only a Quick-actions item: printing
                            // labels is a recurring job someone goes looking for.
                            ['route' => 'assets.qr.sheet', 'label' => 'QR Labels', 'gate' => 'viewAny', 'model' => App\Models\Asset::class],
                        ]],
                        ['label' => 'Actions', 'items' => [
                            ['route' => 'transfers.index', 'label' => 'Transfers'],
                            ['route' => 'ike-bast.inspection.index', 'label' => 'Inspections', 'gate' => 'manage-master-data'],
                        ]],
                    ],
                ],
                'documents' => [
                    'label' => 'Documents',
                    'icon'  => 'documents.index',
                    'rail'  => [
                        ['label' => 'Views', 'items' => [
                            ['route' => 'documents.index', 'label' => 'All Documents'],
                            ['route' => 'templates.index', 'label' => 'Templates', 'gate' => 'manage-master-data'],
                        ]],
                    ],
                ],
                'reports' => [
                    'label' => 'Reports',
                    'icon'  => 'reports.index',
                    'rail'  => [
                        ['label' => 'Views', 'items' => [
                            ['route' => 'reports.index', 'label' => 'Reports', 'gate' => 'export-assets'],
                        ]],
                    ],
                ],
                'admin' => [
                    'label' => 'Admin',
                    'icon'  => 'master',
                    'rail'  => [
                        ['label' => 'System', 'items' => [
                            ['route' => 'master.index', 'label' => 'Master Data', 'gate' => 'manage-master-data'],
                            ['route' => 'users.access', 'label' => 'Access Control', 'gate' => 'manage-users'],
                            ['route' => 'trash.index', 'label' => 'Recycle Bin', 'gate' => 'manage-users'],
                            ['route' => 'users.index', 'label' => 'Users', 'gate' => 'manage-users'],
                        ]],
                        ['label' => 'Operations', 'items' => [
                            ['route' => 'agent.fleet', 'label' => 'Live Fleet', 'gate' => 'manage-agents'],
                            ['route' => 'services.index', 'label' => 'Services', 'gate' => 'manage-users'],
                        ]],
                    ],
                ],
            ];

            // Which module owns the current route. Prefix matching, so
            // assets.show / documents.preview / master.create all light up the
            // tab their page belongs to instead of falling back to Home.
            $activeModule = match (true) {
                in_array($route, ['dashboard', 'activity.index'], true) => 'home',
                \Illuminate\Support\Str::is(['assets.*', 'transfers.*', 'ike-bast.*', 'barcode.*'], (string) $route) => 'inventory',
                \Illuminate\Support\Str::is(['documents.*', 'templates.*'], (string) $route) => 'documents',
                \Illuminate\Support\Str::is(['reports.*'], (string) $route) => 'reports',
                \Illuminate\Support\Str::is(['users.*', 'master.*', 'agent.*', 'services.*', 'trash.*'], (string) $route) => 'admin',
                default => 'home',
            };

            // A module with nothing the user may see loses its tab, rather
            // than rendering an empty rail.
            $canSee = fn (array $item): bool =>
                ! isset($item['gate']) || Gate::allows($item['gate'], $item['model'] ?? []);

            $visibleModules = array_filter($modules, fn (array $module): bool =>
                collect($module['rail'])->pluck('items')->flatten(1)->filter($canSee)->isNotEmpty());

            // Every module needs a landing URL. master.index carries a
            // {type} segment, so it falls back to the first master type the
            // same way the rail item does - route('master.index') alone
            // throws "Missing required parameter".
            $moduleHome = fn (array $module): string => match (true) {
                str_starts_with($module['rail'][0]['items'][0]['route'], 'master.index')
                    => route('master.index', request()->route('type') ?? 'companies'),
                default => route($module['rail'][0]['items'][0]['route']),
            };
        @endphp

        {{-- Tier 1: the dark module bar. Full width, sits above the rail. --}}
        <header class="app-topbar relative z-40 flex w-full shrink-0 items-center gap-1 border-b border-black/20 bg-[#2E3139] dark:border-white/10 dark:bg-[#23252B]">
            <a href="{{ route('dashboard') }}" class="ec-brand flex shrink-0 items-center gap-2 pl-3 pr-4" aria-label="TRACKER-ASSET home">
                <img src="{{ asset('images/mito-icon.png') }}" alt="" width="24" height="24" class="h-6 w-6 shrink-0 rounded-[3px]">
                <span class="ec-brand-name hidden text-[15px] font-bold tracking-tight text-white sm:block">TRACKER-ASSET</span>
            </a>

            <nav class="ec-tabs min-w-0" aria-label="Modules">
                @foreach($visibleModules as $moduleKey => $module)
                    <a href="{{ $moduleHome($module) }}"
                       class="ec-tab {{ $moduleKey === $activeModule ? 'is-active' : '' }}"
                       @if($moduleKey === $activeModule) aria-current="page" @endif>
                        <x-icon :name="$module['icon']" />
                        <span>{{ $module['label'] }}</span>
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex shrink-0 items-center gap-1 pr-2">
                <button id="pwa-install-button" type="button" hidden
                        class="ec-icon-btn hidden" aria-label="Install app" title="Install app">
                    <x-icon name="install" />
                </button>

                <button type="button" @click.prevent="darkMode = !darkMode"
                        :aria-label="darkMode ? 'Switch to light mode' : 'Switch to dark mode'"
                        :title="darkMode ? 'Switch to light mode' : 'Switch to dark mode'"
                        class="ec-icon-btn">
                    <x-icon name="sun" class="hidden dark:block" />
                    <x-icon name="moon" class="dark:hidden" />
                </button>

                <div class="relative ml-1" x-data="{ dropdownOpen: false }" @click.outside="dropdownOpen = false">
                    <button type="button" class="flex items-center gap-2 rounded-[3px] px-1.5 py-1 text-white/90 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#648DF5]"
                            @click="dropdownOpen = !dropdownOpen" :aria-expanded="dropdownOpen ? 'true' : 'false'">
                        <span class="ec-avatar">{{ strtoupper(substr(Auth::user()?->name ?? 'U', 0, 1)) }}</span>
                        <span class="hidden text-[13px] font-semibold md:block">{{ Auth::user()?->name }}</span>
                        <x-icon name="chevron-down" ::class="dropdownOpen && 'rotate-180'" class="hidden h-4 w-4 text-white/60 transition-transform duration-200 md:block" />
                    </button>

                    <div x-show="dropdownOpen" x-cloak
                         x-transition:enter="transition duration-200 ease-out"
                         x-transition:enter-start="opacity-0 -translate-y-1 scale-95" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         x-transition:leave="transition duration-150 ease-in"
                         x-transition:leave-start="opacity-100 translate-y-0 scale-100" x-transition:leave-end="opacity-0 -translate-y-1 scale-95"
                         class="tracker-dropdown absolute right-0 z-50 mt-2 w-[min(19rem,calc(100vw-2rem))] origin-top-right overflow-hidden rounded-[4px] border border-[#E3E4E9] bg-white p-1 shadow-[0_12px_36px_-12px_rgba(16,24,40,.4)] dark:border-[#344054] dark:bg-[#1D2939]">
                        <div class="flex items-center gap-3 border-b border-[#E3E4E9] px-3 py-3 dark:border-[#344054]">
                            <span class="ec-avatar !h-9 !w-9 !text-sm">{{ strtoupper(substr(Auth::user()?->name ?? 'U', 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="truncate text-[13px] font-bold text-[#17181C] dark:text-white">{{ Auth::user()?->name }}</p>
                                <p class="truncate text-[12px] text-[#5A5F6B] dark:text-gray-400">{{ Auth::user()?->email }}</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between px-3 py-2">
                            <span class="text-[12px] text-[#5A5F6B]">Signed in as</span>
                            <span class="rounded-[3px] bg-[#EFF4FF] px-2 py-0.5 text-[11px] font-bold capitalize text-[#264CA0] dark:bg-[#1B2A4A] dark:text-[#93B2FA]">{{ Auth::user()?->role }}</span>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="group flex w-full items-center gap-3 rounded-[3px] px-3 py-2.5 text-[13px] font-semibold text-[#17181C] transition hover:bg-[#FEF3F2] hover:text-[#B42318] dark:text-gray-200 dark:hover:bg-[#3B1B18]">
                                <x-icon name="logout" class="h-4 w-4 text-[#5A5F6B] transition-colors group-hover:text-[#B42318]" />
                                Sign out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="app-shell flex min-h-0 flex-1 overflow-hidden">

        <aside class="sidebar flex h-full shrink-0 flex-col overflow-hidden border-r border-[#E3E4E9] bg-white dark:border-gray-800 dark:bg-gray-900" aria-label="Module navigation">
            <!-- Rail header: names the module this rail belongs to. The brand
                 itself moved up into the dark bar, so this strip stays slim. -->
            <div class="sidebar-header flex shrink-0 items-center justify-between gap-2 border-b border-[#E3E4E9] dark:border-gray-800">
                <span class="sidebar-module truncate">{{ $modules[$activeModule]['label'] }}</span>
            </div>

            <!-- Sidebar Nav -->
            <div class="no-scrollbar flex min-h-0 flex-1 flex-col overflow-y-auto py-2 duration-300 ease-linear">
                @foreach($modules[$activeModule]['rail'] as $group)
                    <nav class="mb-3" aria-label="Main navigation">
                        <h3 class="sidebar-group-label mb-1">
                            <span>{{ $group['label'] }}</span>
                        </h3>
                        <ul class="flex flex-col gap-0.5">
                            @foreach($group['items'] as $item)
                                {{-- 'model' lets an entry use a policy ability
                                     ("create" on Asset) rather than a plain named
                                     gate; without it Gate::allows('create') has
                                     nothing to resolve a policy from and denies
                                     everybody. --}}
                                @if(!isset($item['gate']) || Gate::allows($item['gate'], $item['model'] ?? []))
                                    @php
                                        $isActive = $route === $item['route']
                                            || in_array($route, $activeRouteAliases[$item['route']] ?? [], true)
                                            || ($item['route'] === 'master.index' && $isSection('master.*'));
                                        $href = $item['route'] === 'master.index'
                                            ? route('master.index', request()->route('type') ?? 'companies')
                                            : route($item['route']);
                                    @endphp
                                    <li>
                                        <a href="{{ $href }}"
                                           data-tooltip="{{ $item['label'] }}"
                                           class="menu-item group {{ $isActive ? 'menu-item-active' : 'menu-item-inactive' }}">
                                            <span class="sidebar-icon-frame {{ $isActive ? 'sidebar-icon-frame-active' : '' }}">
                                                <x-icon :name="$item['route']" class="sidebar-icon" />
                                            </span>
                                            <span class="menu-item-text">{{ $item['label'] }}</span>
                                        </a>
                                    </li>
                                @endif
                            @endforeach
                        </ul>
                    </nav>
                @endforeach

            </div>
        </aside>

        <!-- Content Area -->
        {{-- The only scrolling region on the page. min-w-0 lets it shrink beside
             the sidebar instead of forcing the flex row wider. --}}
        <div class="app-content relative flex min-w-0 flex-1 flex-col overflow-x-hidden overflow-y-auto">
            <!-- Main Content -->
            <main class="app-main">
                <div class="app-main-inner animate-fade-up mx-auto w-full max-w-7xl p-4 md:p-6">
                    <!-- Flash messages become toasts via app.js: no banner push,
                         no layout shift, and the notice survives as a toast. -->
                    @if(session('success'))
                        <div data-flash-toast="{{ session('success') }}" data-flash-type="success" class="hidden"></div>
                    @endif
                    @if(session('error'))
                        <div data-flash-toast="{{ session('error') }}" data-flash-type="error" class="hidden"></div>
                    @endif
                    @if(session('warning'))
                        <div data-flash-toast="{{ session('warning') }}" data-flash-type="info" class="hidden"></div>
                    @endif

                    {{--
                        Validation errors.

                        The flash messages above are all this layout used to show, so a
                        rejected form came back looking exactly like a form that had
                        been saved: the page reloaded, the fields showed their stored
                        values, and nothing said why. The asset edit form had no
                        @error anywhere and no old() either, so every field the user
                        had just filled in was silently replaced by what was already
                        in the database.

                        Rendered here rather than per form so a view cannot forget:
                        a form that shows errors nowhere is indistinguishable from a
                        form that worked. Deliberately not the <x-alert> component,
                        which dismisses itself after five seconds - fine for "saved",
                        useless for "here is what to fix".
                    --}}
                    @if($errors->any())
                        <div class="mb-4 rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-theme-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400"
                             role="alert"
                             aria-labelledby="validation-errors-heading">
                            <p id="validation-errors-heading" class="font-semibold">
                                {{ trans_choice('Ada :count masalah pada permintaan ini.|Ada :count masalah pada permintaan ini.', $errors->count(), ['count' => $errors->count()]) }}
                            </p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
        </div>
    </div>

    {{-- Above action dialogs but below the topbar, so request progress is visible
         without covering navigation. --}}
    <div id="ajax-action-modal" class="process-overlay fixed inset-0 z-[10000] hidden items-center justify-center bg-gray-950/60 p-4 backdrop-blur-md" role="presentation" aria-live="polite">
        <section class="modal-panel process-dialog animate-scale-in w-full max-w-lg rounded-[4px] border border-[#E3E4E9] bg-white p-6 shadow-theme-xl dark:border-gray-700 dark:bg-[#182230]" role="dialog" aria-modal="true" aria-labelledby="ajax-action-title" aria-describedby="ajax-action-message">
            <div class="flex items-start gap-4">
                <div id="ajax-action-icon" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300" aria-hidden="true">
                    <x-icon name="activity" class="h-5 w-5" />
                </div>
                <div id="ajax-action-spinner" class="mt-0.5 hidden shrink-0" aria-hidden="true">
                    {{-- Logo only: the progress bar and the phase list already
                         say "working", and a spinning ring on top of them was
                         the leftover spinner. --}}
                    <x-mito-loader size="md" :ring="false" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="ajax-action-title" class="text-lg font-semibold text-gray-900 dark:text-white">Working</h2>
                            <p id="ajax-action-message" class="mt-1 text-theme-sm text-gray-600 dark:text-gray-300">Please wait.</p>
                        </div>
                        {{-- Minimize keeps the poller alive; only the panel is hidden.
                             The floating pill below can bring it back at any time. --}}
                        <button id="ajax-action-minimize" type="button"
                                class="shrink-0 rounded-lg border border-gray-200 bg-white p-1.5 text-gray-500 transition hover:border-brand-300 hover:bg-brand-50 hover:text-brand-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:bg-brand-500/10 dark:hover:text-brand-300"
                                title="Minimize — the task keeps running" aria-label="Minimize progress panel">
                            <x-icon name="chevron-down" class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>

            {{-- Progress bar, shown only once the server has told us which command
                 to watch. The spinner covers "sending the request"; this covers
                 "the agent is doing the work", which is a different wait entirely -
                 a scan can run for a minute and an old spinner just spins. --}}
            <div id="ajax-action-progress" class="mt-4 hidden">
                <div class="mb-2 flex items-center justify-between text-theme-xs">
                    <span id="ajax-action-stage" class="font-medium text-gray-500 dark:text-gray-400">Starting…</span>
                    <span id="ajax-action-percent" class="tabular-nums font-semibold text-gray-700 dark:text-gray-200">0%</span>
                </div>
                <div class="process-progress-track h-2.5 w-full overflow-hidden rounded-full bg-gray-100 ring-1 ring-inset ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <div id="ajax-action-bar" class="h-full rounded-[2px] bg-gradient-to-r from-brand-700 via-brand-500 to-brand-300 transition-[width] duration-500 ease-out" role="progressbar" aria-label="Task progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="width: 0%"></div>
                </div>
            </div>

            {{-- The named phases of this action, as a checklist. The bar answers "how
                 far"; this answers "how far to what", which a lone 40% cannot.
                 Filled by watchCommand/watchBatch from the status endpoint. --}}
            <ol id="ajax-action-steps" class="mt-4 hidden space-y-2"></ol>

            {{-- One line per device for a fleet-wide action. The aggregate bar
                 above says how far the rollout is, but "which laptop is stuck" is
                 the question an operator actually has, and a count of "0 of 3"
                 cannot answer it. Filled by watchBatch from the per-command
                 status endpoint, which now carries the device name. --}}
            <ul id="ajax-action-devices" class="mt-3 hidden max-h-52 space-y-1.5 overflow-y-auto"></ul>

            <div class="mt-5 flex justify-end">
                <button id="ajax-action-close" type="button" class="hidden rounded-lg bg-brand-600 px-4 py-2 text-theme-sm font-medium text-white transition hover:bg-brand-700">Done</button>
            </div>
        </section>
    </div>

    {{-- The minimized form of the same task. It is a button, so one click restores
         the full panel; the poll interval is untouched by minimizing. --}}
    <button id="ajax-action-minimized" type="button"
            class="process-minimized fixed right-4 bottom-4 z-[9997] hidden w-[min(22rem,calc(100vw-2rem))] items-center gap-3 rounded-[4px] border border-[#BFD3FD] bg-white px-4 py-3 text-left shadow-theme-xl transition hover:-translate-y-0.5 hover:border-brand-400 dark:border-brand-500/30 dark:bg-[#182230]"
            aria-label="Restore progress panel">
        <span class="process-minimized-pulse relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
            <x-icon name="activity" class="h-4 w-4" />
        </span>
        <span class="min-w-0 flex-1">
            <span id="ajax-action-minimized-title" class="block truncate text-theme-sm font-semibold text-gray-800 dark:text-white">Working</span>
            <span id="ajax-action-minimized-detail" class="block truncate text-theme-xs text-gray-500 dark:text-gray-400">Task still running…</span>
        </span>
        <span id="ajax-action-minimized-percent" class="shrink-0 tabular-nums text-theme-sm font-bold text-brand-600 dark:text-brand-300">0%</span>
        <x-icon name="chevron-down" class="h-4 w-4 shrink-0 rotate-180 text-gray-400" />
    </button>

    <script>
        // Async action forms (data-modal-action): POST via fetch, no redirect.
        //
        // Success dismisses itself: the modal closes, a toast confirms, and the
        // page stays exactly where it was. Only a failure keeps the modal open,
        // with the error readable and a Done button to leave.
        (() => {
            const modal = document.getElementById('ajax-action-modal');
            const title = document.getElementById('ajax-action-title');
            const message = document.getElementById('ajax-action-message');
            const spinner = document.getElementById('ajax-action-spinner');
            const actionIcon = document.getElementById('ajax-action-icon');
            const closeButton = document.getElementById('ajax-action-close');
            const progressWrap = document.getElementById('ajax-action-progress');
            const stageEl = document.getElementById('ajax-action-stage');
            const percentEl = document.getElementById('ajax-action-percent');
            const barEl = document.getElementById('ajax-action-bar');
            const devicesEl = document.getElementById('ajax-action-devices');
            const stepsEl = document.getElementById('ajax-action-steps');
            const minimizeButton = document.getElementById('ajax-action-minimize');
            const minimized = document.getElementById('ajax-action-minimized');
            const minimizedTitle = document.getElementById('ajax-action-minimized-title');
            const minimizedDetail = document.getElementById('ajax-action-minimized-detail');
            const minimizedPercent = document.getElementById('ajax-action-minimized-percent');

            const busyBar = () => document.getElementById('top-progress');
            const setBar = (on) => busyBar()?.classList.toggle('is-busy', on);

            const closeModal = () => {
                if (modal.dataset.busy !== 'true') {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    window.clearInterval(pollTimer);
                    pollTimer = null;
                    clearDeviceList();
                    clearSteps();
                }
            };

            let pollTimer = null;
            let pollStartedAt = 0;

            /**
             * Minimize only hides the panel. `pollTimer` and the command watcher
             * keep running, so the task still finishes while the operator works
             * elsewhere on the page. The floating pill is the way back in.
             */
            const updateMinimized = (label, detail, percent) => {
                minimizedTitle.textContent = label || 'Working';
                minimizedDetail.textContent = detail || 'Task still running…';
                minimizedPercent.textContent = (Number(percent) || 0) + '%';
            };

            const minimizeModal = () => {
                if (modal.dataset.busy !== 'true') {
                    return;
                }
                updateMinimized(title.textContent, stageEl.textContent, String(Number(percentEl.textContent.replace('%', '')) || 0));
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                minimized.classList.remove('hidden');
                minimized.classList.add('flex');
            };

            const restoreModal = () => {
                if (modal.dataset.busy !== 'true') {
                    return;
                }
                minimized.classList.add('hidden');
                minimized.classList.remove('flex');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            };

            /**
             * The one place a task becomes a notification. A queued script can
             * take minutes on the agent; the operator may have minimized the
             * panel, so a passive toast was too easy to miss. SweetAlert2 waits
             * for an acknowledgement and is the last thing shown for that task.
             */
            const finishWithAlert = (heading, text, icon, html) => {
                window.clearInterval(pollTimer);
                pollTimer = null;
                setBusy(false);
                setBar(false);
                modal.dataset.busy = 'false';
                modal.removeAttribute('aria-busy');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                minimized.classList.add('hidden');
                minimized.classList.remove('flex');
                clearDeviceList();
                clearSteps();

                if (typeof window.trackerAlert === 'function') {
                    window.trackerAlert(html ? { title: heading, html, icon } : { title: heading, text, icon });
                } else {
                    window.showToast?.(text, icon === 'error' ? 'error' : 'success');
                }
                window.dispatchEvent(new CustomEvent('async-action-done', { detail: { message: text } }));
            };

            const setProgressBar = (percent, stage, stalled, failed) => {
                const clamped = Math.max(5, Math.min(100, Number(percent) || 0));
                barEl.style.width = clamped + '%';
                barEl.setAttribute('aria-valuenow', String(Math.max(0, Math.min(100, Number(percent) || 0))));
                barEl.classList.toggle('from-error-600', Boolean(stalled) || Boolean(failed));
                barEl.classList.toggle('via-error-500', Boolean(stalled) || Boolean(failed));
                barEl.classList.toggle('to-error-500', Boolean(stalled) || Boolean(failed));
                barEl.classList.toggle('from-brand-700', !stalled && !failed);
                barEl.classList.toggle('via-brand-500', !stalled && !failed);
                barEl.classList.toggle('to-brand-300', !stalled && !failed);
                percentEl.textContent = (Number(percent) || 0) + '%';
                if (stage) {
                    stageEl.textContent = stage;
                }
                stageEl.classList.toggle('text-error-500', Boolean(stalled));
            };

            /**
             * Keep the bar visibly busy between reported stages.
             *
             * The agent reports a stage, then can spend tens of seconds inside it
             * (WMI hardware sweep, registry fingerprint walk). A frozen bar reads
             * as a hung job, so while the command is in flight the fill gets moving
             * stripes and the stage line carries a live elapsed counter - motion
             * that is honest, because the job really is still running.
             */
            const setBusy = (busy) => {
                barEl.classList.toggle('progress-stripes', Boolean(busy));
                if (!busy) {
                    window.clearInterval(busyTimer);
                    busyTimer = null;
                }
            };
            let busyTimer = null;
            const startElapsedTicker = (baseLabel) => {
                window.clearInterval(busyTimer);
                const base = baseLabel.replace(/\s*·\s*\d+s$/, '');
                busyTimer = window.setInterval(() => {
                    const secs = Math.round((Date.now() - pollStartedAt) / 1000);
                    stageEl.textContent = base + ' · ' + secs + 's';
                }, 1000);
            };

            /**
             * One row per device for a fleet-wide action: name, state, and the
             * agent's own stage sentence when it has one. Rendered from the
             * status poll every couple of seconds, so it stays current without any
             * server-side push.
             */
            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[ch]));

            // A remote URL can be https (MeshCentral) or a private protocol
            // (rustdesk:, tracker-remote:). A hidden anchor is the one way that
            // works for both without assuming the browser permits window.open.
            const openRemoteUrl = (url) => {
                if (!url) return;
                try {
                    const link = document.createElement('a');
                    link.href = url;
                    link.style.display = 'none';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                } catch (ignored) {
                    // The explicit link in the result still works.
                }
            };

            const remoteToolLabel = (tool) => ({
                rustdesk: 'RustDesk',
                meshcentral: 'MeshCentral',
                ultraviewer: 'UltraViewer',
                rust_remote: 'Rust Remote',
            }[tool] || 'Remote');

            const renderDeviceList = (states) => {
                if (!devicesEl) {
                    return;
                }

                // Only for a real batch: a single command already has the bar and
                // a device list of one would just repeat its name.
                if (!Array.isArray(states) || states.length < 2) {
                    devicesEl.classList.add('hidden');
                    devicesEl.innerHTML = '';
                    return;
                }

                devicesEl.classList.remove('hidden');
                devicesEl.innerHTML = states.map((s) => {
                    const name = escapeHtml((s && s.device) ? s.device : 'device');
                    let badge, tone, detail = '';

                    if (s && s.done) {
                        badge = 'done'; tone = 'text-success-600 dark:text-success-400';
                    } else if (s && s.failed) {
                        badge = 'failed'; tone = 'text-error-500'; detail = s.message || '';
                    } else if (s && s.stalled) {
                        badge = 'not responding'; tone = 'text-error-500';
                    } else if (s && s.progress !== null && s.progress !== undefined) {
                        badge = s.progress + '%'; tone = 'text-gray-600 dark:text-gray-300';
                        detail = s.label || '';
                    } else {
                        badge = 'queued'; tone = 'text-gray-500 dark:text-gray-400';
                    }

                    const sub = detail
                        ? '<span class="block truncate text-theme-xs text-gray-400">' + escapeHtml(detail) + '</span>'
                        : '';

                    return '<li class="flex items-start justify-between gap-3 rounded-lg bg-gray-50 px-3 py-1.5 dark:bg-gray-800/60">'
                        + '<span class="min-w-0"><span class="block truncate text-theme-sm font-medium text-gray-700 dark:text-gray-200">' + name + '</span>' + sub + '</span>'
                        + '<span class="shrink-0 text-theme-xs font-medium ' + tone + '">' + badge + '</span>'
                        + '</li>';
                }).join('');
            };
            const clearDeviceList = () => {
                if (devicesEl) {
                    devicesEl.classList.add('hidden');
                    devicesEl.innerHTML = '';
                }
            };

            // Icon markup for the step states, taken from the templates at the
            // end of the layout so the steps share the icon component.
            const uiIcon = (name) =>
                document.getElementById(`ui-icon-${name}`)?.innerHTML.trim() ?? '';

            /**
             * The phase checklist: each step of the action, with a tick, a spinner
             * or a dash. Uses the same escape helper as the device list.
             */
            const renderSteps = (steps) => {
                if (!stepsEl) {
                    return;
                }

                if (!Array.isArray(steps) || steps.length === 0) {
                    stepsEl.classList.add('hidden');
                    stepsEl.innerHTML = '';
                    return;
                }

                stepsEl.classList.remove('hidden');
                stepsEl.innerHTML = steps.map((step) => {
                    const label = escapeHtml(step.label);
                    let icon, tone;

                    if (step.state === 'done') {
                        tone = 'text-gray-500 dark:text-gray-400';
                        icon = `<span class="text-success-500">${uiIcon('success')}</span>`;
                    } else if (step.state === 'active') {
                        tone = 'font-medium text-gray-800 dark:text-gray-100';
                        // The branded mark instead of a generic wheel, matching
                        // the loader at the top of this same dialog.
                        icon = '<span class="relative flex h-5 w-5 items-center justify-center">'
                            + '<span class="absolute inset-0 rounded-sm bg-white dark:bg-gray-800"></span>'
                            + '<img src="{{ asset('images/mito-icon.png') }}" alt="" class="relative h-3 w-3 rounded-sm">'
                            + '<span class="mito-loader-ring absolute -inset-0.5 rounded-sm" style="--ring-w: 1.5px"></span>'
                            + '</span>';
                    } else if (step.state === 'failed') {
                        tone = 'font-medium text-error-500';
                        icon = `<span class="text-error-500">${uiIcon('error')}</span>`;
                    } else {
                        tone = 'text-gray-400 dark:text-gray-500';
                        icon = '<span class="inline-block h-1.5 w-1.5 rounded-full bg-gray-300 dark:bg-gray-600"></span>';
                    }

                    const active = step.state === 'active';
                    const stateLabel = step.state === 'done' ? 'Complete' : (active ? 'In progress' : (step.state === 'failed' ? 'Failed' : 'Waiting'));
                    return '<li class="flex min-h-9 items-center gap-2.5 rounded-lg border border-gray-200 bg-gray-50/80 px-3 py-1.5 text-theme-sm dark:border-gray-700 dark:bg-gray-800/60 ' + tone + '">'
                        + '<span class="flex h-5 w-5 shrink-0 items-center justify-center">' + icon + '</span>'
                        + '<span class="min-w-0 flex-1 truncate">' + label + '</span>'
                        + '<span class="shrink-0 text-theme-xs ' + (active ? 'font-semibold text-brand-600 dark:text-brand-300' : 'text-gray-400 dark:text-gray-500') + '">' + stateLabel + '</span>'
                        + '</li>';
                }).join('');
            };
            const clearSteps = () => {
                if (stepsEl) {
                    stepsEl.classList.add('hidden');
                    stepsEl.innerHTML = '';
                }
            };

            /**
             * Watch the queued command until it settles, patching the bar.
             *
             * The POST has already returned - the action is only *queued* at that
             * point, and the agent may be several seconds away from picking it up.
             * Polling the command's own status is what turns "Sending your request"
             * into a bar that actually reflects the machine: 0% while it waits for
             * the agent, live percentages while it runs, and a clear end at
             * done/failed. Any failure here is silence, never an error dialog - a
             * lost poll does not mean the scan failed.
             */
            const watchCommand = (commandId) => {
                spinner.classList.add('hidden');
                actionIcon.classList.remove('hidden');
                progressWrap.classList.remove('hidden');
                clearDeviceList();
                clearSteps();
                title.textContent = 'Working';
                pollStartedAt = Date.now();
                setProgressBar(0, 'Waiting for the device…', false, false);
                setBusy(true);
                startElapsedTicker('Waiting for the device…');
                updateMinimized(title.textContent, 'Waiting for the device…', 0);

                window.clearInterval(pollTimer);
                pollTimer = window.setInterval(async () => {
                    try {
                        const response = await fetch('/agent/commands/' + commandId + '/status', {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                            credentials: 'same-origin',
                        });
                        if (!response.ok) {
                            return;
                        }
                        const state = await response.json();

                        // Name the action once the server tells us what it is, so
                        // the dialog says "Updating", "Scanning", "Running script"
                        // instead of a generic "Working".
                        if (state.command) {
                            title.textContent = {
                                update: 'Updating agent',
                                scan: 'Scanning device',
                                elevate: 'Requesting administrator',
                                script: 'Running script',
                                power: 'Executing power action',
                                uninstall: 'Removing agent',
                            }[state.command] || 'Working';
                        }

                        renderSteps(state.steps);

                        if (state.done || state.failed) {
                            window.clearInterval(pollTimer);
                            pollTimer = null;
                            setBusy(false);
                            setProgressBar(state.done ? 100 : (state.progress ?? 100), state.failed ? 'Failed' : 'Completed', false, state.failed);
                            updateMinimized(state.failed ? 'Action failed' : 'Done', 'Completed', 100);

                            // A remote request comes back with credentials in
                            // the command result. Show them with a launcher, and
                            // never silently drop them into a generic toast.
                            let resultHtml;
                            let heading = state.failed ? 'Action failed' : 'Action complete';
                            let body = state.message || (state.failed ? 'The device reported a failure.' : 'The device finished this action.');
                            if (state.credentials && state.credentials.id && state.credentials.password) {
                                const tool = remoteToolLabel(state.remote_tool);
                                // Hand the signed URL to the browser. When the
                                // operator has run the one-time registry setup,
                                // this opens UltraViewer with -i/-p immediately.
                                // The buttons below remain as fallbacks: a browser
                                // may ask for confirmation, or the setup may not
                                // have been installed on this machine yet.
                                openRemoteUrl(state.remote_url);

                                resultHtml = '<div class="tracker-remote-result">'
                                    + '<p class="mb-2 text-sm text-gray-600 dark:text-gray-300">' + escapeHtml(tool) + ' reported these credentials for this laptop:</p>'
                                    + '<p class="mb-1 text-sm"><strong>ID:</strong> <code class="rounded bg-gray-100 px-1.5 py-0.5 dark:bg-gray-800">' + escapeHtml(state.credentials.id) + '</code></p>'
                                    + '<p class="mb-3 text-sm"><strong>Password:</strong> <code class="rounded bg-gray-100 px-1.5 py-0.5 dark:bg-gray-800">' + escapeHtml(state.credentials.password) + '</code></p>'
                                    + '<div class="flex flex-wrap gap-2">'
                                    + (state.remote_url
                                        ? '<a href="' + escapeHtml(state.remote_url) + '" class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Buka ' + escapeHtml(tool) + '</a>'
                                        : '')
                                    + '<a href="/agent/commands/' + commandId + '/launcher" class="inline-flex items-center rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800">Download launcher</a>'
                                    + '<a href="/agent/remote/protocol" download class="inline-flex items-center rounded-lg border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-500 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-800">Setup sekali</a>'
                                    + '</div>'
                                    + '<p class="mt-3 text-xs text-gray-400">Jendela koneksi ' + escapeHtml(tool) + ' dibuka otomatis. Saat browser bertanya sekali, centang “Always allow” agar Remote berikutnya langsung terbuka tanpa dialog. Kalau protokol belum terpasang, jalankan “Setup sekali” atau unduh launcher. Kredensial dapat berubah saat klien di-restart.</p>'
                                    + '</div>';
                                heading = tool + ' credentials ready';
                            } else if (state.is_remote && state.remote_message) {
                                // The script succeeded but found no credentials.
                                // "Script completed successfully." is technically
                                // true and completely useless to the operator.
                                heading = 'Remote tidak tersedia';
                                body = state.remote_message;
                                resultHtml = '<div class="tracker-remote-result rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">'
                                    + escapeHtml(state.remote_message)
                                    + '</div>';
                            }
                            finishWithAlert(heading, body, state.failed ? 'error' : 'success', resultHtml);
                            return;
                        }

                        if (state.stalled) {
                            // Release the dialog but keep watching. A dead agent
                            // must not pin the modal open, and "not responding" is
                            // what an operator can act on - but the inbox redelivers
                            // a stalled command, so this device can still come back
                            // and finish, and a dialog frozen on a failure it no
                            // longer owes is its own lie.
                            setBusy(false);
                            window.clearInterval(busyTimer);
                            busyTimer = null;
                            modal.dataset.busy = 'false';
                            modal.removeAttribute('aria-busy');
                            closeButton.classList.remove('hidden');
                            setBar(false);
                            const device = state.device ? state.device + ': ' : '';
                            const explanation = state.status === 'pending'
                                ? 'The agent has not collected this command. It stays queued and is retried once the device is online.'
                                : 'The agent stopped reporting progress. Check the device before trying again.';
                            setProgressBar(state.progress, device + explanation, true, false);
                            title.textContent = 'Device not responding';
                            message.textContent = explanation;
                            updateMinimized(title.textContent, explanation, state.progress);
                            return;
                        }

                        setProgressBar(state.progress, state.label || 'In progress…', state.stalled, false);
                        setBusy(!state.stalled);
                        startElapsedTicker(state.label || 'In progress…');
                        updateMinimized(title.textContent, state.label || 'In progress…', state.progress);
                    } catch {
                        // Silence; the next tick retries.
                    }
                }, 1500);
            };

            /**
             * Watch a broadcast rollout: one command per device, each on its own clock.
             *
             * "Push to fleet" queues an update per machine, so there is no single
             * percentage to show - one device may be offline and not started, another
             * already back up. The bar therefore tracks how many queued updates have
             * settled, with the stage of whichever device is furthest along as the
             * detail line beneath it.
             */
            const watchBatch = (commandIds) => {
                spinner.classList.add('hidden');
                actionIcon.classList.remove('hidden');
                progressWrap.classList.remove('hidden');
                clearSteps();
                title.textContent = 'Fleet action';
                pollStartedAt = Date.now();
                setProgressBar(0, '0 of ' + commandIds.length + ' devices...', false, false);
                setBusy(true);
                startElapsedTicker('0 of ' + commandIds.length + ' devices...');
                updateMinimized(title.textContent, '0 of ' + commandIds.length + ' devices...', 0);

                window.clearInterval(pollTimer);
                pollTimer = window.setInterval(async () => {
                    try {
                        const states = await Promise.all(commandIds.map(async (id) => {
                            const response = await fetch('/agent/commands/' + id + '/status', {
                                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                                credentials: 'same-origin',
                            });
                            return response.ok ? response.json() : null;
                        }));

                        renderDeviceList(states);

                        const settled = states.filter((s) => s && (s.done || s.failed));
                        const failed = settled.filter((s) => s && s.failed).length;

                        // A device whose agent never answers must not pin the bar
                        // open forever. Once a command reads as stalled (the agent
                        // went quiet past the grace window) it is counted as
                        // settled-unfinished, so the rollout can report itself
                        // rather than sitting at "2 of 5 devices" for an hour on a
                        // laptop that is simply switched off.
                        const stalled = states.filter((s) => s && s.stalled && !s.done && !s.failed).length;
                        const accounted = settled.length + stalled;

                        const total = commandIds.length;
                        const percent = Math.round((accounted / total) * 100);
                        const failedNote = failed > 0 ? ' (' + failed + ' failed)' : '';
                        const stalledNote = stalled > 0 ? ' (' + stalled + ' not responding)' : '';
                        const completedCount = accounted;

                        if (accounted === total) {
                            window.clearInterval(pollTimer);
                            pollTimer = null;
                            setBusy(false);
                            const summary = completedCount + ' of ' + total + ' devices accounted for' + failedNote + stalledNote;
                            setProgressBar(100, summary, false, failed > 0 || stalled > 0);
                            updateMinimized('Fleet action complete', summary, 100);
                            const successful = settled.length - failed;
                            finishWithAlert(
                                (failed + stalled) > 0 ? 'Fleet action finished with issues' : 'Fleet action complete',
                                successful + ' of ' + total + ' devices completed successfully' + failedNote + stalledNote + '. Stalled devices are not confirmed as updated.',
                                failed > 0 ? 'error' : (stalled > 0 ? 'warning' : 'success')
                            );
                            return;
                        }

                        const furthest = states.find((s) => s && s.status === 'in_progress') || states.find((s) => s && !s.done && !s.failed && !s.stalled);
                        const detail = furthest?.label || (stalled > 0 ? stalled + ' not responding' : 'Waiting for devices…');
                        setProgressBar(percent, accounted + ' of ' + total + ' devices accounted for · ' + detail, false, stalled > 0);
                        setBusy(true);
                        startElapsedTicker(settled.length + ' of ' + total + ' devices · ' + detail);
                        updateMinimized(title.textContent, detail, percent);
                    } catch {
                        // Silence; the next tick retries.
                    }
                }, 2000);
            };

            // Delegated on document, not bound per form.
            //
            // The per-form binding this replaces ran once, at load, over a
            // querySelectorAll snapshot. The Update button on Live Fleet lives in
            // an Alpine modal whose markup is teleported to <body>, so the form
            // it submits could be moved or (re)rendered outside that snapshot -
            // and a form with no listener fell through to a normal browser submit,
            // which the server answered with a redirect. The symptom was exactly
            // "the Update button does nothing and no progress modal appears".
            // Listening on the document catches every current and future
            // data-modal-action form, wherever Alpine puts it.
            document.addEventListener('submit', async (event) => {
                const form = event.target.closest('form[data-modal-action]');
                if (form === null) {
                    return;
                }

                event.preventDefault();

                if (modal.dataset.busy === 'true') {
                    return;
                }

                window.clearInterval(pollTimer);
                pollTimer = null;
                progressWrap.classList.add('hidden');
                modal.dataset.busy = 'true';
                minimized.classList.add('hidden');
                minimized.classList.remove('flex');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                modal.setAttribute('aria-busy', 'true');
                title.textContent = 'Working';
                message.textContent = 'Sending your request. Please wait.';
                spinner.classList.remove('hidden');
                actionIcon.classList.add('hidden');
                closeButton.classList.add('hidden');
                setBar(true);

                const submitButtons = [...form.querySelectorAll('button[type="submit"]')];
                submitButtons.forEach((button) => {
                    button.disabled = true;
                    button.classList.add('opacity-80');
                });

                // Read the URL from the attribute, not form.action: a control
                // named "action" (the power form's radios) shadows that property
                // with a RadioNodeList, so fetch() would ask for
                // agent/[object%20RadioNodeList] instead of the real endpoint.
                const actionUrl = form.getAttribute('action');

                try {
                    const response = await fetch(actionUrl, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                    });
                    const payload = response.headers.get('content-type')?.includes('application/json')
                        ? await response.json()
                        : {};

                    if (!response.ok || payload.ok !== true) {
                        throw new Error(payload.message || (response.redirected
                            ? 'Your session expired. Sign in again, then retry.'
                            : 'The action could not be completed. Please try again.'));
                    }

                    if (form.dataset.closeModal) {
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: form.dataset.closeModal }));
                    }

                    // RustDesk and MeshCentral need no agent command: the server
                    // answers with a URL and the browser opens it right away.
                    // Keep the same alert as a watched command so the operator
                    // gets a clickable fallback if the handler asks first.
                    const hasQueuedCommand = (Array.isArray(payload.command_ids) && payload.command_ids.length >= 1) || Boolean(payload.command_id);
                    if (!hasQueuedCommand && payload.remote_url) {
                        openRemoteUrl(payload.remote_url);
                        const tool = remoteToolLabel(payload.remote_tool);
                        const html = '<div class="tracker-remote-result">'
                            + '<p class="mb-3 text-sm text-gray-600 dark:text-gray-300">' + escapeHtml(payload.message || 'Remote dibuka.') + '</p>'
                            + '<a href="' + escapeHtml(payload.remote_url) + '" class="inline-flex items-center rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Buka ' + escapeHtml(tool) + '</a>'
                            + '</div>';
                        finishWithAlert(tool + ' dibuka', payload.message || 'Remote dibuka.', 'success', html);
                        return;
                    }

                    // A queued command is not a finished action: keep the dialog
                    // open and watch it. `command_ids` is the shape every
                    // multi-command action returns (Push Script, update-all), and
                    // it may hold exactly one id when the target was a single
                    // device - so it is watched as a batch from one upward, not
                    // from two. Requiring more than one made a one-laptop push
                    // skip the modal entirely and close on a bare toast.
                    if (payload.command_ids && payload.command_ids.length >= 1) {
                        submitButtons.forEach((button) => {
                            button.disabled = false;
                            button.classList.remove('opacity-80');
                        });

                        if (payload.command_ids.length === 1) {
                            watchCommand(payload.command_ids[0]);
                        } else {
                            watchBatch(payload.command_ids);
                        }

                        return;
                    }

                    if (payload.command_id) {
                        submitButtons.forEach((button) => {
                            button.disabled = false;
                            button.classList.remove('opacity-80');
                        });
                        watchCommand(payload.command_id);
                        return;
                    }

                    modal.dataset.busy = 'false';
                    modal.removeAttribute('aria-busy');
                    closeModal();
                    setBar(false);
                    window.showToast?.(payload.message || 'Done.', 'success');
                    window.dispatchEvent(new CustomEvent('async-action-done', {
                        detail: { action: actionUrl, message: payload.message || '' },
                    }));
                } catch (error) {
                    title.textContent = 'Action not completed';
                    message.textContent = error.message;
                    modal.dataset.busy = 'false';
                    modal.removeAttribute('aria-busy');
                    spinner.classList.add('hidden');
                    closeButton.classList.remove('hidden');
                    setBar(false);
                    closeButton.focus();
                } finally {
                    submitButtons.forEach((button) => {
                        button.disabled = false;
                        button.classList.remove('opacity-80');
                    });
                }
            });

            closeButton.addEventListener('click', closeModal);
            minimizeButton?.addEventListener('click', minimizeModal);
            minimized?.addEventListener('click', restoreModal);
            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal();
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });
        })();
    </script>
    {{-- Icon markup for the process steps the script above writes after load.
         Keeping it here means the steps use the shared icon component rather
         than a second copy of the paths. --}}
    <template id="ui-icon-success"><x-icon name="success" class="h-4 w-4" /></template>
    <template id="ui-icon-error"><x-icon name="error" class="h-4 w-4" /></template>

    @stack('scripts')

</body>
</html>
