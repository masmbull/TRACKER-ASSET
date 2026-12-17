<!DOCTYPE html>
{{-- Standalone page on purpose: the remote screen wants the whole viewport,
     and nothing else on this page may scroll or reflow while an operator is
     driving someone else's machine. It still carries the CSRF token and the
     same session-scoped routes as the rest of the app. --}}
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Remote Viewer — {{ $asset?->hostname ?? 'Session '.$session->id }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <style>
        :root {
            --bg: #0b0d12;
            --panel: #12151c;
            --line: #232833;
            --text: #e7eaf0;
            --muted: #8b93a5;
            --accent: #4276e0;
            --ok: #2f9e68;
            --warn: #d9a441;
            --err: #e5484d;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; }
        body {
            background: var(--bg);
            color: var(--text);
            font: 14px/1.45 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        button { font: inherit; cursor: pointer; }

        .bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 8px 14px;
            background: var(--panel);
            border-bottom: 1px solid var(--line);
            flex: none;
        }
        .bar .group { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .back {
            color: var(--muted);
            text-decoration: none;
            font-size: 16px;
            line-height: 1;
            padding: 4px 6px;
            border-radius: 6px;
        }
        .back:hover { background: #1c212b; color: var(--text); }
        .device { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sid {
            color: var(--muted);
            font: 11px/1 ui-monospace, SFMono-Regular, Menlo, monospace;
            padding: 3px 6px;
            border: 1px solid var(--line);
            border-radius: 5px;
            white-space: nowrap;
        }
        .badge {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: .03em;
            text-transform: uppercase;
            padding: 3px 7px;
            border-radius: 999px;
            background: #2a2f3a;
            color: var(--muted);
            white-space: nowrap;
        }
        .badge.view-only { background: rgba(217, 164, 65, .16); color: var(--warn); }
        .badge.control { background: rgba(47, 158, 104, .16); color: var(--ok); }

        .status {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            color: var(--muted);
            font-size: 13px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 46vw;
        }
        .status::before {
            content: "";
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--muted);
            flex: none;
        }
        .status[data-tone="wait"]::before { background: var(--warn); animation: pulse 1.4s ease-in-out infinite; }
        .status[data-tone="ok"]::before { background: var(--ok); }
        .status[data-tone="error"]::before { background: var(--err); }
        @keyframes pulse { 50% { opacity: .35; } }

        .actions { display: flex; align-items: center; gap: 8px; flex: none; }
        .btn {
            background: #1c212b;
            border: 1px solid var(--line);
            color: var(--text);
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 13px;
            font-weight: 600;
        }
        .btn:hover { background: #242a36; }
        .btn.danger { background: rgba(229, 72, 77, .14); border-color: rgba(229, 72, 77, .4); color: #ff8b8e; }
        .btn.danger:hover { background: rgba(229, 72, 77, .24); }
        .btn.primary { background: var(--accent); border-color: var(--accent); color: #fff; }
        .btn.primary:hover { background: #2f5fc4; }
        .hidden { display: none !important; }

        #stage {
            position: relative;
            flex: 1;
            min-height: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #000;
            overflow: hidden;
        }
        #screen {
            display: block;
            max-width: 100%;
            max-height: 100%;
            /* Scaled to fit by the browser, but the drawing buffer stays at the
                 engine's native resolution so coordinates stay 1:1 with pixels. */
            object-fit: contain;
            outline: none;
        }
        #screen:focus-visible { box-shadow: inset 0 0 0 2px var(--accent); }

        #placeholder {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 14px;
            text-align: center;
            padding: 24px;
            background: #000;
            color: var(--muted);
        }
        #placeholder .spinner {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 3px solid #232833;
            border-top-color: var(--accent);
            animation: spin .9s linear infinite;
        }
        #placeholder.error .spinner { display: none; }
        #placeholder.error p { color: #ff8b8e; max-width: 42ch; }
        @keyframes spin { to { transform: rotate(360deg); } }

        .hint {
            flex: none;
            padding: 7px 14px;
            background: var(--panel);
            border-top: 1px solid var(--line);
            color: var(--muted);
            font-size: 12px;
            display: flex;
            justify-content: space-between;
            gap: 16px;
        }
        #note { color: var(--warn); }
    </style>
</head>
<body>
    <header class="bar">
        <div class="group">
            <a class="back" href="{{ route('remote-sessions.show', $session) }}" title="Kembali ke detail sesi">←</a>
            <span class="device">{{ $asset?->hostname ?? $asset?->asset_id ?? 'Perangkat' }}</span>
            <span class="sid" title="Session ID">{{ $session->uuid }}</span>
            <span id="badge" class="badge hidden"></span>
        </div>
        <div class="group">
            <span id="status" class="status" data-tone="wait">Menyiapkan…</span>
            <span id="note"></span>
        </div>
        <div class="actions">
            <button id="btn-reconnect" class="btn primary hidden" type="button">Sambungkan ulang</button>
            <button id="btn-fullscreen" class="btn" type="button">Layar penuh</button>
            <button id="btn-disconnect" class="btn danger" type="button">Putuskan</button>
        </div>
    </header>

    <main id="stage">
        <canvas id="screen" tabindex="0"></canvas>
        <div id="placeholder">
            <div class="spinner"></div>
            <p id="placeholder-text">Menyiapkan sesi remote…</p>
        </div>
    </main>

    <footer class="hint">
        <span id="hint"></span>
        <span>Frame dikirim terenkripsi (WebRTC) langsung dari perangkat; tidak melewati server aplikasi.</span>
    </footer>

    <script>
    (function () {
        'use strict';

        const PAGE = {
            connect: @json(route('remote-sessions.connect', $session), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
            sid: @json((string) $session->uuid),
            device: @json((string) ($asset?->hostname ?? $asset?->asset_id ?? 'perangkat')),
            viewOnly: @json((bool) $session->view_only),
        };

        const el = {
            stage: document.getElementById('stage'),
            canvas: document.getElementById('screen'),
            status: document.getElementById('status'),
            note: document.getElementById('note'),
            badge: document.getElementById('badge'),
            placeholder: document.getElementById('placeholder'),
            placeholderText: document.getElementById('placeholder-text'),
            hint: document.getElementById('hint'),
            btnReconnect: document.getElementById('btn-reconnect'),
            btnFullscreen: document.getElementById('btn-fullscreen'),
            btnDisconnect: document.getElementById('btn-disconnect'),
        };
        const ctx = el.canvas.getContext('2d');
        const csrf = document.querySelector('meta[name="csrf-token"]').content;

        // Signaling state. One viewer connection, one peer connection, one
        // data channel: every transition that invalidates one of them goes
        // through teardownPeer() so nothing is left half-open.
        let ws = null;
        let pc = null;
        let dc = null;
        let iceServers = [];
        let viewOnly = PAGE.viewOnly;
        let awaitingAnswer = false;
        let offerSdp = null;
        let retryTimer = null;
        let stopped = false;
        let attempts = 0;
        const MAX_ATTEMPTS = 5;
        let enginePollTimer = null;
        let engineWaitStartedAt = 0;
        const ENGINE_WAIT_MS = 90000;

        // Frame pipeline: at most one decode in flight, newest frame wins.
        let pendingFrame = null;
        let decoding = false;
        let partialFrame = null;

        const pressedKeys = new Set();
        const pressedButtons = new Set();

        // ---------------------------------------------------------------- UI

        function setStatus(text, tone) {
            el.status.textContent = text;
            el.status.dataset.tone = tone || 'wait';
        }

        function showPlaceholder(text, isError) {
            el.placeholderText.textContent = text;
            el.placeholder.classList.remove('hidden');
            el.placeholder.classList.toggle('error', !!isError);
        }

        function hidePlaceholder() {
            el.placeholder.classList.add('hidden');
        }

        let noteTimer = null;
        function flash(text) {
            el.note.textContent = text;
            if (noteTimer) clearTimeout(noteTimer);
            noteTimer = setTimeout(() => { el.note.textContent = ''; }, 3000);
        }

        function updateBadges() {
            el.badge.classList.remove('hidden', 'view-only', 'control');
            if (viewOnly) {
                el.badge.textContent = 'View only';
                el.badge.classList.add('view-only');
                el.hint.textContent = 'Mode lihat saja: mouse dan keyboard tidak dikirim ke perangkat.';
            } else {
                el.badge.textContent = 'Kontrol penuh';
                el.badge.classList.add('control');
                el.hint.textContent = 'Klik layar untuk mengirim keyboard. Tombol dan kunci yang ditahan dilepas saat jendela kehilangan fokus.';
            }
        }

        function fail(message, offerRetry) {
            stopped = true;
            stopEnginePoll();
            setStatus(message, 'error');
            showPlaceholder(message, true);
            teardownPeer();
            closeSocket();
            el.btnReconnect.classList.toggle('hidden', !offerRetry);
        }

        // -------------------------------------------------------- CONNECTION

        async function requestConnect() {
            const response = await fetch(PAGE.connect, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(body.message || 'Gagal menyiapkan sesi remote (HTTP ' + response.status + ').');
            }
            return body.data || {};
        }

        // TURN lives next to the signaling endpoint: derive it from the
        // gateway WebSocket URL so a gateway on its own host still answers.
        async function requestTurn(token, gatewayWs) {
            const url = gatewayWs.replace(/^ws/, 'http').replace(/\/ws\/[^/?]+$/, '/turn');
            try {
                const response = await fetch(url + '?token=' + encodeURIComponent(token), {
                    headers: { 'Accept': 'application/json' },
                });
                if (!response.ok) return null;
                const data = await response.json();
                if (!Array.isArray(data.urls) || data.urls.length === 0) return null;
                return [{
                    urls: data.urls,
                    username: data.username,
                    credential: data.password,
                }];
            } catch (error) {
                // Direct connections still work without TURN; say so later
                // rather than blocking the session on it.
                return null;
            }
        }

        function stopEnginePoll() {
            if (enginePollTimer) {
                clearInterval(enginePollTimer);
                enginePollTimer = null;
            }
        }

        function watchEngineCommand(data) {
            stopEnginePoll();
            if (!data.engine_command_status_url) return;

            engineWaitStartedAt = Date.now();
            const statusUrl = data.engine_command_status_url;

            const tick = async () => {
                if (stopped) {
                    stopEnginePoll();
                    return;
                }
                // Peer already connected — stop watching the inbox row.
                if (pc && (pc.connectionState === 'connected' || pc.iceConnectionState === 'connected')) {
                    stopEnginePoll();
                    return;
                }
                try {
                    const response = await fetch(statusUrl, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });
                    if (!response.ok) return;
                    const body = await response.json();
                    if (body.failed) {
                        stopEnginePoll();
                        return fail(
                            body.message || 'Engine di perangkat gagal mulai. Periksa Agent → Commands, lalu coba lagi.',
                            true
                        );
                    }
                    if (body.label && body.status === 'in_progress') {
                        setStatus(body.label, 'wait');
                    }
                } catch (error) {
                    // Poll is best-effort; gateway wait continues.
                }
                if (Date.now() - engineWaitStartedAt > ENGINE_WAIT_MS) {
                    stopEnginePoll();
                    return fail(
                        'Perangkat belum terhubung dalam 90 detik. Pastikan agent 1.7.61+ online, tray aktif, dan engine sudah dipublish — lalu reconnect.',
                        true
                    );
                }
            };

            enginePollTimer = setInterval(tick, 2500);
            tick();
        }

        async function startSession() {
            stopped = false;
            stopEnginePoll();
            setStatus('Menyiapkan sesi…', 'wait');
            showPlaceholder('Menyiapkan sesi remote…', false);

            let data;
            try {
                data = await requestConnect();
            } catch (error) {
                return fail(error.message, false);
            }

            viewOnly = !!data.view_only;
            updateBadges();

            if (data.engine_command_status === 'failed') {
                return fail(
                    data.engine_command_message || 'Engine di perangkat gagal mulai. Update/periksa agent, lalu coba lagi.',
                    true
                );
            }

            watchEngineCommand(data);

            iceServers = (await requestTurn(data.viewer_token, data.gateway_ws)) || [];
            if (!iceServers.length) {
                flash('TURN tidak tersedia: hanya koneksi langsung yang dicoba.');
            }

            const socket = new WebSocket(data.gateway_ws + '?token=' + encodeURIComponent(data.viewer_token));
            ws = socket;

            socket.addEventListener('open', () => {
                if (socket !== ws) return;
                setStatus('Terhubung ke gateway. Menunggu perangkat…', 'wait');
            });

            socket.addEventListener('message', (event) => {
                if (socket !== ws) return;
                let message;
                try { message = JSON.parse(event.data); } catch (error) { return; }
                handleMessage(message);
            });

            socket.addEventListener('close', () => {
                if (socket !== ws || stopped) return;
                ws = null;
                teardownPeer();
                attempts += 1;
                if (attempts > MAX_ATTEMPTS) {
                    return fail('Koneksi ke gateway terputus. Periksa jaringan, lalu coba lagi.', true);
                }
                setStatus('Koneksi terputus. Mencoba ulang (' + attempts + '/' + MAX_ATTEMPTS + ')…', 'wait');
                setTimeout(() => { if (!stopped) startSession(); }, 1500 * attempts);
            });
        }

        function closeSocket() {
            const socket = ws;
            ws = null;
            if (!socket) return;
            try { socket.close(); } catch (error) { /* already closed */ }
        }

        function send(message) {
            if (!ws || ws.readyState !== WebSocket.OPEN) return false;
            ws.send(JSON.stringify(message));
            return true;
        }

        function handleMessage(message) {
            switch (message.type) {
                case 'hello':
                    // The token was accepted: restart the retry budget.
                    attempts = 0;
                    el.btnReconnect.classList.add('hidden');
                    setStatus('Gateway siap. Menunggu perangkat…', 'wait');
                    showPlaceholder('Menunggu ' + PAGE.device + ' terhubung…', false);
                    negotiate();
                    break;
                case 'relayed':
                    handlePeerMessage(message.message);
                    break;
                case 'status':
                    if (message.state === 'waiting') {
                        retryOffer();
                    } else if (message.state === 'connecting') {
                        setStatus('Menyambungkan ke perangkat…', 'wait');
                    }
                    break;
                case 'bye':
                    onPeerGone(message.reason);
                    break;
                case 'error':
                    onGatewayError(message.message);
                    break;
            }
        }

        function handlePeerMessage(message) {
            switch (message.type) {
                case 'answer':
                    applyAnswer(message.sdp);
                    break;
                case 'candidate':
                    applyRemoteCandidate(message);
                    break;
                case 'status':
                    if (message.state === 'connecting') {
                        setStatus('Terhubung ke perangkat.', 'ok');
                        showPlaceholder('Perangkat terhubung. Menunggu gambar…', false);
                    } else if (message.state === 'input_ignored') {
                        flash('Input diabaikan perangkat (mode lihat saja atau tombol tidak didukung).');
                    }
                    break;
                case 'bye':
                    onPeerGone(message.reason);
                    break;
                case 'error':
                    onGatewayError(message.message);
                    break;
            }
        }

        function onGatewayError(message) {
            setStatus('Gateway: ' + message, 'error');
            if (/already used|occupied/i.test(message)) {
                // Single-use viewer nonce or an occupied viewer slot (another
                // tab). The socket closes right after; the close handler asks
                // for a fresh token.
                showPlaceholder('Sesi gateway ditolak: ' + message, true);
            }
        }

        // ------------------------------------------------------- NEGOTIATION

        async function negotiate() {
            teardownPeer();

            const peer = new RTCPeerConnection({ iceServers: iceServers });
            pc = peer;

            peer.addEventListener('icecandidate', (event) => {
                if (!event.candidate || peer !== pc) return;
                // Trickle: the engine applies candidates only after it has our
                // offer, and the gateway keeps messages in order, so sending
                // them right after the offer is safe.
                send({
                    type: 'candidate',
                    candidate: event.candidate.candidate,
                    sdp_mid: event.candidate.sdpMid,
                    sdp_mline_index: event.candidate.sdpMLineIndex,
                });
            });

            peer.addEventListener('connectionstatechange', () => {
                if (peer !== pc) return;
                if (peer.connectionState === 'connected') {
                    setStatus('Terhubung ke perangkat.', 'ok');
                } else if (peer.connectionState === 'failed') {
                    setStatus('Sambungan WebRTC gagal.', 'error');
                    showPlaceholder('Sambungan WebRTC gagal. Periksa jaringan atau TURN, lalu sambungkan ulang.', true);
                }
            });

            // The engine is the answerer, so this side creates the channel.
            const channel = peer.createDataChannel('frames', { ordered: true });
            wireChannel(channel);

            try {
                const offer = await peer.createOffer();
                await peer.setLocalDescription(offer);
                if (peer !== pc) return;
                awaitingAnswer = true;
                offerSdp = offer.sdp;
                send({ type: 'offer', sdp: offer.sdp });
                setStatus('Menunggu perangkat menerima sambungan…', 'wait');
            } catch (error) {
                setStatus('Gagal membuat sambungan WebRTC: ' + error.message, 'error');
            }
        }

        // The gateway answers `waiting` when the engine is not attached yet.
        // Each waiting message schedules exactly one resend, so the retry
        // paces itself instead of flooding the signaling channel.
        function retryOffer() {
            if (retryTimer || stopped || !awaitingAnswer || !offerSdp || !pc || pc.remoteDescription) {
                return;
            }
            retryTimer = setTimeout(() => {
                retryTimer = null;
                if (stopped || !awaitingAnswer || !offerSdp || !pc || pc.remoteDescription) return;
                send({ type: 'offer', sdp: offerSdp });
            }, 1500);
        }

        async function applyAnswer(sdp) {
            if (!pc) return;
            try {
                await pc.setRemoteDescription({ type: 'answer', sdp });
                if (awaitingAnswer) {
                    awaitingAnswer = false;
                    offerSdp = null;
                    if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
                }
                setStatus('Terhubung ke perangkat.', 'ok');
                showPlaceholder('Perangkat terhubung. Menunggu gambar…', false);
            } catch (error) {
                // An answer we cannot apply means the peer changed underneath
                // us: start over with a fresh offer rather than keep a dead PC.
                teardownPeer();
                negotiate();
            }
        }

        async function applyRemoteCandidate(message) {
            if (!pc) return;
            try {
                await pc.addIceCandidate({
                    candidate: message.candidate,
                    sdpMid: message.sdp_mid == null ? undefined : message.sdp_mid,
                    sdpMLineIndex: message.sdp_mline_index == null ? undefined : message.sdp_mline_index,
                });
            } catch (error) {
                // A candidate from an abandoned negotiation - harmless.
            }
        }

        // The engine left (crash, restart, 15-minute limit). A reconnecting
        // engine waits for a fresh offer, so rebuild the peer connection: an
        // answer from a new engine must never land on the old one.
        function onPeerGone(reason) {
            if (stopped || !pc) return;
            teardownPeer();
            setStatus('Perangkat terputus. Menunggu kembali…', 'wait');
            showPlaceholder('Perangkat terputus (' + reason + '). Menunggu kembali…', false);
            negotiate();
        }

        function teardownPeer() {
            if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
            awaitingAnswer = false;
            offerSdp = null;
            partialFrame = null;
            pendingFrame = null;
            if (dc) { try { dc.close(); } catch (error) { /* already closed */ } dc = null; }
            if (pc) { try { pc.close(); } catch (error) { /* already closed */ } pc = null; }
        }

        // ------------------------------------------------------ DATA CHANNEL

        function wireChannel(channel) {
            channel.binaryType = 'arraybuffer';
            dc = channel;

            channel.addEventListener('open', () => {
                if (channel !== dc) return;
                setStatus('Terhubung ke perangkat.', 'ok');
                el.canvas.focus();
            });

            channel.addEventListener('message', (event) => {
                if (channel !== dc) return;
                onFrame(event.data);
            });

            channel.addEventListener('close', () => {
                if (channel !== dc || stopped) return;
                setStatus('Kanal data tertutup.', 'error');
            });
        }

        /**
         * `0x00 | w u16 | h u16 | len u32 | jpeg` for a whole frame, or
         * `0x01 | frame_id u32 | seq u16 | total u16 | w u16 | h u16 | chunk`
         * for a frame split because it exceeds one DataChannel message. The
         * channel is ordered, so chunks arrive in sequence; a frame id that
         * never completes is dropped when the next one starts.
         */
        function onFrame(data) {
            if (typeof data === 'string' || data.byteLength < 1) return;
            const view = new DataView(data);
            const kind = view.getUint8(0);

            if (kind === 0x00) {
                if (data.byteLength < 9) return;
                const width = view.getUint16(1, true);
                const height = view.getUint16(3, true);
                const length = view.getUint32(5, true);
                if (data.byteLength < 9 + length) return;
                partialFrame = null;
                queueFrame(width, height, data.slice(9, 9 + length));
                return;
            }

            if (kind === 0x01) {
                if (data.byteLength < 13) return;
                const id = view.getUint32(1, true);
                const seq = view.getUint16(5, true);
                const total = view.getUint16(7, true);
                const width = view.getUint16(9, true);
                const height = view.getUint16(11, true);

                if (seq === 0) {
                    partialFrame = { id: id, total: total, width: width, height: height, parts: [], received: 0 };
                } else if (!partialFrame || partialFrame.id !== id || partialFrame.total !== total) {
                    return; // chunk of a frame whose start we never saw
                }

                partialFrame.parts.push(data.slice(13));
                partialFrame.received += 1;

                if (partialFrame.received >= partialFrame.total) {
                    const frame = partialFrame;
                    partialFrame = null;
                    queueFrame(frame.width, frame.height, concat(frame.parts));
                }
            }
        }

        function concat(parts) {
            let size = 0;
            for (const part of parts) size += part.byteLength;
            const out = new Uint8Array(size);
            let offset = 0;
            for (const part of parts) {
                out.set(new Uint8Array(part), offset);
                offset += part.byteLength;
            }
            return out.buffer;
        }

        function queueFrame(width, height, bytes) {
            // Newest frame wins: a slow decoder drops stale frames instead of
            // building a backlog that turns the session into a slideshow.
            pendingFrame = { width: width, height: height, bytes: bytes };
            if (!decoding) void decodePending();
        }

        async function decodePending() {
            decoding = true;
            while (pendingFrame && !stopped) {
                const frame = pendingFrame;
                pendingFrame = null;
                try {
                    const bitmap = await decodeJpeg(frame.bytes);
                    if (el.canvas.width !== frame.width || el.canvas.height !== frame.height) {
                        el.canvas.width = frame.width;
                        el.canvas.height = frame.height;
                    }
                    ctx.drawImage(bitmap, 0, 0);
                    if (typeof bitmap.close === 'function') bitmap.close();
                    hidePlaceholder();
                } catch (error) {
                    // Corrupted or partial frame: skip it, next one is queued.
                }
            }
            decoding = false;
        }

        function decodeJpeg(bytes) {
            const blob = new Blob([bytes], { type: 'image/jpeg' });
            if (typeof createImageBitmap === 'function') {
                return createImageBitmap(blob);
            }
            return new Promise((resolve, reject) => {
                const url = URL.createObjectURL(blob);
                const image = new Image();
                image.onload = () => { URL.revokeObjectURL(url); resolve(image); };
                image.onerror = () => { URL.revokeObjectURL(url); reject(new Error('decode failed')); };
                image.src = url;
            });
        }

        // ------------------------------------------------------------- INPUT

        function sendInput(event) {
            if (viewOnly || !dc || dc.readyState !== 'open') return;
            try {
                dc.send(JSON.stringify(event));
            } catch (error) {
                // Buffer full or channel closing: input is not worth retrying.
            }
        }

        function normalizedPoint(event) {
            const rect = el.canvas.getBoundingClientRect();
            const x = (event.clientX - rect.left) / rect.width;
            const y = (event.clientY - rect.top) / rect.height;
            return {
                x: Math.min(1, Math.max(0, x)),
                y: Math.min(1, Math.max(0, y)),
            };
        }

        // One move per animation frame: the engine applies every event, so
        // flooding it with raw mousemove rates only wastes SCTP buffer.
        let movePending = null;
        let moveScheduled = false;
        el.canvas.addEventListener('mousemove', (event) => {
            if (viewOnly) return;
            movePending = normalizedPoint(event);
            if (moveScheduled) return;
            moveScheduled = true;
            requestAnimationFrame(() => {
                moveScheduled = false;
                if (!movePending) return;
                sendInput({ kind: 'mouse_move', x: movePending.x, y: movePending.y });
                movePending = null;
            });
        });

        const BUTTONS = { 0: 'left', 1: 'middle', 2: 'right' };

        el.canvas.addEventListener('mousedown', (event) => {
            if (viewOnly) return;
            const button = BUTTONS[event.button];
            if (!button) return;
            pressedButtons.add(button);
            sendInput({ kind: 'mouse_button', button: button, down: true });
            event.preventDefault();
            el.canvas.focus();
        });

        window.addEventListener('mouseup', (event) => {
            if (viewOnly) return;
            const button = BUTTONS[event.button];
            if (!button || !pressedButtons.delete(button)) return;
            sendInput({ kind: 'mouse_button', button: button, down: false });
        });

        el.canvas.addEventListener('contextmenu', (event) => {
            if (!viewOnly) event.preventDefault();
        });

        el.canvas.addEventListener('wheel', (event) => {
            if (viewOnly) return;
            event.preventDefault();
            // The engine's positive delta scrolls up; the browser's positive
            // deltaY scrolls down, so the sign flips. Lines and pages are
            // converted to the roughly-100-unit wheel steps it expects.
            let delta = event.deltaY;
            if (event.deltaMode === 1) delta *= 100;
            else if (event.deltaMode === 2) delta *= 800;
            sendInput({ kind: 'wheel', delta: -Math.round(delta) });
        }, { passive: false });

        el.canvas.addEventListener('keydown', (event) => {
            if (viewOnly) return;
            event.preventDefault();
            if (event.repeat || event.key === 'Unidentified') return;
            pressedKeys.add(event.key);
            sendInput({ kind: 'key', key: event.key, down: true });
        });

        el.canvas.addEventListener('keyup', (event) => {
            if (viewOnly) return;
            event.preventDefault();
            pressedKeys.delete(event.key);
            sendInput({ kind: 'key', key: event.key, down: false });
        });

        // A key or button held while the window loses focus would otherwise
        // stay stuck down on the remote machine forever.
        function releaseEverything() {
            for (const key of Array.from(pressedKeys)) {
                pressedKeys.delete(key);
                sendInput({ kind: 'key', key: key, down: false });
            }
            for (const button of Array.from(pressedButtons)) {
                pressedButtons.delete(button);
                sendInput({ kind: 'mouse_button', button: button, down: false });
            }
        }
        window.addEventListener('blur', releaseEverything);

        // ----------------------------------------------------------- BUTTONS

        el.btnFullscreen.addEventListener('click', () => {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else if (el.stage && el.stage.requestFullscreen) {
                el.stage.requestFullscreen();
            }
        });

        el.btnDisconnect.addEventListener('click', () => {
            stopped = true;
            send({ type: 'bye', reason: 'viewer closed' });
            teardownPeer();
            closeSocket();
            setStatus('Sesi dihentikan.', 'ok');
            showPlaceholder('Sesi dihentikan.', false);
            el.btnReconnect.classList.remove('hidden');
        });

        el.btnReconnect.addEventListener('click', () => {
            el.btnReconnect.classList.add('hidden');
            attempts = 0;
            stopped = false;
            startSession();
        });

        window.addEventListener('beforeunload', () => {
            stopped = true;
            send({ type: 'bye', reason: 'viewer page closed' });
            teardownPeer();
            closeSocket();
        });

        // ------------------------------------------------------------ START

        updateBadges();
        startSession();
    })();
    </script>
</body>
</html>
