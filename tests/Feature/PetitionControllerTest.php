<?php

namespace Tests\Feature;

use App\Models\Petition;
use App\Models\User;
use App\Models\Seat;
use App\Models\SeatUser;
use App\Models\Address;
use App\Models\District;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PetitionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $user;
    protected $seat;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->seed(\Database\Seeders\DeveloperRoleSeeder::class);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'CPSP', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'cpsp', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->user = User::factory()->create();
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        $this->admin->assignRole($role);
        $this->user->assignRole($role);
        $this->seat = Seat::factory()->create();
        $this->seat->assignRole($role);
        
        // Assign user to seat
        SeatUser::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'is_active' => true
        ]);
        
        // Set current seat in session for controller logic
        $this->withSession(['current_seat_id' => $this->seat->seat_id]);
    }

    public function test_user_can_view_create_petition_page(): void
    {
        $response = $this->actingAs($this->user)->get(route('petitions.create'));

        $response->assertStatus(200);
        $response->assertViewIs('user.petition_add');
        $response->assertSee('name="nature_of_petition"', false)
            ->assertSee('This field is required.', false);
    }

    public function test_normal_petition_create_requires_nature_of_petition(): void
    {
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Nature Validation Department']);

        $response = $this->followingRedirects()
            ->actingAs($this->user)
            ->from(route('petitions.create'))
            ->post(route('petitions.store'), [
                'receipt_no' => 'MISSING-NATURE-1',
                'date_of_petition_received' => now()->toDateString(),
                'mode_of_petition_received' => 'Direct',
                'description' => 'Nature validation regression test',
                'accused' => [[
                    'name' => 'Test Suspect',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                ]],
            ]);

        $response->assertOk()
            ->assertSee('Nature of Petition is required.');
        $this->assertDatabaseMissing('petitions', ['receipt_no' => 'MISSING-NATURE-1']);
        $response->assertSee('"nature_of_petition":["Nature of Petition is required."]', false);
    }

    public function test_statewide_district_is_excluded_from_address_dropdowns_but_available_for_concerned_district(): void
    {
        $this->seed(\Database\Seeders\DistrictSeeder::class);

        $response = $this->actingAs($this->user)->get(route('petitions.create'));
        $response->assertOk();

        // 1. View has addressDistricts excluding Statewide
        $response->assertViewHas('addressDistricts', function ($addressDistricts) {
            $hasStatewide = $addressDistricts->contains(fn($d) => $d->isStatewide());
            $hasOtherState = $addressDistricts->contains(fn($d) => $d->district_name === 'Other State');
            $hasTvm = $addressDistricts->contains(fn($d) => $d->district_name === 'Thiruvananthapuram');
            return !$hasStatewide && $hasOtherState && $hasTvm && $addressDistricts->count() === 15;
        });

        // 2. View has full districts collection including Statewide
        $response->assertViewHas('districts', function ($districts) {
            $hasStatewide = $districts->contains(fn($d) => $d->isStatewide());
            return $hasStatewide && $districts->count() === 16;
        });

        // 3. Rendered HTML check: Concerned district select includes Statewide (STW)
        $response->assertSee('name="concerned_district_id"', false);
        $response->assertSee('Statewide (STW)');

        // 4. Address district options do not contain Statewide (STW)
        $addressOptions = \App\Models\District::getAddressOptionsArray();
        $this->assertFalse(in_array('Statewide (STW)', $addressOptions));
    }

    public function test_address_cannot_use_statewide_district(): void
    {
        $this->seed(\Database\Seeders\DistrictSeeder::class);
        $statewide = \App\Models\District::where('district_code', 'STW')->first();
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Statewide Test Dept']);

        $response = $this->actingAs($this->user)
            ->post(route('petitions.store'), [
                'receipt_no' => 'STATEWIDE-ADDR-1',
                'date_of_petition_received' => now()->toDateString(),
                'concerned_district_id' => $statewide->district_id,
                'nature_of_petition' => 'Bribery',
                'mode_of_petition_received' => 'Direct',
                'description' => 'Testing address validation against statewide',
                'accused' => [[
                    'name' => 'Suspect Person',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                    'addresses' => [[
                        'address_type' => 'Office',
                        'address' => 'Secretariat',
                        'district_id' => $statewide->district_id,
                    ]],
                ]],
            ]);

        $response->assertSessionHasErrors(['accused.0.addresses.0.district_id']);
    }

    public function test_user_can_store_petition_with_complainants_and_files(): void
    {
        Storage::fake('public');

        $district = \App\Models\District::firstOrCreate(['district_name' => 'Thiruvananthapuram']);
        $data = [
            'receipt_no' => 'REC-2024-0001',
            'date_of_petition_received' => '2024-01-01',
            'concerned_district_id' => $district->district_id,
            'nature_of_petition' => 'Bribery',
            'mode_of_petition_received' => 'Direct',
            'description' => 'Test description',
            'complainants' => [
                [
                    'name' => 'John Doe',
                    'phone' => '1234567890',
                    'addresses' => [
                        [
                            'address_type' => 'Permanent',
                            'address' => '123 Main St',
                            'pincode' => '123456'
                        ]
                    ]
                ]
            ],
            'accused' => [
                [
                    'name' => 'Jane Smith',
                    'entity_type' => 'Person',
                    'department_id' => \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Police'])->id,
                    'addresses' => [
                        [
                            'address_type' => 'Office',
                            'address' => '456 Office Way'
                        ]
                    ]
                ]
            ],
            'evidence_files' => [
                UploadedFile::fake()->create('evidence.pdf', 100)
            ]
        ];

        $response = $this->actingAs($this->user)->post(route('petitions.store'), $data);

        $response->assertRedirect(route('petitions.index', ['tab' => 'all']));
        $this->assertDatabaseHas('petitions', ['receipt_no' => 'REC-2024-0001', 'seat_id' => $this->seat->seat_id]);
        $this->assertDatabaseHas('addresses', ['person_name' => 'John Doe', 'person_type' => 'Complainant']);
        $this->assertDatabaseHas('addresses', ['person_name' => 'Jane Smith', 'person_type' => 'Accused']);
        
        $petition = Petition::where('receipt_no', 'REC-2024-0001')->first();
        $this->assertCount(1, $petition->uploads);
        Storage::disk('public')->assertExists($petition->uploads->first()->file_path);
    }

    public function test_non_inward_petition_creator_is_counted_by_workflow_state_and_visible_in_matching_tabs(): void
    {
        $creator = User::factory()->create();
        $creator->givePermissionTo([
            \Spatie\Permission\Models\Permission::findOrCreate('create petitions', 'web'),
            \Spatie\Permission\Models\Permission::findOrCreate('view petitions', 'web'),
            \Spatie\Permission\Models\Permission::findOrCreate('create inward petitions', 'web'),
        ]);
        $seat = Seat::factory()->create();
        SeatUser::factory()->create([
            'user_id' => $creator->user_id,
            'seat_id' => $seat->seat_id,
            'is_active' => true,
        ]);
        $seat->givePermissionTo([
            \Spatie\Permission\Models\Permission::findOrCreate('create petitions', 'web'),
            \Spatie\Permission\Models\Permission::findOrCreate('view petitions', 'web'),
            \Spatie\Permission\Models\Permission::findOrCreate('create inward petitions', 'web'),
        ]);
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Petition Test Department']);

        $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->get(route('petitions.create'))
            ->assertOk();

        $district = \App\Models\District::firstOrCreate(['district_name' => 'Thiruvananthapuram']);
        $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->post(route('petitions.store'), [
                'receipt_no' => 'NON-INWARD-CREATOR-1',
                'date_of_petition_received' => now()->toDateString(),
                'concerned_district_id' => $district->district_id,
                'nature_of_petition' => 'Bribery',
                'mode_of_petition_received' => 'Direct',
                'description' => 'Created by a user without the Inward role.',
                'seat_id' => $seat->seat_id,
                'accused' => [[
                    'name' => 'Test Suspect',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                ]],
            ])
            ->assertRedirect(route('petitions.index', ['tab' => 'all']));

        $outsideSeat = Seat::factory()->create();
        Petition::factory()->create([
            'user_id' => User::factory()->create()->user_id,
            'seat_id' => $outsideSeat->seat_id,
            'receipt_no' => 'OUTSIDE-CREATOR-SCOPE-1',
            'is_cpsp_processed' => true,
        ]);

        $petition = Petition::where('receipt_no', 'NON-INWARD-CREATOR-1')->firstOrFail();
        $this->assertFalse($creator->hasRole(['inward', 'Inward']));
        $this->assertTrue($petition->is_cpsp_processed);

        $allResponse = $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->get(route('petitions.index', ['tab' => 'all']));
        $allResponse->assertOk();
        $this->assertSame(1, $allResponse->viewData('petitions')->total());
        $this->assertSame(1, $allResponse->viewData('unifiedCounts')['all']);

        $processedResponse = $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->get(route('petitions.index', ['tab' => 'received']));
        $processedResponse->assertOk();
        $this->assertSame(1, $processedResponse->viewData('petitions')->total());
        $this->assertSame(1, $processedResponse->viewData('unifiedCounts')['received']);
        $this->assertSame(0, $processedResponse->viewData('unifiedCounts')['inward']);

        $petition->update(['status' => Petition::STATUS_FORWARDED]);
        $forwardedResponse = $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->get(route('petitions.index', ['tab' => 'forwarded']));
        $forwardedResponse->assertOk();
        $this->assertSame(1, $forwardedResponse->viewData('petitions')->total());
        $this->assertSame(1, $forwardedResponse->viewData('unifiedCounts')['forwarded']);
        $this->assertSame(0, $forwardedResponse->viewData('unifiedCounts')['received']);

        $petition->update(['status' => Petition::STATUS_SENT_TO_GOVT]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition->petition_id,
            'decided_by_seat_id' => $seat->seat_id,
            'final_decision' => 'Sent to Govt',
        ]);
        $decisionsResponse = $this->actingAs($creator)->withSession(['current_seat_id' => $seat->seat_id])
            ->get(route('petitions.index', ['tab' => 'decisions']));
        $decisionsResponse->assertOk();
        $this->assertSame(1, $decisionsResponse->viewData('petitions')->total());
        $this->assertSame(1, $decisionsResponse->viewData('unifiedCounts')['decisions']);
        $this->assertSame(1, $decisionsResponse->viewData('decisionCounts')['Sent to Govt']);
    }

    public function test_inward_tab_counts_unprocessed_workflow_records_without_creator_role_filter(): void
    {
        $creator = User::factory()->create();
        $creator->givePermissionTo([
            \Spatie\Permission\Models\Permission::findOrCreate('view petitions', 'web'),
        ]);
        $petition = Petition::factory()->create([
            'user_id' => $creator->user_id,
            'seat_id' => $this->seat->seat_id,
            'is_cpsp_processed' => false,
            'is_returned_to_inward' => false,
        ]);
        SeatUser::factory()->create([
            'user_id' => $creator->user_id,
            'seat_id' => $this->seat->seat_id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($creator)->withSession(['current_seat_id' => $this->seat->seat_id])
            ->get(route('petitions.index', ['tab' => 'inward']));

        $response->assertOk();
        $this->assertSame(1, $response->viewData('petitions')->total());
        $this->assertSame(1, $response->viewData('unifiedCounts')['inward']);
    }

    public function test_user_can_view_petitions_index(): void
    {
        Petition::factory()->create(['user_id' => $this->user->user_id, 'seat_id' => $this->seat->seat_id]);

        $response = $this->actingAs($this->user)->get(route('petitions.index'));

        $response->assertStatus(200);
        $response->assertViewIs('user.petition_view');
        $response->assertViewHas('petitions');
    }

    public function test_admin_can_filter_reports_by_petition_creator(): void
    {
        $permission = \Spatie\Permission\Models\Permission::firstOrCreate([
            'name' => 'access admin dashboard',
            'guard_name' => 'web',
        ]);
        $this->admin->givePermissionTo($permission);

        $selectedUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $selectedPetition = Petition::factory()->create(['user_id' => $selectedUser->user_id]);
        Petition::factory()->create(['user_id' => $otherUser->user_id]);

        $response = $this->actingAs($this->admin)->get(route('petitions.reports', [
            'user_id' => $selectedUser->user_id,
        ]));

        $response->assertOk();
        $response->assertViewHas('petitions', function ($petitions) use ($selectedPetition) {
            return $petitions->total() === 1
                && $petitions->first()->petition_id === $selectedPetition->petition_id;
        });
    }

    public function test_user_cannot_view_others_petition(): void
    {
        $restrictedUser = User::factory()->create();
        $restrictedSeat = Seat::factory()->create(['seat_name' => 'Inward Section']);
        SeatUser::factory()->create([
            'user_id' => $restrictedUser->user_id,
            'seat_id' => $restrictedSeat->seat_id,
            'is_active' => true
        ]);
        $inwardRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'inward', 'guard_name' => 'web']);
        $restrictedUser->assignRole($inwardRole);
        $restrictedSeat->assignRole($inwardRole);

        $otherUser = User::factory()->create();
        $otherSeat = Seat::factory()->create();
        $petition = Petition::factory()->create(['user_id' => $otherUser->user_id, 'seat_id' => $otherSeat->seat_id]);

        $response = $this->actingAs($restrictedUser)
            ->withSession(['current_seat_id' => $restrictedSeat->seat_id])
            ->get(route('petitions.show', $petition->petition_id));

        $response->assertStatus(403);
    }

    public function test_admin_can_view_any_petition(): void
    {
        $petition = Petition::factory()->create();

        $response = $this->actingAs($this->admin)->get(route('petitions.show', $petition->petition_id));

        $response->assertStatus(200);
    }

    public function test_create_page_exposes_duplicate_search_and_create_link_workflow(): void
    {
        $response = $this->actingAs($this->user)->get(route('petitions.create'));

        $response->assertOk()
            ->assertSee(route('petitions.checkDuplicates'), false)
            ->assertSee('duplicate_link_number', false);
    }

    public function test_edit_page_uses_duplicate_link_endpoint_without_submitting_update_form(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.edit', $petition->hashid));

        $response->assertOk()
            ->assertSee(route('petitions.linkDuplicate', $petition->hashid), false)
            ->assertSee('original_receipt_no', false)
            ->assertSee('fetch(', false)
            ->assertSee('name="nature_of_petition"', false)
            ->assertSee('This field is required.', false);
    }

    public function test_petition_update_requires_nature_of_petition(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
        ]);
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Nature Update Validation Department']);

        $response = $this->followingRedirects()
            ->actingAs($this->user)
            ->from(route('petitions.edit', $petition->hashid))
            ->put(route('petitions.update', $petition->petition_id), [
                'receipt_no' => $petition->receipt_no,
                'date_of_petition_received' => now()->toDateString(),
                'mode_of_petition_received' => 'Direct',
                'description' => 'Nature update validation regression test',
                'accused' => [[
                    'name' => 'Test Suspect',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                ]],
            ]);

        $response->assertOk()
            ->assertSee('Nature of Petition is required.')
            ->assertSee('"nature_of_petition":["Nature of Petition is required."]', false);
    }

    public function test_inward_petition_general_inward_nature_is_treated_as_empty_and_required_on_edit(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'nature_of_petition' => 'General Inward',
        ]);
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Nature Inward Department']);

        // Check edit view renders without selected General Inward
        $response = $this->actingAs($this->user)->get(route('petitions.edit', $petition->hashid));
        $response->assertOk();
        $response->assertDontSee('value="General Inward" selected', false);

        // Attempt update with General Inward - should fail validation
        $updateResponse = $this->followingRedirects()
            ->actingAs($this->user)
            ->from(route('petitions.edit', $petition->hashid))
            ->put(route('petitions.update', $petition->petition_id), [
                'receipt_no' => $petition->receipt_no,
                'date_of_petition_received' => now()->toDateString(),
                'nature_of_petition' => 'General Inward',
                'mode_of_petition_received' => 'Direct',
                'description' => 'Inward petition processed',
                'accused' => [[
                    'name' => 'Test Suspect',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                ]],
            ]);

        $updateResponse->assertOk()
            ->assertSee('Nature of Petition is required.')
            ->assertSee('"nature_of_petition":["Nature of Petition is required."]', false);
    }

    public function test_duplicate_search_finds_petition_by_complainant_and_accused(): void
    {
        $petition = Petition::factory()->create(['receipt_no' => 'DUP-SEARCH-1']);
        Address::factory()->create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Alex Complainant',
            'person_type' => 'Complainant',
        ]);
        Address::factory()->create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Jamie Accused',
            'person_type' => 'Accused',
            'department_id' => null,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('petitions.checkDuplicates'), [
            'complainants' => [['name' => 'Alex Complainant']],
            'accused' => [['name' => 'Jamie Accused']],
        ]);

        $response->assertOk()->assertJsonFragment([
            'petition_id' => $petition->petition_id,
            'receipt_no' => 'DUP-SEARCH-1',
        ]);
    }

    public function test_duplicate_create_does_not_require_department_for_legacy_target(): void
    {
        $legacyPetition = Petition::factory()->create(['receipt_no' => 'LEGACY-NO-DEPT']);
        Address::factory()->create([
            'petition_id' => $legacyPetition->petition_id,
            'person_type' => 'Accused',
            'department_id' => null,
        ]);

        $response = $this->actingAs($this->user)->post(route('petitions.store'), [
            'receipt_no' => 'DUPLICATE-NEW-1',
            'date_of_petition_received' => now()->toDateString(),
            'duplicate_link_number' => $legacyPetition->receipt_no,
        ]);

        $duplicate = Petition::where('receipt_no', 'DUPLICATE-NEW-1')->firstOrFail();
        $response->assertRedirect(route('petitions.show', $legacyPetition->hashid))
            ->assertSessionHas('success');
        $this->assertSame($legacyPetition->petition_id, $duplicate->linked_petition_id);
        $this->assertSame(Petition::STATUS_DUPLICATE, $duplicate->status);
    }

    public function test_normal_petition_create_still_requires_department(): void
    {
        $response = $this->actingAs($this->user)->from(route('petitions.create'))->post(route('petitions.store'), [
            'receipt_no' => 'MISSING-DEPARTMENT-1',
            'date_of_petition_received' => now()->toDateString(),
            'nature_of_petition' => 'Bribery',
            'mode_of_petition_received' => 'Direct',
            'description' => 'Department validation regression test',
            'accused' => [[
                'name' => 'Jamie Accused',
                'entity_type' => 'Person',
                'department_id' => null,
            ]],
        ]);

        $response->assertRedirect(route('petitions.create'))
            ->assertSessionHasErrors('accused.0.department_id');
        $this->assertDatabaseMissing('petitions', ['receipt_no' => 'MISSING-DEPARTMENT-1']);
    }

    public function test_edit_duplicate_link_succeeds_for_legacy_petitions_without_department(): void
    {
        $original = Petition::factory()->create(['receipt_no' => 'EDIT-LEGACY-ORIGINAL']);
        Address::factory()->create([
            'petition_id' => $original->petition_id,
            'person_type' => 'Accused',
            'department_id' => null,
            'full_address' => 'Original petition address',
        ]);
        $duplicate = Petition::factory()->create([
            'receipt_no' => 'EDIT-LEGACY-DUPLICATE',
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
        ]);
        Address::factory()->create([
            'petition_id' => $duplicate->petition_id,
            'person_type' => 'Accused',
            'department_id' => null,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('petitions.linkDuplicate', $duplicate->hashid), [
                'original_receipt_no' => $original->receipt_no,
            ]);

        $response->assertOk()
            ->assertJsonPath('redirect_url', route('petitions.show', $original->hashid));
        $this->assertSame(
            'Petition (' . $duplicate->receipt_no . ') successfully linked as a duplicate of ' . $original->receipt_no . '.',
            $response->json('message')
        );

        // Visiting the duplicate petition displays the top Linked Duplicate banner + safe Back to List fallback
        $dupShow = $this->actingAs($this->user)
            ->from(route('petitions.show', $duplicate->hashid))
            ->get(route('petitions.show', $duplicate->hashid));
        $dupShow->assertOk();
        $dupShow->assertSee('Linked Duplicate Petition');
        $dupShow->assertSee('Open Original (' . $original->receipt_no . ')');
        $dupShow->assertSee(route('petitions.index', ['tab' => 'all']), false);
        $this->assertSame(1, Address::where('petition_id', $original->petition_id)->count());
        $this->assertDatabaseHas('petitions', [
            'petition_id' => $duplicate->petition_id,
            'linked_petition_id' => $original->petition_id,
            'status' => Petition::STATUS_DUPLICATE,
        ]);
    }

    public function test_petition_details_show_identical_legacy_address_copies_once_and_keep_distinct_addresses(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
        ]);
        foreach (['Complainant', 'Accused'] as $personType) {
            $addressData = [
                'petition_id' => $petition->petition_id,
                'person_name' => $personType === 'Complainant' ? 'Riya Complainant' : 'Mohan Suspect',
                'person_type' => $personType,
                'address_type' => 'Permanent',
                'full_address' => $personType === 'Complainant'
                    ? '14 Complainant Software Road'
                    : '14 Suspect Software Road',
                'phone' => $personType === 'Complainant' ? '9000000001' : '9000000002',
                'pincode' => '695033',
            ];
            Address::factory()->create($addressData);
            Address::factory()->create($addressData);
            Address::factory()->create(array_merge($addressData, [
                'full_address' => $personType === 'Complainant'
                    ? '15 Complainant Software Road'
                    : '15 Suspect Software Road',
            ]));
        }

        $response = $this->actingAs($this->user)->get(route('petitions.show', $petition->hashid));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, '14 Complainant Software Road'));
        $this->assertSame(1, substr_count($html, '14 Suspect Software Road'));
        $this->assertSame(1, substr_count($html, '15 Complainant Software Road'));
        $this->assertSame(1, substr_count($html, '15 Suspect Software Road'));
    }

    public function test_linked_petition_displays_original_and_independent_addresses_once_for_multiple_duplicates(): void
    {
        $original = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
        ]);

        foreach (['Complainant', 'Accused'] as $personType) {
            $addressData = [
                'petition_id' => $original->petition_id,
                'person_name' => $personType === 'Complainant' ? 'Riya Complainant' : 'Mohan Suspect',
                'person_type' => $personType,
                'address_type' => 'Permanent',
                'full_address' => $personType === 'Complainant'
                    ? '14 Complainant Software Road'
                    : '14 Suspect Software Road',
                'phone' => $personType === 'Complainant' ? '9000000001' : '9000000002',
                'pincode' => '695033',
            ];
            Address::factory()->create($addressData);
            Address::factory()->create($addressData);
        }

        $duplicates = collect(['DUP-ADDR-1', 'DUP-ADDR-2'])->map(function ($receiptNo) use ($original) {
            $duplicate = Petition::factory()->create([
                'receipt_no' => $receiptNo,
                'user_id' => $this->user->user_id,
                'seat_id' => $this->seat->seat_id,
                'linked_petition_id' => $original->petition_id,
                'status' => Petition::STATUS_DUPLICATE,
            ]);

            foreach (['Complainant', 'Accused'] as $personType) {
                Address::factory()->create([
                    'petition_id' => $duplicate->petition_id,
                    'person_name' => $personType === 'Complainant' ? 'Riya Complainant' : 'Mohan Suspect',
                    'person_type' => $personType,
                    'address_type' => 'Permanent',
                    'full_address' => $personType === 'Complainant'
                        ? '16 Independent Complainant Road'
                        : '17 Independent Suspect Road',
                    'phone' => $personType === 'Complainant' ? '9000000001' : '9000000002',
                    'pincode' => '695033',
                ]);
            }

            return $duplicate;
        });

        foreach ($duplicates as $duplicate) {
            $response = $this->actingAs($this->user)->get(route('petitions.show', $duplicate->hashid));

            $response->assertOk();
            $html = $response->getContent();
            $this->assertSame(1, substr_count($html, '14 Complainant Software Road'));
            $this->assertSame(1, substr_count($html, '14 Suspect Software Road'));
            $this->assertSame(1, substr_count($html, '16 Independent Complainant Road'));
            $this->assertSame(1, substr_count($html, '17 Independent Suspect Road'));
        }
    }

    public function test_user_can_update_petition(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id, 
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'ORIGINAL-REC-101',
            'date_of_petition_received' => '2024-01-15'
        ]);
        
        $district = \App\Models\District::firstOrCreate(['district_name' => 'Thiruvananthapuram']);
        $department = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Police']);
        // Receipt Number and Date of Receipt are disabled and omitted from the update payload
        $updateData = [
            'concerned_district_id' => $district->district_id,
            'nature_of_petition' => 'Misuse of authority',
            'mode_of_petition_received' => 'Email',
            'description' => 'Updated description content',
            'accused' => [
                [
                    'name' => 'Jane Smith',
                    'entity_type' => 'Person',
                    'department_id' => $department->id,
                ]
            ]
        ];

        $response = $this->actingAs($this->user)->put(route('petitions.update', $petition->petition_id), $updateData);

        $response->assertRedirect(route('petitions.index', ['tab' => 'all']));
        $this->assertDatabaseHas('petitions', [
            'petition_id' => $petition->petition_id,
            'receipt_no' => 'ORIGINAL-REC-101',
            'date_of_petition_received' => '2024-01-15',
            'nature_of_petition' => 'Misuse of authority'
        ]);
    }

    public function test_user_can_delete_petition(): void
    {
        $petition = Petition::factory()->create(['user_id' => $this->user->user_id, 'seat_id' => $this->seat->seat_id]);

        $response = $this->actingAs($this->user)->delete(route('petitions.destroy', $petition->petition_id));

        $response->assertRedirect(route('petitions.index', ['tab' => 'all']));
        $this->assertSoftDeleted('petitions', ['petition_id' => $petition->petition_id]);
    }

    public function test_check_petition_no_endpoint(): void
    {
        $targetUser = User::factory()->create(['name' => 'Anudev S']);
        $targetSeat = Seat::factory()->create(['seat_name' => 'CPSP 2']);
        SeatUser::factory()->create([
            'user_id' => $targetUser->user_id,
            'seat_id' => $targetSeat->seat_id,
            'is_active' => true,
            'is_additional' => false,
        ]);

        Petition::factory()->create([
            'receipt_no' => 'EXIST-123',
            'seat_id' => $targetSeat->seat_id,
        ]);

        $response = $this->actingAs($this->user)->post(route('petitions.checkPetitionNo'), ['receipt_no' => 'EXIST-123']);
        $response->assertJson([
            'exists' => true,
            'seat_name' => 'CPSP 2',
            'user_name' => 'Anudev S',
            'message' => 'This Receipt Number already exists in CPSP 2 (Anudev S).',
        ]);

        $response = $this->actingAs($this->user)->post(route('petitions.checkPetitionNo'), ['receipt_no' => 'NEW-999']);
        $response->assertJson(['exists' => false, 'message' => null]);
    }

    public function test_duplicate_receipt_validation_error_contains_assigned_seat_and_user(): void
    {
        $officer = User::factory()->create(['name' => 'Sajeena S']);
        $cpsp5Seat = Seat::factory()->create(['seat_name' => 'CPSP 5']);
        SeatUser::factory()->create([
            'user_id' => $officer->user_id,
            'seat_id' => $cpsp5Seat->seat_id,
            'is_active' => true,
            'is_additional' => false,
        ]);

        $existing = Petition::factory()->create([
            'receipt_no' => 'REC-555/2026',
            'seat_id' => $cpsp5Seat->seat_id,
        ]);

        // Attempt to create petition with duplicate receipt_no
        $response = $this->actingAs($this->user)->post(route('petitions.store'), [
            'receipt_no' => 'REC-555/2026',
            'date_of_petition_received' => now()->toDateString(),
            'nature_of_petition' => 'Bribery',
            'mode_of_petition_received' => 'Direct',
            'description' => 'Duplicate attempt test',
            'concerned_district_id' => \App\Models\District::first()?->district_id ?? 1,
            'accused' => [
                ['name' => 'John Doe', 'department_id' => 1]
            ],
        ]);

        $response->assertSessionHasErrors(['receipt_no']);
        $errorMessage = session('errors')->first('receipt_no');
        $this->assertStringContainsString('CPSP 5', $errorMessage);
        $this->assertStringContainsString('Sajeena S', $errorMessage);
    }

    public function test_user_can_filter_petitions_by_nature_and_mode(): void
    {
        Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'nature_of_petition' => 'Bribery',
            'mode_of_petition_received' => 'Direct'
        ]);
        Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'nature_of_petition' => 'Serious negligence',
            'mode_of_petition_received' => 'Email'
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', ['nature_of_petition' => 'Bribery']));
        $response->assertStatus(200);
        $this->assertCount(1, $response->viewData('petitions'));

        $response = $this->actingAs($this->user)->get(route('petitions.index', ['mode_of_petition' => 'Email']));
        $response->assertStatus(200);
        $this->assertCount(1, $response->viewData('petitions'));
    }

    public function test_user_can_filter_petitions_by_date_range(): void
    {
        Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'date_of_petition_received' => '2024-01-01'
        ]);
        Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'date_of_petition_received' => '2024-02-01'
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'date_from' => '2024-01-01',
            'date_to' => '2024-01-15'
        ]));
        $response->assertStatus(200);
        $this->assertCount(1, $response->viewData('petitions'));
    }

    public function test_user_can_export_petitions_to_excel(): void
    {
        Petition::factory()->create(['user_id' => $this->user->user_id, 'seat_id' => $this->seat->seat_id]);

        $response = $this->actingAs($this->user)->get(route('petitions.export'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.ms-excel');
        $response->assertHeader('Content-Disposition', 'attachment; filename="petitions_report_all_'.date('Y-m-d').'.xls"');
    }

    public function test_future_dates_are_rejected_in_date_filter(): void
    {
        $tomorrow = now()->addDay()->format('Y-m-d');
        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'date_from' => $tomorrow,
            'date_to' => $tomorrow
        ]));
        $response->assertSessionHasErrors(['date_from', 'date_to']);
    }

    public function test_date_to_earlier_than_date_from_is_rejected(): void
    {
        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'date_from' => '2024-05-10',
            'date_to' => '2024-05-01'
        ]));
        $response->assertSessionHasErrors(['date_to']);
    }

    public function test_decisions_tab_sent_to_govt_shows_recommendation_subnav_and_counts(): void
    {
        $petition1 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction'
        ]);

        $petition2 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition2->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => 'Report with Recommendations'
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'tab' => 'decisions',
            'status' => 'Sent to Govt'
        ]));

        $response->assertStatus(200);
        $response->assertSee('17 A Sanction');
        $response->assertSee('Report with Recommendations');
        $response->assertSee('No Recommendations');
        
        $govtRecCounts = $response->viewData('govtRecCounts');
        $this->assertEquals(2, $govtRecCounts['All']);
        $this->assertEquals(1, $govtRecCounts['17 A Sanction']);
        $this->assertEquals(1, $govtRecCounts['Report with Recommendations']);
        $this->assertEquals(0, $govtRecCounts['No Recommendations']);
    }

    public function test_decisions_tab_filters_by_recommendation_type(): void
    {
        $petition1 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction'
        ]);

        $petition2 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition2->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => 'Report with Recommendations'
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'tab' => 'decisions',
            'status' => 'Sent to Govt',
            'recommendation_type' => '17 A Sanction'
        ]));

        $response->assertStatus(200);
        $petitions = $response->viewData('petitions');
        $this->assertCount(1, $petitions);
        $this->assertEquals($petition1->petition_id, $petitions->first()->petition_id);
    }

    public function test_petition_list_displays_final_sent_to_govt_without_recommendation_type(): void
    {
        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction'
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'tab' => 'decisions',
            'status' => 'Sent to Govt'
        ]));

        $response->assertStatus(200);
        $response->assertSee('Final: Sent to Govt');
        $response->assertDontSee('(' . '17 A Sanction' . ')');
    }

    public function test_decision_counts_exclude_soft_deleted_and_prevent_duplicate_counts(): void
    {
        $petition1 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        // Soft-deleted decision on petition 1 (e.g. from previous pullback)
        $oldDecision = \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => null,
        ]);
        $oldDecision->delete();

        // Active decision on petition 1
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction',
        ]);

        // Petition 2 with active decision
        $petition2 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition2->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => 'Report with Recommendations',
        ]);

        $response = $this->actingAs($this->user)->get(route('petitions.index', [
            'tab' => 'decisions',
        ]));

        $response->assertStatus(200);

        $unifiedCounts = $response->viewData('unifiedCounts');
        $decisionCounts = $response->viewData('decisionCounts');
        $govtRecCounts = $response->viewData('govtRecCounts');

        // Only 2 petitions exist; counts must be exactly 2, not 3
        $this->assertEquals(2, $unifiedCounts['all']);
        $this->assertEquals(2, $unifiedCounts['decisions']);

        $this->assertEquals(2, $decisionCounts['All']);
        $this->assertEquals(2, $decisionCounts['Sent to Govt']);
        $this->assertEquals(0, $decisionCounts['VC']);
        $this->assertEquals(0, $decisionCounts['Closed']);
        $this->assertEquals(0, $decisionCounts['Sent to SPC']);

        $this->assertEquals(2, $govtRecCounts['All']);
        $this->assertEquals(1, $govtRecCounts['17 A Sanction']);
        $this->assertEquals(1, $govtRecCounts['Report with Recommendations']);
        $this->assertEquals(0, $govtRecCounts['No Recommendations']);
    }

    public function test_master_reports_filters_by_sent_to_govt_and_recommendation_type(): void
    {
        $petition1 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction',
        ]);

        $petition2 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition2->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => 'Report with Recommendations',
        ]);

        // Filter by 17 A Sanction
        $response = $this->actingAs($this->user)->get(route('petitions.reports', [
            'status' => 'Sent to Govt',
            'recommendation_type' => '17 A Sanction',
        ]));

        $response->assertStatus(200);
        $response->assertSee('Final: Sent to Govt');
        $response->assertDontSee('(' . '17 A Sanction' . ')');
        $petitions = $response->viewData('petitions');
        $this->assertCount(1, $petitions);
        $this->assertEquals($petition1->petition_id, $petitions->first()->petition_id);

        // Filter by All Recommendation Types
        $responseAll = $this->actingAs($this->user)->get(route('petitions.reports', [
            'status' => 'Sent to Govt',
            'recommendation_type' => 'All Recommendation Types',
        ]));

        $responseAll->assertStatus(200);
        $petitionsAll = $responseAll->viewData('petitions');
        $this->assertCount(2, $petitionsAll);
    }

    public function test_excel_export_respects_recommendation_type_filter_and_includes_column(): void
    {
        $petition1 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition1->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => '17 A Sanction',
        ]);

        $petition2 = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'status' => Petition::STATUS_SENT_TO_GOVT,
            'is_cpsp_processed' => true,
        ]);
        \App\Models\Decision::factory()->create([
            'petition_id' => $petition2->petition_id,
            'final_decision' => 'Sent to Govt',
            'govt_recommendation_type' => 'Report with Recommendations',
        ]);

        // Export filtered by 17 A Sanction
        $response = $this->actingAs($this->user)->get(route('petitions.export', [
            'status' => 'Sent to Govt',
            'recommendation_type' => '17 A Sanction',
        ]));

        $response->assertStatus(200);
        $content = $response->getContent();

        $this->assertStringContainsString('Recommendation Type', $content);
        $this->assertStringContainsString($petition1->receipt_no, $content);
        $this->assertStringContainsString('17 A Sanction', $content);
        $this->assertStringNotContainsString($petition2->receipt_no, $content);

        // Custom Export specifying custom_columns
        $responseCustom = $this->actingAs($this->user)->get(route('petitions.export', [
            'status' => 'Sent to Govt',
            'custom_columns' => ['Receipt No', 'Decision', 'Recommendation Type'],
        ]));

        $responseCustom->assertStatus(200);
        $customContent = $responseCustom->getContent();
        $this->assertStringContainsString('<th>Recommendation Type</th>', $customContent);
        $this->assertStringContainsString('17 A Sanction', $customContent);
        $this->assertStringContainsString('Report with Recommendations', $customContent);
    }

    public function test_excel_export_includes_petitions_processed_today_even_if_received_earlier(): void
    {
        $yesterday = now()->subDays(2)->format('Y-m-d');
        $today = now()->format('Y-m-d');

        // Petition 1: Received 2 days ago, but processed today
        $petitionProcessedToday = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-PROC-TODAY-001',
            'date_of_petition_received' => $yesterday,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        // Petition 2: Received 2 days ago, and NOT processed today (processed 2 days ago)
        $petitionProcessedEarlier = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-PROC-OLD-002',
            'date_of_petition_received' => $yesterday,
            'is_cpsp_processed' => true,
            'processed_at' => now()->subDays(2),
        ]);

        // Petition 3: Received today, processed today
        $petitionReceivedToday = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-RCVD-TODAY-003',
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        // Query Excel export for today
        $response = $this->actingAs($this->user)->get(route('petitions.export', [
            'date_from' => $today,
            'date_to' => $today,
        ]));

        $response->assertStatus(200);
        $content = $response->getContent();

        // Must include 'Processed Date' column header
        $this->assertStringContainsString('Processed Date', $content);

        // Petition received earlier but processed today MUST be included
        $this->assertStringContainsString('RCPT-PROC-TODAY-001', $content);

        // Petition received today MUST be included
        $this->assertStringContainsString('RCPT-RCVD-TODAY-003', $content);

        // Petition received earlier and processed earlier MUST NOT be included
        $this->assertStringNotContainsString('RCPT-PROC-OLD-002', $content);
    }

    public function test_excel_export_suspect_address_and_department_formatting(): void
    {
        $deptRevenue = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Revenue Department']);
        $deptPolice = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'Police Department']);

        $petition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-SUSPECT-TEST-001',
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        // Suspect 1: Has Department and Address
        \App\Models\Address::create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Suspect With Dept And Addr',
            'person_type' => 'Accused',
            'entity_type' => 'Person',
            'department_id' => $deptRevenue->id,
            'full_address' => 'TC 10/20 Kowdiar',
            'district_id' => null,
            'pincode' => '695003',
        ]);

        // Suspect 2: Has Department but NO address (placeholder "Not provided")
        \App\Models\Address::create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Suspect With Dept Only',
            'person_type' => 'Accused',
            'entity_type' => 'Person',
            'department_id' => $deptPolice->id,
            'full_address' => 'Not provided',
            'district_id' => null,
            'pincode' => null,
        ]);

        // Suspect 3: Has Address but NO department
        \App\Models\Address::create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Suspect With Addr Only',
            'person_type' => 'Accused',
            'entity_type' => 'Person',
            'department_id' => null,
            'full_address' => 'MG Road Ernakulam',
            'district_id' => null,
            'pincode' => null,
        ]);

        // Suspect 4: Neither address nor department
        \App\Models\Address::create([
            'petition_id' => $petition->petition_id,
            'person_name' => 'Suspect With Neither',
            'person_type' => 'Accused',
            'entity_type' => 'Person',
            'department_id' => null,
            'full_address' => 'Not provided',
            'district_id' => null,
            'pincode' => null,
        ]);

        // Standard Export (includes Suspect Name & Address)
        $response = $this->actingAs($this->user)->get(route('petitions.export', [
            'search' => 'RCPT-SUSPECT-TEST-001',
        ]));

        $response->assertStatus(200);
        $content = $response->getContent();

        // 1. "Not Provided" or "Not provided" MUST NOT be present
        $this->assertStringNotContainsString('Not provided', $content);
        $this->assertStringNotContainsString('Not Provided', $content);

        // 2. Suspect 1 (Both): must display department and address, with address appearing before department
        $this->assertStringContainsString('Suspect With Dept And Addr', $content);
        $this->assertStringContainsString('Department: Revenue Department', $content);
        $this->assertStringContainsString('TC 10/20 Kowdiar - 695003', $content);
        $addrPos = strpos($content, 'TC 10/20 Kowdiar - 695003');
        $deptPos = strpos($content, 'Department: Revenue Department');
        $this->assertLessThan($deptPos, $addrPos, 'Address, district, and PIN code must appear before Department name in Excel export.');

        // 3. Suspect 2 (Dept only): must display department
        $this->assertStringContainsString('Suspect With Dept Only', $content);
        $this->assertStringContainsString('Department: Police Department', $content);

        // 4. Suspect 3 (Addr only): must display address
        $this->assertStringContainsString('Suspect With Addr Only', $content);
        $this->assertStringContainsString('MG Road Ernakulam', $content);

        // 5. Suspect 4 (Neither): must display name only without bogus placeholders
        $this->assertStringContainsString('Suspect With Neither', $content);

        // Custom Export with 'Suspect Address' column
        $responseCustom = $this->actingAs($this->user)->get(route('petitions.export', [
            'search' => 'RCPT-SUSPECT-TEST-001',
            'custom_columns' => ['Receipt No', 'Suspect Address'],
        ]));

        $responseCustom->assertStatus(200);
        $customContent = $responseCustom->getContent();

        $this->assertStringNotContainsString('Not provided', $customContent);
        $this->assertStringNotContainsString('Not Provided', $customContent);
        $this->assertStringContainsString('Department: Revenue Department', $customContent);
        $this->assertStringContainsString('TC 10/20 Kowdiar - 695003', $customContent);
        $customAddrPos = strpos($customContent, 'TC 10/20 Kowdiar - 695003');
        $customDeptPos = strpos($customContent, 'Department: Revenue Department');
        $this->assertLessThan($customDeptPos, $customAddrPos, 'Address, district, and PIN code must appear before Department name in custom Suspect Address export.');
        $this->assertStringContainsString('Department: Police Department', $customContent);
        $this->assertStringContainsString('MG Road Ernakulam', $customContent);
    }

    public function test_master_reports_mode_of_receipt_dropdown_options_and_filtering(): void
    {
        $response = $this->actingAs($this->user)->get(route('petitions.reports'));
        $response->assertStatus(200);

        // Verify all reference modes are present in the dropdown with proper labels
        $expectedModes = [
            'Email' => 'Email',
            'Whatsapp' => 'Whatsapp',
            'Tollfree' => 'Tollfree',
            'Direct' => 'Direct',
            'Unit' => 'Unit',
            'Tapal' => 'Tapal',
            'iaps' => 'iAPS',
            'Government' => 'Government',
            'others' => 'Others',
        ];

        foreach ($expectedModes as $val => $label) {
            $response->assertSee('<option value="' . $val . '"', false);
            $response->assertSee($label, false);
        }

        // Test filtering by newly added modes
        $unitPetition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-UNIT-MODE-001',
            'mode_of_petition_received' => 'Unit',
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        $tapalPetition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-TAPAL-MODE-001',
            'mode_of_petition_received' => 'Tapal',
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        $iapsPetition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-IAPS-MODE-001',
            'mode_of_petition_received' => 'iaps',
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        $govtPetition = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-GOVT-MODE-001',
            'mode_of_petition_received' => 'Government',
            'is_cpsp_processed' => true,
            'processed_at' => now(),
        ]);

        // Filter Unit
        $resUnit = $this->actingAs($this->user)->get(route('petitions.reports', ['mode_of_petition' => 'Unit']));
        $resUnit->assertStatus(200);
        $resUnit->assertSee('RCPT-UNIT-MODE-001');
        $resUnit->assertDontSee('RCPT-TAPAL-MODE-001');
        $resUnit->assertDontSee('RCPT-GOVT-MODE-001');

        // Filter Tapal
        $resTapal = $this->actingAs($this->user)->get(route('petitions.reports', ['mode_of_petition' => 'Tapal']));
        $resTapal->assertStatus(200);
        $resTapal->assertSee('RCPT-TAPAL-MODE-001');
        $resTapal->assertDontSee('RCPT-UNIT-MODE-001');
        $resTapal->assertDontSee('RCPT-GOVT-MODE-001');

        // Filter iAPS
        $resIaps = $this->actingAs($this->user)->get(route('petitions.reports', ['mode_of_petition' => 'iaps']));
        $resIaps->assertStatus(200);
        $resIaps->assertSee('RCPT-IAPS-MODE-001');
        $resIaps->assertDontSee('RCPT-UNIT-MODE-001');
        $resIaps->assertDontSee('RCPT-GOVT-MODE-001');

        // Filter Government
        $resGovt = $this->actingAs($this->user)->get(route('petitions.reports', ['mode_of_petition' => 'Government']));
        $resGovt->assertStatus(200);
        $resGovt->assertSee('RCPT-GOVT-MODE-001');
        $resGovt->assertDontSee('RCPT-UNIT-MODE-001');
        $resGovt->assertDontSee('RCPT-TAPAL-MODE-001');
        $resGovt->assertDontSee('RCPT-IAPS-MODE-001');

        // Export Excel with Government filter
        $resExportGovt = $this->actingAs($this->user)->get(route('petitions.export', ['mode_of_petition' => 'Government']));
        $resExportGovt->assertStatus(200);
        $this->assertStringContainsString('RCPT-GOVT-MODE-001', $resExportGovt->getContent());
        $this->assertStringNotContainsString('RCPT-UNIT-MODE-001', $resExportGovt->getContent());
        $this->assertStringNotContainsString('RCPT-TAPAL-MODE-001', $resExportGovt->getContent());
    }

    public function test_petition_can_be_created_and_updated_with_government_mode(): void
    {
        $district = District::firstOrCreate(['district_name' => 'Thiruvananthapuram']);
        $dept = \App\Models\DepartmentList::firstOrCreate(['department_name' => 'General Administration']);

        $postData = [
            'receipt_no' => 'RCPT-GOVT-CREATE-001',
            'date_of_petition_received' => now()->format('Y-m-d'),
            'concerned_district_id' => $district->district_id,
            'nature_of_petition' => 'Bribery',
            'mode_of_petition_received' => 'Government',
            'description' => 'Test petition with government mode',
            'complainants' => [
                ['name' => 'Govt Complainant', 'phone' => '9876543210']
            ],
            'accused' => [
                ['name' => 'Accused Officer', 'department_id' => $dept->id]
            ],
        ];

        $res = $this->actingAs($this->user)->post(route('petitions.store'), $postData);
        $res->assertSessionHasNoErrors();

        $petition = Petition::where('receipt_no', 'RCPT-GOVT-CREATE-001')->first();
        $this->assertNotNull($petition);
        $this->assertEquals('Government', $petition->mode_of_petition_received);

        // Verify show page displays Government
        $showRes = $this->actingAs($this->user)->get(route('petitions.show', $petition));
        $showRes->assertStatus(200);
        $showRes->assertSee('Government');

        // Update petition
        $updateData = [
            'concerned_district_id' => $district->district_id,
            'nature_of_petition' => 'Misuse of authority',
            'mode_of_petition_received' => 'Government',
            'description' => 'Updated petition with government mode',
            'accused' => [
                ['name' => 'Accused Officer', 'department_id' => $dept->id]
            ],
        ];

        $updateRes = $this->actingAs($this->user)->put(route('petitions.update', $petition), $updateData);
        $updateRes->assertSessionHasNoErrors();

        $petition->refresh();
        $this->assertEquals('Government', $petition->mode_of_petition_received);
    }

    public function test_reports_table_and_excel_export_are_synchronized_with_date_and_statuses(): void
    {
        $today = now()->format('Y-m-d');
        $yesterday = now()->subDays(2)->format('Y-m-d');

        // 1. Inward pending petition (unprocessed by CPSP)
        $inwardPending = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-INWARD-PENDING-99',
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => false,
            'status' => Petition::STATUS_RECEIVED,
        ]);

        // 2. Processed received petition
        $processedReceived = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-PROCESSED-REC-99',
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
            'status' => Petition::STATUS_RECEIVED,
        ]);

        // 3. Processed petition (received earlier, processed today)
        $processedToday = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-PROCESSED-TODAY-99',
            'date_of_petition_received' => $yesterday,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
            'status' => Petition::STATUS_FORWARDED,
        ]);

        // 4. Duplicate linked petition processed today
        $duplicate = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-DUPLICATE-LINKED-99',
            'linked_petition_id' => $processedToday->petition_id,
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
            'status' => Petition::STATUS_DUPLICATE,
        ]);

        // Case A: Default request without include_duplicates (matches Dashboard unique count)
        $tableResponse = $this->actingAs($this->user)->get(route('petitions.reports', [
            'date_from' => $today,
            'date_to' => $today,
        ]));
        $tableResponse->assertStatus(200);
        $tableContent = $tableResponse->getContent();

        $exportResponse = $this->actingAs($this->user)->get(route('petitions.export', [
            'date_from' => $today,
            'date_to' => $today,
        ]));
        $exportResponse->assertStatus(200);
        $exportContent = $exportResponse->getContent();

        // Processed petitions are in both table and export, inward unprocessed petitions are excluded
        $this->assertStringNotContainsString('RCPT-INWARD-PENDING-99', $tableContent);
        $this->assertStringNotContainsString('RCPT-INWARD-PENDING-99', $exportContent);
        $this->assertStringContainsString('RCPT-PROCESSED-REC-99', $tableContent);
        $this->assertStringContainsString('RCPT-PROCESSED-REC-99', $exportContent);
        $this->assertStringContainsString('RCPT-PROCESSED-TODAY-99', $tableContent);
        $this->assertStringContainsString('RCPT-PROCESSED-TODAY-99', $exportContent);

        // Duplicate row is excluded from standalone rows (displayed as badge on original)
        $this->assertStringNotContainsString('<td>RCPT-DUPLICATE-LINKED-99</td>', $tableContent);
        $this->assertStringNotContainsString('RCPT-DUPLICATE-LINKED-99', $exportContent);

        // Case B: With include_duplicates=1 (both table and export include duplicate row)
        $tableDupResponse = $this->actingAs($this->user)->get(route('petitions.reports', [
            'date_from' => $today,
            'date_to' => $today,
            'include_duplicates' => 1,
        ]));
        $tableDupResponse->assertStatus(200);
        $tableDupContent = $tableDupResponse->getContent();

        $exportDupResponse = $this->actingAs($this->user)->get(route('petitions.export', [
            'date_from' => $today,
            'date_to' => $today,
            'include_duplicates' => 1,
        ]));
        $exportDupResponse->assertStatus(200);
        $exportDupContent = $exportDupResponse->getContent();

        // All processed petitions including duplicate row are in both, inward pending remains excluded
        $this->assertStringNotContainsString('RCPT-INWARD-PENDING-99', $tableDupContent);
        $this->assertStringNotContainsString('RCPT-INWARD-PENDING-99', $exportDupContent);
        $this->assertStringContainsString('RCPT-DUPLICATE-LINKED-99', $tableDupContent);
        $this->assertStringContainsString('RCPT-DUPLICATE-LINKED-99', $exportDupContent);
    }

    public function test_master_reports_strictly_excludes_unprocessed_inward_petitions(): void
    {
        $today = now()->format('Y-m-d');

        // Unprocessed Inward petition
        $inwardUnprocessed = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-RAW-INWARD-001',
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => false,
            'status' => Petition::STATUS_RECEIVED,
        ]);

        // Processed CPSP petition
        $cpspProcessed = Petition::factory()->create([
            'user_id' => $this->user->user_id,
            'seat_id' => $this->seat->seat_id,
            'receipt_no' => 'RCPT-CPSP-PROCESSED-002',
            'date_of_petition_received' => $today,
            'is_cpsp_processed' => true,
            'processed_at' => now(),
            'status' => Petition::STATUS_RECEIVED,
        ]);

        // Reports View
        $reportsResponse = $this->actingAs($this->user)->get(route('petitions.reports', [
            'date_from' => $today,
            'date_to' => $today,
        ]));
        $reportsResponse->assertStatus(200);
        $reportsResponse->assertSee('RCPT-CPSP-PROCESSED-002');
        $reportsResponse->assertDontSee('RCPT-RAW-INWARD-001');

        // Export View
        $exportResponse = $this->actingAs($this->user)->get(route('petitions.export', [
            'date_from' => $today,
            'date_to' => $today,
        ]));
        $exportResponse->assertStatus(200);
        $exportContent = $exportResponse->getContent();
        $this->assertStringContainsString('RCPT-CPSP-PROCESSED-002', $exportContent);
        $this->assertStringNotContainsString('RCPT-RAW-INWARD-001', $exportContent);
    }
}
