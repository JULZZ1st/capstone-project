<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionEvidence;
use App\Models\ContributionItem;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DonationsPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_log_a_cash_contribution(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 750,
            'payment_method' => 'cash',
            ...$this->cashDocuments(750),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect(route('donations.index'));
        $this->assertDatabaseHas('contributions', [
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => config('donations.default_status.cash'),
            'amount' => 750,
            'payment_method' => 'cash',
            'created_by' => $user->id,
        ]);
    }

    public function test_contribution_photo_is_optional_and_served_only_to_authorized_users(): void
    {
        Storage::fake('local');
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 250,
            ...$this->cashDocuments(250),
            'payment_method' => 'cash',
            'photo' => UploadedFile::fake()->createWithContent(
                'donation.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII='),
            ),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $contribution = Contribution::query()->firstOrFail();
        $this->assertNotNull($contribution->photo_path);
        Storage::disk('local')->assertExists($contribution->photo_path);

        $this->actingAs($user)->get(route('donations.photo', $contribution))->assertOk();
        $viewerRole = Role::query()->firstOrCreate(
            ['name' => 'viewer'],
            ['display_name' => 'Viewer', 'description' => 'Read-only test role.'],
        );
        $viewer = User::factory()->create(['role_id' => $viewerRole->id]);
        $this->actingAs($viewer)->get(route('donations.photo', $contribution))->assertForbidden();
    }

    public function test_campaign_features_are_removed_while_legacy_fund_request_references_are_preserved(): void
    {
        $this->assertTrue(Schema::hasTable('campaigns'));
        $this->assertTrue(Schema::hasColumn('contributions', 'campaign_id'));
        $this->assertTrue(Schema::hasColumn('cash_disbursements', 'supporting_reference'));
    }

    public function test_donations_portal_shows_live_search_and_donation_type_filter(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('donations.index'));

        $response->assertOk()
            ->assertSee('Search donations')
            ->assertDontSee('All types')
            ->assertSee('All statuses')
            ->assertSee('aria-label="Donation status"', false)
            ->assertSee('data-donation-live-search', false)
            ->assertSee('aria-label="Donation type"', false)
            ->assertSee('aria-label="Date from"', false)
            ->assertSee('aria-label="Date to"', false)
            ->assertSee('aria-label="Donor"', false)
            ->assertSee('All Donations')
            ->assertSee('Monetary Donations')
            ->assertSee('Non-Monetary Donations')
            ->assertSee('data-donation-live-filter', false)
            ->assertDontSee('Cash starts as Pending')
            ->assertDontSee('Reset filters')
            ->assertDontSee('Campaign')
            ->assertDontSee('Total Contributions')
            ->assertDontSee('Log New Contribution')
            ->assertDontSee('<<div', false);
    }

    public function test_donation_rows_show_persisted_statuses_and_document_reasons_for_admin_and_staff(): void
    {
        $admin = User::factory()->create(['role_id' => $this->role('admin')->id]);
        $staff = User::factory()->create(['role_id' => $this->role('staff')->id]);
        $donor = $this->donor(['full_name' => 'Status Preview Donor']);

        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 100, 'payment_method' => 'cash', 'receipt_number' => 'DON-PENDING-001', 'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'in_kind', 'status' => 'received',
            'receipt_number' => 'DON-RECEIVED-001', 'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => 200, 'payment_method' => 'cash', 'receipt_number' => 'DON-VERIFIED-001', 'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'rejected',
            'amount' => 300, 'payment_method' => 'cash', 'receipt_number' => 'DON-REJECTED-001', 'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 400, 'payment_method' => 'cash', 'receipt_number' => 'DON-DOCS-001', 'received_at' => now(),
            'document_request_reason' => 'Missing Certificate of Acceptance',
            'document_review_status' => 'missing_deed_admin_review',
            'deed_declined' => true,
            'deed_decline_reason' => 'Donor requested more time to provide the deed.',
        ]);

        foreach ([$admin, $staff] as $viewer) {
            $this->actingAs($viewer)->get(route('donations.index'))
                ->assertOk()
                ->assertSee('Pending Verification')
                ->assertSee('Verified')
                ->assertSee('Rejected')
                ->assertSee('Needs Documents')
                ->assertSee('Missing Certificate of Acceptance')
                ->assertSee('title="Missing Certificate of Acceptance"', false)
                ->assertDontSee('Rejected because', false);
        }

        $this->actingAs($staff)->get(route('donations.index'))
            ->assertDontSee('Upload Deed')
            ->assertSee('data-donation-status="pending"', false);
    }

    public function test_donation_status_filters_preserve_the_existing_search_and_type_workflow(): void
    {
        $staff = User::factory()->create(['role_id' => $this->role('staff')->id]);
        $donor = $this->donor(['full_name' => 'Filter Status Donor']);
        $pending = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 100, 'payment_method' => 'cash', 'receipt_number' => 'FILTER-STATUS-PENDING', 'received_at' => now(),
        ]);
        $received = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'in_kind', 'status' => 'received',
            'receipt_number' => 'FILTER-STATUS-RECEIVED', 'received_at' => now(),
        ]);
        $verified = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => 200, 'payment_method' => 'cash', 'receipt_number' => 'FILTER-STATUS-VERIFIED', 'received_at' => now(),
        ]);
        $documents = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 300, 'payment_method' => 'cash', 'receipt_number' => 'FILTER-STATUS-DOCS', 'received_at' => now(),
            'document_request_reason' => 'Certificate of Acceptance is required.',
        ]);

        $this->actingAs($staff)->get(route('donations.index', ['status' => 'pending_verification', 'search' => 'Filter Status']))
            ->assertOk()
            ->assertSee($pending->receipt_number)
            ->assertSee($received->receipt_number)
            ->assertDontSee($verified->receipt_number)
            ->assertDontSee($documents->receipt_number);

        $this->actingAs($staff)->get(route('donations.index', ['status' => 'needs_documents', 'type' => 'cash']))
            ->assertOk()
            ->assertSee($documents->receipt_number)
            ->assertDontSee($pending->receipt_number)
            ->assertDontSee($verified->receipt_number);

        $this->actingAs($staff)->get(route('donations.index', ['status' => 'verified']))
            ->assertOk()
            ->assertSee($verified->receipt_number)
            ->assertDontSee($pending->receipt_number)
            ->assertDontSee($documents->receipt_number);
    }

    public function test_donation_type_filter_combines_with_search_and_is_kept_in_pagination(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor(['full_name' => 'Type Filter Donor']);
        $cash = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $user->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 200, 'payment_method' => 'cash', 'receipt_number' => 'TYPE-SEARCH-CASH', 'received_at' => now(),
        ]);
        $inKind = $this->inKindContribution($donor, [
            'receipt_number' => 'TYPE-SEARCH-KIND', 'notes' => 'type-search-keyword',
        ]);

        $this->actingAs($user)->get(route('donations.index', ['search' => 'type-search-keyword', 'type' => 'in_kind']))
            ->assertOk()
            ->assertSee($inKind->receipt_number)
            ->assertDontSee($cash->receipt_number)
            ->assertSee('selected', false);

        $this->actingAs($user)->get(route('donations.index', ['search' => 'type-search-keyword', 'type' => 'cash']))
            ->assertOk()
            ->assertDontSee($cash->receipt_number)
            ->assertDontSee($inKind->receipt_number);

        $paginationUser = User::factory()->create();
        for ($index = 1; $index <= 12; $index++) {
            Contribution::query()->create([
                'donor_id' => $donor->id, 'created_by' => $paginationUser->id, 'type' => 'cash', 'status' => 'pending',
                'amount' => 10, 'payment_method' => 'cash', 'received_at' => now()->addSeconds($index),
            ]);
        }

        $page = $this->actingAs($paginationUser)->get(route('donations.index', ['type' => 'cash']))->assertOk();
        $page->assertSee('type=cash&amp;page=2', false);
    }

    public function test_portal_totals_keep_verified_in_kind_estimates_separate_from_cash(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor();
        $verifiedCash = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $user->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => 5000, 'payment_method' => 'cash', 'received_at' => now(),
        ]);
        $inKind = $this->inKindContribution($donor, ['status' => 'verified']);
        $inKind->items()->create([
            'name' => 'Rice', 'category' => 'food', 'quantity' => 10, 'unit' => 'sack', 'condition' => 'new', 'estimated_value' => 5000,
        ]);

        $this->actingAs($user)->get(route('donations.index'))
            ->assertOk()
            ->assertSee('Actual Monetary Contributions')
            ->assertSee('Estimated In-Kind Value')
            ->assertSee('Informational valuation only; excluded from cash totals.')
            ->assertSee('Non-Monetary');
    }

    public function test_financial_ledger_excludes_verified_in_kind_estimates(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor();
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $user->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => 5000, 'payment_method' => 'cash', 'received_at' => now(),
        ]);
        $inKind = $this->inKindContribution($donor, ['status' => 'verified']);
        $inKind->items()->create([
            'name' => 'Rice', 'category' => 'food', 'quantity' => 10, 'unit' => 'sack', 'condition' => 'new', 'estimated_value' => 5000,
        ]);

        $report = app(\App\Services\Reports\FinancialLedgerReportBuilder::class)->build(now()->year, now()->month);

        $this->assertSame(5000.0, $report['summary']['verified_total']);
        $this->assertCount(1, $report['ledger']);
    }

    public function test_donations_portal_can_filter_only_pending_cash_for_verification(): void
    {
        $user = User::factory()->create();
        $donor = $this->donor();

        $pendingCash = Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $user->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 125,
            'payment_method' => 'cash',
            'receipt_number' => 'FILTER-PENDING-CASH',
            'received_at' => now(),
        ]);
        $verifiedCash = Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $user->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 350,
            'payment_method' => 'cash',
            'receipt_number' => 'FILTER-VERIFIED-CASH',
            'received_at' => now(),
        ]);
        Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $user->id,
            'type' => 'in_kind',
            'status' => 'received',
            'received_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('donations.index', [
            'type' => 'cash',
            'status' => 'pending',
        ]));

        $response->assertOk()
            ->assertSee($pendingCash->receipt_number)
            ->assertDontSee($verifiedCash->receipt_number);
    }

    public function test_donation_portal_filters_in_kind_contributions_by_date_donor_item_and_category(): void
    {
        $user = User::factory()->create();
        $matchingDonor = $this->donor(['full_name' => 'Filter Match Donor']);
        $otherDonor = $this->donor(['full_name' => 'Filter Other Donor']);

        $matching = $this->inKindContribution($matchingDonor, [
            'receipt_number' => 'DON-FILTER-MATCH',
            'received_at' => '2026-11-15',
        ]);
        $matching->items()->create([
            'name' => 'Filter Rice',
            'category' => 'food_relief',
            'quantity' => 2,
            'unit' => 'sack',
            'condition' => 'new',
        ]);

        $other = $this->inKindContribution($otherDonor, [
            'receipt_number' => 'DON-FILTER-OTHER',
            'received_at' => '2026-10-15',
        ]);
        $other->items()->create([
            'name' => 'Filter Bandages',
            'category' => 'medical_health',
            'quantity' => 2,
            'unit' => 'box',
            'condition' => 'new',
        ]);

        $this->actingAs($user)->get(route('donations.index', [
            'type' => 'in_kind', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30',
        ]))
            ->assertOk()
            ->assertSee($matching->receipt_number)
            ->assertDontSee($other->receipt_number);

        $this->actingAs($user)->get(route('donations.index', [
            'type' => 'in_kind', 'donor_id' => $matchingDonor->id,
        ]))->assertSee($matching->receipt_number)->assertDontSee($other->receipt_number);

        $this->actingAs($user)->get(route('donations.index', [
            'type' => 'in_kind', 'item' => 'Filter Rice',
        ]))->assertSee($matching->receipt_number)->assertDontSee($other->receipt_number);

        $this->actingAs($user)->get(route('donations.index', [
            'type' => 'in_kind', 'category' => 'food_relief',
        ]))->assertSee($matching->receipt_number)->assertDontSee($other->receipt_number);
    }

    public function test_donation_portal_rejects_invalid_filter_values(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('donations.index', [
                'date_from' => '2026-12-31',
                'date_to' => '2026-01-01',
                'category' => 'not-a-category',
                'donor_id' => 999999,
            ]))
            ->assertSessionHasErrors(['date_to', 'category', 'donor_id']);
    }

    public function test_donation_and_donor_management_are_separate_pages_with_back_navigation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('donations.index'))
            ->assertOk()
            ->assertSee(route('donations.type-selection'), false)
            ->assertSee(route('donors.index', ['from' => 'donations']), false)
            ->assertDontSee('log-contribution-dialog');

        $this->actingAs($user)->get(route('donations.create'))
            ->assertOk()
            ->assertSee('Back to Donations Portal')
            ->assertSee('Donor')
            ->assertSee('value="food"', false)
            ->assertSee('value="medicine"', false)
            ->assertSee('value="water"', false)
            ->assertSee('value="others"', false)
            ->assertSee('Specify Category')
            ->assertSee('(optional)')
            ->assertDontSee('What is the donation for?');

        $this->actingAs($user)->get(route('donors.index', ['from' => 'donations']))
            ->assertOk()
            ->assertSee('Back to Donations Portal');
    }

    public function test_add_donation_opens_a_type_picker_and_reuses_each_existing_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('donations.index'))
            ->assertOk()
            ->assertSee(route('donations.type-selection'), false);

        $this->actingAs($user)->get(route('donations.type-selection'))
            ->assertOk()
            ->assertSee('MONETARY DONATION')
            ->assertSee('NON-MONETARY DONATION')
            ->assertSee('Select Monetary Donation')
            ->assertSee('Select Non-Monetary Donation')
            ->assertSee(route('donations.create.type', 'cash'), false)
            ->assertSee(route('donations.create.type', 'in_kind'), false)
            ->assertSee(route('donations.index'), false);

        $this->actingAs($user)->get(route('donations.create.type', 'cash'))
            ->assertOk()
            ->assertSee('name="donation_type" value="cash"', false)
            ->assertSee('data-contribution-section="cash"', false)
            ->assertSee('Upload Certificate of Acceptance')
            ->assertSee('Upload Deed of Donation')
            ->assertSee('data-certificate-requirement', false)
            ->assertSee('Back to Donation Type Selection');

        $this->actingAs($user)->get(route('donations.create.type', 'in_kind'))
            ->assertOk()
            ->assertSee('name="donation_type" value="in_kind"', false)
            ->assertSee('data-contribution-section="in_kind"', false)
            ->assertSee('Back to Donation Type Selection');
    }

    public function test_anonymous_cash_and_in_kind_donations_reuse_one_system_donor(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'amount' => 250,
            'payment_method' => 'cash',
            ...$this->cashDocuments(250),
        ])->assertSessionDoesntHaveErrors();

        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'items' => [
                ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => 2, 'unit' => 'sack', 'condition' => 'new'],
            ],
        ])->assertSessionDoesntHaveErrors();

        $anonymous = Donor::query()->where('full_name', 'Anonymous')->sole();
        $this->assertSame(2, Contribution::query()->where('donor_id', $anonymous->id)->count());
        $this->assertSame(1, Donor::query()->where('full_name', 'Anonymous')->count());
        $inKind = Contribution::query()->where('type', 'in_kind')->firstOrFail();
        $item = ContributionItem::query()->where('contribution_id', $inKind->id)->firstOrFail();
        $this->assertDatabaseMissing('inventory_stock_movements', ['contribution_item_id' => $item->id]);
    }

    public function test_system_anonymous_placeholder_is_hidden_from_donor_management_and_selectors(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'amount' => 250,
            'payment_method' => 'cash',
            ...$this->cashDocuments(250),
        ])->assertSessionDoesntHaveErrors();

        $anonymous = Donor::query()->where('full_name', Donor::SYSTEM_PLACEHOLDER_NAME)->sole();

        $this->actingAs($user)
            ->get(route('donors.index'))
            ->assertOk()
            ->assertDontSee(Donor::SYSTEM_PLACEHOLDER_NAME);

        $this->actingAs($user)
            ->get(route('donations.create'))
            ->assertOk()
            ->assertDontSee('<option value="'.$anonymous->id.'"', false);

        $this->actingAs($user)
            ->get(route('donors.show', $anonymous))
            ->assertForbidden();
    }

    public function test_donor_select_displays_anonymous_when_the_empty_option_is_selected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('donations.create'))
            ->assertOk()
            ->assertSee('data-custom-select-empty-label="Anonymous donation"', false)
            ->assertSee('<option value="">Anonymous donation</option>', false);
    }

    public function test_donor_select_is_a_single_searchable_combobox(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('donations.create'))
            ->assertOk()
            ->assertSee('data-custom-select-combobox', false)
            ->assertSee('id="cash_donor_id"', false)
            ->assertSee('role="combobox"', false)
            ->assertDontSee('id="cash_donor_id-search"', false);
    }

    public function test_add_item_category_uses_the_custom_trigger_as_the_only_labeled_control(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('donations.create'))
            ->assertOk()
            ->assertSee('for="item_modal_category"', false)
            ->assertSee('id="item_modal_category"', false)
            ->assertSee('id="item_modal_category-native"', false)
            ->assertSee('class="sr-only pointer-events-none"', false);
    }

    public function test_admin_can_approve_a_pending_cash_contribution_from_donations_portal(): void
    {
        $adminRole = Role::query()->firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Admin', 'description' => 'Administers barangay operations.'],
        );
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $creator = User::factory()->create();
        $contribution = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => $creator->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 10000,
            'payment_method' => 'cash',
            'received_at' => now(),
        ]);

        $this->attachVerificationDocuments($contribution);
        $this->assertTrue($admin->can('verify', $contribution));

        $this->actingAs($admin)
            ->get(route('donations.index'))
            ->assertOk()
            ->assertSee('Verify Donation');

        $this->actingAs($admin)
            ->patch(route('donations.verify', $contribution))
            ->assertRedirect();

        $this->assertDatabaseHas('contributions', [
            'id' => $contribution->id,
            'status' => 'verified',
            'verified_by' => $admin->id,
        ]);
        $this->assertNotNull($contribution->fresh()->verified_at);
    }

    public function test_staff_can_log_a_bank_transfer_contribution_for_an_active_workspace_donor(): void
    {
        Storage::fake('local');
        $donor = $this->donor();
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 75000,
            'payment_method' => 'bank_transfer',
            'registered_bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'reference_number' => 'TRF-26001',
            'bank_deposit_date' => now()->toDateString(),
            'bank_transfer_proof' => [UploadedFile::fake()->create('deposit-slip.pdf', 20, 'application/pdf')],
            ...$this->cashDocuments(75000),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect(route('donations.index'));
        $this->assertDatabaseHas('contributions', [
            'donor_id' => $donor->id,
            'amount' => 75000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'TRF-26001',
            'registered_bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'created_by' => $staff->id,
        ]);
        $contribution = Contribution::query()->where('reference_number', 'TRF-26001')->firstOrFail();
        $this->assertSame(now()->toDateString(), $contribution->bank_deposit_date->toDateString());
        $proof = ContributionEvidence::query()->where('contribution_id', $contribution->id)->where('document_type', 'bank_transfer_proof')->firstOrFail();
        Storage::disk('local')->assertExists($proof->path);
    }

    public function test_cash_donations_below_five_thousand_do_not_require_additional_documents(): void
    {
        $donor = $this->donor();
        $staff = User::factory()->create();
        $documents = $this->cashDocuments(4000);
        unset($documents['certificate_of_acceptance']);

        $response = $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 4000,
            'payment_method' => 'cash',
            'received_at' => now()->toDateString(),
            ...$documents,
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('contributions', [
            'donor_id' => $donor->id,
            'amount' => 4000,
            'payment_method' => 'cash',
        ]);
    }

    public function test_staff_can_log_a_check_contribution_with_check_details_and_official_receipt(): void
    {
        Storage::fake('local');
        $donor = $this->donor();
        $staff = User::factory()->create();

        $response = $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 12500,
            'payment_method' => 'check',
            ...$this->cashDocuments(12500),
            'check_number' => 'CHK-1001',
            'instrument_type' => 'regular_cheque',
            'bank_name' => 'LANDBANK',
            'check_date' => now()->toDateString(),
            'check_photo' => UploadedFile::fake()->createWithContent(
                'check.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII='),
            ),
            'official_receipt_number' => 'OR-2026-1001',
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('contributions', [
            'payment_method' => 'check',
            'check_number' => 'CHK-1001',
            'bank_name' => 'LANDBANK',
            'official_receipt_number' => 'OR-2026-1001',
            'reference_number' => null,
        ]);
        $contribution = Contribution::query()->where('check_number', 'CHK-1001')->firstOrFail();
        $this->assertSame(now()->toDateString(), $contribution->check_date->toDateString());
        $checkPhoto = ContributionEvidence::query()->where('contribution_id', $contribution->id)->where('document_type', 'check_photo')->firstOrFail();
        Storage::disk('local')->assertExists($checkPhoto->path);
    }

    public function test_bank_transfer_requires_account_reference_deposit_date_and_proof(): void
    {
        $donor = $this->donor();
        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 900,
            'payment_method' => 'bank_transfer',
            ...$this->cashDocuments(900),
        ]);

        $response->assertSessionHasErrors([
            'registered_bank_account', 'reference_number', 'bank_deposit_date', 'bank_transfer_proof',
        ]);
        $this->assertDatabaseMissing('contributions', ['donor_id' => $donor->id, 'amount' => 900]);
    }

    public function test_check_requires_a_date_and_rejects_non_image_check_photos(): void
    {
        $donor = $this->donor();
        $staff = User::factory()->create();
        $response = $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 900,
            'payment_method' => 'check',
            'check_number' => 'CHK-MISSING-DATE',
            'bank_name' => 'BDO',
            ...$this->cashDocuments(900),
        ]);

        $response->assertSessionHasErrors('check_date');
        $this->assertDatabaseMissing('contributions', ['check_number' => 'CHK-MISSING-DATE']);

        $response = $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 900,
            'payment_method' => 'check',
            'check_number' => 'CHK-BAD-PHOTO',
            'bank_name' => 'BDO',
            'check_date' => now()->toDateString(),
            'check_photo' => UploadedFile::fake()->create('not-an-image.pdf', 20, 'application/pdf'),
            ...$this->cashDocuments(900),
        ]);

        $response->assertSessionHasErrors('check_photo');
        $this->assertDatabaseMissing('contributions', ['check_number' => 'CHK-BAD-PHOTO']);
    }

    public function test_inactive_donor_is_rejected_before_contribution_is_saved(): void
    {
        $donor = $this->donor(['status' => 'inactive']);

        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 75000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'TRF-INACTIVE-001',
        ]);

        $response->assertSessionHasErrors('donor_id');
        $this->assertDatabaseMissing('contributions', ['reference_number' => 'TRF-INACTIVE-001']);
    }

    public function test_cash_contribution_does_not_require_items(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 100,
            'payment_method' => 'gcash',
            'reference_number' => 'GC-1001',
            ...$this->cashDocuments(100),
            // No "items" key sent at all, mirroring a genuine cash submission.
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect(route('donations.index'));
        $this->assertSame(0, ContributionItem::query()->count());
    }

    public function test_cash_contribution_does_not_store_an_external_reference(): void
    {
        $contribution = $this->actingAs(User::factory()->create())
            ->post(route('donations.store'), [
                'donation_type' => 'cash',
                'donor_id' => $this->donor()->id,
                'amount' => 100,
                'payment_method' => 'cash',
                'reference_number' => 'SHOULD-NOT-BE-STORED',
                ...$this->cashDocuments(100),
            ]);

        $contribution->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('contributions', [
            'payment_method' => 'cash',
            'reference_number' => null,
        ]);
    }

    public function test_contribution_evidence_is_validated_stored_and_available_from_details(): void
    {
        Storage::fake('local');
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 750,
            'payment_method' => 'cash',
            'evidence' => [UploadedFile::fake()->create('receipt.pdf', 200, 'application/pdf')],
            ...$this->cashDocuments(750),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $contribution = Contribution::query()->firstOrFail();
        $evidence = ContributionEvidence::query()->where('contribution_id', $contribution->id)->firstOrFail();

        Storage::disk('local')->assertExists($evidence->path);
        $this->assertSame('receipt.pdf', $evidence->original_name);
        $this->actingAs($user)->get(route('donations.show', $contribution))->assertSee('receipt.pdf');
        $this->actingAs($user)->get(route('donations.evidence', [$contribution, $evidence]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="receipt.pdf"; filename*=UTF-8\'\'receipt.pdf');
    }

    public function test_contribution_evidence_rejects_unsupported_or_oversized_files(): void
    {
        Storage::fake('local');
        $payload = [
            'donation_type' => 'cash',
            'donor_id' => $this->donor()->id,
            'amount' => 750,
            'payment_method' => 'cash',
            'evidence' => [UploadedFile::fake()->create('receipt.exe', 11, 'application/octet-stream')],
        ];

        $this->actingAs(User::factory()->create())
            ->post(route('donations.store'), $payload)
            ->assertSessionHasErrors('evidence.0');

        $this->assertDatabaseCount('contributions', 0);
        $this->assertDatabaseCount('contribution_evidence', 0);
    }

    public function test_non_cash_payment_methods_require_external_references(): void
    {
        foreach (['gcash', 'maya', 'bank_transfer', 'check'] as $paymentMethod) {
            $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
                'donation_type' => 'cash',
                'donor_id' => $this->donor()->id,
                'amount' => 100,
                'payment_method' => $paymentMethod,
            ]);

            $response->assertSessionHasErrors('reference_number');
        }
    }

    public function test_other_payment_method_requires_a_name_but_not_an_external_reference(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $missingName = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 500,
            'payment_method' => 'other',
        ]);

        $missingName->assertSessionHasErrors('payment_method_name');
        $this->assertDatabaseCount('contributions', 0);

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 500,
            'payment_method' => 'other',
            'payment_method_name' => 'PayMaya QR',
            ...$this->cashDocuments(500),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $contribution = Contribution::query()->firstOrFail();

        $this->assertSame('PayMaya QR', $contribution->payment_method_name);
        $this->assertNull($contribution->reference_number);
        $this->get(route('donations.index'))->assertSee('PayMaya QR');
        $this->get(route('donations.show', $contribution))->assertSee('PayMaya QR');
    }

    public function test_money_order_is_not_a_new_payment_method_but_historical_rows_remain_visible(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();
        $historical = Contribution::query()->create([
            'donor_id' => $donor->id,
            'created_by' => $user->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 500,
            'payment_method' => 'money_order',
            'reference_number' => 'MO-1001',
        ]);

        $this->actingAs($user)->get(route('donations.index'))
            ->assertSee('Money Order')
            ->assertDontSee('value="money_order"', false)
            ->assertDontSee('value="gcash"', false)
            ->assertDontSee('value="maya"', false);
        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 500,
            'payment_method' => 'money_order',
            'reference_number' => 'MO-1002',
        ])->assertSessionHasErrors('payment_method');

        $this->assertDatabaseHas('contributions', ['id' => $historical->id, 'payment_method' => 'money_order']);
    }

    public function test_in_kind_contribution_still_requires_at_least_one_item(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('contributions', 0);
    }

    public function test_in_kind_contribution_can_still_be_logged_with_items(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => 10, 'unit' => 'sack', 'condition' => 'new'],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();
        $response->assertRedirect(route('donations.index'));
        $this->assertDatabaseHas('contributions', [
            'donor_id' => $donor->id,
            'type' => 'in_kind',
        ]);
        $this->assertDatabaseHas('contribution_items', [
            'name' => 'Rice',
            'category' => 'food_relief',
            'subcategory' => null,
        ]);
    }

    public function test_in_kind_contribution_documents_are_stored_with_labeled_document_types(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $donor = $this->donor();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => 10, 'unit' => 'sack', 'condition' => 'new'],
            ],
            'donation_item_list' => UploadedFile::fake()->create('item-list.pdf', 20, 'application/pdf'),
            'deed_of_donation_acceptance' => UploadedFile::fake()->create('deed.pdf', 20, 'application/pdf'),
            'par_ics_acknowledgement' => UploadedFile::fake()->create('par-ics.pdf', 20, 'application/pdf'),
        ]);

        $response->assertSessionDoesntHaveErrors();
        $donation = Contribution::query()->latest('id')->firstOrFail();

        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'donation_item_list']);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'deed_of_donation_acceptance']);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'par_ics_acknowledgement']);

        foreach ($donation->evidence as $evidence) {
            Storage::disk('local')->assertExists($evidence->path);
        }
    }

    public function test_in_kind_certificate_request_requires_admin_issuance(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $donor = $this->donor();

        $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => 10, 'unit' => 'sack', 'condition' => 'new'],
            ],
            'certificate_requested' => '1',
        ])->assertRedirect();

        $donation = Contribution::query()->latest('id')->firstOrFail();
        $this->assertTrue($donation->certificate_requested);
        $this->assertSame('pending', $donation->certificate_status);

        $this->actingAs($staff)
            ->patch(route('donations.certificate.issue', $donation), [
                'certificate_of_donation' => UploadedFile::fake()->create('certificate.pdf', 20, 'application/pdf'),
            ])
            ->assertForbidden();

        $admin = User::factory()->create(['role_id' => Role::query()->where('name', 'admin')->firstOrFail()->id]);
        $this->actingAs($admin)
            ->patch(route('donations.certificate.issue', $donation), [
                'certificate_of_donation' => UploadedFile::fake()->create('certificate.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect();

        $donation->refresh();
        $this->assertSame('issued', $donation->certificate_status);
        $this->assertSame($admin->id, $donation->certificate_issued_by);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'certificate_of_donation']);
    }

    public function test_in_kind_item_with_others_category_requires_and_stores_description(): void
    {
        $donor = $this->donor();

        $missingDescription = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Mystery Item', 'category' => 'others', 'quantity' => 1, 'unit' => 'piece', 'condition' => 'new'],
            ],
        ]);

        $missingDescription->assertSessionHasErrors('items.0.category_description');

        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Mystery Item', 'category' => 'others', 'category_description' => 'Assorted hardware parts', 'quantity' => 1, 'unit' => 'piece', 'condition' => 'new'],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('contribution_items', [
            'name' => 'Mystery Item',
            'category' => 'others',
            'category_description' => 'Assorted hardware parts',
        ]);
    }

    public function test_in_kind_expiration_date_is_accepted_for_perishable_categories(): void
    {
        $donor = $this->donor();

        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                ['name' => 'Canned Goods', 'category' => 'food_relief', 'quantity' => 20, 'unit' => 'can', 'condition' => 'new', 'expiration_date' => '2027-06-30'],
                ['name' => 'Paracetamol', 'category' => 'medical_health', 'quantity' => 5, 'unit' => 'box', 'condition' => 'new', 'expiration_date' => '2026-12-31'],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertSame('2027-06-30', ContributionItem::where('name', 'Canned Goods')->firstOrFail()->expiration_date->format('Y-m-d'));
        $this->assertSame('2026-12-31', ContributionItem::where('name', 'Paracetamol')->firstOrFail()->expiration_date->format('Y-m-d'));
    }

    public function test_in_kind_brand_model_and_serial_number_are_accepted_for_equipment_categories(): void
    {
        $donor = $this->donor();

        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'in_kind',
            'donor_id' => $donor->id,
            'items' => [
                [
                    'name' => 'Laptop',
                    'category' => 'it_office_equipment',
                    'quantity' => 1,
                    'unit' => 'piece',
                    'condition' => 'new',
                    'brand' => 'Acme',
                    'model' => 'X200',
                    'serial_number' => 'SN-00123',
                ],
                [
                    'name' => 'Office Chairs',
                    'category' => 'furniture_fixtures',
                    'quantity' => 4,
                    'unit' => 'piece',
                    'condition' => 'good',
                    'brand' => 'ChairCo',
                    'model' => 'Ergo-9',
                ],
            ],
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('contribution_items', [
            'name' => 'Laptop',
            'brand' => 'Acme',
            'model' => 'X200',
            'serial_number' => 'SN-00123',
        ]);
        $this->assertDatabaseHas('contribution_items', [
            'name' => 'Office Chairs',
            'brand' => 'ChairCo',
            'model' => 'Ergo-9',
            'serial_number' => null,
        ]);
    }

    public function test_validation_error_restores_selected_category_state(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->from(route('donations.index'))
            ->post(route('donations.store'), [
                'donation_type' => 'in_kind',
                'donor_id' => $this->donor()->id,
                'items' => [
                    ['name' => 'Rice', 'category' => 'food_relief', 'quantity' => null, 'unit' => 'sack', 'condition' => 'new'],
                ],
            ]);

        $response->assertSessionHasErrors('items.0.quantity');
        $response->assertSessionHasInput('items.0.category', 'food_relief');

        $this->followingRedirects()
            ->actingAs(User::factory()->create())
            ->get(route('donations.create'))
            ->assertSee('"category":"food_relief"', false);
    }

    public function test_existing_records_without_subcategory_remain_valid_on_detail_page(): void
    {
        $user = User::factory()->create();
        $contribution = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => $user->id,
            'type' => 'in_kind',
            'status' => config('donations.default_status.in_kind'),
            'received_at' => now(),
        ]);

        $contribution->items()->create([
            'name' => 'Legacy Rice',
            'category' => 'food',
            'quantity' => 1,
            'unit' => 'sack',
            'condition' => 'good',
        ]);

        $this->actingAs($user)
            ->get(route('donations.show', $contribution))
            ->assertOk()
            ->assertSee('Legacy Rice')
            ->assertSee('Food');
    }


    public function test_contribution_receipt_numbers_are_generated_from_persisted_ids(): void
    {
        Carbon::setTestNow('2026-09-05 10:15:00');

        $donor = $this->donor();
        $user = User::factory()->create();

        try {
            $this->actingAs($user)->post(route('donations.store'), [
                'donation_type' => 'cash',
                'donor_id' => $donor->id,
                'amount' => 100,
                'payment_method' => 'cash',
                ...$this->cashDocuments(100),
            ])->assertSessionDoesntHaveErrors();

            $this->actingAs($user)->post(route('donations.store'), [
                'donation_type' => 'cash',
                'donor_id' => $donor->id,
                'amount' => 200,
                'payment_method' => 'cash',
                ...$this->cashDocuments(200),
            ])->assertSessionDoesntHaveErrors();
        } finally {
            Carbon::setTestNow();
        }

        $contributions = Contribution::query()->orderBy('id')->get();

        $this->assertCount(2, $contributions);
        $this->assertSame(
            sprintf('DON-20260905-%06d', $contributions[0]->id),
            $contributions[0]->receipt_number
        );
        $this->assertSame(
            sprintf('DON-20260905-%06d', $contributions[1]->id),
            $contributions[1]->receipt_number
        );
        $this->assertNotSame($contributions[0]->receipt_number, $contributions[1]->receipt_number);
    }

    public function test_electronic_payment_requires_external_reference_number(): void
    {
        $response = $this->actingAs(User::factory()->create())->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $this->donor()->id,
            'amount' => 500,
            'payment_method' => 'gcash',
        ]);

        $response->assertSessionHasErrors('reference_number');
        $this->assertDatabaseCount('contributions', 0);
    }

    public function test_external_reference_number_remains_unique_per_payment_method(): void
    {
        $donor = $this->donor();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 500,
            'payment_method' => 'gcash',
            'reference_number' => 'GCASH-1001',
            ...$this->cashDocuments(500),
        ])->assertSessionDoesntHaveErrors();

        $response = $this->actingAs($user)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 600,
            'payment_method' => 'gcash',
            'reference_number' => 'GCASH-1001',
            ...$this->cashDocuments(600),
        ]);

        $response->assertSessionHasErrors('reference_number');
        $this->assertDatabaseCount('contributions', 1);
    }

    public function test_cash_documents_are_stored_and_certificate_request_requires_admin_issuance(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create();
        $donor = $this->donor();

        $this->actingAs($staff)->post(route('donations.store'), [
            'donation_type' => 'cash',
            'donor_id' => $donor->id,
            'amount' => 1250,
            'payment_method' => 'cash',
            'official_receipt_number' => 'OR-2026-77',
            'official_receipt_document' => UploadedFile::fake()->create('official-receipt.pdf', 20, 'application/pdf'),
            'deed_of_donation' => UploadedFile::fake()->create('deed.pdf', 20, 'application/pdf'),
            'certificate_of_acceptance' => UploadedFile::fake()->create('acceptance.pdf', 20, 'application/pdf'),
            'certificate_requested' => '1',
        ])->assertRedirect();

        $donation = Contribution::query()->latest('id')->firstOrFail();
        $this->assertTrue($donation->certificate_requested);
        $this->assertSame('pending', $donation->certificate_status);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'official_receipt']);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'deed_of_donation']);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'certificate_of_acceptance']);

        $this->actingAs($staff)
            ->patch(route('donations.certificate.issue', $donation), [
                'certificate_of_donation' => UploadedFile::fake()->create('certificate.pdf', 20, 'application/pdf'),
            ])
            ->assertForbidden();

        $admin = User::factory()->create(['role_id' => Role::query()->where('name', 'admin')->firstOrFail()->id]);
        $this->actingAs($admin)
            ->patch(route('donations.certificate.issue', $donation), [
                'certificate_of_donation' => UploadedFile::fake()->create('certificate.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect();

        $donation->refresh();
        $this->assertSame('issued', $donation->certificate_status);
        $this->assertSame($admin->id, $donation->certificate_issued_by);
        $this->assertDatabaseHas('contribution_evidence', ['contribution_id' => $donation->id, 'document_type' => 'certificate_of_donation']);
    }

    public function test_admin_can_verify_pending_donation_for_reconciliation(): void
    {
        $admin = User::factory()->create();
        $admin->update(['role_id' => Role::query()->where('name', 'admin')->firstOrFail()->id]);
        $donation = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => User::factory()->create()->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 1250,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'BANK-VERIFY-001',
            'official_receipt_number' => 'OR-BANK-VERIFY-001',
            'received_at' => now(),
        ]);
        $donation->evidence()->create([
            'document_type' => 'bank_transfer_proof',
            'disk' => 'local',
            'path' => 'test/bank-proof.pdf',
            'original_name' => 'bank-proof.pdf',
            'mime_type' => 'application/pdf',
            'size' => 100,
            'uploaded_by' => $donation->created_by,
        ]);
        foreach ([
            ['document_type' => 'official_receipt', 'original_name' => 'official-receipt.pdf'],
            ['document_type' => 'certificate_of_acceptance', 'original_name' => 'acceptance.pdf'],
        ] as $document) {
            $donation->evidence()->create([
                ...$document,
                'disk' => 'local',
                'path' => 'test/'.$document['original_name'],
                'mime_type' => 'application/pdf',
                'size' => 100,
                'uploaded_by' => $donation->created_by,
            ]);
        }

        $this->actingAs($admin)
            ->patch(route('donations.verify', $donation))
            ->assertRedirect();

        $donation->refresh();
        $this->assertSame('verified', $donation->status);
        $this->assertSame($admin->id, $donation->verified_by);
        $this->assertNotNull($donation->verified_at);
        $this->assertTrue(Contribution::query()->whereKey($donation)->eligibleForReconciliation()->exists());
    }

    public function test_bank_transfer_cannot_be_verified_without_bank_proof(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->where('name', 'admin')->firstOrFail()->id]);
        $donation = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => User::factory()->create()->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 1250,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'BANK-NO-PROOF-001',
            'received_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('donations.verify', $donation))
            ->assertSessionHasErrors('bank_transfer_proof');

        $this->assertDatabaseHas('contributions', ['id' => $donation->id, 'status' => 'pending']);
    }

    public function test_staff_cannot_verify_or_reject_a_pending_cash_donation(): void
    {
        $staff = User::factory()->create();
        $creator = User::factory()->create();
        $donation = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => $creator->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 1250,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'BANK-STAFF-001',
            'received_at' => now(),
        ]);

        $this->attachVerificationDocuments($donation);

        $this->actingAs($staff)
            ->patch(route('donations.update', $donation), ['status' => 'rejected'])
            ->assertForbidden();

        $this->assertDatabaseHas('contributions', ['id' => $donation->id, 'status' => 'pending']);

        $this->actingAs($staff)
            ->patch(route('donations.verify', $donation))
            ->assertForbidden();

        $donation->refresh();
        $this->assertSame('pending', $donation->status);
        $this->assertNull($donation->verified_by);
        $this->assertNull($donation->verified_at);
    }

    public function test_admin_can_reject_pending_donation_and_it_is_not_reconcilable(): void
    {
        $admin = User::factory()->create();
        $admin->update(['role_id' => Role::query()->where('name', 'admin')->firstOrFail()->id]);
        $donation = Contribution::query()->create([
            'donor_id' => $this->donor()->id,
            'created_by' => User::factory()->create()->id,
            'type' => 'cash',
            'status' => 'pending',
            'amount' => 1250,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'BANK-REJECT-001',
            'received_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('donations.update', $donation), ['status' => 'rejected'])
            ->assertRedirect(route('donations.show', $donation));

        $this->assertDatabaseHas('contributions', ['id' => $donation->id, 'status' => 'rejected']);
        $this->assertFalse(Contribution::query()->whereKey($donation)->eligibleForReconciliation()->exists());
    }

    private function attachVerificationDocuments(Contribution $contribution): void
    {
        $contribution->update(['official_receipt_number' => 'VERIFY-'.$contribution->id]);
        foreach (['official_receipt', 'certificate_of_acceptance', 'deed_of_donation', 'bank_transfer_proof'] as $type) {
            $contribution->evidence()->create([
                'document_type' => $type,
                'disk' => 'local',
                'path' => 'test/'.$type.'.pdf',
                'original_name' => $type.'.pdf',
                'mime_type' => 'application/pdf',
                'size' => 100,
                'uploaded_by' => $contribution->created_by,
            ]);
        }
    }

    private function donor(array $overrides = []): Donor
    {
        return Donor::query()->create(array_merge([
            'donor_type' => 'individual',
            'full_name' => 'Maria Santos',
            'address' => 'Brgy. San Isidro',
            'contact_number' => '09171234567',
            'email' => 'maria@example.com',
            'status' => config('donors.defaults.status'),
        ], $overrides));
    }

    private function role(string $name): Role
    {
        return Role::query()->firstOrCreate(['name' => $name], config('auth_defaults.roles.'.$name));
    }

    private function inKindContribution(Donor $donor, array $overrides = []): Contribution
    {
        return Contribution::query()->create(array_merge([
            'donor_id' => $donor->id,
            'created_by' => User::factory()->create()->id,
            'type' => 'in_kind',
            'status' => 'received',
            'received_at' => now(),
        ], $overrides));
    }

    private function cashDocuments(int $amount): array
    {
        static $sequence = 0;

        $documents = [
            'official_receipt_number' => 'TEST-OR-'.(++$sequence),
            'official_receipt_document' => UploadedFile::fake()->create('official-receipt.pdf', 20, 'application/pdf'),
            'certificate_of_acceptance' => UploadedFile::fake()->create('acceptance.pdf', 20, 'application/pdf'),
        ];

        if ($amount >= 5000) {
            $documents['deed_of_donation'] = UploadedFile::fake()->create('deed.pdf', 20, 'application/pdf');
        }

        return $documents;
    }
}
