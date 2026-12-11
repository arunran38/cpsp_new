<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Petition;
use App\Models\Seat;
use App\Models\SeatUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DuplicateSearchAndLinkTest extends TestCase
{
    use RefreshDatabase;

    protected User $cpspUser;
    protected Seat $cpspSeat;

    protected function setUp(): void
    {
        parent::setUp();

        $roleCpsp = Role::firstOrCreate(['name' => 'CPSP', 'guard_name' => 'web']);
        $permAccessCpsp = Permission::firstOrCreate(['name' => 'access cpsp section', 'guard_name' => 'web']);
        $permViewDup = Permission::firstOrCreate(['name' => 'view duplicate warnings', 'guard_name' => 'web']);
        $permLinkDup = Permission::firstOrCreate(['name' => 'link petitions', 'guard_name' => 'web']);
        $permUpdate = Permission::firstOrCreate(['name' => 'update petitions', 'guard_name' => 'web']);

        $roleCpsp->givePermissionTo([$permAccessCpsp, $permViewDup, $permLinkDup, $permUpdate]);

        $this->cpspSeat = Seat::create([
            'seat_name' => 'CPSP 1',
            'is_active' => true,
        ]);
        $this->cpspSeat->roles()->sync([$roleCpsp->id]);

        $this->cpspUser = User::factory()->create(['name' => 'CPSP Officer']);
        $this->cpspUser->assignRole($roleCpsp);
        SeatUser::create([
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
            'is_active' => true,
            'assigned_date' => now(),
        ]);
    }

    public function test_search_by_file_number(): void
    {
        $petition = Petition::create([
            'receipt_no' => 'RCP-2026-101',
            'file_no' => 'FILE-XYZ-999',
            'date_of_petition_received' => '2026-05-10',
            'nature_of_petition' => 'Enquiry on Land Fraud',
            'description' => 'Dispute regarding land deed.',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        Address::create([
            'petition_id' => $petition->petition_id,
            'person_type' => 'Complainant',
            'person_name' => 'Madhavan K',
            'phone' => '9847123456',
            'full_address' => 'Calicut, Kerala',
        ]);

        // Search by file number
        $response = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'XYZ-999']));

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertNotEmpty($data);
        $this->assertEquals('RCP-2026-101', $data[0]['receipt_no']);
        $this->assertEquals('FILE-XYZ-999', $data[0]['file_no']);
    }

    public function test_search_by_receipt_number_exact_priority(): void
    {
        // Create multiple petitions with similar numbers
        $p1 = Petition::create([
            'receipt_no' => '20050',
            'file_no' => 'F-20050',
            'date_of_petition_received' => '2026-01-01',
            'nature_of_petition' => 'Boundary dispute',
            'description' => 'Boundary dispute description',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $p2 = Petition::create([
            'receipt_no' => '200',
            'file_no' => 'F-200',
            'date_of_petition_received' => '2026-01-02',
            'nature_of_petition' => 'Enquiry',
            'description' => 'Enquiry description',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $p3 = Petition::create([
            'receipt_no' => '12009',
            'file_no' => 'F-12009',
            'date_of_petition_received' => '2026-01-03',
            'nature_of_petition' => 'Theft report',
            'description' => 'Theft report description',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        // When searching for exact '200', it MUST rank #1 ahead of 20050 and 12009
        $response = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => '200']));

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertNotEmpty($data);
        $this->assertEquals('200', $data[0]['receipt_no'], 'Exact receipt number match should be ranked #1');
    }

    public function test_search_by_phone_number_and_complainant(): void
    {
        $petition = Petition::create([
            'receipt_no' => 'RCP-PHONE-1',
            'date_of_petition_received' => '2026-06-01',
            'nature_of_petition' => 'Money dispute',
            'description' => 'Money dispute description',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        Address::create([
            'petition_id' => $petition->petition_id,
            'person_type' => 'Complainant',
            'person_name' => 'Somanatha Pillai',
            'phone' => '9447998877',
            'full_address' => 'Trivandrum',
        ]);

        // Search by phone
        $response = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => '9447998877']));

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertNotEmpty($data);
        $this->assertEquals('RCP-PHONE-1', $data[0]['receipt_no']);
        $this->assertEquals('Somanatha Pillai', $data[0]['complainant']);
    }

    public function test_link_duplicate_directly_without_further_details_or_reason(): void
    {
        $original = Petition::create([
            'receipt_no' => 'ORIGINAL-001',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Financial fraud',
            'description' => 'Original financial fraud petition',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        // Current petition received from Inward and unprocessed
        $newPetition = Petition::create([
            'receipt_no' => 'DUPLICATE-002',
            'date_of_petition_received' => '2026-04-15',
            'nature_of_petition' => 'Financial fraud copy',
            'description' => 'Received from Inward desk.',
            'status' => 'Received',
            'is_cpsp_processed' => false,
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $response = $this->actingAs($this->cpspUser)
            ->post(route('petitions.linkDuplicate', $newPetition->hashid), [
                'original_receipt_no' => $original->receipt_no,
            ]);

        $response->assertRedirect(route('petitions.show', $original->hashid));

        $newPetition->refresh();
        $this->assertEquals($original->petition_id, $newPetition->linked_petition_id);
        $this->assertEquals('Duplicate', $newPetition->status);
        $this->assertTrue($newPetition->is_cpsp_processed);
    }

    public function test_cpsp_user_without_view_all_can_search_and_link_other_cpsp_seat_petition(): void
    {
        $roleCpsp = Role::firstOrCreate(['name' => 'CPSP', 'guard_name' => 'web']);
        $otherSeat = Seat::create(['seat_name' => 'CPSP 2', 'is_active' => true]);
        $otherSeat->roles()->sync([$roleCpsp->id]);

        $otherUser = User::factory()->create(['name' => 'CPSP Officer Two']);
        $otherUser->assignRole($roleCpsp);
        SeatUser::create([
            'user_id' => $otherUser->user_id,
            'seat_id' => $otherSeat->seat_id,
            'is_active' => true,
            'assigned_date' => now(),
        ]);

        // Petition owned/assigned to CPSP 2 (not CPSP Officer 1!)
        $otherOriginal = Petition::create([
            'receipt_no' => 'KLM-REASSIGNED-100',
            'file_no' => 'F-KLM-100',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Misappropriation',
            'description' => 'Assigned to CPSP 2',
            'status' => 'Received',
            'is_cpsp_processed' => true,
            'user_id' => $otherUser->user_id,
            'seat_id' => $otherSeat->seat_id,
        ]);

        // Officer 1's own incoming petition
        $ownPetition = Petition::create([
            'receipt_no' => 'TVM-DUP-200',
            'date_of_petition_received' => '2026-04-10',
            'nature_of_petition' => 'Duplicate complaint',
            'description' => 'Filed at CPSP 1',
            'status' => 'Received',
            'is_cpsp_processed' => false,
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        // Attach an upload to verify it is replicated only once across re-links
        \App\Models\Upload::factory()->create([
            'petition_id' => $ownPetition->petition_id,
            'file_path' => 'petitions/evidence/dup-doc.pdf',
            'original_filename' => 'dup-doc.pdf',
            'uploaded_by' => $this->cpspUser->user_id,
        ]);

        // 1. Officer 1 (without view all petitions) can search and find CPSP 2 petition
        $searchResp = $this->actingAs($this->cpspUser)
            ->withSession(['current_seat_id' => $this->cpspSeat->seat_id])
            ->getJson(route('petitions.searchDuplicates', ['q' => 'KLM-REASSIGNED-100']));
        $searchResp->assertOk();
        $this->assertEquals('KLM-REASSIGNED-100', $searchResp->json('0.receipt_no'));
        $this->assertEquals('CPSP 2', $searchResp->json('0.seat_name'));

        // 2. Officer 1 can link directly without 403 Unauthorized
        $linkResp = $this->actingAs($this->cpspUser)
            ->withSession(['current_seat_id' => $this->cpspSeat->seat_id])
            ->post(route('petitions.linkDuplicate', $ownPetition->hashid), [
                'original_receipt_no' => $otherOriginal->receipt_no,
            ]);

        // Because Officer 1 cannot view CPSP 2's private petition details, stays safely on own duplicate page
        $linkResp->assertRedirect(route('petitions.show', $ownPetition->hashid))
            ->assertSessionHas('success');

        $ownPetition->refresh();
        $this->assertSame($otherOriginal->petition_id, $ownPetition->linked_petition_id);
        $this->assertSame(Petition::STATUS_DUPLICATE, $ownPetition->status);

        // Notification sent to CPSP 2 + AuditLog recorded + Upload copied once
        $this->assertDatabaseHas('app_notifications', [
            'seat_id' => $otherSeat->seat_id,
            'type' => 'duplicate_linked',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'LINK_DUPLICATE',
            'module' => 'Petitions',
        ]);
        $this->assertSame(1, \App\Models\Upload::where('petition_id', $otherOriginal->petition_id)->count());

        // Viewing own duplicate page renders Handled by badge instead of broken 403 link
        $showResp = $this->actingAs($this->cpspUser)
            ->withSession(['current_seat_id' => $this->cpspSeat->seat_id])
            ->get(route('petitions.show', $ownPetition->hashid));
        $showResp->assertOk();
        $showResp->assertSee('KLM-REASSIGNED-100');
        $showResp->assertSee('Handled by: CPSP 2');
        $showResp->assertDontSee('Open Original (KLM-REASSIGNED-100)');

        // Unlink and re-link: upload must NOT duplicate on original petition, unlink audit recorded
        $this->actingAs($this->cpspUser)
            ->withSession(['current_seat_id' => $this->cpspSeat->seat_id])
            ->post(route('petitions.unlinkDuplicate', $ownPetition->hashid))
            ->assertRedirect();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'UNLINK_DUPLICATE',
            'module' => 'Petitions',
        ]);

        $this->actingAs($this->cpspUser)
            ->withSession(['current_seat_id' => $this->cpspSeat->seat_id])
            ->post(route('petitions.linkDuplicate', $ownPetition->hashid), [
                'original_receipt_no' => $otherOriginal->receipt_no,
            ]);
        $this->assertSame(1, \App\Models\Upload::where('petition_id', $otherOriginal->petition_id)->count());
    }

    public function test_cpsp_user_cannot_search_or_link_to_t_section_or_returned_petitions(): void
    {
        $tRole = Role::firstOrCreate(['name' => 'T Section', 'guard_name' => 'web']);
        $tSeat = Seat::create(['seat_name' => 'T2', 'is_active' => true]);
        $tSeat->roles()->sync([$tRole->id]);

        $tPetition = Petition::create([
            'receipt_no' => 'TSEC-SECRET-900',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Secret Enquiry',
            'description' => 'Confidential T-Section',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $tSeat->seat_id,
        ]);

        $returnedPetition = Petition::create([
            'receipt_no' => 'CPSP-RETURNED-901',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Returned petition',
            'description' => 'Returned to Inward',
            'status' => 'Received',
            'is_returned_to_inward' => true,
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $ownPetition = Petition::create([
            'receipt_no' => 'CPSP-TARGET-CHECK',
            'date_of_petition_received' => '2026-04-05',
            'nature_of_petition' => 'Check isolation',
            'description' => 'Check',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'TSEC-SECRET-900']))
            ->assertOk()
            ->assertExactJson([]);

        $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'CPSP-RETURNED-901']))
            ->assertOk()
            ->assertExactJson([]);

        $this->actingAs($this->cpspUser)
            ->post(route('petitions.linkDuplicate', $ownPetition->hashid), [
                'original_receipt_no' => $tPetition->receipt_no,
            ])
            ->assertForbidden();

        $this->actingAs($this->cpspUser)
            ->post(route('petitions.linkDuplicate', $ownPetition->hashid), [
                'original_receipt_no' => $returnedPetition->receipt_no,
            ])
            ->assertForbidden();
    }

    public function test_cannot_mark_petition_with_existing_duplicates_as_duplicate(): void
    {
        $root = Petition::create([
            'receipt_no' => 'CHAIN-ROOT-1',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Fraud',
            'description' => 'Root',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $parentWithChild = Petition::create([
            'receipt_no' => 'CHAIN-MID-2',
            'date_of_petition_received' => '2026-04-02',
            'nature_of_petition' => 'Fraud',
            'description' => 'Has duplicate',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        Petition::create([
            'receipt_no' => 'CHAIN-CHILD-3',
            'date_of_petition_received' => '2026-04-03',
            'nature_of_petition' => 'Fraud',
            'description' => 'Child',
            'linked_petition_id' => $parentWithChild->petition_id,
            'status' => 'Duplicate',
            'is_cpsp_processed' => true,
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $resp = $this->actingAs($this->cpspUser)
            ->postJson(route('petitions.linkDuplicate', $parentWithChild->hashid), [
                'original_receipt_no' => $root->receipt_no,
            ]);

        $resp->assertStatus(422)
            ->assertJsonFragment([
                'message' => 'Cannot mark this petition as a duplicate because other petitions are already linked to it. Please unlink them first.',
            ]);
    }

    public function test_manual_search_uses_normalized_phone_and_prioritizes_originals_over_duplicates(): void
    {
        $original = Petition::create([
            'receipt_no' => 'ORIG-PRIO-10',
            'date_of_petition_received' => '2026-04-01',
            'nature_of_petition' => 'Land Issue',
            'description' => 'Original complaint description',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);
        Address::create([
            'petition_id' => $original->petition_id,
            'person_type' => 'Complainant',
            'person_name' => 'Karthik Menon',
            'phone' => '+91 98471-23456',
            'full_address' => 'Ernakulam',
        ]);

        // Newer petition already marked Duplicate with same complainant name
        $linkedDup = Petition::create([
            'receipt_no' => 'DUP-PRIO-20',
            'date_of_petition_received' => '2026-05-01',
            'nature_of_petition' => 'Land Issue',
            'description' => 'Linked duplicate complaint',
            'linked_petition_id' => $original->petition_id,
            'status' => Petition::STATUS_DUPLICATE,
            'is_cpsp_processed' => true,
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);
        Address::create([
            'petition_id' => $linkedDup->petition_id,
            'person_type' => 'Complainant',
            'person_name' => 'Karthik Menon',
            'full_address' => 'Ernakulam',
        ]);

        // 1. Formatted DB phone (+91 98471-23456) matches plain 10-digit search
        $phoneResp = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => '9847123456']));
        $phoneResp->assertOk();
        $this->assertEquals('ORIG-PRIO-10', $phoneResp->json('0.receipt_no'));

        // 2. Name search returns ONLY Main Petition (excludes Duplicate target from dropdown)
        $nameResp = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'Karthik Menon']));
        $nameResp->assertOk();
        $this->assertCount(1, $nameResp->json());
        $this->assertEquals('ORIG-PRIO-10', $nameResp->json('0.receipt_no'));
        $this->assertFalse($nameResp->json('0.is_duplicate'));

        // 3. Searching a Duplicate's receipt number resolves to its Main Petition cleanly
        $dupCodeResp = $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'DUP-PRIO-20']));
        $dupCodeResp->assertOk();
        $this->assertCount(1, $dupCodeResp->json());
        $this->assertEquals('ORIG-PRIO-10', $dupCodeResp->json('0.receipt_no'));
        $this->assertEquals('DUP-PRIO-20', $dupCodeResp->json('0.matched_via_duplicate'));

        // 4. Attempting to link directly to a Duplicate petition is rejected cleanly
        $candidate = Petition::create([
            'receipt_no' => 'NEW-LINK-30',
            'date_of_petition_received' => '2026-06-01',
            'nature_of_petition' => 'Land Issue',
            'description' => 'New incoming complaint',
            'status' => 'Received',
            'user_id' => $this->cpspUser->user_id,
            'seat_id' => $this->cpspSeat->seat_id,
        ]);

        $rejectResp = $this->actingAs($this->cpspUser)
            ->postJson(route('petitions.linkDuplicate', $candidate->hashid), [
                'original_receipt_no' => 'DUP-PRIO-20',
            ]);
        $rejectResp->assertStatus(422)
            ->assertJsonFragment([
                'message' => 'Petition DUP-PRIO-20 is already a duplicate of ORIG-PRIO-10. Please link directly to the main petition (ORIG-PRIO-10).',
            ]);
        $this->assertNull($candidate->fresh()->linked_petition_id);

        // 5. Generic placeholder search ("Unknown") returns empty
        $this->actingAs($this->cpspUser)
            ->getJson(route('petitions.searchDuplicates', ['q' => 'Unknown']))
            ->assertOk()
            ->assertExactJson([]);
    }
}
