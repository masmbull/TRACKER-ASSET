import Alpine from 'alpinejs';
import persist from '@alpinejs/persist';
import collapse from '@alpinejs/collapse';

// SweetAlert2 loaded on-demand — not in the initial bundle.
// The first call to trackerAlert() triggers the dynamic import.
// This saves ~125 KB (JS + CSS) from the initial page load.
let _swal = null;
const loadSwal = async () => {
    if (_swal) return _swal;
    const [{ default: Swal }] = await Promise.all([
        import('sweetalert2'),
        import('sweetalert2/dist/sweetalert2.min.css'),
    ]);
    _swal = Swal;
    return Swal;
};

window.Alpine = Alpine;

window.trackerAlert = async (options = {}) => {
    const Swal = await loadSwal();
    return Swal.fire({
        buttonsStyling: false,
        reverseButtons: true,
        showCancelButton: false,
        confirmButtonText: 'OK',
        customClass: {
            popup: 'tracker-swal-popup',
            title: 'tracker-swal-title',
            htmlContainer: 'tracker-swal-text',
            confirmButton: 'tracker-swal-confirm',
            cancelButton: 'tracker-swal-cancel',
            actions: 'tracker-swal-actions',
        },
        ...options,
    });
};

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((error) => {
            console.error('Service worker registration failed:', error);
        });
    });
}

let deferredInstallPrompt = null;
const installButton = document.getElementById('pwa-install-button');

const handleInstallPrompt = async () => {
    if (!deferredInstallPrompt) {
        return;
    }

    deferredInstallPrompt.prompt();
    await deferredInstallPrompt.userChoice;
    deferredInstallPrompt = null;

    if (installButton) {
        installButton.hidden = true;
    }
};

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;

    if (installButton) {
        installButton.hidden = false;
    }
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;

    if (installButton) {
        installButton.hidden = true;
    }
});

if (installButton) {
    installButton.addEventListener('click', handleInstallPrompt);
}

// --- Global processing modal -----------------------------------------------
// Every POST action shows a modal from the moment it is submitted until the
// server responds (navigation replaces the page, which hides it again). This
// guarantees the user always sees "something is happening" instead of a dead
// click, even for forms that were not explicitly wired with data-modal-action.
const ensureProcessModal = () => {
    let modal = document.getElementById('global-process-modal');
    if (modal) {
        return modal;
    }
    modal = document.createElement('div');
    modal.id = 'global-process-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-live', 'assertive');
    modal.className = 'fixed inset-0 z-[1000000] flex items-center justify-center bg-black/40';
    modal.style.display = 'none';
    modal.innerHTML = `
        <div class="global-process-card" role="document">
            <div class="process-logo-stage" aria-hidden="true">
                <span class="process-logo-orbit"></span>
                <img class="process-logo-mark" src="${document.body.dataset.mitoLogo}" alt="" width="44" height="44">
            </div>
            <div>
                <p style="margin:0;font-size:14px;font-weight:700;color:#17181C;text-align:center;letter-spacing:-.01em;" class="dark-text">Processing…</p>
                <p style="margin:4px 0 0;font-size:12px;color:#5A5F6B;text-align:center;" class="dark-subtext">Please wait</p>
            </div>
            <div class="process-loader-track w-36 overflow-hidden rounded-full" aria-hidden="true" style="width:144px;border-radius:9999px;"><span></span></div>
        </div>`;
    document.body.appendChild(modal);
    return modal;
};

const showProcessModal = () => {
    const modal = ensureProcessModal();
    modal.style.display = 'flex';
    document.body.classList.add('overflow-hidden');
};

const hideProcessModal = () => {
    const modal = document.getElementById('global-process-modal');
    if (modal) {
        modal.style.display = 'none';
    }
    document.body.classList.remove('overflow-hidden');
};


// --- Top progress bar -------------------------------------------------------
// One slim bar for every kind of waiting: full navigations, async posts and
// soft polls. Replaces the old full-screen preloader, which blocked the whole
// page for an artificial delay on every load.
let busyCount = 0;

const progressBar = () => document.getElementById('top-progress');

export const markBusy = () => {
    busyCount += 1;
    const bar = progressBar();
    bar?.classList.add('is-busy');
    bar?.setAttribute('aria-valuetext', 'Loading page');
    // Text-shimmer on brand name
    document.querySelector('.ec-brand-name')?.classList.add('is-loading');
};

export const markIdle = () => {
    busyCount = Math.max(0, busyCount - 1);
    if (busyCount === 0) {
        const bar = progressBar();
        bar?.classList.remove('is-busy');
        bar?.removeAttribute('aria-valuetext');
        document.querySelector('.ec-brand-name')?.classList.remove('is-loading');
    }
};

// --- Toasts -----------------------------------------------------------------
// Non-blocking notices. Success toasts dismiss themselves; error toasts stay
// until dismissed so the message is still there when the user looks back.
const toastStack = () => document.getElementById('toast-stack');

export const showToast = (message, type = 'success') => {
    const stack = toastStack();
    if (!stack || !message) {
        return;
    }

    const colors = {
        success: 'border-success-200 bg-success-50 text-success-700 dark:border-success-500/20 dark:bg-success-500/10 dark:text-success-300',
        error: 'border-error-200 bg-error-50 text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400',
        info: 'border-gray-200 bg-white text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200',
    };

    const el = document.createElement('div');
    // data-toast-type lets app.css paint the semantic tint: the enterprise
    // components layer flattens bg-success-50/bg-error-50 into gray everywhere
    // else, and utility-layer [data-toast-type] rules win over that without
    // touching badges outside the toast stack.
    el.dataset.toastType = type;
    el.className = `toast flex items-start gap-2 rounded-xl border px-4 py-3 text-sm font-medium shadow-theme-lg ${colors[type] ?? colors.info}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const text = document.createElement('span');
    text.className = 'flex-1';
    text.textContent = message;
    el.appendChild(text);

    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Dismiss');
    close.className = 'opacity-60 transition-opacity hover:opacity-100';
    close.textContent = '×';
    close.addEventListener('click', () => dismissToast(el));
    el.appendChild(close);

    stack.appendChild(el);

    if (type !== 'error') {
        window.setTimeout(() => dismissToast(el), 4000);
    }
};

const dismissToast = (el) => {
    if (!el.isConnected) {
        return;
    }
    el.classList.add('is-leaving');
    window.setTimeout(() => el.remove(), 200);
};

window.showToast = showToast;

// Flash messages rendered server-side become toasts on load, so a redirect
// still reads as one smooth notice instead of a stacked banner push.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-flash-toast]').forEach((node) => {
        showToast(node.dataset.flashToast, node.dataset.flashType || 'success');
        node.remove();
    });
});

// --- Scroll reveal ----------------------------------------------------------
const revealObserver =
    'IntersectionObserver' in window
        ? new IntersectionObserver(
              (entries) => {
                  entries.forEach((entry) => {
                      if (entry.isIntersecting) {
                          entry.target.classList.add('is-visible');
                          revealObserver.unobserve(entry.target);
                      }
                  });
              },
              { rootMargin: '0px 0px -40px 0px', threshold: 0.05 },
          )
        : null;

const observeReveals = (root = document) => {
    if (!revealObserver) {
        root.querySelectorAll('.reveal').forEach((el) => el.classList.add('is-visible'));
        return;
    }
    root.querySelectorAll('.reveal:not(.is-visible)').forEach((el) => revealObserver.observe(el));
};

document.addEventListener('DOMContentLoaded', () => observeReveals());

// --- Instant client-side filtering -------------------------------------------
// Typing in a list filter hides the rows that do not match instead of reloading
// the page. The server search still owns the query string and the pagination;
// this is only about the half second between a keystroke and seeing the row.
//
// Markup contract:
//   [data-live-filter-scope]  wraps the rows (a table, a card grid)
//   [data-live-filter]        the input
//   [data-live-filter-row]    each row/card
//   [data-live-filter-empty]  optional "nothing matches" node, hidden by default
const initLiveFilters = (root = document) => {
    root.querySelectorAll('[data-live-filter]').forEach((input) => {
        if (input.dataset.liveFilterReady) {
            return;
        }

        input.dataset.liveFilterReady = '1';

        const scope = input.closest('[data-live-filter-scope]') || document;
        const rows = () => scope.querySelectorAll('[data-live-filter-row]');
        const empty = scope.querySelector('[data-live-filter-empty]');

        const run = () => {
            const needle = input.value.trim().toLowerCase();
            let visible = 0;

            rows().forEach((row) => {
                const match = needle === '' || (row.textContent || '').toLowerCase().includes(needle);
                row.classList.toggle('hidden', !match);
                if (match) {
                    visible += 1;
                }
            });

            if (empty) {
                empty.classList.toggle('hidden', visible !== 0);
            }
        };

        input.addEventListener('input', run);

        // Escape clears the instant filter; the submitted query string is left
        // alone on purpose, because that one belongs to the form.
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && input.value !== '') {
                input.value = '';
                run();
            }
        });

        run();
    });
};

document.addEventListener('DOMContentLoaded', () => initLiveFilters());

// Panels swapped in later (the master-data tabs) need the same wiring, so the
// initialiser is exposed rather than kept private to this bundle.
window.initLiveFilters = initLiveFilters;

// --- Buttons: busy state, no double submit -----------------------------------
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    // GET filter forms stay instant; the bar alone is the feedback.
    if ((form.method || 'get').toLowerCase() === 'get') {
        markBusy();
        return;
    }
    // Modal-driven forms (data-modal-action) already manage their own dialog,
    // so don't stack the global processing overlay on top of them.
    if (form.matches('[data-modal-action]')) {
        return;
    }

    if (form.dataset.noBusy !== undefined || form.matches('[data-modal-action]')) {
        return;
    }

    if (form.dataset.processing === 'true') {
        event.preventDefault();
        return;
    }

    const submit = event.submitter instanceof HTMLButtonElement
        ? event.submitter
        : form.querySelector('button[type="submit"]');

    if (submit?.disabled) {
        return;
    }

    form.dataset.processing = 'true';
    showProcessModal();

    if (submit) {
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
        if (!submit.querySelector('.btn-spinner')) {
            const spinner = document.createElement('span');
            spinner.className = 'btn-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            submit.prepend(spinner);
        }
        submit.classList.add('opacity-80');
    }
});

// --- "Use template" launcher: rewrite /assets/0/ with the chosen asset ------
// The form on the Templates page posts to a placeholder path, because the
// asset id is only known once the operator picks one from the select. The
// markup contract is:
//   form[data-template-launch]     the GET form, action="/assets/0/documents/generate"
//   select[data-asset-select]      the asset picker inside it
// Without this rewrite the submit always hits a non-existent asset 0 and
// Laravel answers 404 on a page that otherwise works.
const rewriteTemplateLaunch = (form) => {
    const select = form.querySelector('[data-asset-select]');
    const assetId = select?.value;

    if (!assetId) {
        return false;
    }

    form.action = `/assets/${encodeURIComponent(assetId)}/documents/generate`;

    return true;
};

document.addEventListener('change', (event) => {
    if (!(event.target instanceof HTMLSelectElement)) {
        return;
    }

    const form = event.target.closest('form[data-template-launch]');
    if (form) {
        rewriteTemplateLaunch(form);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.matches('[data-template-launch]')) {
        return;
    }

    // Re-run on submit rather than trusting the change handler: a select set
    // by autofill, a back/forward restore, or a programmatic submit never
    // fires "change", and those are exactly the paths that would 404 again.
    if (!rewriteTemplateLaunch(form)) {
        event.preventDefault();
        form.querySelector('[data-asset-select]')?.reportValidity();
    }
});

// Show navigation feedback for regular links as well as GET form submissions.
// Ignore links that do not start a same-tab page navigation (menus, downloads,
// new tabs, modified clicks, and external destinations).
document.addEventListener('click', (event) => {
    if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey ||
        !(event.target instanceof Element)
    ) {
        return;
    }

    const link = event.target.closest('a[href]');
    if (!link || link.hasAttribute('download') || link.dataset.noProgress !== undefined) {
        return;
    }

    if (link.target && link.target.toLowerCase() !== '_self') {
        return;
    }

    const destination = new URL(link.href, window.location.href);
    if (destination.origin !== window.location.origin) {
        return;
    }

    const currentUrl = new URL(window.location.href);
    if (
        destination.pathname === currentUrl.pathname &&
        destination.search === currentUrl.search
    ) {
        return;
    }

    markBusy();
});

document.addEventListener('DOMContentLoaded', () => {
    // Debounced search: typing filters without a click, and without losing
    // focus to a reload on every keystroke.
    document.querySelectorAll('input[data-autosearch]').forEach((input) => {
        let timer = null;
        input.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                const form = input.closest('form');
                if (form && (form.method || 'get').toLowerCase() === 'get') {
                    form.requestSubmit();
                }
            }, 450);
        });
    });
});

window.addEventListener('pageshow', () => {
    busyCount = 0;
    const bar = progressBar();
    bar?.classList.remove('is-busy');
    bar?.removeAttribute('aria-valuetext');
    hideProcessModal();

    document.querySelectorAll('form[data-processing="true"]').forEach((form) => {
        delete form.dataset.processing;
        form.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.classList.remove('opacity-80');
            button.querySelector('.btn-spinner')?.remove();
        });
    });
});

// --- Soft live regions: update in place, never full-reload -------------------
// Commands and services used `setTimeout(location.reload)`, which flashed the
// whole shell every 10-30s. These poll quietly and patch only their region.
const patchRegion = async (region) => {
    const url = region.dataset.pollUrl || window.location.href;
    try {
        const response = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
        });
        if (!response.ok) {
            return;
        }
        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const fresh = doc.querySelector(`[data-live-region="${region.dataset.liveRegion}"]`);
        if (fresh) {
            region.innerHTML = fresh.innerHTML;
            observeReveals(region);
        }
        const stamp = document.querySelector('[data-live-stamp]');
        const freshStamp = doc.querySelector('[data-live-stamp]');
        if (stamp && freshStamp) {
            stamp.textContent = freshStamp.textContent;
        }
    } catch {
        // A failed poll is silence, not an error: the next tick retries and
        // the page keeps working with slightly older numbers.
    }
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-live-region][data-poll-interval]').forEach((region) => {
        const seconds = Number(region.dataset.pollInterval || '0');
        if (!seconds || seconds < 5) {
            return;
        }
        window.setInterval(() => {
            if (document.hidden) {
                return;
            }
            patchRegion(region);
        }, seconds * 1000);
    });

    // Fleet: the refresh endpoint already returns exactly the fields that
    // change, so patch fields directly instead of re-rendering each card.
    const fleet = document.querySelector('[data-fleet-refresh-url]');
    if (fleet) {
        // The templates live in resources/views/agent/fleet.blade.php and carry
        // the same <x-icon> markup as the first paint, so a live card update
        // cannot swap the rounded-line style for something else.
        const fleetIcon = (name) =>
            document.getElementById(`fleet-icon-${name}`)?.innerHTML.trim() ?? '';

        const refreshFleet = async () => {
            if (document.hidden) {
                return;
            }
            try {
                const response = await fetch(fleet.dataset.fleetRefreshUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    return;
                }
                const payload = await response.json();
                const online = document.querySelector('[data-fleet-online]');
                if (online && typeof payload.online === 'number') {
                    online.textContent = String(payload.online);
                }
                Object.entries(payload.devices || {}).forEach(([id, state]) => {
                    const row = document.querySelector(`[data-fleet-device="${id}"]`);
                    if (!row) {
                        return;
                    }
                    const reported = row.querySelector('[data-fleet-reported-at]');
                    if (reported && state.reported_at) {
                        reported.textContent = state.reported_at;
                    }

                    const badge = row.querySelector('[data-fleet-status-badge]');
                    if (badge && state.status !== 'revoked') {
                        // Same vocabulary as the first paint: anything the server invents later
                        // renders as itself instead of falling through a chain.
                        const labels = {
                            online: 'online',
                            service: 'service active · tray not detected',
                            stale: 'stale',
                            'never scanned': 'never scanned',
                        };
                        // x-badge renders a dot child; badge.textContent would delete
                        // it, so the label text node is updated in place instead.
                        const badgeText = Array.from(badge.childNodes)
                            .find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
                        const nextLabel = labels[state.status] ?? state.status;
                        if (badgeText) {
                            badgeText.textContent = ' ' + nextLabel;
                        } else {
                            badge.textContent = nextLabel;
                        }
                        badge.classList.toggle('bg-success-50', state.status === 'online');
                        badge.classList.toggle('text-success-600', state.status === 'online');
                        badge.classList.toggle('dark:bg-success-500/15', state.status === 'online');
                        badge.classList.toggle('dark:text-success-500', state.status === 'online');
                        badge.classList.toggle('bg-brand-50', state.status === 'service');
                        badge.classList.toggle('text-brand-500', state.status === 'service');
                        badge.classList.toggle('dark:bg-brand-500/15', state.status === 'service');
                        badge.classList.toggle('dark:text-brand-400', state.status === 'service');
                        badge.classList.toggle('bg-warning-50', state.status === 'stale');
                        badge.classList.toggle('text-warning-600', state.status === 'stale');
                        badge.classList.toggle('dark:bg-warning-500/15', state.status === 'stale');
                        badge.classList.toggle('dark:text-warning-500', state.status === 'stale');
                        badge.classList.toggle('bg-gray-100', !['online', 'service', 'stale'].includes(state.status));
                        badge.classList.toggle('text-gray-600', !['online', 'service', 'stale'].includes(state.status));
                        badge.classList.toggle('dark:bg-gray-700/50', !['online', 'service', 'stale'].includes(state.status));
                        badge.classList.toggle('dark:text-gray-400', !['online', 'service', 'stale'].includes(state.status));
                    }

                    // Why the device is offline, when the server can say. The
                    // server sends no reason for a device it has heard from, so
                    // this is a straight show/hide rather than a second copy of
                    // "which statuses count as healthy".
                    const reason = row.querySelector('[data-fleet-reason]');
                    const reasonMessage = state.reason || '';
                    if (reason) {
                        reason.textContent = reasonMessage;
                        reason.title = reasonMessage;
                        reason.classList.toggle('hidden', !reasonMessage);
                    }
                    // The agent's own explanation of its last settled command,
                    // rather than a generic "maybe it is switched off".
                    const resultMessage = row.querySelector('[data-fleet-result-message]');
                    if (resultMessage) {
                        const message = state.result_message || '';
                        resultMessage.textContent = message;
                        resultMessage.title = message;
                        resultMessage.classList.toggle('hidden', !message || message === reasonMessage);
                    }

                    // Install/update bars have to move with the status cell.
                    // The wrapper exists on every row so an operation that starts
                    // after page load can reveal it without a full reload.
                    const operation = row.querySelector('[data-fleet-operation]');
                    if (operation) {
                        const op = state.operation;
                        operation.classList.toggle('hidden', !op);
                        if (op) {
                            const label = operation.querySelector('[data-fleet-operation-label]');
                            if (label) {
                                label.textContent = op.label || '';
                                label.classList.toggle('text-error-500', !!op.stalled);
                                label.classList.toggle('font-medium', !!op.stalled);
                                label.classList.toggle('text-gray-500', !op.stalled);
                                label.classList.toggle('dark:text-gray-400', !op.stalled);
                            }
                            const bar = operation.querySelector('[data-fleet-operation-bar]');
                            if (bar) {
                                bar.style.width = Math.max(op.progress ?? 2, 2) + '%';
                                bar.classList.toggle('bg-error-500', !!op.stalled);
                                bar.classList.toggle('bg-brand-500', !op.stalled);
                            }
                        }
                    }

                    const battery = row.querySelector('[data-fleet-battery]');
                    if (battery && state.battery_percent !== null && state.battery_percent !== undefined) {
                        // Same markup as the first paint: percent, a charge bar, then
                        // health. Writing plain text here would drop the bar the
                        // server rendered 15 seconds earlier.
                        const pct = Number(state.battery_percent);
                        const barColor = pct > 50 ? 'bg-success-500' : (pct > 20 ? 'bg-warning-500' : 'bg-error-500');
                        battery.innerHTML = `<span class="font-medium ${state.battery_alert ? 'text-error-500' : 'text-gray-700 dark:text-gray-300'}">${pct}%</span><div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"><div class="h-full rounded-full transition-all duration-700 ${barColor}" style="width: ${pct}%"></div></div><span class="block text-theme-xs text-gray-500 dark:text-gray-400">health ${state.battery_health ?? '—'}%</span>`;
                    }
                    const disk = row.querySelector('[data-fleet-disk]');
                    if (disk && state.disk_free_percent !== null && state.disk_free_percent !== undefined) {
                        const pct = Math.round(Number(state.disk_free_percent));
                        const barColor = pct > 50 ? 'bg-success-500' : (pct > 20 ? 'bg-warning-500' : 'bg-error-500');
                        disk.innerHTML = `<span class="font-medium ${pct <= 10 ? 'text-error-500' : 'text-gray-700 dark:text-gray-300'}">${pct}%</span><div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"><div class="h-full rounded-full transition-all duration-700 ${barColor}" style="width: ${pct}%"></div></div><span class="block text-theme-xs text-gray-500 dark:text-gray-400">${state.disk_free_gb ?? '—'} GB free</span>`;
                    }
                    const admin = row.querySelector('[data-fleet-admin-elevated]');
                    if (admin && state.is_elevated !== undefined) {
                        const tone = state.is_elevated
                            ? 'text-success-600 dark:text-success-400'
                            : 'text-gray-500 dark:text-gray-400';
                        const label = state.is_elevated ? 'Admin Elevated' : 'Standard User';
                        admin.innerHTML = `<span class="inline-flex items-center gap-1.5 font-medium ${tone}">${fleetIcon(state.is_elevated ? 'access' : 'users')} ${label}</span>`;
                    }

                    // Agent Version column update
                    const versionCell = row.querySelector('[data-fleet-agent-version]');
                    if (versionCell && state.agent_version !== undefined) {
                        const isOutdated = state.is_outdated;
                        const versionLabel = state.version_label || state.agent_version || 'unknown';
                        let badgeClasses = 'inline-flex min-w-0 max-w-full items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition-all duration-300 hover:scale-[1.02]';
                        // Same cube icon as the first paint, read from the blade
                        // template, so a refresh cannot swap FA for a bare SVG.
                        let iconHtml = fleetIcon('cube') || '<svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
                        let dotHtml = '';

                        if (isOutdated === true) {
                            badgeClasses += ' bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400 border border-warning-200 dark:border-warning-500/20';
                            dotHtml = '<span class="animate-pulse flex h-1.5 w-1.5 shrink-0 rounded-full bg-warning-500" aria-hidden="true"></span>';
                        } else if (isOutdated === false) {
                            badgeClasses += ' bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400 border border-success-200 dark:border-success-500/20';
                            dotHtml = '<span class="flex h-1.5 w-1.5 shrink-0 rounded-full bg-success-500" aria-hidden="true"></span>';
                        } else {
                            badgeClasses += ' bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400 border border-gray-200 dark:border-gray-700';
                            dotHtml = '<span class="flex h-1.5 w-1.5 shrink-0 rounded-full bg-gray-400" aria-hidden="true"></span>';
                        }

                        const updateBtn = (isOutdated === true && row.dataset.deviceUsable === 'true')
                            ? `<button type="button" class="ml-1 inline-flex items-center justify-center rounded-lg p-1.5 text-theme-xs font-medium text-warning-600 hover:bg-warning-50 dark:text-warning-400 dark:hover:bg-warning-500/10 transition-colors" title="Update to latest version" onclick="window.dispatchEvent(new CustomEvent('open-modal', {detail: 'confirm-update-agent-${id}'}))">${fleetIcon('refresh')}</button>`
                            : '';

                        versionCell.innerHTML = `<div class="flex min-w-0 items-center gap-2"><span class="${badgeClasses}" title="${isOutdated === true ? 'Outdated - Update available' : (isOutdated === false ? 'Up to date' : 'Version unknown')}">${iconHtml}<span class="min-w-0 truncate font-mono" data-fleet-version-label></span>${dotHtml}</span>${updateBtn}</div>`;
                        const versionLabelElement = versionCell.querySelector('[data-fleet-version-label]');
                        if (versionLabelElement) {
                            versionLabelElement.textContent = versionLabel;
                            versionLabelElement.title = versionLabel;
                        }
                    }
                });
            } catch {
                // Same rule as above: silence, retry next tick.
            }
        };
        window.setInterval(refreshFleet, 15000);
    }
});

Alpine.plugin(persist);
Alpine.plugin(collapse);
Alpine.start();
