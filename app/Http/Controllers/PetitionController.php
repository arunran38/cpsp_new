<?php

namespace App\Http\Controllers;

use App\Models\Petition;
use App\Models\Upload;
use App\Models\Seat;
use App\Models\User;
use App\Models\Address;
use App\Models\PetitionDraft;
use App\Models\District;
use App\Models\DesignationList;
use App\Models\DepartmentList;
use App\Models\Unit;
use App\Models\AuditLog;
use App\Http\Controllers\Concerns\ValidatesDateRange;
use App\Http\Requests\StorePetitionRequest;
use App\Http\Requests\UpdatePetitionRequest;
use App\Services\PetitionService;
use App\Services\PetitionStatisticsService;
use App\Services\HashidService;
use App\Services\TSectionPermissionRegistry;
use App\Support\SafeExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\InwardStatisticsExport;
use App\Exports\InwardCreatorStatisticsExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PetitionController extends Controller
{
    use AuthorizesRequests;
    use ValidatesDateRange;

    protected $petitionService;

    public function __construct(PetitionService $petitionService)
    {
        $this->petitionService = $petitionService;
    }

    /**
     * Show the form for creating a new petition.
     */
    public function create(): View
    {
        $this->authorize('create', Petition::class);
        $user = Auth::user();
        $draft = PetitionDraft::where('user_id', $user->user_id)
            ->where('type', 'create')
            ->first();

        $districts = District::orderBy('district_id')->get();
        $addressDistricts = $districts->reject->isStatewide();
        $designations = DesignationList::orderBy('designation_name')->get();
        $departments = DepartmentList::orderBy('department_name')->get();
        $units = Unit::orderBy('unit_name')->get();
        return view('user.petition_add', compact('districts', 'addressDistricts', 'designations', 'departments', 'units', 'draft'));
    }

    /**
     * Show the inward petition registration form with seat transfer.
     */
    public function inwardCreate(Request $request): View|string
    {
        $user = Auth::user();
        $isSuperAdmin = $user->hasRole(['super admin', 'Super Admin']);
        $currentSeatUser = $user->currentSeatUser();
        $currentSeat = $currentSeatUser?->seat;

        $isAdminOrSuperAdmin = $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin'])) ||
            $user->canAccess('access admin dashboard');

        $isInwardUser = $user->hasRole(['inward', 'Inward']) || 
            ($currentSeat && (
                $currentSeat->hasRole(['inward', 'Inward']) || 
                str_contains(strtolower($currentSeat->seat_name), 'inward')
            ));

        $isCpspUser = $user->hasRole(['cpsp', 'CPSP']) || 
            ($currentSeat && (
                $currentSeat->hasRole(['cpsp', 'CPSP']) || 
                str_contains(strtolower($currentSeat->seat_name), 'cpsp')
            ));

        // Permission Check: Must have inward petition access
        $canAccessInwardModule = $user->canAccess('view inward registration') ||
            $user->canAccess('create inward petitions');

        if (!$canAccessInwardModule) {
            abort(403, 'Unauthorized. Inward registration access required.');
        }

        $filters = $this->validateDateRange($request, 'date_from', 'date_to', [
            'filter' => 'nullable|in:all,transferred,returned',
            'seat_id' => 'nullable|exists:seats,seat_id',
        ]);
        $filter = $filters['filter'] ?? 'all';

        if (!$user->canAccess('filter_transfer') && 
            !$user->canAccess('filter transfer')) {
            $filter = 'all';
        }

        // Seat locking for restricted CPSP users
        $isSeatLocked = ($isCpspUser && !$isAdminOrSuperAdmin && !$user->canAccess('view all petitions') && $currentSeat);
        $defaultSeatId = $isSeatLocked ? $currentSeat->seat_id : null;
        $currentSeatName = $isSeatLocked ? $currentSeat->seat_name : null;

        $seats = $this->getInwardEligibleSeats($user, $currentSeat, $isSeatLocked);
        $inwardSeats = Seat::where('seat_name', 'like', '%Inward%')->where('is_active', true)->get();
        $units = Unit::orderBy('unit_id')->get();
        $districts = District::orderBy('district_id')->get();
        $designations = DesignationList::orderBy('designation_name')->get();
        $departments = DepartmentList::orderBy('department_name')->get();

        $transfersQuery = $this->buildInwardTransfersQuery($request, $user, $isSeatLocked, $defaultSeatId, $filters);
        $counts = $this->calculateTransferCounts($transfersQuery);

        if ($filter === 'transferred') {
            $transfersQuery->where('is_returned_to_inward', false);
        } elseif ($filter === 'returned') {
            $transfersQuery->where('is_returned_to_inward', true);
        }

        $transfers = $transfersQuery->latest('created_at')->paginate(10)->appends($request->query());

        if ($request->ajax()) {
            return view('inward.partials.inward_table', compact('transfers', 'filter', 'counts', 'isSuperAdmin'))->render();
        }

        $unifiedCounts = $this->getUnifiedCounts();

        return view('inward.enter_petition', compact(
            'seats', 'units', 'districts', 'designations', 'departments', 
            'transfers', 'filter', 'counts', 'unifiedCounts', 'inwardSeats', 
            'isSuperAdmin', 'isSeatLocked', 'defaultSeatId', 'currentSeatName',
            'isInwardUser', 'isCpspUser'
        ));
    }

    /**
     * Export inward petitions to Excel.
     */
    public function inwardExport(Request $request)
    {
        $user = Auth::user();
        $currentSeatUser = $user->currentSeatUser();
        $currentSeat = $currentSeatUser?->seat;

        $isAdminOrSuperAdmin = $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin'])) ||
            $user->canAccess('access admin dashboard');

        $isCpspUser = $user->hasRole(['cpsp', 'CPSP']) || 
            ($currentSeat && (
                $currentSeat->hasRole(['cpsp', 'CPSP']) || 
                str_contains(strtolower($currentSeat->seat_name), 'cpsp')
            ));

        $canAccessInward = $user->canAccess('view inward registration') || $user->canAccess('create inward petitions');
        $canExport = $user->canAccess('export petitions');

        if (!$canAccessInward || !$canExport) {
            abort(403, 'Unauthorized. Inward registration and export permissions required.');
        }

        $filters = $this->validateDateRange($request, 'date_from', 'date_to', [
            'seat_id' => 'nullable|exists:seats,seat_id',
        ]);

        $filter = $request->query('filter', 'all');

        $isSeatLocked = ($isCpspUser && !$isAdminOrSuperAdmin && !$user->canAccess('view all petitions') && $currentSeat);
        $defaultSeatId = $isSeatLocked ? $currentSeat->seat_id : null;

        $transfersQuery = $this->buildInwardTransfersQuery($request, $user, $isSeatLocked, $defaultSeatId, $filters);

        if ($filter === 'transferred') {
            $transfersQuery->where('is_returned_to_inward', false);
        } elseif ($filter === 'returned') {
            $transfersQuery->where('is_returned_to_inward', true);
        }

        $transfers = $transfersQuery->latest('created_at')->get();

        $filename = 'Inward_Petitions_' . date('Ymd_His') . '.xls';
        $headers = [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        return response(view('inward.export_excel', compact('transfers', 'filter'))->render(), 200, $headers);
    }

    /**
     * Display table of transferred inward petitions.
     * Redirects to the inward tab in petitions.index.
     */
    public function inwardTransfers(Request $request): RedirectResponse
    {
        return redirect()->route('petitions.index', array_merge(['tab' => 'inward'], $request->query()));
    }

    /**
     * Pull back / return an Inward petition to Inward.
     */
    public function returnToInward(Request $request, $id = null): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccess('return petitions to inward') || $user->canAccess('access admin dashboard'), 403, 'Unauthorized to return petition to inward.');

        $id = $id ?? $request->input('petition_id');
        if (!$id) {
            return back()->with('error', 'Petition ID is required to return to Inward.');
        }

        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);

        // Section isolation
        if ($petition->isTSection()) {
            abort_unless($user->canAccessTSection(), 403, 'Unauthorized. T-Section clearance required.');
        } else {
            abort_unless($user->canAccessCpspSection() || $user->canAccess('access admin dashboard'), 403, 'Unauthorized. CPSP clearance required.');
        }

        $currentSeat = $user->currentSeatUser();

        // Cannot return if already finalized or already processed
        if ($petition->is_cpsp_processed) {
            return back()->with('error', 'Cannot return a petition that has already been processed.');
        }

        if (in_array($petition->status, [Petition::STATUS_CLOSED, Petition::STATUS_SENT_TO_GOVT, Petition::STATUS_SENT_TO_SPC, Petition::STATUS_INTERNAL_VIGILANCE])) {
            return back()->with('error', 'Cannot return a petition that has been finalized.');
        }

        $request->validate([
            'return_reason' => 'required|string|min:3|max:1000',
        ]);

        $petition->update([
            'is_returned_to_inward' => true,
            'return_reason' => $request->return_reason,
            'returned_by' => $user->user_id,
            'returned_at' => now(),
            'is_cpsp_processed' => false,
        ]);

        try {
            \App\Services\NotificationService::notifyPetitionReturned($petition, $request->return_reason, $user);
        } catch (\Throwable $e) {}

        return redirect()->route('petitions.index', ['tab' => 'inward'])->with('success', 'Petition returned to Inward successfully.');
    }

    /**
     * Reassign a returned inward petition to another seat.
     */
    public function reassignInward(Request $request, $id): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccess('reassign inward petitions') || $user->canAccess('access admin dashboard'), 403, 'Unauthorized to reassign inward petitions.');

        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);

        $eligibleSeatIds = Seat::eligibleForInward()->pluck('seat_id')->toArray();
        $request->validate([
            'seat_id' => ['required', 'exists:seats,seat_id', \Illuminate\Validation\Rule::in($eligibleSeatIds)],
        ]);

        $newSeat = Seat::findOrFail($request->seat_id);

        $petition->update([
            'seat_id' => $newSeat->seat_id,
            'is_returned_to_inward' => false,
            // Reset opened tracking so new seat user's open time is recorded
            'cpsp_opened_at' => null,
            'cpsp_opened_by_user_id' => null,
            'cpsp_opened_by_seat_id' => null,
            'is_cpsp_processed' => false,
        ]);

        try {
            \App\Services\NotificationService::notifyPetitionTransferred($petition, $newSeat->seat_id, $user);
        } catch (\Throwable $e) {}

        return back()->with('success', 'Petition reassigned successfully.');
    }

    /**
     * Permanently remove a returned inward petition and its associated files/records.
     */
    public function destroyInward(Request $request, $id): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccess('delete inward petitions') || $user->canAccess('access admin dashboard'), 403, 'Unauthorized to delete inward petitions.');

        $request->validate([
            'deletion_reason' => 'required|string|min:3|max:1000',
        ]);

        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::with([
            'uploads',
            'addresses',
            'forwardings',
            'decision',
            'compliance',
            'originalPetition',
            'duplicates',
        ])->findOrFail($realId);

        // Security validation: Only petitions returned from seats can be deleted
        if (!$petition->is_returned_to_inward) {
            return back()->with('error', 'Only petitions returned from seats can be deleted.');
        }

        if ($petition->is_cpsp_processed) {
            return back()->with('error', 'Cannot delete a petition that has already been processed by CPSP.');
        }

        if (in_array($petition->status, [
            Petition::STATUS_CLOSED,
            Petition::STATUS_SENT_TO_GOVT,
            Petition::STATUS_SENT_TO_SPC,
            Petition::STATUS_INTERNAL_VIGILANCE,
            Petition::STATUS_DUPLICATE,
        ])) {
            return back()->with('error', 'Cannot delete a finalized petition.');
        }

        if ($petition->forwardings->isNotEmpty() || $petition->decision !== null || $petition->compliance !== null) {
            return back()->with('error', 'Cannot delete a petition with existing forwarding, decision, or processing history.');
        }

        $activeDuplicates = $petition->duplicates;
        $hasOriginalLink = $petition->linked_petition_id !== null;
        $hasActiveDuplicates = $activeDuplicates->isNotEmpty();

        $canUnlinkForDelete = $user->canAccess('access admin dashboard')
            || $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin'])
            || $user->canAccess('link petitions')
            || $user->canLinkRelatedPetitions();

        if ($hasOriginalLink || $hasActiveDuplicates) {
            if (!$request->boolean('unlink_and_delete') || !$canUnlinkForDelete) {
                if ($hasOriginalLink) {
                    $originalReceipt = $petition->originalPetition?->receipt_no ?? ('ID ' . $petition->linked_petition_id);
                    return back()->with('error', "Cannot delete: this petition is linked to Receipt No: {$originalReceipt}. Please unlink it first.");
                }

                $dupCount = $activeDuplicates->count();
                $dupReceipts = $activeDuplicates->pluck('receipt_no')->filter()->take(5)->implode(', ');
                $suffix = $dupCount > 5 ? ', ...' : '';
                return back()->with('error', "Cannot delete: {$dupCount} linked duplicate(s) exist ({$dupReceipts}{$suffix}). Please unlink them first.");
            }
        }

        $receiptNo = $petition->receipt_no ?? ('ID ' . $petition->petition_id);
        $deletionReason = $request->input('deletion_reason');
        $currentSeatId = $user->currentSeatUser()?->seat_id;

        DB::transaction(function () use ($petition, $receiptNo, $deletionReason, $user, $currentSeatId, $hasOriginalLink) {
            $unlinkedRefs = [];

            if ($hasOriginalLink) {
                $unlinkedRefs[] = $petition->originalPetition?->receipt_no ?? ('ID ' . $petition->linked_petition_id);
                $petition->forceFill(['linked_petition_id' => null])->save();
            }

            foreach ($petition->duplicates()->withTrashed()->get() as $child) {
                if ($child->trashed()) {
                    $child->forceFill(['linked_petition_id' => null])->save();
                    continue;
                }

                $unlinkedRefs[] = $child->receipt_no ?? ('ID ' . $child->petition_id);
                $this->unlinkPetitionRecord($child, $user, $currentSeatId, $petition);
            }

            // 1. Audit log before deletion
            $complainant = $petition->addresses->firstWhere('person_type', 'Complainant')?->person_name;
            AuditLog::record(
                action: 'PERMANENT_DELETE',
                module: 'Inward',
                description: "Inward petition #{$receiptNo} permanently deleted. Reason: {$deletionReason}",
                properties: array_filter([
                    'petition_id' => $petition->petition_id,
                    'receipt_no' => $receiptNo,
                    'complainant' => $complainant,
                    'seat_id' => $petition->seat_id,
                    'return_reason' => $petition->return_reason,
                    'deletion_reason' => $deletionReason,
                    'unlinked_references' => $unlinkedRefs ?: null,
                    'deleted_by_user_id' => $user->user_id,
                    'deleted_by_name' => $user->name,
                ], fn($val) => $val !== null),
                user: $user
            );

            // 2. Delete physical storage files
            foreach ($petition->uploads as $upload) {
                if ($upload->file_path && Storage::disk('public')->exists($upload->file_path)) {
                    Storage::disk('public')->delete($upload->file_path);
                }
            }

            // 3. Force delete petition (cascades to addresses and uploads)
            $petition->forceDelete();
        });

        return back()->with('success', "Petition (Receipt No: {$receiptNo}) has been permanently deleted successfully.");
    }

    /**
     * Update an inward petition registration before it is processed by CPSP / T-Section.
     */
    public function updateInward(Request $request, string $id): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $user->canAccess('create inward petitions') || 
            $user->canAccess('view inward registration') || 
            $user->canAccess('access admin dashboard') ||
            $user->hasRole(['inward', 'Inward']),
            403, 
            'Unauthorized to edit inward petitions.'
        );

        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);

        // Security / Business rule: Cannot edit if already processed by CPSP or T-Section
        if ($petition->is_cpsp_processed) {
            return back()->with('error', 'Cannot edit a petition that has already been processed by CPSP / T-Section.');
        }

        // Security / Business rule: Cannot edit finalized or linked duplicate petition
        if (in_array($petition->status, [
            Petition::STATUS_CLOSED,
            Petition::STATUS_SENT_TO_GOVT,
            Petition::STATUS_SENT_TO_SPC,
            Petition::STATUS_INTERNAL_VIGILANCE,
            Petition::STATUS_DUPLICATE
        ]) || $petition->linked_petition_id) {
            return back()->with('error', 'Cannot edit a finalized or linked duplicate petition.');
        }

        $eligibleSeatIds = Seat::eligibleForInward()->pluck('seat_id')->toArray();

        $validated = $request->validate([
            'receipt_no' => [
                'required', 
                'string', 
                'max:255', 
                Rule::unique('petitions', 'receipt_no')->ignore($petition->petition_id, 'petition_id')
            ],
            'date_of_petition_received' => 'required|date|before_or_equal:today',
            'mode_of_petition_received' => 'required|string',
            'unit_id' => 'nullable|required_if:mode_of_petition_received,Unit,unit|exists:units,unit_id',
            'petition_number_at_unit' => 'nullable|string|max:30',
            'date_of_petition_received_at_unit' => 'nullable|required_if:mode_of_petition_received,Unit,unit|date|before_or_equal:today',
            'mode_others' => 'nullable|required_if:mode_of_petition_received,others,Others|string|max:255',
            'complainant_name' => 'required|string|max:255',
            'complainant_phone' => ['nullable', 'string', 'regex:/^\d{10}$/'],
            'seat_id' => ['required', 'exists:seats,seat_id', Rule::in($eligibleSeatIds)],
        ], [
            'complainant_phone.regex' => 'Complainant phone number must be a valid 10-digit mobile number.',
        ]);

        $hasComplainantPhoneInput = $request->exists('complainant_phone');

        DB::transaction(function () use ($petition, $validated, $user, $hasComplainantPhoneInput) {
            $currentSeat = $user->currentSeatUser();
            $isUnitMode = strtolower($validated['mode_of_petition_received']) === 'unit';
            $unitId = $isUnitMode ? ($validated['unit_id'] ?? null) : null;
            $rawUnitNo = trim((string) ($validated['petition_number_at_unit'] ?? ''));
            $petitionNumberAtUnit = ($isUnitMode && $rawUnitNo !== '') ? $rawUnitNo : null;
            $unitDate = $isUnitMode ? ($validated['date_of_petition_received_at_unit'] ?? null) : null;
            $modeOthers = (strtolower($validated['mode_of_petition_received']) === 'others') ? ($validated['mode_others'] ?? null) : null;

            $seatChanged = ((int)$petition->seat_id !== (int)$validated['seat_id']);

            $petition->update([
                'receipt_no' => trim($validated['receipt_no']),
                'date_of_petition_received' => $validated['date_of_petition_received'],
                'mode_of_petition_received' => $validated['mode_of_petition_received'],
                'unit_id' => $unitId,
                'petition_number_at_unit' => $petitionNumberAtUnit,
                'date_of_petition_received_at_unit' => $unitDate,
                'mode_of_petition_received_others' => $modeOthers,
                'seat_id' => $validated['seat_id'],
                'updated_by_user_id' => $user->user_id ?? $user->id,
                'updated_by_seat_id' => $currentSeat?->seat_id,
                'cpsp_opened_at' => $seatChanged ? null : $petition->cpsp_opened_at,
                'cpsp_opened_by_user_id' => $seatChanged ? null : $petition->cpsp_opened_by_user_id,
                'cpsp_opened_by_seat_id' => $seatChanged ? null : $petition->cpsp_opened_by_seat_id,
                'is_returned_to_inward' => false,
            ]);

            // Update Complainant Address record
            $complainant = Address::where('petition_id', $petition->petition_id)
                ->where('person_type', 'Complainant')
                ->first();

            $phoneVal = trim((string) ($validated['complainant_phone'] ?? ''));
            $normalizedPhone = $phoneVal !== '' ? $phoneVal : null;

            if ($complainant) {
                $updateData = [
                    'person_name' => trim($validated['complainant_name']),
                ];
                if ($hasComplainantPhoneInput) {
                    $updateData['phone'] = $normalizedPhone;
                }
                $complainant->update($updateData);
            } else {
                Address::create([
                    'petition_id' => $petition->petition_id,
                    'person_type' => 'Complainant',
                    'person_name' => trim($validated['complainant_name']),
                    'phone' => $hasComplainantPhoneInput ? $normalizedPhone : null,
                    'entity_type' => 'Person',
                ]);
            }

            if ($seatChanged) {
                try {
                    \App\Services\NotificationService::notifyPetitionTransferred($petition, $validated['seat_id'], $user);
                } catch (\Throwable $e) {}
            }
        });

        $redirect = redirect()->route('inward.enter_petition')
            ->with('success', "Inward Petition (Receipt No: {$validated['receipt_no']}) updated successfully.");

        if ($request->boolean('print_receipt')) {
            $redirect->with('receipt_petition_hashid', $petition->hashid)
                ->with('receipt_petition_no', $validated['receipt_no']);
        }

        return $redirect;
    }

    /**
     * Display printable receipt for an inward petition (A5 / Half-A4 format).
     */
    public function inwardReceipt(Request $request, string $id): View
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::with(['addresses.district', 'originalPetition.addresses.district'])->findOrFail($realId);

        $this->authorize('view', $petition);

        $user = Auth::user();
        $currentSeat = $user->currentSeatUser()?->seat;

        $isSuperOrAdmin = $user->hasRole(['developer', 'Developer', 'super admin', 'Super Admin', 'admin', 'Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['developer', 'Developer', 'super admin', 'Super Admin', 'admin', 'Admin']));

        $isInwardUser = $user->hasRole(['inward', 'Inward']) ||
            ($currentSeat && (
                $currentSeat->hasRole(['inward', 'Inward']) ||
                str_contains(strtolower($currentSeat->seat_name), 'inward')
            ));

        $canPrint = ($isSuperOrAdmin || $isInwardUser) && $user->canAccess('print inward receipt');

        if (!$canPrint) {
            abort(403, 'Unauthorized to print inward receipt.');
        }

        return view('inward.receipt', compact('petition'));
    }

    /**
     * Display Inward Statistics / Seat-wise Data Sheet page.
     */
    public function inwardStatistics(Request $request): View|StreamedResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $user = Auth::user();
        $currentSeatUser = $user->currentSeatUser();
        $currentSeat = $currentSeatUser?->seat;

        // Ensure permissions exist in database (self-healing fallback)
        try {
            $requiredPermissions = [
                'view own inward statistics',
                'view other inward statistics',
                'view all inward statistics',
                'filter petition origin in statistics',
            ];
            foreach ($requiredPermissions as $perm) {
                \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            }
        } catch (\Exception $e) { }

        $isPendencyRoute = $request->routeIs('admin.reports.pendency*');
        $canAccessPendency = $user->canAccess('view pendency details');

        if ($isPendencyRoute) {
            if (!$canAccessPendency) {
                abort(403, 'Unauthorized. Permission view pendency details required to view Pendency Details.');
            }
            $canViewAllStats = true;
            $canViewOtherStats = true;
            $canViewOwnStats = true;
        } else {
            // Role & Administrator clearance checks
            $isAdminOrDeveloper = $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']) ||
                ($currentSeat && $currentSeat->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']));

            $hasAdminDashboard = $user->canAccess('access admin dashboard');

            // Check granular PBAC permissions for Inward Statistics
            $canViewAllStats = $isAdminOrDeveloper
                || $hasAdminDashboard
                || $user->canAccess('view all inward statistics')
                || $user->canAccess('view_all_inward_statistics')
                || $user->canAccess('view all petitions');

            $canViewOtherStats = $canViewAllStats
                || $user->canAccess('view other inward statistics')
                || $user->canAccess('view_other_inward_statistics');

            $canViewOwnStats = $canViewOtherStats
                || $user->canAccess('view own inward statistics')
                || $user->canAccess('view inward statistics');

            if (!$canViewOwnStats) {
                abort(403, 'Unauthorized. You do not have permission to view inward statistics.');
            }
        }

        $isAdminOrDev = $user->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['super admin', 'Super Admin', 'developer', 'Developer', 'admin', 'Admin']));

        $canFilterOrigin = $isAdminOrDev
            || $user->canAccess('filter petition origin in statistics')
            || $user->canAccess('view all inward statistics')
            || $user->canAccess('view other inward statistics')
            || $user->canAccess('view master reports')
            || $user->canAccess('view seat diagnostics')
            || $isPendencyRoute;

        $defaultOrigin = $isPendencyRoute ? 'all' : 'inward';
        $origin = $canFilterOrigin ? $request->input('origin', $defaultOrigin) : 'inward';
        if (!in_array($origin, ['inward', 'direct', 'all'], true)) {
            $origin = $defaultOrigin;
        }

        $originLabel = match ($origin) {
            'direct' => 'Direct Entries (CPSP / T-Section)',
            'all' => 'All Origins (Inward & Direct)',
            default => 'Inward Registered',
        };

        $statsService = app(PetitionStatisticsService::class);
        $inwardSeatIds = Seat::getInwardSeatIds();

        // 1. Fetch eligible creators based on the selected origin and user access
        $creators = $statsService->getEligibleCreators($inwardSeatIds, $origin, $user);

        // 2. Resolve creator filter with strict backend security
        $canCreateInward = $user->canAccess('create inward petitions')
            || $user->hasRole(['inward', 'Inward'])
            || ($currentSeat && (
                $currentSeat->hasRole(['inward', 'Inward']) || 
                str_contains(strtolower($currentSeat->seat_name), 'inward')
            ));

        $defaultCreator = ($canCreateInward && !$canViewAllStats) ? 'my_petitions' : 'all';
        $requestedCreator = $request->input('creator_id', $defaultCreator);

        // Security boundary: Disallow 'my_petitions' if user cannot create inward petitions
        if (!$canCreateInward && $requestedCreator === 'my_petitions') {
            $requestedCreator = 'all';
        }

        // Security boundary: Restrict unauthorized creator scope access
        if (!$canViewAllStats && $requestedCreator === 'all') {
            $requestedCreator = $canCreateInward ? 'my_petitions' : ($creators->first()?->user_id ?? 'all');
        }

        if (!$canViewOtherStats && $requestedCreator !== 'my_petitions' && (int)$requestedCreator !== (int)$user->user_id) {
            $requestedCreator = $canCreateInward ? 'my_petitions' : 'all';
        }

        $isOwnCreator = $canCreateInward && ($requestedCreator === 'my_petitions'
            || (is_numeric($requestedCreator) && (int) $requestedCreator === (int) $user->user_id));
        $isEligibleCreator = is_numeric($requestedCreator)
            && $creators->contains(fn ($creator) => (int) $creator->user_id === (int) $requestedCreator);

        if ($requestedCreator !== 'all' && !$isOwnCreator && !$isEligibleCreator) {
            $requestedCreator = $canCreateInward ? 'my_petitions' : 'all';
        }

        $selectedCreator = $requestedCreator;
        $targetCreatorUser = null;
        $selectedCreatorLabel = 'All Creators';

        if ($canCreateInward && ($selectedCreator === 'my_petitions' || (int)$selectedCreator === (int)$user->user_id)) {
            $targetCreatorUser = $user;
            $selectedCreatorLabel = "My Petitions ({$user->name})";
        } elseif ($selectedCreator !== 'all' && is_numeric($selectedCreator)) {
            $targetCreatorUser = $creators->firstWhere('user_id', (int)$selectedCreator);
            $selectedCreatorLabel = $targetCreatorUser 
                ? ($targetCreatorUser->inward_display_name ?? $targetCreatorUser->name) 
                : "Creator #{$selectedCreator}";
        }

        // Date filters
        $this->validateDateRange($request, 'date_from', 'date_to');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $canCpsp = $user->canAccessCpspSection();
        $canViewTSection = $user->canAccessTSectionPending()
            || $user->canAccessTSectionDiagnostics()
            || $user->canAccessTSection();

        if ($isPendencyRoute) {
            if ($canCpsp && $canViewTSection) {
                $defaultSection = 'all';
            } elseif ($canViewTSection && !$canCpsp) {
                $defaultSection = 't_section';
            } else {
                $defaultSection = 'cpsp';
            }
        } else {
            $defaultSection = $canCpsp ? 'cpsp' : ($canViewTSection ? 't_section' : 'cpsp');
        }

        $section = $request->filled('section') ? $request->input('section') : $defaultSection;

        if (!$canViewTSection && $section === 't_section') {
            abort(403, 'Unauthorized. Special clearance required to view T-Section statistics.');
        }
        if (!$canCpsp && $section === 'cpsp') {
            abort(403, 'Unauthorized. CPSP section clearance required.');
        }
        if (!$canViewTSection && $section === 'all') {
            $section = 'cpsp';
        }
        if (!$canCpsp && $section === 'all') {
            $section = 't_section';
        }

        $seatsQuery = Seat::with(['activeAssignment.user'])
            ->operationalForSection($section, $canViewTSection);

        if ($section !== 't_section' && !($section === 'all' && $canViewTSection)) {
            $section = 'cpsp';
        }

        // Scoping for operational CPSP seat occupants without global stats viewing permissions:
        // If the user is currently occupying a CPSP operational seat, restrict the view
        // to their own assigned seat so they only view data they are authorized to access.
        $isCpspSeatOccupant = $currentSeat && (
            $currentSeat->hasRole(['cpsp', 'CPSP']) ||
            str_starts_with(strtoupper($currentSeat->seat_name), 'CPSP')
        );

        if ($isCpspSeatOccupant && !$canViewOtherStats && !$canViewAllStats) {
            $seatsQuery->where('seat_id', $currentSeat->seat_id);
        }

        $seats = Seat::sortCollection($seatsQuery->get());
        $includedSeatIds = $seats->pluck('seat_id')->toArray();

        $statsFilters = [
            'origin' => $origin,
            'creator_id' => $targetCreatorUser?->user_id,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ];

        $seatComputed = $statsService->getSeatStatistics($seats, $user, $statsFilters);
        $seatStats = $seatComputed['seatStats'];
        $summaryTotals = $seatComputed['summaryTotals'];

        $creatorComputed = $statsService->getCreatorStatistics(
            $creators,
            $user,
            array_merge($statsFilters, ['seat_ids' => $includedSeatIds]),
            $targetCreatorUser
        );
        $creatorStats = $creatorComputed['creatorStats'];
        $creatorSummaryTotals = $creatorComputed['creatorSummaryTotals'];

        // Handle Excel Export
        if ($request->input('export') === 'csv') {
            return $this->exportInwardStatisticsExcel(
                $user, 
                $isPendencyRoute, 
                $seatStats, 
                $summaryTotals, 
                $dateFrom, 
                $dateTo, 
                $section, 
                $targetCreatorUser, 
                $selectedCreatorLabel,
                $creatorStats,
                $creatorSummaryTotals,
                $request->input('tab', 'seats'),
                $origin,
                $originLabel
            );
        }

        return view('inward.statistics', compact(
            'seatStats', 
            'dateFrom', 
            'dateTo', 
            'summaryTotals',
            'section',
            'canCpsp',
            'canViewTSection',
            'defaultSection',
            'creators',
            'selectedCreator',
            'selectedCreatorLabel',
            'canViewAllStats',
            'canViewOtherStats',
            'canViewOwnStats',
            'canCreateInward',
            'canFilterOrigin',
            'origin',
            'defaultOrigin',
            'originLabel',
            'creatorStats',
            'creatorSummaryTotals'
        ));
    }

    /**
     * Export Inward Statistics as CSV directly.
     */
    public function inwardStatisticsExport(Request $request): StreamedResponse|View|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $user = Auth::user();
        $currentSeatUser = $user->currentSeatUser();
        $currentSeat = $currentSeatUser?->seat;

        $canAccessPendency = $user->canAccess('view pendency details') ||
            $user->hasRole(['developer', 'Developer', 'super admin', 'Super Admin']) ||
            ($currentSeat && $currentSeat->hasRole(['developer', 'Developer', 'super admin', 'Super Admin']));

        if ($request->routeIs('admin.reports.pendency*') && !$canAccessPendency) {
            abort(403, 'Unauthorized. Permission view pendency details required to export Pendency Details.');
        }

        if (!$user->canAccess('export statistics') && !$canAccessPendency) {
            abort(403, 'Unauthorized. Permission export_statistics or view pendency details required to export statistics.');
        }

        $request->merge(['export' => 'csv']);
        return $this->inwardStatistics($request);
    }

    /**
     * Store a newly created petition in storage.
     */
    public function store(StorePetitionRequest $request): RedirectResponse
    {
        if (!$request->boolean('is_inward_entry') && !$request->filled('seat_id')) {
            $this->authorize('create', Petition::class);
        }
        
        try {
            if ($request->filled('duplicate_link_number')) {
                abort_unless($request->user()->canAccess('link petitions'), 403, 'Unauthorized to link duplicate petitions.');

                $originalPetition = Petition::where('receipt_no', $request->input('duplicate_link_number'))->firstOrFail();
                $this->authorize('linkTarget', $originalPetition);

                if ($dupError = $this->rejectIfTargetIsDuplicate($originalPetition)) {
                    return back()->with('error', $dupError)->withInput();
                }

                $currentSeat = $request->user()?->currentSeatUser();
                $petition = new Petition();
                $petition->receipt_no = $request->receipt_no;
                $petition->date_of_petition_received = $request->date_of_petition_received;
                $petition->mode_of_petition_received = 'others';
                $petition->mode_of_petition_received_others = 'Duplicate Entry';
                $petition->nature_of_petition = 'others';
                $petition->description = 'Registered as a duplicate of Receipt No: ' . $originalPetition->receipt_no;
                $petition->linked_petition_id = $originalPetition->petition_id;
                $petition->user_id = $request->user()->user_id;
                $petition->seat_id = $currentSeat?->seat_id ?? $originalPetition->seat_id;
                $petition->created_by_seat_id = $currentSeat?->seat_id;
                $petition->status = Petition::STATUS_DUPLICATE;
                $petition->is_cpsp_processed = true;
                $petition->processed_at = now();
                $petition->processed_by_user_id = $request->user()->user_id;
                $petition->processed_by_seat_id = $currentSeat?->seat_id;
                $petition->save();

                // Clear creation draft on duplicate linking
                PetitionDraft::where('user_id', Auth::id())
                    ->where('type', 'create')
                    ->delete();

                $redirectUrl = $request->user()->can('view', $originalPetition)
                    ? route('petitions.show', $originalPetition->hashid)
                    : route('petitions.show', $petition->hashid);

                return redirect($redirectUrl)
                    ->with('success', 'Petition (' . $petition->receipt_no . ') successfully registered as a duplicate of ' . $originalPetition->receipt_no . '.');
            }

            $petition = $this->petitionService->store($request->validated(), $request->file('evidence_files') ?? []);
            
            // Clear creation draft on successful store
            PetitionDraft::where('user_id', Auth::id())
                ->where('type', 'create')
                ->delete();

            $user = Auth::user();
            $isInwardUser = $user && ($user->hasRole(['inward', 'Inward']) || str_contains(strtolower($user->currentSeatUser()?->seat?->seat_name ?? ''), 'inward'));
            if ($request->boolean('is_inward_entry') || ($request->filled('seat_id') && $isInwardUser)) {
                $shouldPrint = $request->has('print_receipt')
                    ? $request->boolean('print_receipt')
                    : (strtolower($request->input('mode_of_petition_received', '')) === 'direct');

                $redirect = redirect()->route('inward.enter_petition')
                    ->with('success', "Inward Petition (Receipt No: {$petition->receipt_no}) registered and transferred successfully.");

                if ($shouldPrint) {
                    $redirect->with('receipt_petition_hashid', $petition->hashid)
                        ->with('receipt_petition_no', $petition->receipt_no);
                }

                return $redirect;
            }

            return redirect()->route('petitions.index', ['tab' => 'all'])->with('success', 'Petition submitted successfully.');
        } catch (\Throwable $e) {
            return back()->with('error', SafeExceptionHandler::handle($e, 'Failed to save petition.'))->withInput();
        }
    }

    /**
     * Display a listing of petitions.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user->canAccess('view petitions') && !$user->canAccess('view own petitions') && !$user->canAccess('view all petitions')) {
            abort(403, 'Unauthorized access to petitions.');
        }

        $isInwardOnly = $user && ($user->hasRole(['inward', 'Inward']) || str_contains(strtolower($user->currentSeatUser()?->seat?->seat_name ?? ''), 'inward'));
        $defaultTab = $isInwardOnly ? 'inward' : 'all';
        $tab = $request->input('tab', $defaultTab);

        $petitions = $this->getPetitionsQuery($request)->paginate(10)->appends($request->query());

        if ($request->ajax()) {
            return view('user.partials.reports_table', compact('petitions', 'tab'))->render();
        }

        $unifiedCounts = $this->getUnifiedCounts();
        $decisionCounts = [];
        $govtRecCounts = [];
        if ($tab === 'decisions') {
            [$decisionCounts, $govtRecCounts] = $this->getDecisionCounts();
        }

        return view('user.petition_view', compact('petitions', 'tab', 'unifiedCounts', 'decisionCounts', 'govtRecCounts'));
    }

    /**
     * Display the reports view.
     */
    public function reports(Request $request)
    {
        abort_unless(Auth::user()->canAccess('view master reports'), 403, 'Unauthorized access to Master Reports.');

        $petitions = $this->getPetitionsQuery($request, isReports: true)->paginate(10)->appends($request->query());
        $tab = $request->input('tab', 'all');

        $seats = [];
        $users = [];
        $user = Auth::user();
        if ($user->canAccess('view all petitions')) {
            $canViewTSection = $user->canAccessTSectionInReports()
                || $user->hasRole(['Developer', 'developer', 'super admin', 'Super Admin', 'T Section', 't section', 'T-Section', 't-section']);

            $seatsQuery = Seat::where('is_active', true)
                ->where('seat_name', 'not like', 'SS %')
                ->where('seat_name', 'not like', '%SS CPSP%')
                ->where('seat_name', 'not like', '%Superintendent%')
                ->whereDoesntHave('roles', fn($r) => $r->whereIn('name', ['SS CPSP', 'ss cpsp', 'Superintendent', 'superintendent', 'Inward', 'inward']));

            if ($canViewTSection) {
                $seatsQuery->where(function ($q) {
                    $q->where(function ($cpspQ) {
                        $cpspQ->whereHas('roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp']))
                              ->orWhere('seat_name', 'like', 'CPSP%');
                    })
                    ->orWhere(function ($tQ) {
                        $tQ->whereHas('roles', fn($r) => $r->whereIn('name', ['T Section', 't section', 'T-Section', 't-section']))
                           ->orWhere('seat_name', 'like', '%T Section%')
                           ->orWhere('seat_name', 'like', '%T-Section%');
                    });
                });
            } else {
                $seatsQuery->where(function ($cpspQ) {
                    $cpspQ->whereHas('roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp']))
                          ->orWhere('seat_name', 'like', 'CPSP%');
                });
            }

            $seats = Seat::sortCollection($seatsQuery->get());

            $usersQuery = User::whereHas('seatUsers', function ($query) use ($canViewTSection) {
                $query->where('is_active', true)
                    ->whereHas('seat', function ($sq) use ($canViewTSection) {
                        $sq->where('is_active', true)
                           ->where('seat_name', 'not like', 'SS %')
                           ->where('seat_name', 'not like', '%SS CPSP%')
                           ->where('seat_name', 'not like', '%Superintendent%')
                           ->whereDoesntHave('roles', fn($r) => $r->whereIn('name', ['SS CPSP', 'ss cpsp', 'Superintendent', 'superintendent', 'Inward', 'inward']));

                        if ($canViewTSection) {
                            $sq->where(function ($sub) {
                                $sub->whereHas('roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp', 'T Section', 't section', 'T-Section', 't-section']))
                                    ->orWhere('seat_name', 'like', 'CPSP%')
                                    ->orWhere('seat_name', 'like', '%T Section%')
                                    ->orWhere('seat_name', 'like', '%T-Section%');
                            });
                        } else {
                            $sq->where(function ($sub) {
                                $sub->whereHas('roles', fn($r) => $r->whereIn('name', ['CPSP', 'cpsp']))
                                    ->orWhere('seat_name', 'like', 'CPSP%');
                            });
                        }
                    });
            })->orderBy('name');

            $users = $usersQuery->get();
        }

        $departments = DepartmentList::orderBy('department_name')->pluck('department_name', 'id')->toArray();
        $districts = District::orderBy('district_id')->get();

        if ($request->ajax()) {
            return view('user.partials.reports_table', compact('petitions', 'tab'))->render();
        }

        return view('user.reports', compact('petitions', 'tab', 'seats', 'users', 'departments', 'districts'));
    }

    /**
     * Export petitions to Excel.
     */
    public function export(Request $request): HttpResponse
    {
        $user = Auth::user();
        $canExport = $user->canAccess('export petitions') || ($user->isTSectionRole() && $user->canAccess(TSectionPermissionRegistry::EXPORT_PETITIONS));
        $canViewReports = $user->canAccess('view master reports') || ($user->isTSectionRole() && $user->canAccess(TSectionPermissionRegistry::EXPORT_PETITIONS));

        if (!$canViewReports || !$canExport) {
            abort(403, 'Unauthorized to export petitions.');
        }

        $tab = $request->input('tab', 'all');
        $query = $this->getPetitionsQuery($request, isReports: true, includeDuplicates: $request->boolean('include_duplicates'));

        $petitions = $query->get();

        $filename = "petitions_report_" . $tab . "_" . date('Y-m-d') . ".xls";
        
        // Prepare metadata for the export view
        $requestedColumns = $request->input('custom_columns');
        if ($requestedColumns && is_array($requestedColumns)) {
            $columns = $requestedColumns;
        } else {
            $columns = ['#', 'Receipt No', 'Received Date', 'Processed Date', 'Complainant Name & Address', 'Suspect Name & Address', 'Nature', 'Description', 'Mode', 'Proposed Action', 'Present Status', 'Final Recommendation', 'Recommendation Type'];
            if (Auth::user()->canAccess('view all petitions')) $columns[] = 'Seat';
            if ($tab === 'forwarded') $columns[] = 'Unit';
            if ($tab === 'vrs') { $columns[] = 'VR Ref No'; $columns[] = 'VR Date'; }
            if ($tab === 'decisions') $columns[] = 'Decision';
        }

        $minDate = $petitions->min('date_of_petition_received');
        $maxDate = $petitions->max('date_of_petition_received');
        $dateFrom = $request->filled('date_from') ? date('d/m/Y', strtotime($request->date_from)) : ($minDate ? date('d/m/Y', strtotime($minDate)) : '...');
        $dateTo = $request->filled('date_to') ? date('d/m/Y', strtotime($request->date_to)) : ($maxDate ? date('d/m/Y', strtotime($maxDate)) : date('d/m/Y'));
        $mainHeading = "DETAILS OF PETITIONS RECEIVED / PROCESSED FROM $dateFrom TO $dateTo";

        $content = view('exports.petitions_export', compact('petitions', 'tab', 'columns', 'mainHeading'))->render();

        return response($content)
            ->header('Content-Type', 'application/vnd.ms-excel')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->header('Cache-Control', 'max-age=0');
    }

    /**
     * Display the specified petition.
     */
    public function show($id): View
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::with([
            'addresses.district',
            'addresses.designation', 
            'addresses.department', 
            'uploads', 
            'originalPetition.addresses.district',
            'originalPetition.addresses.designation', 
            'originalPetition.addresses.department', 
            'originalPetition.unit',
            'duplicates.unit',
            'cpspOpenedByUser',
            'cpspOpenedBySeat',
            'processedByUser',
            'processedBySeat',
            'updatedByUser',
            'updatedBySeat',
            'unit',
            'concernedDistrict',
            'originalPetition.concernedDistrict',
        ])->findOrFail($realId);
        $this->authorize('view', $petition);

        // Audit: Track when CPSP user opens this petition for the first time
        $user = Auth::user();
        if ($user) {
            $petition->markAsOpenedByCpsp($user, $user->currentSeatUser());
        }

        return view('user.petition_show', compact('petition'));
    }

    /**
     * Show the form for editing the specified petition.
     */
    public function edit($id): View|RedirectResponse
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::with(['addresses', 'uploads', 'unit', 'concernedDistrict'])->findOrFail($realId);
        $this->authorize('update', $petition);

        // Audit: Track when CPSP user opens/edits this petition for the first time
        $user = Auth::user();
        if ($user) {
            $petition->markAsOpenedByCpsp($user, $user->currentSeatUser());
        }

        if (in_array($petition->status, [Petition::STATUS_CLOSED, Petition::STATUS_SENT_TO_GOVT, Petition::STATUS_SENT_TO_SPC]) ) {
            return redirect()->route('petitions.index')->with('error', 'Cannot edit a petition once a final decision has been taken.');
        }

        $draft = PetitionDraft::where('user_id', $user?->user_id)
            ->where('type', 'update')
            ->where('petition_id', $petition->petition_id)
            ->first();

        // Format addresses for Alpine.js
        $complainants = $this->formatAddressesForAlpine($petition, 'Complainant');
        $accused = $this->formatAddressesForAlpine($petition, 'Accused');

        $districts = District::orderBy('district_id')->get();
        $addressDistricts = $districts->reject->isStatewide();
        $designations = DesignationList::orderBy('designation_name')->get();
        $departments = DepartmentList::orderBy('department_name')->get();
        $units = Unit::orderBy('unit_name')->get();
        return view('user.petition_edit', compact('petition', 'complainants', 'accused', 'districts', 'addressDistricts', 'designations', 'departments', 'units', 'draft'));
    }

    /**
     * Update the specified petition in storage.
     */
    public function update(UpdatePetitionRequest $request, $id): RedirectResponse
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::with(['concernedDistrict', 'unit', 'addresses.department', 'addresses.designation', 'addresses.district'])->findOrFail($realId);
        $this->authorize('update', $petition);

        try {
            // Compute detailed audit diffs before updating
            $diffs = app(\App\Services\AuditDiffService::class)->computePetitionDiff(
                $petition,
                $request->validated(),
                $request->file('evidence_files') ?? [],
                $request->deleted_attachments ?? []
            );
            $request->attributes->set('_audit_diffs', $diffs);

            $this->petitionService->update(
                $petition, 
                $request->validated(), 
                $request->file('evidence_files') ?? [], 
                $request->deleted_attachments ?? []
            );

            // Clear update draft on successful update
            PetitionDraft::where('user_id', Auth::id())
                ->where('type', 'update')
                ->where('petition_id', $petition->petition_id)
                ->delete();

            return redirect()->route('petitions.index', ['tab' => 'all'])->with('success', 'Petition updated successfully.');
        } catch (\Throwable $e) {
            return back()->with('error', SafeExceptionHandler::handle($e, 'Failed to update petition.'))->withInput();
        }
    }

    /**
     * Remove the specified petition from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);

        $this->authorize('delete', $petition);

        if ($petition->isFromInward() ) {
            return redirect()->route('petitions.index', ['tab' => 'all'])->with('error', 'CPSP seats are not permitted to delete petitions received from Inward.');
        }

        if (in_array($petition->status, [Petition::STATUS_CLOSED, Petition::STATUS_SENT_TO_GOVT, Petition::STATUS_SENT_TO_SPC]) ) {
            return redirect()->route('petitions.index', ['tab' => 'all'])->with('error', 'Cannot delete a petition after a final decision has been issued.');
        }

        $petition->delete();
        return redirect()->route('petitions.index', ['tab' => 'all'])->with('success', 'Petition moved to trash successfully.');
    }

    /**
     * Link an existing petition to another as a duplicate.
     */
    public function linkDuplicate(Request $request, $id): RedirectResponse|JsonResponse
    {
        $request->validate([
            'original_receipt_no' => 'required|string|exists:petitions,receipt_no',
        ]);

        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);
        $this->authorize('update', $petition);

        if (!Auth::user()->canAccess('link petitions') && !Auth::user()->canLinkRelatedPetitions()) {
            abort(403, 'Unauthorized to link duplicate or related petitions.');
        }

        if ($petition->linked_petition_id) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This petition is already linked.'], 422);
            }
            return back()->with('error', 'This petition is already linked.');
        }

        $originalPetition = Petition::where('receipt_no', $request->original_receipt_no)->first();

        if (!$originalPetition) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Target petition not found. Please check the receipt number.'], 422);
            }
            return back()->with('error', 'Target petition not found. Please check the receipt number.');
        }

        $this->authorize('linkTarget', $originalPetition);

        if ($originalPetition->petition_id === $petition->petition_id) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Cannot link a petition to itself.'], 422);
            }
            return back()->with('error', 'Cannot link a petition to itself.');
        }

        // Reject linking directly to a petition that is already marked as a Duplicate
        if ($dupError = $this->rejectIfTargetIsDuplicate($originalPetition)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $dupError], 422);
            }
            return back()->with('error', $dupError);
        }

        // Check if this is a cross-section link (T-Section <-> CPSP)
        $isCrossSection = ($petition->isTSection() !== $originalPetition->isTSection());

        // Prevent multi-level duplicate chains (a petition with existing linked children cannot itself become a duplicate)
        if (!$isCrossSection && $petition->duplicates()->exists()) {
            $msg = 'Cannot mark this petition as a duplicate because other petitions are already linked to it. Please unlink them first.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($petition, $originalPetition, $isCrossSection) {
            $user = Auth::user();
            $currentSeat = $user?->currentSeatUser();
            $currentSeatId = $currentSeat?->seat_id;

            if ($isCrossSection) {
                // OPTION B: Cross-Section Linking between CPSP and T-Section
                // Link the reference WITHOUT marking as Duplicate, WITHOUT replicating files,
                // and WITHOUT altering independent workflow!
                $petition->update([
                    'linked_petition_id' => $originalPetition->petition_id,
                    'updated_by_user_id' => $user->user_id ?? $user->id,
                    'updated_by_seat_id' => $currentSeatId,
                ]);
            } else {
                // Intra-section standard duplicate
                $petition->update([
                    'linked_petition_id' => $originalPetition->petition_id,
                    'previous_status' => $petition->status,
                    'status' => Petition::STATUS_DUPLICATE,
                    'is_cpsp_processed' => true,
                    'processed_at' => now(),
                    'processed_by_user_id' => $user->user_id ?? $user->id,
                    'processed_by_seat_id' => $currentSeatId,
                    'updated_by_user_id' => $user->user_id ?? $user->id,
                    'updated_by_seat_id' => $currentSeatId,
                ]);

                foreach ($petition->uploads as $upload) {
                    $alreadyOnOriginal = Upload::where('petition_id', $originalPetition->petition_id)
                        ->where('file_path', $upload->file_path)
                        ->exists();
                    if (!$alreadyOnOriginal) {
                        $newUpload = $upload->replicate();
                        $newUpload->petition_id = $originalPetition->petition_id;
                        $newUpload->save();
                    }
                }
            }

            AuditLog::record(
                action: $isCrossSection ? 'LINK_CROSS_SECTION' : 'LINK_DUPLICATE',
                module: 'Petitions',
                description: ($isCrossSection
                    ? "Petition #{$petition->receipt_no} cross-linked to #{$originalPetition->receipt_no}"
                    : "Petition #{$petition->receipt_no} linked as duplicate of #{$originalPetition->receipt_no}"),
                properties: [
                    'petition_id' => $petition->petition_id,
                    'receipt_no' => $petition->receipt_no,
                    'original_petition_id' => $originalPetition->petition_id,
                    'original_receipt_no' => $originalPetition->receipt_no,
                    'is_cross_section' => $isCrossSection,
                    'actor_seat_id' => $currentSeatId,
                ],
                user: $user
            );

            if (!$isCrossSection && $originalPetition->seat_id && $originalPetition->seat_id !== $currentSeatId) {
                $actorSeatName = $currentSeat?->seat?->seat_name ?? 'Another Seat';
                $actorName = $user?->name ?? 'User';
                \App\Services\NotificationService::sendToSeat(
                    $originalPetition->seat_id,
                    'duplicate_linked',
                    'Duplicate Petition Linked',
                    "Petition {$petition->receipt_no} was linked as a duplicate of {$originalPetition->receipt_no} by {$actorName} ({$actorSeatName}).",
                    route('petitions.show', $originalPetition->hashid),
                    'link-2',
                    'teal',
                    [
                        'petition_id' => $petition->petition_id,
                        'original_petition_id' => $originalPetition->petition_id,
                    ]
                );
            }
        });

        $message = $isCrossSection
            ? 'Petition successfully linked as a related reference to ' . $originalPetition->receipt_no . '.'
            : 'Petition (' . $petition->receipt_no . ') successfully linked as a duplicate of ' . $originalPetition->receipt_no . '.';
        $redirectUrl = (!$isCrossSection && Auth::user()->can('view', $originalPetition))
            ? route('petitions.show', $originalPetition->hashid)
            : route('petitions.show', $petition->hashid);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)->with('success', $message);
    }

    /**
     * Reject attempts to link another petition directly to an existing Duplicate petition.
     */
    private function rejectIfTargetIsDuplicate(Petition $targetPetition): ?string
    {
        if (
            $targetPetition->status === Petition::STATUS_DUPLICATE
            || ($targetPetition->linked_petition_id && !$targetPetition->isCrossSectionLinked())
        ) {
            $rootReceipt = $targetPetition->originalPetition?->receipt_no;
            return $rootReceipt
                ? "Petition {$targetPetition->receipt_no} is already a duplicate of {$rootReceipt}. Please link directly to the main petition ({$rootReceipt})."
                : "Petition {$targetPetition->receipt_no} is already marked as a duplicate. Please link directly to a main petition.";
        }

        return null;
    }

    /**
     * Unlink a petition that was mistakenly marked as duplicate.
     */
    public function unlinkDuplicate(Request $request, $id): RedirectResponse
    {
        $realId = HashidService::decode($id) ?? $id;
        $petition = Petition::findOrFail($realId);
        $this->authorize('update', $petition);

        if (!Auth::user()->canAccess('link petitions') && !Auth::user()->canLinkRelatedPetitions()) {
            abort(403, 'Unauthorized to unlink duplicate or related petitions.');
        }

        if (!$petition->linked_petition_id) {
            return back()->with('error', 'This petition is not currently linked to any other petition.');
        }

        $originalPetition = $petition->originalPetition;
        $isCrossSection = $originalPetition && ($petition->isTSection() !== $originalPetition->isTSection());

        $user = Auth::user();
        $currentSeatId = $user?->currentSeatUser()?->seat_id;

        $this->unlinkPetitionRecord($petition, $user, $currentSeatId, $originalPetition);

        AuditLog::record(
            action: $isCrossSection ? 'UNLINK_CROSS_SECTION' : 'UNLINK_DUPLICATE',
            module: 'Petitions',
            description: "Petition #{$petition->receipt_no} unlinked from #" . ($originalPetition?->receipt_no ?? 'Original'),
            properties: [
                'petition_id' => $petition->petition_id,
                'receipt_no' => $petition->receipt_no,
                'original_petition_id' => $originalPetition?->petition_id,
                'original_receipt_no' => $originalPetition?->receipt_no,
                'is_cross_section' => $isCrossSection,
                'actor_seat_id' => $currentSeatId,
            ],
            user: $user
        );

        if ($isCrossSection) {
            return redirect()->route('petitions.show', $petition->hashid)->with('success', 'Cross-section petition reference unlinked successfully.');
        }

        if ($originalPetition && Auth::user()->can('view', $originalPetition)) {
            return redirect()->route('petitions.show', $originalPetition->hashid)->with('success', 'Petition has been unlinked successfully.');
        }

        return redirect()->route('petitions.show', $petition->hashid)->with('success', 'Petition has been unlinked successfully.');
    }

    /**
     * Search petitions for the autocomplete link duplicate feature (with Soundex and Fuzzy support)
     */
    public function searchDuplicates(Request $request)
    {
        $user = Auth::user();
        abort_unless(
            $user->canAccess('link petitions')
            || $user->canLinkRelatedPetitions()
            || $user->canAccess('view duplicate warnings')
            || $user->canAccess('create petitions')
            || $user->canAccess('update petitions')
            || $user->canAccess('access admin dashboard'),
            403,
            'Unauthorized to search petitions for linking.'
        );

        $query = $request->input('q', '');
        $excludeId = $request->input('exclude');

        $results = \App\Services\DuplicateDetectionService::searchDuplicates($query, $excludeId, $user);

        return response()->json($results);
    }

    /**
     * Download an attachment.
     */
    public function downloadAttachment($uploadId)
    {
        $realUploadId = HashidService::decode($uploadId) ?? $uploadId;
        $upload = Upload::findOrFail($realUploadId);
        
        if ($upload->petition_id) {
            $petition = Petition::findOrFail($upload->petition_id);
            $this->authorize('view', $petition);
        } elseif (!Auth::user()->canAccess('view all petitions') && $upload->uploaded_by !== Auth::id()) {
            abort(403);
        }

        if (!Storage::disk('public')->exists($upload->file_path)) {
            abort(404);
        }

        return response()->download(Storage::disk('public')->path($upload->file_path), $upload->original_filename);
    }

    /**
     * Check if a petition number exists and return assigned seat and user if duplicate.
     */
    public function checkPetitionNo(Request $request)
    {
        $request->validate(['receipt_no' => 'required|string|max:255']);
        $query = Petition::with([
            'seat.activeAssignment.user',
            'seat.activeAssignments.user',
            'processedBySeat',
            'processedByUser',
            'createdBySeat',
            'user',
        ])->where('receipt_no', trim($request->receipt_no));

        if ($request->filled('petition_id')) {
            $realPid = HashidService::decode($request->petition_id) ?? $request->petition_id;
            $query->where('petition_id', '!=', $realPid);
        }

        $existing = $query->first();

        if ($existing) {
            $info = $existing->getCurrentSeatAndUser();
            return response()->json([
                'exists' => true,
                'seat_name' => $info['seat_name'],
                'user_name' => $info['user_name'],
                'message' => Petition::formatDuplicateReceiptMessage($existing),
            ]);
        }

        return response()->json([
            'exists' => false,
            'seat_name' => null,
            'user_name' => null,
            'message' => null,
        ]);
    }

    /**
     * Check if a file number exists.
     */
    public function checkFileNo(Request $request)
    {
        $request->validate([
            'file_no' => 'required|string|max:255',
            'petition_id' => 'required'
        ]);
        $realPid = HashidService::decode($request->petition_id) ?? $request->petition_id;
        return response()->json(['exists' => Petition::where('file_no', $request->file_no)->where('petition_id', '!=', $realPid)->exists()]);
    }

    /**
     * Check for potential duplicate petitions based on names, phones, and PENs with Soundex & Fuzzy matching.
     */
    public function checkDuplicates(Request $request)
    {
        $complainants = $request->input('complainants', []);
        $accused = $request->input('accused', []);
        $description = $request->input('description');
        $nature = $request->input('nature_of_petition');
        $concernedDistrictId = $request->filled('concerned_district_id')
            ? (int) $request->input('concerned_district_id')
            : null;
        $excludeId = null;
        if ($request->filled('exclude_id')) {
            $rawExclude = $request->input('exclude_id');
            $decoded = HashidService::decode($rawExclude);
            $excludeId = $decoded !== null ? (int) $decoded : (is_numeric($rawExclude) ? (int) $rawExclude : null);
        }

        $duplicates = \App\Services\DuplicateDetectionService::checkDuplicates(
            $complainants,
            $accused,
            $description,
            $nature,
            Auth::user(),
            $concernedDistrictId,
            $excludeId
        );

        return response()->json($duplicates);
    }

    /**
     * Get counts for unified tabs
     */
    private function applyPetitionAccessScope(Builder $query, User $user): Builder
    {
        $canCpsp = $user->canAccessCpspSection();
        $canT = $user->canAccessTSection();
        $tSeatIds = Seat::getTSectionSeatIds();

        if ($canCpsp && !$canT) {
            $query->where(function ($q) use ($tSeatIds) {
                $q->whereNotIn('petitions.seat_id', $tSeatIds)
                  ->orWhereNull('petitions.seat_id');
            });
        } elseif (!$canCpsp && $canT) {
            if ($user->canViewCpspPetitionsReadOnly()) {
                // T-Section user with cross-section read-only clearance can view:
                // 1. T-Section petitions
                // 2. Registered/processed CPSP petitions (excluding unprocessed inward petitions assigned to CPSP seats)
                $query->where(function ($q) use ($tSeatIds) {
                    $q->whereIn('petitions.seat_id', $tSeatIds)
                      ->orWhere(function ($cpspQ) use ($tSeatIds) {
                          $cpspQ->where(function ($notTQ) use ($tSeatIds) {
                              $notTQ->whereNotIn('petitions.seat_id', $tSeatIds)
                                    ->orWhereNull('petitions.seat_id');
                          })->where(function ($cpspActiveQ) {
                              $cpspActiveQ->where('is_cpsp_processed', true)
                                          ->orWhere('is_returned_to_inward', true)
                                          ->orWhereNull('created_by_seat_id');
                          });
                      });
                });
            } else {
                $query->whereIn('petitions.seat_id', $tSeatIds);
            }
        } elseif (!$canCpsp && !$canT) {
            $query->where('petitions.user_id', $user->user_id ?? $user->id);
        } else {
            $query->excludeTSectionIfNotAuthorized($user);
        }

        if (!$user->canAccess('view all petitions') || session('is_impersonating_seat')) {
            $currentSeatUser = $user->currentSeatUser();
            $currentSeat = $currentSeatUser?->seat;

            $isInward = $user->hasRole(['inward', 'Inward']) || ($currentSeat && $currentSeat->isInward());

            if ($isInward) {
                $inwardSeatIds = Seat::getInwardSeatIds();
                $query->where(function (Builder $scopedQuery) use ($inwardSeatIds, $currentSeatUser, $user) {
                    $scopedQuery->whereIn('petitions.created_by_seat_id', $inwardSeatIds)
                                ->orWhere('petitions.user_id', $user->user_id ?? $user->id);
                    if ($currentSeatUser) {
                        $scopedQuery->orWhere('petitions.seat_id', $currentSeatUser->seat_id);
                    }
                });
            } elseif ($currentSeat) {
                if (!$canCpsp && $canT && $user->canViewCpspPetitionsReadOnly()) {
                    // For T-Section user with read-only CPSP clearance:
                    // Restrict to their assigned T-Seat for T-Section petitions, but allow CPSP read-only viewing
                    $query->where(function ($q) use ($currentSeat, $tSeatIds) {
                        $q->where('petitions.seat_id', $currentSeat->seat_id)
                          ->orWhere(function ($cpspQ) use ($tSeatIds) {
                              $cpspQ->where(function ($notTQ) use ($tSeatIds) {
                                  $notTQ->whereNotIn('petitions.seat_id', $tSeatIds)
                                        ->orWhereNull('petitions.seat_id');
                              })->where(function ($cpspActiveQ) {
                                  $cpspActiveQ->where('is_cpsp_processed', true)
                                             ->orWhere('is_returned_to_inward', true)
                                             ->orWhereNull('created_by_seat_id');
                              });
                          });
                    });
                } else {
                    $query->where('petitions.seat_id', $currentSeatUser->seat_id);
                }
            } else {
                $query->where('petitions.user_id', $user->user_id ?? $user->id);
            }
        }

        return $query;
    }

    private function getUnifiedCounts()
    {
        $user = Auth::user();
        $query = $this->applyPetitionAccessScope(Petition::query(), $user);

        $isTSectionOnly = $user && !$user->canAccessCpspSection() && $user->canAccessTSection() && !$user->canAccess('access admin dashboard');
        $tSeatIds = $isTSectionOnly ? Seat::getTSectionSeatIds() : null;

        return app(PetitionStatisticsService::class)->getUnifiedTabCounts($query, $tSeatIds);
    }

    /**
     * Get counts for decision subtabs
     */
    private function getDecisionCounts()
    {
        $user = Auth::user();
        $query = $this->applyPetitionAccessScope(Petition::query(), $user)
            ->activeForCounts()
            ->whereIn('petitions.status', Petition::FINAL_DECISION_STATUSES);

        $isTSectionOnly = $user && !$user->canAccessCpspSection() && $user->canAccessTSection() && !$user->canAccess('access admin dashboard');
        if ($isTSectionOnly) {
            $tSeatIds = Seat::getTSectionSeatIds();
            $query->whereIn('petitions.seat_id', $tSeatIds);
        }

        // Optimize: Join only the latest active (non-deleted) decision per petition to prevent duplicates
        $stats = app(PetitionStatisticsService::class)->joinLatestDecision($query)->selectRaw("
            COUNT(DISTINCT petitions.petition_id) as total_all,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'VC' THEN petitions.petition_id END) as count_vc,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'VE' THEN petitions.petition_id END) as count_ve,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'PE' THEN petitions.petition_id END) as count_pe,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'SC' THEN petitions.petition_id END) as count_sc,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision IN ('CV', 'CS') THEN petitions.petition_id END) as count_cv,
            COUNT(DISTINCT CASE WHEN (latest_decision.final_decision IN ('IV', 'Internal Vigilance', 'Internal_Vigilance') OR (latest_decision.final_decision IS NULL AND petitions.status = ?)) THEN petitions.petition_id END) as count_iv,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'ICell' THEN petitions.petition_id END) as count_icell,
            COUNT(DISTINCT CASE WHEN (latest_decision.final_decision = 'Closed' OR (latest_decision.final_decision IS NULL AND petitions.status IN (?, ?))) THEN petitions.petition_id END) as count_closed,
            COUNT(DISTINCT CASE WHEN (latest_decision.final_decision = 'Sent to Govt' OR (latest_decision.final_decision IS NULL AND petitions.status = ?)) THEN petitions.petition_id END) as count_sent_to_govt,
            COUNT(DISTINCT CASE WHEN (latest_decision.final_decision = 'Sent to SPC' OR (latest_decision.final_decision IS NULL AND petitions.status = ?)) THEN petitions.petition_id END) as count_sent_to_spc,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'Sent to Govt' AND latest_decision.govt_recommendation_type = '17 A Sanction' THEN petitions.petition_id END) as count_17a,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'Sent to Govt' AND latest_decision.govt_recommendation_type = 'Report with Recommendations' THEN petitions.petition_id END) as count_rep_with_rec,
            COUNT(DISTINCT CASE WHEN latest_decision.final_decision = 'Sent to Govt' AND latest_decision.govt_recommendation_type = 'No Recommendations' THEN petitions.petition_id END) as count_no_rec
        ", [
            Petition::STATUS_INTERNAL_VIGILANCE,
            Petition::STATUS_CLOSED,
            Petition::STATUS_CLOSED_BY_GOVT,
            Petition::STATUS_SENT_TO_GOVT,
            Petition::STATUS_SENT_TO_SPC,
        ])->first();

        $decisionCounts = [
            'All' => (int) ($stats->total_all ?? 0),
            'VC' => (int) ($stats->count_vc ?? 0),
            'VE' => (int) ($stats->count_ve ?? 0),
            'PE' => (int) ($stats->count_pe ?? 0),
            'SC' => (int) ($stats->count_sc ?? 0),
            'CV' => (int) ($stats->count_cv ?? 0),
            'Internal Vigilance' => (int) ($stats->count_iv ?? 0),
            'IV' => (int) ($stats->count_iv ?? 0),
            'ICell' => (int) ($stats->count_icell ?? 0),
            'Closed' => (int) ($stats->count_closed ?? 0),
            'Sent to Govt' => (int) ($stats->count_sent_to_govt ?? 0),
            'Sent to SPC' => (int) ($stats->count_sent_to_spc ?? 0),
        ];

        $govtRecCounts = [
            'All' => (int) ($stats->count_sent_to_govt ?? 0),
            '17 A Sanction' => (int) ($stats->count_17a ?? 0),
            'Report with Recommendations' => (int) ($stats->count_rep_with_rec ?? 0),
            'No Recommendations' => (int) ($stats->count_no_rec ?? 0),
        ];

        return [$decisionCounts, $govtRecCounts];
    }

    /**
     * Helper to build the filtered petitions query.
     */
    private function getPetitionsQuery(Request $request, bool $isReports = false, bool $includeDuplicates = false)
    {
        $this->validateDateRange($request, 'date_from', 'date_to');

        $user = Auth::user();
        $query = Petition::with(['addresses.district', 'addresses.department', 'addresses.designation', 'latestForwarding.toUnit', 'latestForwarding.processedBy', 'decision.processedBy', 'user.seatUsers.seat', 'seat.activeAssignment.user', 'unit', 'originalPetition.addresses.district', 'originalPetition.addresses.department', 'originalPetition.addresses.designation', 'returnedByUser', 'processedByUser', 'processedBySeat', 'updatedByUser', 'updatedBySeat', 'duplicates']);
        $this->applyPetitionAccessScope($query, $user);
        $isInwardOnly = $user && ($user->hasRole(['inward', 'Inward']) || str_contains(strtolower($user->currentSeatUser()?->seat?->seat_name ?? ''), 'inward'));
        $defaultTab = $isInwardOnly ? 'inward' : 'all';
        $tab = $request->input('tab', $defaultTab);

        $shouldIncludeDuplicates = $request->boolean('include_duplicates') || $includeDuplicates;
        $allowDuplicateRows = $shouldIncludeDuplicates
            || $request->filled('receipt_no')
            || $request->filled('petition_number_at_unit')
            || $request->filled('search');

        // Apply filters using unified scopes
        if ($isReports) {
            // Master Reports: only processed, non-returned petitions are viewed.
            $query->where('petitions.is_cpsp_processed', true)
                  ->where('petitions.is_returned_to_inward', false);
            if ($tab !== 'all' && $tab !== '') {
                if ($allowDuplicateRows && $tab === 'received') {
                    $query->whereIn('petitions.status', [Petition::STATUS_RECEIVED, Petition::STATUS_DUPLICATE]);
                } else {
                    $query->filterByTab($tab);
                }
            } elseif (!$allowDuplicateRows) {
                $query->where('petitions.status', '!=', Petition::STATUS_DUPLICATE);
            }
        } elseif ($allowDuplicateRows && $tab === 'received') {
            $query->whereIn('petitions.status', [Petition::STATUS_RECEIVED, Petition::STATUS_DUPLICATE])
                  ->where('petitions.is_cpsp_processed', true)
                  ->where('petitions.is_returned_to_inward', false);
        } elseif ($allowDuplicateRows && $tab === 'all') {
            $query->where('petitions.is_cpsp_processed', true)
                  ->where('petitions.is_returned_to_inward', false);
        } else {
            $query->filterByTab($tab);
        }

        if ($request->filled('origin') && in_array($request->input('origin'), ['inward', 'direct', 'all'], true)) {
            $query->applyOriginFilter($request->input('origin'));
        }

        $query->filterByStatus($request->status, $tab)
              ->filterByRecommendationType($request->recommendation_type, $request->status)
              ->search($request->search, $request->search_type)
              ->filterDates($request->date_from, $request->date_to, $request->status, $tab);

        // Additional field filters
        if ($request->filled('receipt_no')) {
            $query->where('receipt_no', 'like', '%' . $request->receipt_no . '%');
        }
        if ($request->filled('petition_number_at_unit')) {
            $query->where('petition_number_at_unit', 'like', '%' . trim((string) $request->petition_number_at_unit) . '%');
        }
        if ($request->filled('nature_of_petition')) {
            $query->where('nature_of_petition', 'like', '%' . $request->nature_of_petition . '%');
        }
        if ($request->filled('mode_of_petition')) {
            $query->whereRaw('LOWER(mode_of_petition_received) = ?', [strtolower($request->mode_of_petition)]);
        }
        if ($request->filled('seat_id')) {
            $query->where('seat_id', $request->seat_id);
        }
        if ($request->filled('creator_id')) {
            $cFilter = $request->creator_id;
            if ($cFilter === 'my_petitions') {
                $query->where('petitions.user_id', $user->user_id ?? $user->id);
            } elseif ($cFilter !== 'all' && is_numeric($cFilter)) {
                $query->where('petitions.user_id', (int)$cFilter);
            }
        }
        if ($request->filled('user_id')) {
            $selectedUserId = (int) $request->user_id;
            $query->where(function ($uq) use ($selectedUserId) {
                $uq->where('petitions.user_id', $selectedUserId)
                   ->orWhereHas('seat.seatUsers', fn($sq) => $sq->where('is_active', true)->where('user_id', $selectedUserId));
            });
        }
        if ($request->filled('department_id')) {
            $query->whereHas('addresses', fn($q) => $q->where('department_id', $request->department_id));
        }
        if ($request->filled('concerned_district_id')) {
            if ($request->concerned_district_id === 'unassigned' || $request->concerned_district_id === 'null') {
                $query->whereNull('petitions.concerned_district_id');
            } else {
                $query->where('petitions.concerned_district_id', $request->concerned_district_id);
            }
        }
        $isTSectionOnly = $user && !$user->canAccessCpspSection() && $user->canAccessTSection() && !$user->canAccess('access admin dashboard');
        $tSeatIds = Seat::getTSectionSeatIds();

        if ($isTSectionOnly && in_array($tab, ['forwarded', 'vrs', 'decisions', 'inward', 'received'])) {
            // T-Section operational workflow tabs must strictly show T-Section petitions only
            $query->whereIn('petitions.seat_id', $tSeatIds);
        } else {
            // Section filtering for 'all' tab, reports, or when explicitly requested.
            // For T-Section users, default section is strictly 't_section'.
            $defaultSection = $isTSectionOnly ? 't_section' : 'all';
            $section = $request->input('section', $defaultSection);

            if ($section === 't_section') {
                $query->whereIn('petitions.seat_id', $tSeatIds);
            } elseif ($section === 'cpsp') {
                $query->where(function ($q) use ($tSeatIds) {
                    $q->whereNotIn('petitions.seat_id', $tSeatIds)
                      ->orWhereNull('petitions.seat_id');
                });
            }
        }

        // Address-based filters
        if ($request->filled('complainant_name')) {
            $query->whereHas('addresses', fn($q) => $q->where('person_type', 'Complainant')->where('person_name', 'like', '%' . $request->complainant_name . '%'));
        }
        if ($request->filled('respondent_name')) {
            $query->whereHas('addresses', fn($q) => $q->where('person_type', 'Accused')->where('person_name', 'like', '%' . $request->respondent_name . '%'));
        }

        return $query->latest();
    }

    /**
     * Format addresses for Alpine.js editing.
     */
    private function formatAddressesForAlpine(Petition $petition, string $type): array
    {
        return $petition->uniqueOwnAddresses()->where('person_type', $type)->groupBy(function ($addr) {
            if (in_array($addr->person_name, ['Unknown', 'Unknown Suspect', 'Anonymous / Unknown'])) {
                return $addr->person_name . '_' . ($addr->department_id ?? '') . '_' . ($addr->designation_id ?? '') . '_' . ($addr->phone ?? '') . '_' . ($addr->pen_number ?? '') . '_' . ($addr->entity_type ?? '');
            }
            return $addr->person_name;
        })
            ->map(function ($addresses, $groupKey) use ($type) {
                $first = $addresses->first();
                $rawName = $first->person_name;
                $displayName = in_array($rawName, ['Unknown', 'Unknown Suspect', 'Anonymous / Unknown']) ? '' : (string) $rawName;
                $hasPermanent = $addresses->contains('address_type', 'Permanent');

                return [
                    'id' => rand(1000, 9999),
                    'name' => $displayName,
                    'phone' => (string) ($first->phone ?? ''),
                    'entity_type' => $first->entity_type ?? 'Person',
                    'designation_id' => (string) ($first->designation_id ?? ''),
                    'department_id' => (string) ($first->department_id ?? ''),
                    'pen_number' => (string) ($first->pen_number ?? ''),
                    'addresses' => $addresses->map(function ($addr) use ($type, $hasPermanent, $addresses) {
                        $addressType = (string) $addr->address_type;
                        // Default complainant address to Permanent if it's the sole address or has no address details
                        if ($type === 'Complainant' && $addressType === 'Temporary' && (!$hasPermanent || $addr->full_address === 'Not provided' || $addresses->count() === 1)) {
                            $addressType = 'Permanent';
                        }

                        return [
                            'address_type' => $addressType,
                            'address' => (string) ($addr->full_address === 'Not provided' ? '' : $addr->full_address),
                            'district_id' => (string) $addr->district_id,
                            'pincode' => (string) $addr->pincode,
                        ];
                    })->values()->all()
                ];
            })->values()->all();
    }

    /**
     * Build the query for inward petition transfers.
     */
    private function buildInwardTransfersQuery(
        Request $request, 
        User $user, 
        bool $isSeatLocked = false, 
        ?int $defaultSeatId = null, 
        array $filters = []
    ): Builder {
        $transfersQuery = Petition::with([
            'seat.activeAssignment.user', 'user', 'addresses', 
            'originalPetition.addresses', 'cpspOpenedByUser', 'cpspOpenedBySeat', 
            'returnedByUser', 'processedByUser', 'processedBySeat', 'originalPetition', 'duplicates'
        ])->accessibleInwardPetitions($user, $request->input('scope'));

        if ($request->filled('creator_id')) {
            $cFilter = $request->creator_id;
            if ($cFilter === 'my_petitions') {
                $transfersQuery->where('petitions.user_id', $user->user_id);
            } elseif ($cFilter !== 'all' && is_numeric($cFilter)) {
                $transfersQuery->where('petitions.user_id', (int)$cFilter);
            }
        }

        if ($isSeatLocked && $defaultSeatId) {
            $transfersQuery->where('seat_id', $defaultSeatId);
        } elseif ($request->filled('seat_id')) {
            $transfersQuery->where('seat_id', $request->seat_id);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $transfersQuery->where(function ($q) use ($search) {
                $q->where('receipt_no', 'like', "%{$search}%")
                  ->orWhere('file_no', 'like', "%{$search}%")
                  ->orWhere('petition_number_at_unit', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('seat', function ($sq) use ($search) {
                      $sq->where('seat_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('addresses', function ($aq) use ($search) {
                      $aq->where('person_name', 'like', "%{$search}%")
                         ->orWhere('full_address', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('pen_number', 'like', "%{$search}%");
                  });
            });
        }

        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $transfersQuery->applyDateRange($filters['date_from'] ?? null, $filters['date_to'] ?? null);
        }

        return $transfersQuery;
    }

    /**
     * Download Inward Statistics Excel export.
     */
    private function exportInwardStatisticsExcel(
        User $user,
        bool $isPendencyRoute,
        array $seatStats,
        array $summaryTotals,
        ?string $dateFrom,
        ?string $dateTo,
        string $section,
        ?User $targetCreatorUser,
        string $selectedCreatorLabel,
        array $creatorStats = [],
        array $creatorSummaryTotals = [],
        string $tab = 'seats',
        string $origin = 'inward',
        string $originLabel = 'Inward Registered'
    ): \Symfony\Component\HttpFoundation\BinaryFileResponse {
        $canExportThis = $isPendencyRoute
            ? ($user->canAccess('view pendency details') || $user->canAccess('export statistics'))
            : $user->canAccess('export statistics');
        if (!$canExportThis) {
            abort(403, 'Unauthorized. Permission required to export statistics.');
        }
        $periodSuffix = '';
        if ($dateFrom && $dateTo) {
            $periodSuffix = "_{$dateFrom}_to_{$dateTo}";
        } elseif ($dateFrom) {
            $periodSuffix = "_from_{$dateFrom}";
        } elseif ($dateTo) {
            $periodSuffix = "_to_{$dateTo}";
        }
        $sectionSuffix = match ($section) {
            'cpsp' => '_cpsp',
            't_section' => '_t_section',
            default => '',
        };
        $originSuffix = match ($origin) {
            'direct' => '_direct',
            'all' => '_all_origins',
            default => '_inward',
        };
        $creatorSuffix = $targetCreatorUser ? "_creator_{$targetCreatorUser->user_id}" : "_all_creators";
        
        $canViewProcessed = $user->canAccess('view processed statistics');

        if ($tab === 'creators') {
            $filename = "petition_creator_statistics{$originSuffix}{$sectionSuffix}{$creatorSuffix}{$periodSuffix}_" . now()->format('Ymd_His') . ".xlsx";
            return Excel::download(new InwardCreatorStatisticsExport(
                $creatorStats,
                $creatorSummaryTotals,
                $dateFrom,
                $dateTo,
                $canViewProcessed,
                $section,
                $selectedCreatorLabel,
                $origin,
                $originLabel
            ), $filename);
        }

        $filename = ($isPendencyRoute ? 'pendency_details' : 'inward_seat_statistics') . "{$originSuffix}{$sectionSuffix}{$creatorSuffix}{$periodSuffix}_" . now()->format('Ymd_His') . ".xlsx";

        return Excel::download(new InwardStatisticsExport(
            $seatStats, 
            $summaryTotals, 
            $dateFrom, 
            $dateTo, 
            $canViewProcessed, 
            $section,
            $selectedCreatorLabel,
            $origin,
            $originLabel,
            $isPendencyRoute
        ), $filename);
    }

    /**
     * Get eligible seats for inward entry.
     *
     * @param User $user
     * @param Seat|null $currentSeat
     * @param bool $isSeatLocked
     * @return \Illuminate\Support\Collection<int, Seat>
     */
    private function getInwardEligibleSeats(User $user, ?Seat $currentSeat, bool $isSeatLocked): \Illuminate\Support\Collection
    {
        if ($isSeatLocked && $currentSeat) {
            return collect([$currentSeat]);
        }

        $canCpsp = $user->canAccessCpspSection();
        $canT = $user->canAccessTSection();
        $tSeatIds = Seat::getTSectionSeatIds();

        $seatsQuery = Seat::eligibleForInward()->with(['activeAssignment.user']);
        if ($canCpsp && !$canT) {
            $seatsQuery->whereNotIn('seat_id', $tSeatIds);
        } elseif (!$canCpsp && $canT) {
            $seatsQuery->whereIn('seat_id', $tSeatIds);
        } elseif (!$canCpsp && !$canT) {
            $seatsQuery->whereRaw('1 = 0');
        }

        return $seatsQuery->get()->sortBy('seat_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Calculate transfer counts for inward petitions.
     *
     * @param Builder $transfersQuery
     * @return array{all: int, transferred: int, returned: int}
     */
    private function calculateTransferCounts(Builder $transfersQuery): array
    {
        $countsQuery = clone $transfersQuery;
        return [
            'all' => $countsQuery->count(),
            'transferred' => (clone $countsQuery)->where('is_returned_to_inward', false)->count(),
            'returned' => (clone $countsQuery)->where('is_returned_to_inward', true)->count(),
        ];
    }

    /**
     * Detach a linked petition from its original petition and restore its prior workflow state
     * unless it is a cross-section link.
     */
    private function unlinkPetitionRecord(
        Petition $petition,
        User $user,
        ?int $currentSeatId = null,
        ?Petition $originalPetition = null
    ): void {
        $original = $originalPetition ?? $petition->originalPetition;
        $isCrossSection = $original && ($petition->isTSection() !== $original->isTSection());
        $actorId = $user->user_id ?? $user->id;

        if ($isCrossSection) {
            $petition->update([
                'linked_petition_id' => null,
                'updated_by_user_id' => $actorId,
                'updated_by_seat_id' => $currentSeatId,
            ]);
            return;
        }

        $wasProcessedBeforeLinking = $petition->previous_status && $petition->previous_status !== Petition::STATUS_RECEIVED;

        $petition->update([
            'linked_petition_id' => null,
            'status' => $petition->previous_status ?: Petition::STATUS_RECEIVED,
            'previous_status' => null,
            'is_cpsp_processed' => (bool) $wasProcessedBeforeLinking,
            'processed_at' => $wasProcessedBeforeLinking ? $petition->processed_at : null,
            'processed_by_user_id' => $wasProcessedBeforeLinking ? $petition->processed_by_user_id : null,
            'processed_by_seat_id' => $wasProcessedBeforeLinking ? $petition->processed_by_seat_id : null,
            'updated_by_user_id' => $actorId,
            'updated_by_seat_id' => $currentSeatId,
        ]);
    }
}
