<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Decision;
use App\Models\Department;
use App\Models\Petition;
use App\Models\Seat;
use App\Models\SeatUser;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnifiedCountConsistencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $inwardUser;
    protected User $cpspUser1;
    protected User $cpspUser2;
    protected User $tSectionUser;
    protected Seat $inwardSeat;
    protected Seat $cpspSeat1;
    protected Seat $cpspSeat2;
    protected Seat $tSectionSeat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $perms = [
            'access admin dashboard',
            'view seat diagnostics',
            'view pendency details',
            'view inward statistics',
            'view all inward statistics',
            'view processed statistics',
            'filter petition origin in statistics',
            'export statistics',
            'view master reports',
            'export petitions',
            'view petitions',
            'view all petitions',
            'access cpsp section',
            'access t-section',
            'view t-section diagnostics',
            'view t-section pending details',
            'view t-section in reports',
            'view department-wise report',
            'view district analysis report',
            'view compliances',
            'view seat distribution chart',
            'view petition status chart',
        ];
        foreach ($perms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $superAdminRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superAdminRole->givePermissionTo($perms);

        $inwardRole = Role::firstOrCreate(['name' => 'Inward', 'guard_name' => 'web']);
        $cpspRole = Role::firstOrCreate(['name' => 'CPSP', 'guard_name' => 'web']);
        $tRole = Role::firstOrCreate(['name' => 'T Section', 'guard_name' => 'web']);

        $this->inwardSeat = Seat::factory()->create(['seat_name' => 'INWARD 1', 'is_active' => true]);
        $this->inwardSeat->assignRole($inwardRole);

        $this->cpspSeat1 = Seat::factory()->create(['seat_name' => 'CPSP 1', 'is_active' => true]);
        $this->cpspSeat1->assignRole($cpspRole);

        $this->cpspSeat2 = Seat::factory()->create(['seat_name' => 'CPSP 5 B', 'is_active' => true]);
        $this->cpspSeat2->assignRole($cpspRole);

        $this->tSectionSeat = Seat::factory()->create(['seat_name' => 'T2', 'is_active' => true]);
        $this->tSectionSeat->assignRole($tRole);

        $this->superAdmin = User::factory()->create(['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superAdminRole);

        $this->inwardUser = User::factory()->create(['name' => 'Inward Clerk']);
        $this->inwardUser->assignRole($inwardRole);
        SeatUser::factory()->create(['user_id' => $this->inwardUser->user_id, 'seat_id' => $this->inwardSeat->seat_id, 'is_active' => true]);

        $this->cpspUser1 = User::factory()->create(['name' => 'CPSP Officer 1']);
        $this->cpspUser1->assignRole($cpspRole);
        SeatUser::factory()->create(['user_id' => $this->cpspUser1->user_id, 'seat_id' => $this->cpspSeat1->seat_id, 'is_active' => true]);

        $this->cpspUser2 = User::factory()->create(['name' => 'CPSP Officer 5B']);
        $this->cpspUser2->assignRole($cpspRole);
        SeatUser::factory()->create(['user_id' => $this->cpspUser2->user_id, 'seat_id' => $this->cpspSeat2->seat_id, 'is_active' => true]);

        $this->tSectionUser = User::factory()->create(['name' => 'T2 Officer']);
        $this->tSectionUser->assignRole($tRole);
        SeatUser::factory()->create(['user_id' => $this->tSectionUser->user_id, 'seat_id' => $this->tSectionSeat->seat_id, 'is_active' => true]);
    }

    public function test_diagnostics_and_pendency_details_match_exactly_across_all_seats_and_origins(): void
    {
        // 1. CPSP 1: 1 Inward Pending, 1 Inward Forwarded, 1 Direct Closed (IV)
        Petition::factory()->create([
            'receipt_no' => 'CPSP1-INW-PEND',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'date_of_petition_received' => '2026-11-10',
        ]);

        Petition::factory()->create([
            'receipt_no' => 'CPSP1-INW-FWD',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_FORWARDED,
            'is_cpsp_processed' => true,
            'processed_at' => '2026-11-11 10:00:00',
            'date_of_petition_received' => '2026-11-10',
        ]);

        $ivPetition = Petition::factory()->create([
            'receipt_no' => 'CPSP1-DIR-IV',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_CLOSED,
            'is_cpsp_processed' => true,
            'processed_at' => '2026-11-12 10:00:00',
            'date_of_petition_received' => '2026-11-12',
        ]);
        // Soft-deleted old decision + active IV decision (tests no duplication & IV alias handling)
        $oldDecision = Decision::factory()->create([
            'petition_id' => $ivPetition->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'PE',
            'decision_date' => '2026-11-12',
        ]);
        $oldDecision->delete();
        Decision::factory()->create([
            'petition_id' => $ivPetition->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'IV',
            'decision_date' => '2026-11-12',
        ]);

        // 2. CPSP 5 B: 1 Inward Pending, 1 Inward Duplicate, 1 Inward Returned-to-inward, 1 Direct VR_Received
        $cpsp5bOrig = Petition::factory()->create([
            'receipt_no' => 'CPSP5B-INW-PEND',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat2->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'date_of_petition_received' => '2026-11-15',
        ]);

        Petition::factory()->create([
            'receipt_no' => 'CPSP5B-INW-DUP',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat2->seat_id,
            'linked_petition_id' => $cpsp5bOrig->petition_id,
            'status' => Petition::STATUS_DUPLICATE,
            'is_cpsp_processed' => true,
            'processed_at' => '2026-11-16 10:00:00',
            'date_of_petition_received' => '2026-11-15',
        ]);

        Petition::factory()->create([
            'receipt_no' => 'CPSP5B-INW-RET',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat2->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'is_returned_to_inward' => true,
            'date_of_petition_received' => '2026-11-15',
        ]);

        Petition::factory()->create([
            'receipt_no' => 'CPSP5B-DIR-VR',
            'user_id' => $this->cpspUser2->user_id,
            'created_by_seat_id' => $this->cpspSeat2->seat_id,
            'seat_id' => $this->cpspSeat2->seat_id,
            'status' => Petition::STATUS_VR_RECEIVED,
            'is_cpsp_processed' => true,
            'processed_at' => '2026-11-17 10:00:00',
            'date_of_petition_received' => '2026-11-17',
        ]);

        // 3. T2: Cross-section linked petition (linked to CPSP IV petition, but status = Received & active!)
        Petition::factory()->create([
            'receipt_no' => 'T2-INW-XSEC-PROC',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->tSectionSeat->seat_id,
            'linked_petition_id' => $ivPetition->petition_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => true,
            'processed_at' => '2026-11-18 10:00:00',
            'date_of_petition_received' => '2026-11-18',
        ]);

        // Test A: Diagnostics (always All Origins) matches Pendency Details default (All Origins) 100%
        $diagResp = $this->actingAs($this->superAdmin)->get(route('admin.seats.statistics', [
            'section' => 'all',
        ]));
        $diagResp->assertOk();

        $pendAllResp = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency'));
        $pendAllResp->assertOk();
        $pendAllResp->assertViewHas('origin', 'all');
        $pendAllResp->assertViewHas('section', 'all');

        $diagSeats = $diagResp->viewData('seats')->keyBy('seat_id');
        $diagTotals = $diagResp->viewData('summaryTotals');
        $pendSeats = collect($pendAllResp->viewData('seatStats'))->keyBy('seat_id');
        $pendTotals = $pendAllResp->viewData('summaryTotals');

        $this->assertSame($diagTotals['total'], $pendTotals['total'], 'Grand total mismatch');
        $this->assertSame($diagTotals['pending'], $pendTotals['pending'], 'Grand pending mismatch');
        $this->assertSame($diagTotals['processed'], $pendTotals['processed'], 'Grand processed mismatch');
        $this->assertSame($diagTotals['duplicates'], $pendTotals['duplicates'], 'Grand duplicates mismatch');
        $this->assertSame($diagTotals['total'], $diagTotals['pending'] + $diagTotals['processed']);

        foreach ($diagSeats as $seatId => $dSeat) {
            $pSeat = $pendSeats->get($seatId);
            $this->assertNotNull($pSeat, "Missing seat {$seatId} in Pendency Details");
            $this->assertSame((int) $dSeat->petitions_all_count, (int) $pSeat['total'], "Seat {$dSeat->seat_name} total mismatch");
            $this->assertSame((int) $dSeat->inward_pending_count, (int) $pSeat['pending'], "Seat {$dSeat->seat_name} pending mismatch");
            $this->assertSame((int) $dSeat->petitions_processed_count, (int) $pSeat['processed'], "Seat {$dSeat->seat_name} processed mismatch");
            $this->assertSame((int) $dSeat->duplicates_count, (int) $pSeat['duplicates'], "Seat {$dSeat->seat_name} duplicates mismatch");
        }

        // Verify Pendency Details origin splits add up exactly to All Origins
        $pendInward = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency', [
            'section' => 'all',
            'origin' => 'inward',
        ]));
        $pendDirect = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency', [
            'section' => 'all',
            'origin' => 'direct',
        ]));
        $inwTotals = $pendInward->viewData('summaryTotals');
        $dirTotals = $pendDirect->viewData('summaryTotals');
        $this->assertSame($pendTotals['total'], $inwTotals['total'] + $dirTotals['total']);
        $this->assertSame($pendTotals['pending'], $inwTotals['pending'] + $dirTotals['pending']);
        $this->assertSame($pendTotals['processed'], $inwTotals['processed'] + $dirTotals['processed']);
        $this->assertSame($pendTotals['duplicates'], $inwTotals['duplicates'] + $dirTotals['duplicates']);

        // Verify exact numbers on Diagnostics (All Origins default):
        $allDiag = $this->actingAs($this->superAdmin)->get(route('admin.seats.statistics', ['section' => 'all']));
        $allTotals = $allDiag->viewData('summaryTotals');
        $allSeats = $allDiag->viewData('seats')->keyBy('seat_id');

        // CPSP 1: 3 active (1 pending, 2 processed: 1 forwarded + 1 IV decision), 0 dup
        $this->assertSame(3, (int) $allSeats[$this->cpspSeat1->seat_id]->petitions_all_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat1->seat_id]->inward_pending_count);
        $this->assertSame(2, (int) $allSeats[$this->cpspSeat1->seat_id]->petitions_processed_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat1->seat_id]->forwardings_out_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat1->seat_id]->decisions_made_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat1->seat_id]->decisions_internal_vigilance_count);

        // CPSP 5 B: 2 active (1 pending + 1 VR direct), 1 duplicate, returned excluded
        $this->assertSame(2, (int) $allSeats[$this->cpspSeat2->seat_id]->petitions_all_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat2->seat_id]->inward_pending_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat2->seat_id]->petitions_processed_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat2->seat_id]->duplicates_count);
        $this->assertSame(1, (int) $allSeats[$this->cpspSeat2->seat_id]->vr_received_count);

        // T2: Cross-section linked active petition MUST NOT be omitted!
        $this->assertSame(1, (int) $allSeats[$this->tSectionSeat->seat_id]->petitions_all_count);
        $this->assertSame(0, (int) $allSeats[$this->tSectionSeat->seat_id]->inward_pending_count);
        $this->assertSame(1, (int) $allSeats[$this->tSectionSeat->seat_id]->petitions_processed_count);

        // Overall Grand Totals (origin=all): 6 active (2 pending, 4 processed), 1 duplicate, 1 forwarded, 1 vr, 1 decision
        $this->assertSame(6, $allTotals['total']);
        $this->assertSame(2, $allTotals['pending']);
        $this->assertSame(4, $allTotals['processed']);
        $this->assertSame(1, $allTotals['duplicates']);
        $this->assertSame(1, $allTotals['forwarded']);
        $this->assertSame(1, $allTotals['vrs']);
        $this->assertSame(1, $allTotals['decisions']);

        // Dashboard metrics & Unified Tabs MUST match Grand Totals!
        $dashResp = $this->actingAs($this->superAdmin)->get(route('dashboard'));
        $dashResp->assertOk();
        $indexResp = $this->actingAs($this->superAdmin)->get(route('petitions.index', ['tab' => 'all']));
        $indexResp->assertOk();
        $unified = $indexResp->viewData('unifiedCounts');
        $this->assertSame(2, $unified['inward']);
        $this->assertSame(4, $unified['all']);
        $this->assertSame(1, $unified['received']); // T2-INW-XSEC-PROC
        $this->assertSame(1, $unified['forwarded']);
        $this->assertSame(1, $unified['vrs']);
        $this->assertSame(1, $unified['decisions']);

        // Diagnostics page displays Under Process, summary banner, compact formula bar, and drill-down URLs
        $allDiag->assertSee('Under', false);
        $allDiag->assertSee('All Sections (CPSP &amp; T-Section)', false);
        $allDiag->assertSee('Period: All Time', false);
        $allDiag->assertSee('Count Formula:', false);
        $allDiag->assertSee('Excluded from Active Total', false);
        $allDiag->assertSee('Total Incl. Duplicates:', false);
        $allDiag->assertSee('Linked /<br>Duplicate', false);
        $allDiag->assertSee('Accepted /<br>Processed', false);
        $this->assertSame(1, (int) $allSeats[$this->tSectionSeat->seat_id]->petitions_received_count);

        // Drill-down routes for Total (all_active), Under Process (received), and Duplicate Petitions work accurately
        $drillAllActive = $this->actingAs($this->superAdmin)->get(route('petitions.index', ['tab' => 'all_active']));
        $drillAllActive->assertOk();
        $this->assertSame(6, $drillAllActive->viewData('petitions')->total());

        $drillUnderProcess = $this->actingAs($this->superAdmin)->get(route('petitions.index', [
            'tab' => 'received',
            'seat_id' => $this->tSectionSeat->seat_id,
        ]));
        $drillUnderProcess->assertOk();
        $this->assertSame(1, $drillUnderProcess->viewData('petitions')->total());

        $drillDuplicates = $this->actingAs($this->superAdmin)->get(route('petitions.index', ['tab' => 'duplicates']));
        $drillDuplicates->assertOk();
        $this->assertSame(1, $drillDuplicates->viewData('petitions')->total());

        // Excel Exports MUST succeed and reflect the exact same numbers & Under Process column
        $diagExport = $this->actingAs($this->superAdmin)->get(route('admin.seats.statistics.export', [
            'section' => 'all',
        ]));
        $diagExport->assertOk();
        $this->assertStringContainsString('CPSP 5 B', $diagExport->getContent());
        $this->assertStringContainsString('Under Process', $diagExport->getContent());

        $pendExport = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency.export', [
            'section' => 'all',
            'origin' => 'all',
        ]));
        $pendExport->assertOk();

        $creatorExport = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency.export', [
            'section' => 'all',
            'origin' => 'all',
            'tab' => 'creators',
        ]));
        $creatorExport->assertOk();
    }

    public function test_date_range_filter_does_not_leak_cross_field_petitions_across_reports(): void
    {
        // Petition received in Jan 2025 and processed in Dec 2026:
        // Must NOT match a Nov 2026 date range filter!
        Petition::factory()->create([
            'receipt_no' => 'CROSS-DATE-LEAK-TEST',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => true,
            'date_of_petition_received' => '2025-01-01',
            'processed_at' => '2026-12-05 12:00:00',
        ]);

        // Petition actually in Nov 2026
        Petition::factory()->create([
            'receipt_no' => 'NOV-2026-VALID',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'date_of_petition_received' => '2026-11-15',
            'processed_at' => null,
        ]);

        $params = [
            'section' => 'cpsp',
            'origin' => 'inward',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ];

        $diag = $this->actingAs($this->superAdmin)->get(route('admin.seats.statistics', [
            'section' => 'cpsp',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]));
        $pend = $this->actingAs($this->superAdmin)->get(route('admin.reports.pendency', $params));

        $diag->assertOk();
        $pend->assertOk();

        $this->assertSame(1, $diag->viewData('summaryTotals')['total']);
        $this->assertSame(1, $pend->viewData('summaryTotals')['total']);
        $this->assertSame(1, $diag->viewData('summaryTotals')['pending']);
        $this->assertSame(1, $pend->viewData('summaryTotals')['pending']);
        $this->assertSame(0, $diag->viewData('summaryTotals')['processed']);
        $this->assertSame(0, $pend->viewData('summaryTotals')['processed']);
    }

    public function test_compliance_reports_and_listing_count_only_latest_non_deleted_decision_per_petition(): void
    {
        // Petition 1: older active decision is PE, latest active decision is VC -> should count ONCE as VC only.
        $p1 = Petition::factory()->create([
            'receipt_no' => 'COMP-LATEST-ONLY',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_CLOSED,
            'is_cpsp_processed' => true,
            'date_of_petition_received' => '2026-11-10',
        ]);

        Decision::factory()->create([
            'petition_id' => $p1->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'PE',
            'decision_date' => '2026-11-11',
        ]);
        Decision::factory()->create([
            'petition_id' => $p1->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'VC',
            'decision_date' => '2026-11-12',
        ]);

        // Petition 2: older active decision is PE, latest active decision is Closed (not compliance-eligible).
        $p2 = Petition::factory()->create([
            'receipt_no' => 'COMP-OVERRIDDEN-CLOSED',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_CLOSED,
            'is_cpsp_processed' => true,
            'date_of_petition_received' => '2026-11-10',
        ]);

        Decision::factory()->create([
            'petition_id' => $p2->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'PE',
            'decision_date' => '2026-11-11',
        ]);
        Decision::factory()->create([
            'petition_id' => $p2->petition_id,
            'decided_by_seat_id' => $this->cpspSeat1->seat_id,
            'final_decision' => 'Closed',
            'decision_date' => '2026-11-13',
        ]);

        $indexResp = $this->actingAs($this->superAdmin)->get(route('compliances.index'));
        $indexResp->assertOk();
        $pendingCounts = $indexResp->viewData('pendingCounts');
        $this->assertSame(1, $pendingCounts['Total']);
        $this->assertSame(1, $pendingCounts['VC']);
        $this->assertSame(0, $pendingCounts['PE']);

        $reportsResp = $this->actingAs($this->superAdmin)->get(route('compliances.reports'));
        $reportsResp->assertOk();
        $this->assertSame(1, $reportsResp->viewData('totals')['Total']);
        $stats = $reportsResp->viewData('stats');
        $this->assertSame(1, $stats['VC']['Total']);
        $this->assertSame(0, $stats['PE']['Total']);
    }

    public function test_department_analysis_supports_processing_scope_and_reports_unassigned_petitions(): void
    {
        $dept = Department::create(['department_name' => 'Revenue Department']);

        $processedAssigned = Petition::factory()->create([
            'receipt_no' => 'DEPT-PROC-1',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_CLOSED,
            'is_cpsp_processed' => true,
            'date_of_petition_received' => '2026-11-10',
        ]);
        Address::factory()->create([
            'petition_id' => $processedAssigned->petition_id,
            'person_type' => 'Accused',
            'department_id' => $dept->id,
        ]);

        $pendingAssigned = Petition::factory()->create([
            'receipt_no' => 'DEPT-PEND-1',
            'user_id' => $this->inwardUser->user_id,
            'created_by_seat_id' => $this->inwardSeat->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'date_of_petition_received' => '2026-11-11',
        ]);
        Address::factory()->create([
            'petition_id' => $pendingAssigned->petition_id,
            'person_type' => 'Accused',
            'department_id' => $dept->id,
        ]);

        // Active processed petition with NO Accused department
        Petition::factory()->create([
            'receipt_no' => 'DEPT-UNASSIGNED-1',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_CLOSED,
            'is_cpsp_processed' => true,
            'date_of_petition_received' => '2026-11-12',
        ]);

        $allResp = $this->actingAs($this->superAdmin)->get(route('admin.departments.analysis'));
        $allResp->assertOk();
        $this->assertSame(2, $allResp->viewData('total_sum'));
        $this->assertSame(1, $allResp->viewData('unassigned_dept_count'));

        $procResp = $this->actingAs($this->superAdmin)->get(route('admin.departments.analysis', [
            'processing_scope' => 'processed',
        ]));
        $procResp->assertOk();
        $this->assertSame(1, $procResp->viewData('total_sum'));
        $this->assertSame(1, $procResp->viewData('unassigned_dept_count'));

        $pendResp = $this->actingAs($this->superAdmin)->get(route('admin.departments.analysis', [
            'processing_scope' => 'pending',
        ]));
        $pendResp->assertOk();
        $this->assertSame(1, $pendResp->viewData('total_sum'));
        $this->assertSame(0, $pendResp->viewData('unassigned_dept_count'));
    }

    public function test_user_dashboard_and_admin_dashboard_render_chart_ranges_accurately(): void
    {
        Petition::factory()->create([
            'receipt_no' => 'USER-DASH-TREND-RECV',
            'user_id' => $this->cpspUser1->user_id,
            'created_by_seat_id' => $this->cpspSeat1->seat_id,
            'seat_id' => $this->cpspSeat1->seat_id,
            'status' => Petition::STATUS_RECEIVED,
            'is_cpsp_processed' => false,
            'date_of_petition_received' => '2026-11-05',
            'created_at' => '2026-11-05 10:00:00',
        ]);

        $resp = $this->actingAs($this->cpspUser1)->get(route('user.dashboard'));
        $resp->assertOk();

        $adminDash = $this->actingAs($this->superAdmin)->get(route('admin.dashboard', [
            'from_date' => '2026-11-01',
            'to_date' => '2026-11-10',
        ]));
        $adminDash->assertOk();
        $adminDash->assertSee('01 Nov 2026 – 10 Nov 2026');
    }
}
