<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\Report;
use App\Models\ReportUpdate;
use App\Models\User;
use App\Models\WasteBin;
use App\Services\MailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    // ── Valid forward status transitions ────────────────────────────────
    // A report may only move forward through these states; backward moves
    // are rejected to prevent accidental state corruption.
    private const TRANSITIONS = [
        'pending' => ['in_progress', 'resolved', 'rejected'],  // admins and assigned collectors can resolve directly
        'in_progress' => ['resolved', 'rejected'],
        'resolved' => [],   // terminal
        'rejected' => [],   // terminal
    ];

    // ── Reference number helper ─────────────────────────────────────────
    private static function ref(Report $r): string
    {
        return 'RPT-'.str_pad($r->id, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Record a status change in report_updates, audit_logs, and send
     * a notification to the citizen who submitted the report.
     */
    private function recordStatusChange(
        Report $report,
        string $oldStatus,
        string $newStatus,
        string $notes,
        int $actorId
    ): void {
        // 1. Report update history
        ReportUpdate::create([
            'report_id' => $report->id,
            'updated_by' => $actorId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'notes' => $notes,
        ]);

        // 2. Audit log
        AuditLog::record(
            "report.{$newStatus}",
            $report,
            'Report '.self::ref($report)." status changed: {$oldStatus} → {$newStatus}",
            ['status' => $oldStatus],
            ['status' => $newStatus, 'notes' => $notes]
        );
        // 3. Notify the citizen
        $ref = self::ref($report);
        $msgMap = [
            'in_progress' => "Your report {$ref} is now under review by our team.",
            'resolved' => "Your report {$ref} has been resolved. Thank you for reporting.",
            'rejected' => "Your report {$ref} could not be actioned: {$notes}",
        ];

        Notification::send(
            $report->citizen_id,
            "Report {$ref} Updated",
            $msgMap[$newStatus] ?? "Report {$ref} status changed to {$newStatus}.",
            'report_update',
            $report
        );

    }

    private function queueOutcomeEmail(Report $report, string $status, string $notes): void
    {
        $citizen = $report->citizen;
        if ($citizen) {
            MailService::queue(
                $citizen->email,
                $citizen->full_name,
                new ReportStatusChanged($report, $status, $notes, self::ref($report))
            );
        }
    }

    // ════════════════════════════════════════════════════════════════════
    //  LIST
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/reports
     *
     * - Admin   : all reports, paginated, filterable, searchable.
     * - Citizen : their own reports only (enforced here, not just by route).
     * - Collector: handled by show() IDOR check — list returns nothing for them.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate([
            'status' => ['sometimes', 'nullable', 'in:pending,in_progress,resolved,rejected'],
            'zone_id' => ['sometimes', 'nullable', 'integer', 'exists:zones,id'],
            'priority' => ['sometimes', 'nullable', 'in:low,medium,high'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $query = Report::with([
            'citizen:id,first_name,last_name,email',
            'bin:id,bin_code,location_description',
            'zone:id,name',
            'assignedStaff:id,first_name,last_name',
        ]);

        // Citizens always scoped to their own reports
        if ($user->role === 'citizen') {
            $query->where('citizen_id', $user->id);
        }

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('zone_id')) {
            $query->where('zone_id', $request->input('zone_id'));
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->input('priority'));
        }
        if ($user->role === 'admin' && $request->filled('assigned_to')) {
            $query->where('assigned_to', $request->integer('assigned_to'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }

        // Full-text search (admin only)
        if ($user->role === 'admin' && $request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('location_description', 'like', "%$term%")
                    ->orWhere('description', 'like', "%$term%");
            });
        }

        $perPage = max(1, min((int) $request->input('per_page', 20), 100));

        return response()->json($query->latest()->paginate($perPage));
    }

    /** List only reports assigned to the authenticated collector. */
    public function assignedToCollector(Request $request): JsonResponse
    {
        $reports = Report::where('assigned_to', $request->user()->id)
            ->with(['citizen:id,first_name,last_name', 'bin:id,bin_code,location_description', 'zone:id,name'])
            ->latest()
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return response()->json($reports);
    }

    // ════════════════════════════════════════════════════════════════════
    //  STORE
    // ════════════════════════════════════════════════════════════════════

    /**
     * POST /api/reports  (citizen only — route middleware enforces this)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'issue_type' => ['required', 'in:overflowing_bin,missed_pickup,illegal_dumping,damaged_bin,bad_odor,other'],
            'priority' => ['sometimes', 'in:low,medium,high'],
            'location_description' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            // exists:waste_bins would also match soft-deleted bins, so deleted rows are excluded explicitly
            'bin_id' => ['nullable', 'integer', Rule::exists('waste_bins', 'id')->whereNull('deleted_at')],
            'zone_id' => ['nullable', 'integer', 'exists:zones,id'],
            // Photo: real image content (JPEG/PNG/WebP), max 5 MB, max 4096×4096 px (GD needs ~4 bytes per pixel
            // to re-encode; larger images could exhaust PHP's memory_limit)
            'photo' => [
                'nullable', 'file',
                'mimes:jpeg,jpg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ], [
            'photo.dimensions' => 'The photo may be at most 4096 × 4096 pixels. Please use a smaller image.',
            'photo.max' => 'The photo may not be larger than 5 MB.',
        ]);

        // Reporting policy: citizens report only inside their registered zone. The backend enforces this
        // itself — the frontend merely hides other zones' bins.
        $citizen = $request->user();

        if (! $citizen->zone_id) {
            return response()->json([
                'message' => 'Your account has no registered zone yet. Please contact an administrator to assign your zone before submitting a report.',
            ], 422);
        }

        if (isset($data['zone_id']) && (int) $data['zone_id'] !== (int) $citizen->zone_id) {
            throw ValidationException::withMessages([
                'zone_id' => ['You can only submit reports for your registered zone.'],
            ]);
        }

        if (! empty($data['bin_id'])) {
            $bin = WasteBin::find($data['bin_id']);   // soft-deleted bins are excluded by the model scope

            if (! $bin || (int) $bin->zone_id !== (int) $citizen->zone_id) {
                throw ValidationException::withMessages([
                    'bin_id' => ['The selected bin is not in your registered zone.'],
                ]);
            }

            // Damaged bins stay reportable (damaged_bin is a report type); decommissioned bins are not.
            if ($bin->status === 'inactive') {
                throw ValidationException::withMessages([
                    'bin_id' => ['The selected bin is out of service and cannot be reported.'],
                ]);
            }
        }

        unset($data['photo']);
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $this->storeReportPhoto($request->file('photo'));
        }

        $data['citizen_id'] = $citizen->id;
        $data['zone_id'] = $citizen->zone_id;
        $data['status'] = 'pending';

        $report = Report::create($data);
        $ref = self::ref($report);

        return response()->json([
            'message' => "Report {$ref} submitted successfully. We will respond within 24 hours.",
            'reference' => $ref,
            'data' => $report->load('citizen:id,first_name,last_name', 'bin', 'zone'),
        ], 201);
    }

    // ════════════════════════════════════════════════════════════════════
    //  SHOW  (IDOR-protected)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/reports/{id}
     *
     * Access rules:
     *  - Admin     → any report.
     *  - Citizen   → only reports they submitted.
     *  - Collector → only reports assigned to them.
     */
    public function show(Request $request, Report $report): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'citizen' && $report->citizen_id !== $user->id) {
            return response()->json(['message' => 'Forbidden. You do not have access to this report.'], 403);
        }

        if ($user->role === 'collector' && (int) ($report->assigned_to ?? 0) !== (int) $user->id) {
            return response()->json(['message' => 'Forbidden. This report is not assigned to you.'], 403);
        }

        return response()->json([
            'reference' => self::ref($report),
            'data' => $report->load(
                'citizen:id,first_name,last_name,email,phone',
                'bin:id,bin_code,location_description,fill_level',
                'zone:id,name',
                'assignedStaff:id,first_name,last_name'
            ),
        ]);
    }

    /**
     * GET /api/reports/{id}/updates
     * Status history. Same access rules as show().
     */
    public function updates(Request $request, Report $report): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'citizen' && (int) $report->citizen_id !== (int) $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if ($user->role === 'collector' && (int) ($report->assigned_to ?? 0) !== (int) $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => $report->updates()
                ->with('author:id,first_name,last_name,role')
                ->latest('created_at')
                ->get(),
        ]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  PHOTO  (authorised download — photos are never publicly reachable)
    // ════════════════════════════════════════════════════════════════════

    /**
     * GET /api/reports/{id}/photo
     *
     * Same access rules as show(). The file lives on the private disk and is
     * streamed only after authorisation; the original filename is never exposed.
     */
    public function photo(Request $request, Report $report): Response
    {
        if (! $this->canViewReport($request->user(), $report)) {
            return response()->json(['message' => 'Forbidden. You do not have access to this report.'], 403);
        }

        $path = $report->photo_path;
        if (! $path) {
            return response()->json(['message' => 'This report has no photo.'], 404);
        }

        // Reports created before photos became private may still sit on the public disk.
        $disk = collect(['local', 'public'])->first(fn (string $d) => Storage::disk($d)->exists($path));
        if (! $disk) {
            return response()->json(['message' => 'Photo not found.'], 404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$extension]
            ?? 'application/octet-stream';

        return Storage::disk($disk)->response($path, "report-{$report->id}.{$extension}", [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function canViewReport(User $user, Report $report): bool
    {
        return match ($user->role) {
            'admin' => true,
            'citizen' => (int) $report->citizen_id === (int) $user->id,
            'collector' => (int) ($report->assigned_to ?? 0) === (int) $user->id,
            default => false,
        };
    }

    /**
     * Store an uploaded photo on the private disk under a random name.
     *
     * The image is decoded and re-encoded with GD, which drops EXIF/GPS and any
     * other embedded metadata (EXIF orientation is applied first so the picture
     * is not left rotated). Uploads fail closed when any required extension or
     * encoder is unavailable; originals are never stored as a fallback.
     */
    private function storeReportPhoto(UploadedFile $file): string
    {
        foreach ([
            'imagecreatefromstring', 'imagejpeg', 'imagepng', 'imagewebp',
            'imagesavealpha', 'imagerotate', 'imagedestroy', 'exif_read_data',
        ] as $requiredFunction) {
            if (! function_exists($requiredFunction)) {
                abort(503, 'Photo uploads are temporarily unavailable because image processing is not configured.');
            }
        }

        $mime = $file->getMimeType();
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => abort(422, 'Unsupported image type.'),
        };

        $binary = (string) file_get_contents($file->getRealPath());

        $image = @imagecreatefromstring($binary);
        if ($image === false) {
            abort(422, 'The uploaded file is not a valid image.');
        }

        if ($extension === 'jpg') {
            $exif = @exif_read_data($file->getRealPath());
            $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle !== 0 && ($rotated = imagerotate($image, $angle, 0)) !== false) {
                imagedestroy($image);
                $image = $rotated;
            }
        }

        if ($extension === 'png') {
            imagesavealpha($image, true);
        }

        ob_start();
        $encoded = match ($extension) {
            'jpg' => imagejpeg($image, null, 85),
            'png' => imagepng($image, null, 6),
            'webp' => imagewebp($image, null, 85),
        };
        $processedBinary = ob_get_clean();
        imagedestroy($image);
        if (! $encoded || ! is_string($processedBinary) || $processedBinary === '') {
            abort(500, 'The photo could not be processed safely. Please try again.');
        }
        $binary = $processedBinary;

        $path = 'reports/'.Str::uuid()->toString().'.'.$extension;
        if (! Storage::disk('local')->put($path, $binary)) {
            abort(500, 'The photo could not be saved. Please try again.');
        }

        return $path;
    }

    // ════════════════════════════════════════════════════════════════════
    //  Concurrency helpers
    // ════════════════════════════════════════════════════════════════════

    /**
     * Re-read the report under a row lock. Everything that decides whether a
     * change is allowed (status, assignment) must be evaluated on THIS copy,
     * never on the instance route-model-binding loaded before the transaction.
     */
    private function lockedReport(Report $report): Report
    {
        return Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
    }

    private function denyUnassignedCollector(Request $request, Report $report): ?JsonResponse
    {
        if ($request->user()->role === 'collector'
            && (int) ($report->assigned_to ?? 0) !== (int) $request->user()->id) {
            return response()->json(['message' => 'Forbidden. This report is not assigned to you.'], 403);
        }

        return null;
    }

    // ════════════════════════════════════════════════════════════════════
    //  RESOLVE  (admin or assigned collector)
    // ════════════════════════════════════════════════════════════════════

    /**
     * PATCH /api/reports/{id}/resolve
     *
     * Workflow: validate input → begin transaction → lock the report row →
     * re-check permission and status on the locked row → update → history →
     * audit → notification → commit.
     */
    public function resolve(Request $request, Report $report): JsonResponse
    {
        // Cheap early exit for callers who clearly may not act; re-checked under the lock below.
        if ($denied = $this->denyUnassignedCollector($request, $report)) {
            return $denied;
        }

        $data = $request->validate([
            'resolution_notes' => ['required', 'string', 'max:2000'],
        ]);

        $outcome = DB::transaction(function () use ($request, $report, $data) {
            $locked = $this->lockedReport($report);

            if ($denied = $this->denyUnassignedCollector($request, $locked)) {
                return $denied;
            }

            if (in_array($locked->status, ['resolved', 'rejected'], true)) {
                return response()->json([
                    'message' => "Report {$this->ref($locked)} is already {$locked->status} and cannot be changed.",
                ], 422);
            }

            if (! in_array('resolved', self::TRANSITIONS[$locked->status] ?? [], true)) {
                return response()->json([
                    'message' => "Cannot transition report from '{$locked->status}' to 'resolved'.",
                ], 422);
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => 'resolved',
                'resolution_notes' => $data['resolution_notes'],
                'resolved_at' => now(),
            ]);

            $this->recordStatusChange($locked, $oldStatus, 'resolved', $data['resolution_notes'], $request->user()->id);

            return $locked;
        });

        if ($outcome instanceof JsonResponse) {
            return $outcome;
        }

        $this->queueOutcomeEmail($outcome, 'resolved', $data['resolution_notes']);

        return response()->json([
            'message' => 'Report resolved.',
            'reference' => self::ref($outcome),
            'data' => $outcome->fresh()->load('assignedStaff:id,first_name,last_name'),
        ]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  ASSIGN  (admin only)
    // ════════════════════════════════════════════════════════════════════

    /**
     * PATCH /api/reports/{id}/assign
     *
     * The report row is locked and its status re-validated before assignment,
     * so two administrators (or an assignment racing a resolve/reject) cannot
     * act on an outdated status. Pending → in_progress automatically.
     */
    public function assign(Request $request, Report $report): JsonResponse
    {
        $request->validate([
            'collector_id' => ['required', 'integer', 'exists:users,id'],
        ]);
        $collectorId = (int) $request->input('collector_id');

        $outcome = DB::transaction(function () use ($request, $report, $collectorId) {
            $locked = $this->lockedReport($report);

            if (in_array($locked->status, ['resolved', 'rejected'], true)) {
                return response()->json([
                    'message' => "Cannot assign a {$locked->status} report.",
                ], 422);
            }

            // Role + active status verification (inside the transaction, after the report lock)
            $collector = User::whereKey($collectorId)
                ->where('role', 'collector')
                ->where('status', 'active')
                ->first();

            if (! $collector) {
                return response()->json([
                    'message' => 'The selected user is not an active collector.',
                ], 422);
            }

            $oldStatus = $locked->status;
            $previousId = $locked->assigned_to;
            if ((int) $previousId === (int) $collector->id) {
                return ['report' => $locked, 'collector' => $collector];
            }
            $previous = $previousId ? User::find($previousId) : null;

            $locked->update([
                'assigned_to' => $collector->id,
                'status' => 'in_progress',
            ]);

            $locked->assignments()->create([
                'previous_collector_id' => $previousId,
                'collector_id' => $collector->id,
                'assigned_by' => $request->user()->id,
                'previous_collector_name' => $previous?->full_name,
                'collector_name' => $collector->full_name,
            ]);
            if ($oldStatus !== 'in_progress') {
                $this->recordStatusChange($locked, $oldStatus, 'in_progress', "Assigned to {$collector->full_name}", $request->user()->id);
            }
            AuditLog::record('report.assigned', $locked, 'Report '.self::ref($locked).' assigned to '.$collector->full_name.'.',
                ['assigned_to' => $previousId], ['assigned_to' => $collector->id]);

            if ($previousId) {
                Notification::send((int) $previousId, 'Report reassigned',
                    'Report '.self::ref($locked).' is no longer assigned to you.', 'report_update', $locked);
            }

            Notification::send(
                $collector->id,
                'New report assigned',
                'Report '.self::ref($locked).' has been assigned to you.',
                'task_assigned',
                $locked,
            );

            return ['report' => $locked, 'collector' => $collector];
        });

        if ($outcome instanceof JsonResponse) {
            return $outcome;
        }

        ['report' => $locked, 'collector' => $collector] = $outcome;

        return response()->json([
            'message' => 'Report '.self::ref($locked)." assigned to {$collector->full_name}.",
            'reference' => self::ref($locked),
            'data' => $locked->fresh()->load('assignedStaff:id,first_name,last_name'),
        ]);
    }

    public function assignments(Report $report): JsonResponse
    {
        return response()->json(['data' => $report->assignments()
            ->with('administrator:id,first_name,last_name')->latest('id')->get()]);
    }

    // ════════════════════════════════════════════════════════════════════
    //  REJECT  (admin or assigned collector)
    // ════════════════════════════════════════════════════════════════════

    /**
     * PATCH /api/reports/{id}/reject
     *
     * Administrators can reject any report; collectors only their assignments.
     * Requires a reason so the citizen understands the outcome. Status and
     * ownership are evaluated on the locked row.
     */
    public function reject(Request $request, Report $report): JsonResponse
    {
        if ($denied = $this->denyUnassignedCollector($request, $report)) {
            return $denied;
        }

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $outcome = DB::transaction(function () use ($request, $report, $data) {
            $locked = $this->lockedReport($report);

            if ($denied = $this->denyUnassignedCollector($request, $locked)) {
                return $denied;
            }

            if (in_array($locked->status, ['resolved', 'rejected'], true)) {
                return response()->json([
                    'message' => "Report {$this->ref($locked)} is already {$locked->status}.",
                ], 422);
            }

            if (! in_array('rejected', self::TRANSITIONS[$locked->status] ?? [], true)) {
                return response()->json([
                    'message' => "Cannot reject a report in '{$locked->status}' state.",
                ], 422);
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => 'rejected',
                'resolution_notes' => $data['rejection_reason'],
                'resolved_at' => now(),
            ]);

            $this->recordStatusChange($locked, $oldStatus, 'rejected', $data['rejection_reason'], $request->user()->id);

            return $locked;
        });

        if ($outcome instanceof JsonResponse) {
            return $outcome;
        }

        $this->queueOutcomeEmail($outcome, 'rejected', $data['rejection_reason']);

        return response()->json([
            'message' => 'Report rejected.',
            'reference' => self::ref($outcome),
            'data' => $outcome->fresh(),
        ]);
    }
}
