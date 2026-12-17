<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgentDevicePromotionController;
use App\Http\Controllers\AgentFleetController;
use App\Http\Controllers\AgentReleaseController;
use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetImportController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\IkeBastInspectionController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\MicrosoftDirectoryController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\RemoteController;
use App\Http\Controllers\RemoteEngineReleaseController;
use App\Http\Controllers\RemoteSessionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceMonitorController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use App\Models\Asset;
use App\Models\DocumentTemplate as Template;
use App\Models\User;
use App\Services\DocumentGenerationService;
use App\Support\SampleAsset;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Self-service password reset. The POST endpoints are throttled: without it the
// reset mailer is a free way to flood an inbox or hammer the broker.
Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
    ->name('password.email')
    ->middleware(['guest', 'throttle:6,1']);
Route::get('/reset-password/{token}', [AuthController::class, 'showResetForm'])
    ->name('password.reset')
    ->middleware('guest');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->name('password.store')
    ->middleware(['guest', 'throttle:6,1']);

// Microsoft Entra ID SSO (PRD §12, §38) — only functional when ENTRA_ENABLED=true.
Route::get('/auth/microsoft', [AuthController::class, 'microsoftRedirect'])->name('auth.microsoft')->middleware('guest');
Route::get('/auth/microsoft/callback', [AuthController::class, 'microsoftCallback'])->name('auth.microsoft.callback');

// Public agent download (for installer) - outside auth middleware
Route::get('/agent/download', [AgentTokenController::class, 'downloadLatest'])->name('agent.download.latest');
Route::get('/agent/{token}/download', [AgentTokenController::class, 'download'])->name('agent.download');

// A specific released build, so an update command can pin the exact version
// rather than always pulling "latest". Public for the same reason as the route
// above: an agent re-pulling during an update is not a logged-in browser.
Route::get('/agent/releases/{release}/download', [AgentReleaseController::class, 'download'])
    ->name('agent.releases.download');

// Centrally managed Rust Remote engine (agents download on session start).
Route::get('/agent/engine/download', [RemoteEngineReleaseController::class, 'downloadCurrent'])
    ->name('agent.engine.download.latest');
Route::get('/agent/engine/{engine}/download', [RemoteEngineReleaseController::class, 'download'])
    ->name('agent.engine.download');

// Public template preview download (for PDF.js viewer) - outside auth middleware
// These are sample previews with fake data, no sensitive information exposed.
Route::get('/templates/{template}/preview/download', function (Template $template, DocumentGenerationService $service) {
    abort_unless(in_array($template->document_type, ['FAT', 'BAST', 'REPAIR', 'DISPOSAL', 'JUALBELI']), 404);

    $asset = SampleAsset::make();

    $payload = $service->buildPayload($asset, $template->document_type, [
        'document_date' => now()->toDateString(),
        'handover_date' => now()->toDateString(),
        'received_date' => now()->toDateString(),
        'purpose' => 'Peminjaman untuk keperluan proyek IT',
        'signatory_menyerahkan' => 'Ahmad IT',
        'signatory_menerima' => 'Budi Santoso',
        'signatory_menyerahkan_date' => now()->toDateString(),
        'signatory_menerima_date' => now()->toDateString(),
        'user_name' => 'Budi Santoso',
        'sale_value' => 'Rp 5.000.000',
        'kelengkapan' => ['ada', 'ada', 'ada', 'ada', 'ada', 'ada'],
        'kelengkapan_detail' => ['Accessories' => 'Charger, Mouse, Tas'],
        'checklist' => ['pass', 'pass', 'pass', 'pass', 'pass', 'pass', 'pass'],
    ], null);

    $pdf = $service->renderPdf($template->document_type, $payload, 'PREVIEW-'.$template->document_type.'-001', null);

    return response($pdf, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="preview-'.$template->document_type.'.pdf"',
        // Previews change when a template is edited; a browser-cached PDF would
        // keep showing the old design long after the template was saved.
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
    ]);
})->name('templates.preview.download');

// The page an asset QR opens when scanned (PRD §41). Outside auth on purpose:
// the code is stuck on a machine and is scanned by whoever is holding it - an
// auditor, a new hire, a courier - who has no account on this system. The
// unguessable token, not the numeric id, is what keeps it from being a public
// index of the register.
Route::get('/a/{token}', [QrController::class, 'publicAsset'])->name('assets.public');
Route::get('/a/{token}/pdf', [QrController::class, 'publicPdf'])->name('assets.public.pdf');

Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Collection level routes must be declared before the resource route.
    Route::get('/assets/export', [AssetController::class, 'export'])
        ->name('assets.export')
        ->middleware('can:export-assets');

    Route::get('/assets/retired', [AssetController::class, 'retired'])
        ->name('assets.retired');

    Route::get('/transfers', [TransferController::class, 'index'])
        ->name('transfers.index')
        ->middleware('can:export-assets');

    Route::get('/assets/import', [AssetImportController::class, 'show'])
        ->name('assets.import')
        ->middleware('can:import-assets');
    Route::get('/assets/import/template', [AssetImportController::class, 'template'])
        ->name('assets.import.template')
        ->middleware('can:import-assets');
    Route::post('/assets/import/analyze', [AssetImportController::class, 'analyze'])
        ->name('assets.import.analyze')
        ->middleware('can:import-assets');
    Route::post('/assets/import/confirm', [AssetImportController::class, 'confirm'])
        ->name('assets.import.confirm')
        ->middleware('can:import-assets');

    // Before the resource route below: /assets/qr would otherwise be matched by
    // assets/{asset} with "qr" as the id, and 404 on an asset lookup.
    Route::get('/assets/qr', [QrController::class, 'sheet'])->name('assets.qr.sheet');
    Route::get('/assets/qr/print', [QrController::class, 'printSheet'])->name('assets.qr.print');
    Route::get('/assets/qr/pdf', [QrController::class, 'sheetPdf'])->name('assets.qr.pdf');
    Route::get('/assets/qr/only/pdf', [QrController::class, 'qrOnlyPdf'])->name('assets.qr.only.pdf');
    Route::post('/assets/qr/custom', [QrController::class, 'custom'])->name('assets.qr.custom');
    Route::get('/assets/qr/history/{customQrHistory}/download', [QrController::class, 'downloadHistory'])->name('assets.qr.history.download');
    Route::get('/assets/{asset}/qr', [QrController::class, 'show'])->name('assets.qr');
    // The compact sticker: preview/print page and its PDF. Separate from the
    // square QR label above because this one is a physical asset label, not a
    // code download, and it prints without the dashboard furniture.
    Route::get('/assets/{asset}/label', [QrController::class, 'label'])->name('assets.label');
    Route::get('/assets/{asset}/label/pdf', [QrController::class, 'labelPdf'])->name('assets.label.pdf');
    // Issue or rotate the public scan target behind a label. POST-only: it
    // writes a token, and a GET that mints one would fire on a prefetch or a
    // crawler and silently rotate the code out from under a printed sticker.
    Route::post('/assets/{asset}/qr/generate', [QrController::class, 'generate'])->name('assets.qr.generate');

    Route::delete('/assets/{asset}/permanent', [AssetController::class, 'forceDestroy'])->name('assets.force-destroy');

    Route::resource('assets', AssetController::class);

    Route::get('/assets/{asset}/audit', [AssetController::class, 'audit'])->name('assets.audit');
    Route::post('/assets/{asset}/audit', [AssetController::class, 'submitAudit'])->name('assets.audit.submit');
    Route::get('/assets/{asset}/audit-device', [AssetController::class, 'auditDevice'])->name('assets.audit.device');
    Route::post('/assets/{asset}/audit-device', [AssetController::class, 'submitAuditDevice'])->name('assets.audit.device.submit');
    Route::get('/assets/{asset}/transfer', [AssetController::class, 'transfer'])->name('assets.transfer');
    Route::post('/assets/{asset}/transfer', [AssetController::class, 'submitTransfer'])->name('assets.transfer.submit');
    Route::get('/assets/{asset}/repair/create', [AssetController::class, 'createRepair'])->name('assets.repair.create');
    Route::post('/assets/{asset}/repair', [AssetController::class, 'storeRepair'])->name('assets.repair.store');
    Route::delete('/assets/{asset}/repair/{repair}', [AssetController::class, 'destroyRepair'])->name('assets.repair.destroy');
    Route::post('/assets/{asset}/retire', [AssetController::class, 'retire'])->name('assets.retire');
    Route::post('/assets/{asset}/dispose', [AssetController::class, 'dispose'])->name('assets.dispose');
    Route::post('/assets/{asset}/agent-scan', [AssetController::class, 'agentScan'])->name('assets.audit.agent.scan');
    Route::post('/assets/{asset}/remote', [RemoteController::class, 'remote'])->name('assets.remote');

    // Remote session management (Rust Remote engine).
    //
    // The asset-scoped JSON index stays asset-scoped; everything below binds
    // {session} to a RemoteSession row. The earlier /agent/{token}/...
    // variants passed an agent token where the controller type-hinted a
    // RemoteSession, so they could never resolve - and they duplicated the
    // route names declared further down.
    Route::middleware('can:view-any,App\Models\Asset')->group(function () {
        Route::get('/assets/{asset}/remote-sessions', [RemoteSessionController::class, 'index'])->name('assets.remote-sessions');
    });

    // Management pages (HTML). Declared before the POSTs only for symmetry -
    // none of the paths collide - and each action authorizes inside the
    // controller via RemoteSessionPolicy.
    Route::get('/remote-sessions', [RemoteSessionController::class, 'indexPage'])->name('remote-sessions.index');
    Route::get('/remote-sessions/{session}/viewer', [RemoteSessionController::class, 'viewer'])->name('remote-sessions.viewer');
    Route::get('/remote-sessions/{session}', [RemoteSessionController::class, 'showPage'])->name('remote-sessions.show');
    Route::post('/remote-sessions/{session}/connect', [RemoteSessionController::class, 'connect'])->name('remote-sessions.connect');
    Route::post('/remote-sessions/{session}/rotate', [RemoteSessionController::class, 'rotate'])->name('remote-sessions.rotate');
    Route::post('/remote-sessions/{session}/revoke', [RemoteSessionController::class, 'revoke'])->name('remote-sessions.revoke');

    Route::resource('assets/{asset}/documents', DocumentController::class)->only(['create', 'store', 'destroy']);

    Route::get('/assets/{asset}/documents/generate', [DocumentController::class, 'generate'])->name('documents.generate');
    Route::post('/assets/{asset}/documents/generate', [DocumentController::class, 'storeGenerated'])->name('documents.generate.store');
    Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('/documents/create', [DocumentController::class, 'createFromIndex'])->name('documents.create-new');
    Route::get('/documents/create/blank', [DocumentController::class, 'generateBlank'])->name('documents.generate.blank');
    Route::post('/documents/create/blank', [DocumentController::class, 'storeBlank'])->name('documents.generate.blank.store');
    Route::get('/documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
    Route::put('/documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::get('/documents/{document}', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::get('/documents/{document}/preview-data', [DocumentController::class, 'previewData'])->name('documents.preview.data');
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');

    // Template preview with sample data (for design review)
    Route::get('/documents/template-preview/{type}', function (string $type, DocumentGenerationService $service) {
        $type = strtoupper($type);
        abort_unless(in_array($type, ['FAT', 'BAST', 'REPAIR', 'DISPOSAL', 'JUALBELI']), 404);

        $asset = SampleAsset::make();

        $payload = $service->buildPayload($asset, $type, [
            'document_date' => now()->toDateString(),
            'handover_date' => now()->toDateString(),
            'received_date' => now()->toDateString(),
            'purpose' => 'Peminjaman untuk keperluan proyek IT',
            'signatory_menyerahkan' => 'Ahmad IT',
            'signatory_menerima' => 'Budi Santoso',
            'signatory_menyerahkan_date' => now()->toDateString(),
            'signatory_menerima_date' => now()->toDateString(),
            'user_name' => 'Budi Santoso',
            'sale_value' => $type === 'JUALBELI' ? 'Rp 5.000.000' : null,
            'kelengkapan' => ['ada', 'ada', 'ada', 'ada', 'ada', 'ada'],
            'kelengkapan_detail' => [4 => 'Charger, Mouse, Tas'],
            'checklist' => ['pass', 'pass', 'pass', 'pass', 'pass', 'pass', 'pass'],
        ], null);

        $pdf = $service->renderPdf($type, $payload, 'PREVIEW-'.$type.'-001', null);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview-'.$type.'.pdf"',
        ]);
    })->name('documents.template-preview');

    // Template preview page with PDF.js viewer (inline preview dialog)
    Route::get('/documents/template-preview/{type}/view', function (string $type, DocumentGenerationService $service) {
        $type = strtoupper($type);
        abort_unless(in_array($type, ['FAT', 'BAST', 'REPAIR', 'DISPOSAL', 'JUALBELI']), 404);

        $asset = SampleAsset::make();

        $payload = $service->buildPayload($asset, $type, [
            'document_date' => now()->toDateString(),
            'handover_date' => now()->toDateString(),
            'received_date' => now()->toDateString(),
            'purpose' => 'Peminjaman untuk keperluan proyek IT',
            'signatory_menyerahkan' => 'Ahmad IT',
            'signatory_menerima' => 'Budi Santoso',
            'signatory_menyerahkan_date' => now()->toDateString(),
            'signatory_menerima_date' => now()->toDateString(),
            'user_name' => 'Budi Santoso',
            'sale_value' => 'Rp 5.000.000',
            'kelengkapan' => ['ada', 'ada', 'ada', 'ada', 'ada', 'ada'],
            'kelengkapan_detail' => ['Accessories' => 'Charger, Mouse, Tas'],
            'checklist' => ['pass', 'pass', 'pass', 'pass', 'pass', 'pass', 'pass'],
        ], null);

        $pdf = $service->renderPdf($type, $payload, 'PREVIEW-'.$type.'-001', null);

        // Store PDF temporarily and create a preview document-like object
        $path = 'documents/previews/preview-'.$type.'-'.time().'.pdf';
        Storage::disk('local')->put($path, $pdf);

        $document = new class($type, $path, $asset)
        {
            public $title;

            public $document_number;

            public $document_type;

            public $file_path;

            public $asset;

            public $generated_date;

            public function __construct(string $type, string $path, $asset)
            {
                $this->title = "Pratinjau Template $type";
                $this->document_number = 'PREVIEW-'.$type.'-001';
                $this->document_type = $type;
                $this->file_path = $path;
                $this->asset = $asset;
                $this->generated_date = now();
            }
        };

        return view('documents.template-preview', compact('document', 'type'));
    })->name('documents.template-preview.view');

    // Template preview by ID (from templates table) with PDF.js viewer
    Route::get('/templates/{template}/preview', function (Template $template, DocumentGenerationService $service) {
        abort_unless(in_array($template->document_type, ['FAT', 'BAST', 'REPAIR', 'DISPOSAL', 'JUALBELI']), 404);

        $asset = SampleAsset::make();

        $payload = $service->buildPayload($asset, $template->document_type, [
            'document_date' => now()->toDateString(),
            'handover_date' => now()->toDateString(),
            'received_date' => now()->toDateString(),
            'purpose' => 'Peminjaman untuk keperluan proyek IT',
            'signatory_menyerahkan' => 'Ahmad IT',
            'signatory_menerima' => 'Budi Santoso',
            'signatory_menyerahkan_date' => now()->toDateString(),
            'signatory_menerima_date' => now()->toDateString(),
            'user_name' => 'Budi Santoso',
            'sale_value' => 'Rp 5.000.000',
            'kelengkapan' => ['ada', 'ada', 'ada', 'ada', 'ada', 'ada'],
            'kelengkapan_detail' => ['Accessories' => 'Charger, Mouse, Tas'],
            'checklist' => ['pass', 'pass', 'pass', 'pass', 'pass', 'pass', 'pass'],
        ], null);

        $pdf = $service->renderPdf($template->document_type, $payload, 'PREVIEW-'.$template->document_type.'-001', null);

        $path = 'documents/previews/preview-template-'.$template->id.'-'.time().'.pdf';
        Storage::disk('local')->put($path, $pdf);

        $document = new class($template, $path, $asset)
        {
            public $title;

            public $document_number;

            public $document_type;

            public $file_path;

            public $asset;

            public $generated_date;

            public function __construct($template, string $path, $asset)
            {
                $this->title = "Pratinjau Template: {$template->name}";
                $this->document_number = 'PREVIEW-'.$template->document_type.'-001';
                $this->document_type = $template->document_type;
                $this->file_path = $path;
                $this->asset = $asset;
                $this->generated_date = now();
            }
        };

        return view('documents.template-preview', compact('document'));
    })->name('templates.preview');

    // Template preview data endpoint (for document-preview component)
    Route::get('/templates/{template}/preview/data', function (Template $template, DocumentGenerationService $service) {
        abort_unless(in_array($template->document_type, ['FAT', 'BAST', 'REPAIR', 'DISPOSAL', 'JUALBELI']), 404);

        $asset = SampleAsset::make();

        $payload = $service->buildPayload($asset, $template->document_type, [
            'document_date' => now()->toDateString(),
            'handover_date' => now()->toDateString(),
            'received_date' => now()->toDateString(),
            'purpose' => 'Peminjaman untuk keperluan proyek IT',
            'signatory_menyerahkan' => 'Ahmad IT',
            'signatory_menerima' => 'Budi Santoso',
            'signatory_menyerahkan_date' => now()->toDateString(),
            'signatory_menerima_date' => now()->toDateString(),
            'user_name' => 'Budi Santoso',
            'sale_value' => 'Rp 5.000.000',
            'kelengkapan' => ['ada', 'ada', 'ada', 'ada', 'ada', 'ada'],
            'kelengkapan_detail' => ['Accessories' => 'Charger, Mouse, Tas'],
            'checklist' => ['pass', 'pass', 'pass', 'pass', 'pass', 'pass', 'pass'],
        ], null);

        $pdf = $service->renderPdf($template->document_type, $payload, 'PREVIEW-'.$template->document_type.'-001', null);

        $path = 'documents/previews/preview-template-'.$template->id.'-'.time().'.pdf';
        Storage::disk('local')->put($path, $pdf);

        return response()->json([
            'title' => "Pratinjau Template: {$template->name}",
            'document_number' => 'PREVIEW-'.$template->document_type.'-001',
            'pages' => 0,
            // Unique per request: a stable URL makes the browser reuse a cached
            // PDF even after a template or the document design has changed.
            'file_url' => route('templates.preview.download', $template).'?inline=1&v='.time(),
            'download_url' => route('templates.preview.download', $template),
        ]);
    })->name('templates.preview.data');

    Route::post('/assets/{asset}/attachments', [AttachmentController::class, 'store'])->name('assets.attachments.store');
    Route::get('/assets/{asset}/attachments/{attachment}', [AttachmentController::class, 'download'])->name('assets.attachments.download');
    Route::delete('/assets/{asset}/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('assets.attachments.destroy');

    Route::get('/activity', [ActivityLogController::class, 'index'])
        ->name('activity.index')
        ->middleware('can:view-activity-log');

    Route::get('/reports', [ReportController::class, 'index'])
        ->name('reports.index')
        ->middleware('can:export-assets');
    Route::get('/reports/export', [ReportController::class, 'export'])
        ->name('reports.export')
        ->middleware('can:export-assets');

    Route::get('/barcode', [BarcodeController::class, 'form'])->name('barcode.form');
    Route::post('/barcode', [BarcodeController::class, 'resolve'])->name('barcode.resolve');

    Route::middleware('can:manage-agents')->group(function () {
        Route::get('/agent', [AgentTokenController::class, 'index'])->name('agent.index');
        Route::post('/agent/{token}/revoke', [AgentTokenController::class, 'revoke'])->name('agent.revoke');

        // Release registry. Declared before the `/agent/{token}/...` routes below
        // so "releases" can never be read as a token id, and the per-release
        // download is public the same way the fleet-wide one is (see the route
        // outside this group) - an updating agent has no session.
        Route::get('/agent/releases', [AgentReleaseController::class, 'index'])->name('agent.releases');
        Route::post('/agent/releases', [AgentReleaseController::class, 'store'])->name('agent.releases.store');
        Route::post('/agent/releases/{release}/activate', [AgentReleaseController::class, 'activate'])->name('agent.releases.activate');
        Route::post('/agent/releases/{release}/push', [AgentReleaseController::class, 'push'])->name('agent.releases.push');
        Route::delete('/agent/releases/{release}', [AgentReleaseController::class, 'destroy'])->name('agent.releases.destroy');
        Route::post('/agent/engine/releases', [RemoteEngineReleaseController::class, 'store'])->name('agent.engine.store');

        // One-time browser setup for remote: a .reg that registers the signed
        // tracker-remote: protocol. Declared before token-scoped GETs so the
        // literal "remote" can never be read as a token id.
        Route::get('/agent/remote/protocol', [RemoteController::class, 'protocol'])->name('agent.remote.protocol');

        Route::get('/agent/fleet', [AgentFleetController::class, 'index'])->name('agent.fleet');
        Route::get('/agent/fleet/refresh', [AgentFleetController::class, 'refresh'])->name('agent.fleet.refresh');
        Route::get('/agent/commands', [AgentFleetController::class, 'commands'])->name('agent.commands');
        Route::post('/agent/commands/script', [AgentFleetController::class, 'pushScript'])->name('agent.commands.script');
        // Deep inventory detail for one device. Declared before the token-scoped
        // POST routes so "fingerprint" can never be read as a token id.
        Route::get('/agent/{token}/fingerprint', [AgentFleetController::class, 'fingerprint'])->name('agent.fingerprint');
        Route::post('/agent/scan/{token}', [AgentFleetController::class, 'scanNow'])->name('agent.scan');
        Route::post('/agent/scan-all', [AgentFleetController::class, 'scanAll'])->name('agent.scanAll');
        Route::post('/agent/update-all', [AgentFleetController::class, 'updateAll'])->name('agent.updateAll');
        Route::post('/agent/{token}/update', [AgentFleetController::class, 'updateOne'])->name('agent.updateOne');
        Route::post('/agent/{token}/elevate', [AgentFleetController::class, 'elevate'])->name('agent.elevate');
        Route::post('/agent/{token}/uninstall', [AgentFleetController::class, 'uninstall'])->name('agent.uninstall');
        Route::post('/agent/{token}/delete', [AgentFleetController::class, 'destroy'])->name('agent.destroy');
        Route::post('/agent/sweep', [AgentFleetController::class, 'sweep'])->name('agent.sweep');

        // Fleet actions on a single device.
        //
        // Wake is the odd one out: it is answered by the server itself, not by
        // the agent, because a sleeping machine has no agent to ask. It is
        // still a POST - it changes the state of a device, and a link that can
        // be prefetched or crawled should not be able to power a laptop on.
        Route::post('/agent/{token}/wake', [AgentFleetController::class, 'wake'])->name('agent.wake');
        Route::post('/agent/{token}/power', [AgentFleetController::class, 'power'])->name('agent.power');
        // One POST for every remote tool in the dropdown. The selected tool is
        // in the form body; RustDesk and MeshCentral answer with a URL to open,
        // UltraViewer queues a credential read the dialog watches.
        Route::post('/agent/{token}/remote', [RemoteController::class, 'remoteToken'])->name('agent.remote');

        // Session-scoped remote-session actions live at /remote-sessions/...
        // (see the group near the asset routes): they bind a RemoteSession row,
        // not an agent token.

        // Polled by the progress modal while an action runs. Declared before the
        // token-scoped routes for the same reason as the others: "commands" must
        // never be read as a token id.
        Route::get('/agent/commands/{command}/status', [AgentFleetController::class, 'commandStatus'])->name('agent.commands.status');
        Route::get('/agent/commands/{command}/launcher', [RemoteController::class, 'launcher'])->name('agent.commands.launcher');

        // Move a device that is not on the register yet into the register.
        // Inside the manage-agents group rather than under the assets policy on
        // purpose: promoting a device writes an asset row, so it must not be
        // reachable by anyone who cannot manage the fleet, and it must not be
        // reachable by someone who cannot manage agents either.
        Route::get('/agent/{token}/promote', [AgentDevicePromotionController::class, 'create'])->name('agent.promote');
        Route::post('/agent/{token}/promote', [AgentDevicePromotionController::class, 'store'])->name('agent.promote.store');
    });

    // Accept a scan's readings onto the asset it was compared against.
    //
    // Outside the manage-agents group deliberately. What this writes is the asset
    // row, and AssetPolicy::update already allows support as well as admin - a
    // route inside the agents group would quietly take that job away from support.
    // The authorize() in the controller is the gate that matters, and it is the
    // asset policy rather than the fleet gate.
    //
    // Keyed by the audit, not the token: the decision is about one scan on one
    // asset, and a device can have many scans over its life.
    Route::post('/audit/{audit}/apply-scan', [AgentDevicePromotionController::class, 'applyScan'])->name('audit.apply-scan');

    // Infrastructure monitor: which backing services are up. Admin-only
    // because the checks expose the database driver, mail host and cache
    // backend, and a support or technician account has no reason to see any
    // of it. The JSON variant answers 503 when anything is down so a load
    // balancer reads the status code rather than trusting a cheerful body.
    Route::middleware('can:manage-users')->group(function () {
        Route::get('/services', [ServiceMonitorController::class, 'index'])->name('services.index');
        Route::get('/services/health.json', [ServiceMonitorController::class, 'json'])->name('services.health');

        // Recycle bin: archived assets and revoked devices, restore or purge.
        Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
        Route::post('/trash/assets/{asset}/restore', [TrashController::class, 'restoreAsset'])->name('trash.assets.restore');
        Route::post('/trash/devices/{token}/restore', [TrashController::class, 'restoreDevice'])->name('trash.devices.restore');
    });

    Route::middleware('can:manage-master-data')->group(function () {
        Route::get('/master/{type}', [MasterDataController::class, 'index'])->name('master.index');
        Route::get('/master/{type}/create', [MasterDataController::class, 'create'])->name('master.create');
        Route::post('/master/{type}', [MasterDataController::class, 'store'])->name('master.store');
        Route::get('/master/{type}/{id}/edit', [MasterDataController::class, 'edit'])->name('master.edit');
        Route::put('/master/{type}/{id}', [MasterDataController::class, 'update'])->name('master.update');
        Route::delete('/master/{type}/{id}', [MasterDataController::class, 'destroy'])->name('master.destroy');

        Route::middleware('can:manage-users')->group(function () {
            // Panel fragment for in-place selection. Declared before the other
            // /users routes so "access" is never read as a user id.
            Route::get('/users/access/panel/{user}', [UserController::class, 'accessPanel'])->name('users.access.panel');

            Route::get('/users/import', [UserImportController::class, 'show'])->name('users.import');
            Route::get('/users/import/template', [UserImportController::class, 'template'])->name('users.import.template');
            Route::post('/users/import/analyze', [UserImportController::class, 'analyze'])->name('users.import.analyze');
            Route::post('/users/import/confirm', [UserImportController::class, 'confirm'])->name('users.import.confirm');

            Route::get('/users/access', [UserController::class, 'access'])->name('users.access');
            Route::put('/users/{user}/access', [UserController::class, 'updateAccess'])->name('users.access.update');
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

            // Employee directory typeahead (PRD §39). Inside the same gate as
            // user administration: it returns names, addresses, departments and
            // job titles for the whole tenant.
            Route::get('/users/directory', MicrosoftDirectoryController::class)->name('users.directory');
        });

        Route::resource('templates', TemplateController::class)->except(['edit', 'update']);
        Route::put('/templates/{template}/toggle', [TemplateController::class, 'toggle'])->name('templates.toggle');

        Route::get('/ike-bast/inspection/create/{asset}', [IkeBastInspectionController::class, 'create'])->name('ike-bast.inspection.create');
        Route::get('/ike-bast/inspection', [IkeBastInspectionController::class, 'index'])->name('ike-bast.inspection.index');
        Route::post('/ike-bast/inspection', [IkeBastInspectionController::class, 'store'])->name('ike-bast.inspection.store');
        Route::get('/ike-bast/inspection/{session}', [IkeBastInspectionController::class, 'show'])->name('ike-bast.inspection.show');
        Route::put('/ike-bast/inspection/{session}', [IkeBastInspectionController::class, 'update'])->name('ike-bast.inspection.update');
        Route::post('/ike-bast/inspection/{session}/approve', [IkeBastInspectionController::class, 'approve'])->name('ike-bast.inspection.approve');
        Route::get('/ike-bast/inspection/{session}/print', [IkeBastInspectionController::class, 'print'])->name('ike-bast.inspection.print');
    });
});
