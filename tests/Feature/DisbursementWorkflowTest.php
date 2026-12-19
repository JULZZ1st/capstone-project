<?php

namespace Tests\Feature;

use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Models\DisbursementVoucher;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use App\Support\Dashboard\DashboardMetrics;
use App\Support\Disbursements\DemoSignedVoucherPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DisbursementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_fund_request_index_supports_search_and_status_filters(): void
    {
        $staff = $this->userWithRole('staff');
        $workspaceId = $staff->workspaceMemberships()->firstOrFail()->workspace_id;

        CashDisbursement::query()->create([
            'workspace_id' => $workspaceId, 'amount' => 2450.75, 'purpose' => 'Medical assistance payout',
            'recipient' => 'Juan Dela Cruz', 'payee_address' => 'Poblacion', 'requested_date' => '2026-09-12',
            'requested_by' => $staff->id, 'status' => 'pending',
        ]);
        CashDisbursement::query()->create([
            'workspace_id' => $workspaceId, 'amount' => 8500, 'purpose' => 'Relief food pack procurement',
            'recipient' => 'Maria Santos', 'payee_address' => 'Lahug', 'requested_date' => '2026-09-13',
            'requested_by' => $staff->id, 'status' => 'approved',
        ]);

        $this->actingAs($staff)
            ->get(route('disbursements.index'))
            ->assertOk()
            ->assertSee('fund-request-search')
            ->assertSee('fund-request-status')
            ->assertDontSee('fund-request-recipient-suggestions')
            ->assertSee('All statuses');

        $this->get(route('disbursements.index', ['search' => 'Juan Dela Cruz']))
            ->assertOk()
            ->assertSee('Medical assistance payout')
            ->assertDontSee('Relief food pack procurement');

        $this->get(route('disbursements.index', ['search' => 'Maria Santos']))
            ->assertOk()
            ->assertSee('Relief food pack procurement')
            ->assertDontSee('Medical assistance payout');

        $this->get(route('disbursements.index', ['search' => 'Medical assistance payout']))
            ->assertOk()
            ->assertDontSee('Juan Dela Cruz')
            ->assertSee('No fund requests found');

        $this->get(route('disbursements.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee('Relief food pack procurement')
            ->assertDontSee('Medical assistance payout');
    }

    public function test_fund_request_statuses_use_payment_record_for_approved_and_released_filters(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');

        CashDisbursement::query()->create([
            'amount' => 1000, 'purpose' => 'Pending approval request', 'recipient' => 'Pending Payee',
            'requested_by' => $staff->id, 'status' => 'pending',
        ]);
        CashDisbursement::query()->create([
            'amount' => 2000, 'purpose' => 'Approved unpaid request', 'recipient' => 'Approved Payee',
            'requested_by' => $staff->id, 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);
        $released = CashDisbursement::query()->create([
            'amount' => 3000, 'purpose' => 'Released payment request', 'recipient' => 'Released Payee',
            'requested_by' => $staff->id, 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);
        CashDisbursementPayment::query()->create([
            'cash_disbursement_id' => $released->id, 'payment_date' => now()->toDateString(),
            'amount' => 3000, 'payment_method' => 'cash', 'released_by' => $staff->id, 'released_at' => now(),
        ]);
        CashDisbursement::query()->create([
            'amount' => 4000, 'purpose' => 'Rejected payment request', 'recipient' => 'Rejected Payee',
            'requested_by' => $staff->id, 'status' => 'rejected', 'rejected_at' => now(), 'rejection_reason' => 'Not eligible',
        ]);
        CashDisbursement::query()->create([
            'amount' => 5000, 'purpose' => 'Voided payment request', 'recipient' => 'Voided Payee',
            'requested_by' => $staff->id, 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
            'voided_at' => now(), 'voided_by' => $admin->id, 'void_reason' => 'No longer needed',
        ]);

        $this->actingAs($staff)->get(route('disbursements.index'))
            ->assertSee('Pending Approval')
            ->assertSee('Approved — Ready for Release')
            ->assertSee('Released')
            ->assertSee('Rejected')
            ->assertSee('Voided');

        $this->get(route('disbursements.index', ['status' => 'approved']))
            ->assertSee('Approved unpaid request')
            ->assertDontSee('Released payment request');

        $this->get(route('disbursements.index', ['status' => 'released']))
            ->assertSee('Released payment request')
            ->assertDontSee('Approved unpaid request');

        $this->get(route('disbursements.index', ['status' => 'voided']))
            ->assertSee('Voided payment request')
            ->assertDontSee('Approved unpaid request');
    }

    public function test_fund_requests_can_be_segregated_into_emergency_and_non_emergency_types(): void
    {
        $requester = $this->userWithRole('staff');

        $this->actingAs($requester)->post(route('disbursements.store'), [
            'amount' => 1500,
            'purpose' => 'Purchase of emergency food packs',
            'request_type' => 'emergency',
            'emergency_category' => 'Flood',
            'recipient' => 'Relief Supplier',
            'payee_address' => 'Barangay Poblacion',
            'requested_date' => '2026-12-05',
        ])->assertRedirect(route('disbursements.index'));

        $this->actingAs($requester)->post(route('disbursements.store'), [
            'amount' => 3000,
            'purpose' => 'Purchase of office filing cabinets',
            'request_type' => 'non_emergency',
            'recipient' => 'Office Supplier',
            'payee_address' => 'Barangay Poblacion',
            'requested_date' => '2026-12-05',
        ])->assertRedirect(route('disbursements.index'));

        $this->assertDatabaseHas('cash_disbursements', [
            'request_type' => 'emergency',
            'emergency_category' => 'Flood',
        ]);
        $this->assertDatabaseHas('cash_disbursements', [
            'request_type' => 'non_emergency',
            'emergency_category' => null,
        ]);

        $this->get(route('disbursements.index', ['request_type' => 'non_emergency']))
            ->assertOk()
            ->assertSee('Purchase of office filing cabinets')
            ->assertDontSee('Purchase of emergency food packs');
    }

    public function test_emergency_requests_require_an_emergency_category(): void
    {
        $requester = $this->userWithRole('staff');

        $this->actingAs($requester)
            ->post(route('disbursements.store'), [
                'amount' => 1500,
                'purpose' => 'Emergency supplies',
                'request_type' => 'emergency',
                'recipient' => 'Relief Supplier',
                'payee_address' => 'Barangay Poblacion',
                'requested_date' => '2026-12-05',
            ])
            ->assertSessionHasErrors('emergency_category');

        $this->assertDatabaseCount('cash_disbursements', 0);
    }

    public function test_admin_cannot_create_or_see_create_fund_request_action(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->get(route('disbursements.index'))
            ->assertOk()
            ->assertDontSee('Create Fund Request');

        $this->actingAs($admin)
            ->get(route('disbursements.create'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('disbursements.store'), [
                'amount' => 1500,
                'purpose' => 'Office supplies',
                'request_type' => 'non_emergency',
                'expense_category' => 'office_supplies',
                'recipient' => 'Office Supplier',
                'payee_address' => 'Barangay Poblacion',
                'requested_date' => '2026-12-05',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('cash_disbursements', [
            'purpose' => 'Office supplies',
        ]);
    }

    public function test_missing_documents_can_be_requested_with_a_reason(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update(['dv_number' => '2026-12-0001']);
        $voucher = $this->signedVoucher($requester, $disbursement);

        $this->actingAs($admin)
            ->patch(route('disbursements.documents.request', $disbursement), [
                'reason' => 'Upload a clearer signed DV showing the Treasurer certification.',
            ])
            ->assertRedirect(route('disbursements.show', $disbursement));

        $this->assertDatabaseHas('disbursement_vouchers', [
            'id' => $voucher->id,
            'review_status' => 'missing',
            'review_reason' => 'Upload a clearer signed DV showing the Treasurer certification.',
        ]);
        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'signed_voucher_status' => 'missing',
            'signed_voucher_request_reason' => 'Upload a clearer signed DV showing the Treasurer certification.',
            'signed_voucher_requested_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'disbursement_documents_requested',
            'actor_id' => $admin->id,
        ]);

        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('Additional documents are required before approval.')
            ->assertSee('Upload a clearer signed DV showing the Treasurer certification.');
    }

    public function test_new_requests_default_to_non_emergency_and_other_category(): void
    {
        $requester = $this->userWithRole('staff');

        $this->actingAs($requester)
            ->post(route('disbursements.store'), [
                'amount' => 1500,
                'purpose' => 'Office filing cabinets',
                'recipient' => 'Office Supplier',
                'payee_address' => 'Barangay Poblacion',
                'requested_date' => '2026-12-05',
            ])
            ->assertRedirect(route('disbursements.index'));

        $this->assertDatabaseHas('cash_disbursements', [
            'request_type' => 'non_emergency',
            'expense_category' => 'other',
            'emergency_category' => null,
        ]);
    }

    public function test_existing_staff_permission_assignments_are_preserved_when_defaults_are_updated(): void
    {
        $staff = $this->userWithRole('staff');
        $permission = \App\Models\SecurityPermission::create([
            'key' => 'register_in_kind_supplies', 'name' => 'Register supplies',
            'description' => 'Existing permission', 'sort_order' => 1,
        ]);
        $staff->securityPermissions()->attach($permission);

        $this->actingAs($staff)->get(route('disbursements.create'))->assertForbidden();
        $this->seed(\Database\Seeders\SystemSecuritySeeder::class);

        $this->assertTrue($staff->hasSecurityPermission('register_in_kind_supplies'));
        $this->assertTrue($staff->hasSecurityPermission('submit_fund_requests'));
        $this->get(route('disbursements.create'))->assertOk();
    }

    public function test_disbursement_request_saves_new_fields_as_pending_and_displays_in_history(): void
    {
        $requester = $this->userWithRole('staff');

        $response = $this->actingAs($requester)->post(route('disbursements.store'), [
            'amount' => 2450.75,
            'purpose' => 'Medical assistance payout',
            'recipient' => 'Juan Dela Cruz',
            'payee_address' => '123 Main Street, Poblacion',
            'payee_tin' => '123-456-789',
            'obr_number' => 'OBR-2026-001',
            'requested_date' => '2026-09-12',
            'notes' => 'Urgent dialysis support',
        ]);

        $response->assertRedirect(route('disbursements.index'));
        $this->assertDatabaseHas('cash_disbursements', [
            'amount' => 2450.75,
            'purpose' => 'Medical assistance payout',
            'recipient' => 'Juan Dela Cruz',
            'notes' => 'Urgent dialysis support',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'payee_address' => '123 Main Street, Poblacion',
            'payee_tin' => '123-456-789',
            'fund_source' => 'General Fund',
            'obr_number' => 'OBR-2026-001',
            'dv_number' => null,
        ]);
        $this->assertSame('2026-09-12', CashDisbursement::query()->firstOrFail()->requested_date->toDateString());

        $this->actingAs($requester)
            ->get(route('disbursements.index'))
            ->assertOk()
            ->assertSee('Sep 12, 2026')
            ->assertSee('Medical assistance payout')
            ->assertSee('Juan Dela Cruz')
            ->assertSee('₱2,450.75')
            ->assertSee($requester->name)
            ->assertSee('pending')
            ->assertSee('Create Fund Request')
            ->assertSee('View Details')
            ->assertSee(route('disbursements.show', CashDisbursement::query()->firstOrFail()), false)
            ->assertSee('Urgent dialysis support');
    }

    public function test_request_modal_preserves_unicode_quotes_and_backslashes(): void
    {
        $requester = $this->userWithRole('staff');
        $purpose = 'Tulong sa "Pamilya" – ₱1,250';
        $notes = 'Drop-off at sitio Niño\\Relief & assistance';

        $this->actingAs($requester)->post(route('disbursements.store'), [
            'amount' => 1250,
            'payee_address' => 'Test Address',
            'fund_source' => 'General Fund',
            'purpose' => $purpose,
            'recipient' => 'José Niño',
            'requested_date' => '2026-09-12',
            'notes' => $notes,
        ])->assertRedirect(route('disbursements.index'));

        $disbursement = CashDisbursement::query()->firstOrFail();
        $response = $this->get(route('disbursements.index'))->assertOk();
        $document = new \DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $row = (new \DOMXPath($document))
            ->query('//tr[@data-fund-request-id="'.$disbursement->id.'"]')
            ->item(0);

        $this->assertInstanceOf(\DOMElement::class, $row);
        $this->assertSame($purpose, $row->getAttribute('data-purpose'));
        $this->assertSame($notes, $row->getAttribute('data-notes'));
    }

    public function test_disbursement_request_requires_new_required_fields(): void
    {
        $requester = $this->userWithRole('staff');

        $this->actingAs($requester)
            ->post(route('disbursements.store'), [
                'amount' => 2450.75,
                'purpose' => 'Medical assistance payout',
            ])
            ->assertSessionHasErrors(['recipient', 'requested_date']);

        $this->assertDatabaseCount('cash_disbursements', 0);
    }

    public function test_submitted_requests_cannot_be_edited(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 100,
            'purpose' => 'Legacy reference preservation',
            'recipient' => 'Test Payee',
            'payee_address' => 'Test Address',
            'fund_source' => 'General Fund',
            'requested_date' => '2026-09-12',
            'supporting_reference' => 'Legacy purchase request 001',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($requester)
            ->patch(route('disbursements.update', $disbursement), [
                'amount' => 150,
                'purpose' => 'Updated request',
                'recipient' => 'Test Payee',
                'payee_address' => 'Test Address',
                'fund_source' => 'General Fund',
                'requested_date' => '2026-09-12',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'amount' => 100,
            'supporting_reference' => 'Legacy purchase request 001',
        ]);
    }

    public function test_staff_generates_a_dv_once_and_admin_cannot_generate_for_staff_request(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($admin)->get(route('disbursements.voucher', $disbursement))->assertForbidden();
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement))->assertOk();
        $firstNumber = $disbursement->fresh()->dv_number;
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement))->assertOk();
        $this->assertSame($firstNumber, $disbursement->fresh()->dv_number);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_dv_generated', 'actor_id' => $requester->id]);
    }

    public function test_requester_cannot_approve_own_disbursement(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($requester)
            ->patch(route('disbursements.approve', $disbursement))
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'status' => 'pending']);
    }

    public function test_admin_approval_is_audited(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'dv_number' => '2026-09-0001',
            'treasurer_certified_by' => $requester->id,
            'treasurer_certified_at' => now(),
        ]);
        $this->signedVoucher($requester, $disbursement);
        $this->actingAs($admin)->patch(route('disbursements.review', $disbursement))->assertRedirect();
        $this->actingAs($admin)->patch(route('disbursements.approve', $disbursement))->assertRedirect();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'status' => 'approved', 'approved_by' => $admin->id]);
        $this->assertNotNull($disbursement->fresh()->approved_at);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_approved', 'actor_id' => $admin->id]);
    }

    public function test_pending_disbursement_detail_shows_admin_decision_actions(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'recipient' => 'Community Pharmacy',
            'requested_date' => '2026-09-12',
            'notes' => 'Prescription support',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('disbursements.show', $disbursement))
            ->assertOk()
            ->assertSee('Emergency supplies')
            ->assertSee('Community Pharmacy')
            ->assertSee('₱1,250.00')
            ->assertDontSee('MED-001')
            ->assertSee('Prescription support')
            ->assertDontSee(route('disbursements.approve', $disbursement), false)
            ->assertDontSee('Reject Fund Request')
            ->assertDontSee('Admin decision')
            ->assertSee('Request progress')
            ->assertSee('Request Submitted')
            ->assertSee('DV Generated')
            ->assertSee('For Admin Review')
            ->assertSee('Admin Approved or Rejected')
            ->assertSee('Action needed');
    }

    public function test_staff_sees_upload_signed_dv_guidance_after_dv_generation(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);

        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('Generate the DV first')
            ->assertDontSee('data-testid="signed-voucher-upload-form"', false);

        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement))->assertOk();

        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('Upload Signed DV')
            ->assertSee('Upload signed Annex 12 DV here')
            ->assertSee('physically signed Treasurer certification');
    }

    public function test_admin_sees_explanation_when_review_is_unavailable(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update(['dv_number' => '2026-09-0001']);

        $this->actingAs($admin)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('A generated DV number and an available signed DV are required for Admin review.')
            ->assertDontSee('Mark as Reviewed');

        $ownRequest = $this->pendingDisbursement($admin);
        $ownRequest->update(['dv_number' => '2026-09-0002']);

        $this->actingAs($admin)
            ->get(route('disbursements.show', $ownRequest))
            ->assertSee('Another Admin must review and decide this request.')
            ->assertDontSee('Mark as Reviewed');
    }

    public function test_admin_reviews_signed_dv_before_decisions_and_staff_sees_read_only_progress(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Certified emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'dv_number' => '2026-09-0001',
        ]);
        $voucher = $this->signedVoucher($requester, $disbursement);

        $this->actingAs($admin)
            ->get(route('disbursements.show', $disbursement))
            ->assertOk()
            ->assertSee('Admin Review')
            ->assertSee('Mark as Reviewed')
            ->assertDontSee('Approve Request')
            ->assertDontSee('Reject Request')
            ->assertSee('Admin Approved or Rejected')
            ->assertSee('data-progress-step="review" data-progress-state="current"', false)
            ->assertSee('Signed DV and Physical Certification')
            ->assertSee('View Signed Voucher')
            ->assertDontSee('Submit Signed DV');

        $this->patch(route('disbursements.approve', $disbursement))->assertForbidden();
        $this->patch(route('disbursements.reject', $disbursement), ['rejection_reason' => 'Missing details'])->assertForbidden();
        $this->actingAs($requester)->patch(route('disbursements.review', $disbursement))->assertForbidden();

        $this->actingAs($admin)->patch(route('disbursements.review', $disbursement))
            ->assertRedirect(route('disbursements.show', $disbursement));
        $this->assertSame($admin->id, $voucher->fresh()->reviewed_by);
        $this->assertNotNull($voucher->fresh()->reviewed_at);
        $this->assertSame('pending', $disbursement->fresh()->status);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_reviewed', 'actor_id' => $admin->id]);
        $this->patch(route('disbursements.review', $disbursement))->assertForbidden();

        $this->get(route('disbursements.show', $disbursement))
            ->assertSee('Reviewed by '.$admin->name)
            ->assertSee('Approve Request')
            ->assertSee('Reject Request')
            ->assertSee('data-progress-step="review" data-progress-state="completed"', false)
            ->assertSee('data-progress-step="decision" data-progress-state="current"', false);

        $this->actingAs($requester)->get(route('disbursements.show', $disbursement))
            ->assertSee('data-progress-step="review" data-progress-state="completed"', false)
            ->assertDontSee('Mark as Reviewed')
            ->assertDontSee('Approve Request')
            ->assertDontSee('Reject Request');
        $this->patch(route('disbursements.approve', $disbursement))->assertForbidden();
        $this->patch(route('disbursements.reject', $disbursement), ['rejection_reason' => 'Missing details'])->assertForbidden();
    }

    public function test_admin_cannot_decide_own_historical_request_after_another_admin_reviews_it(): void
    {
        Storage::fake('local');
        $maker = $this->userWithRole('admin');
        $checker = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($maker);
        $disbursement->update(['dv_number' => '2026-09-0001']);
        $this->signedVoucher($maker, $disbursement);

        $this->actingAs($maker)->patch(route('disbursements.review', $disbursement))->assertForbidden();
        $this->actingAs($checker)->patch(route('disbursements.review', $disbursement))->assertRedirect();
        $this->actingAs($maker)->get(route('disbursements.show', $disbursement))
            ->assertDontSee('Approve Request')
            ->assertDontSee('Reject Request');
        $this->patch(route('disbursements.approve', $disbursement))->assertForbidden();
        $this->patch(route('disbursements.reject', $disbursement), ['rejection_reason' => 'Missing details'])->assertForbidden();
        $this->assertSame('pending', $disbursement->fresh()->status);
    }

    public function test_a_historical_approval_does_not_imply_a_separate_review(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update([
            'status' => 'approved',
            'dv_number' => '2026-09-0001',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);
        $this->signedVoucher($requester, $disbursement)->update([
            'review_status' => 'approved',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($requester)->get(route('disbursements.show', $disbursement))
            ->assertSee('data-progress-step="review" data-progress-state="upcoming"', false)
            ->assertSee('data-progress-step="decision" data-progress-state="completed"', false)
            ->assertSee('data-progress-step="payment" data-progress-state="current"', false)
            ->assertDontSee('Reviewed by');
    }

    public function test_admin_can_approve_another_users_pending_request_from_request_history(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('disbursements.index'))
            ->assertOk()
            ->assertSee('View Details')
            ->assertDontSee('Quick Review')
            ->assertSee(route('disbursements.show', CashDisbursement::query()->firstOrFail()), false)
            ->assertDontSee('data-open-fund-request-details', false);
    }

    public function test_non_admin_cannot_approve_or_reject_server_side(): void
    {
        $requester = $this->userWithRole('staff');
        $secretary = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($secretary)
            ->patch(route('disbursements.approve', $disbursement))
            ->assertForbidden();

        $this->actingAs($secretary)
            ->patch(route('disbursements.reject', $disbursement), ['rejection_reason' => 'Missing details'])
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'status' => 'pending']);
    }

    public function test_non_admin_can_view_pending_details_without_decision_actions(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertOk()
            ->assertSee('Emergency supplies')
            ->assertDontSee('Admin decision')
            ->assertDontSee(route('disbursements.approve', $disbursement), false)
            ->assertDontSee('Reject Fund Request')
            ->assertSee('Generate and Print Annex 12 DV')
            ->assertSee(route('disbursements.voucher', $disbursement), false)
            ->assertSee('data-confirm-title="Generate Disbursement Voucher?"', false)
            ->assertSee('data-confirm-ok-label="Confirm &amp; Download"', false)
            ->assertDontSee('Signature Pad')
            ->assertDontSee('Awaiting Physical Signatures')
            ->assertDontSee('Signed DV Uploaded')
            ->assertDontSee('Upload physically signed Annex 12 DV')
            ->assertDontSee('Missing signed DV documents requested');
    }

    public function test_only_requesting_staff_can_generate_a_disbursement_voucher(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'recipient' => 'Community Pharmacy',
            'requested_date' => '2026-09-12',
            'notes' => 'Prescription support',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->userWithRole('admin'))->get(route('disbursements.voucher', $disbursement))->assertForbidden();
        $response = $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=disbursement-voucher-'.$disbursement->id.'.pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_staff_can_generate_a_dv_for_an_admin_created_pending_request(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($admin);

        $this->actingAs($admin)
            ->get(route('disbursements.voucher', $disbursement))
            ->assertForbidden();

        $this->actingAs($staff)
            ->get(route('disbursements.show', $disbursement))
            ->assertOk()
            ->assertSee('Generate and Print Annex 12 DV');

        $response = $this->actingAs($staff)
            ->get(route('disbursements.voucher', $disbursement));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotNull($disbursement->fresh()->dv_number);
        $this->assertSame($admin->id, $disbursement->fresh()->requested_by);

        $this->actingAs($staff)
            ->get(route('disbursements.voucher', $disbursement))
            ->assertOk();
    }

    public function test_annex_12_prints_verified_punong_barangay_name_before_approval(): void
    {
        config(['disbursements.barangay.punong_barangay_name' => 'Hon. Verified Punong Barangay']);
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);

        $html = view('disbursements.pdf.voucher', [
            'disbursement' => $disbursement->load(['requester', 'approver']),
            'barangayProfile' => config('disbursements.barangay', []),
            'dvPreparedAt' => now(),
        ])->render();
        $boxC = substr($html, strpos($html, '<b>C. Certified:</b>'));

        $this->assertStringContainsString('Hon. Verified Punong Barangay', $boxC);
        $this->assertStringContainsString('class="signature-line"', $boxC);
        $this->assertStringNotContainsString($requester->name, $boxC);
    }

    public function test_staff_can_upload_a_signed_pdf_and_preview_it_inline(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));
        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('Upload signed Annex 12 DV')
            ->assertSee('Submit Signed DV')
            ->assertSee('physical_certification_confirmed');

        $response = $this->actingAs($requester)->post(route('disbursements.signed-voucher.upload', $disbursement), [
            'signed_voucher' => UploadedFile::fake()->createWithContent('signed-voucher.pdf', DemoSignedVoucherPdf::make('Test Signed DV')),
            'physical_certification_confirmed' => '1',
        ]);

        $response->assertRedirect();
        $voucher = DisbursementVoucher::query()->firstOrFail();
        $this->assertSame('pending_review', $voucher->review_status);
        $this->assertSame('pending_review', $disbursement->fresh()->signed_voucher_status);
        Storage::disk('local')->assertExists($voucher->path);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_signed_voucher_uploaded', 'actor_id' => $requester->id]);

        $preview = $this->actingAs($requester)->get(route('disbursements.signed-voucher.preview', $disbursement));
        $preview->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="signed-voucher.pdf"; filename*=UTF-8\'\'signed-voucher.pdf');
        $this->assertStringContainsString('/Count 1', $preview->streamedContent());
    }

    public function test_staff_cannot_upload_signed_voucher_after_admin_approval(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update([
            'status' => 'approved',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($requester)
            ->post(route('disbursements.signed-voucher.upload', $disbursement), [
                'signed_voucher' => UploadedFile::fake()->create('fully-signed-voucher.pdf', 20, 'application/pdf'),
                'physical_certification_confirmed' => '1',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'approved',
            'signed_voucher_status' => 'missing',
        ]);
    }

    public function test_staff_can_upload_a_signed_image_and_preview_it_inline(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));

        $this->actingAs($requester)->post(route('disbursements.signed-voucher.upload', $disbursement), [
            'signed_voucher' => UploadedFile::fake()->createWithContent(
                'signed-voucher.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII='),
            ),
            'physical_certification_confirmed' => '1',
        ])->assertRedirect();

        $preview = $this->actingAs($requester)->get(route('disbursements.signed-voucher.preview', $disbursement));
        $preview->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_signed_voucher_upload_rejects_unsupported_files(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));

        $this->actingAs($requester)
            ->post(route('disbursements.signed-voucher.upload', $disbursement), [
                'signed_voucher' => UploadedFile::fake()->create('signed-voucher.txt', 20, 'text/plain'),
                'physical_certification_confirmed' => '1',
            ])
            ->assertSessionHasErrors('signed_voucher');

        $this->assertDatabaseCount('disbursement_vouchers', 0);
    }

    public function test_approved_request_cannot_accept_signed_voucher_upload(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));
        $disbursement->forceFill([
            'status' => 'approved',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ])->save();

        $this->actingAs($requester)
            ->post(route('disbursements.signed-voucher.upload', $disbursement), [
                'signed_voucher' => UploadedFile::fake()->create('late-signed-voucher.pdf', 20, 'application/pdf'),
                'physical_certification_confirmed' => '1',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('disbursement_vouchers', 0);
        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'approved',
            'signed_voucher_status' => 'missing',
        ]);
    }

    public function test_admin_cannot_approve_pending_request_without_treasurer_certification(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);

        $this->actingAs($admin)
            ->patch(route('disbursements.approve', $disbursement))
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'status' => 'pending']);
    }

    public function test_admin_cannot_approve_after_staff_generates_dv_without_signed_voucher(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));

        $this->actingAs($admin)->patch(route('disbursements.review', $disbursement))->assertForbidden();
        $this->actingAs($admin)->patch(route('disbursements.approve', $disbursement))->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'pending',
            'approved_by' => null,
        ]);
    }

    public function test_admin_can_approve_after_signed_dv_is_reviewed_and_preserves_the_reviewer(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $reviewer = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));
        $this->actingAs($requester)->post(route('disbursements.signed-voucher.upload', $disbursement), [
            'signed_voucher' => UploadedFile::fake()->create('signed-voucher.pdf', 20, 'application/pdf'),
            'physical_certification_confirmed' => '1',
        ])->assertRedirect();

        $this->actingAs($reviewer)->patch(route('disbursements.review', $disbursement))->assertRedirect();
        $reviewedAt = $disbursement->latestVoucher()->firstOrFail()->reviewed_at;
        $this->travel(1)->minute();
        $this->actingAs($admin)->patch(route('disbursements.approve', $disbursement))
            ->assertRedirect(route('disbursements.show', $disbursement));

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'approved',
            'approved_by' => $admin->id,
            'signed_voucher_status' => 'approved',
        ]);
        $this->assertDatabaseHas('disbursement_vouchers', [
            'cash_disbursement_id' => $disbursement->id,
            'review_status' => 'approved',
            'reviewed_by' => $reviewer->id,
        ]);
        $this->assertEquals($reviewedAt, $disbursement->latestVoucher()->firstOrFail()->reviewed_at);
        $this->actingAs($requester)->get(route('disbursements.show', $disbursement))
            ->assertSee('data-progress-step="review" data-progress-state="completed"', false)
            ->assertSee('data-progress-step="decision" data-progress-state="completed"', false)
            ->assertSee('data-progress-step="payment" data-progress-state="current"', false);
    }

    public function test_admin_cannot_approve_when_the_reviewed_signed_dv_is_unavailable(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update(['dv_number' => '2026-09-0001']);
        $voucher = $this->signedVoucher($requester, $disbursement);

        $this->actingAs($admin)->patch(route('disbursements.review', $disbursement))->assertRedirect();
        Storage::disk('local')->delete($voucher->path);

        $this->patch(route('disbursements.approve', $disbursement))->assertForbidden();
        $this->assertSame('pending', $disbursement->fresh()->status);
    }

    public function test_staff_upload_records_physical_treasurer_certification_and_audit_it(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = $this->pendingDisbursement($requester);

        $this->actingAs($requester)->get(route('disbursements.voucher', $disbursement));
        $this->actingAs($requester)
            ->post(route('disbursements.signed-voucher.upload', $disbursement), [
                'signed_voucher' => UploadedFile::fake()->create('signed-voucher.pdf', 20, 'application/pdf'),
                'physical_certification_confirmed' => '1',
                'certification_notes' => 'Box B completed on the printed voucher.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'treasurer_certified_by' => $requester->id,
            'treasurer_certification_notes' => 'Box B completed on the printed voucher.',
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'disbursement_physical_certification_recorded',
            'actor_id' => $requester->id,
        ]);
    }

    public function test_authorized_staff_can_record_one_full_payment_for_an_approved_request(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update([
            'status' => 'approved',
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);
        $this->cashbookFunding($requester, 1250, 'cash');

        $this->actingAs($requester)
            ->post(route('disbursements.payment.store', $disbursement), [
                'payment_date' => '2026-10-30',
                'amount' => '1250.00',
                'payment_method' => 'cash',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'approved',
            'payment_status' => 'disbursed',
        ]);
        $this->assertDatabaseHas('cash_disbursement_payments', [
            'cash_disbursement_id' => $disbursement->id,
            'amount' => 1250.00,
            'payment_method' => 'cash',
            'released_by' => $requester->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_payment_recorded', 'actor_id' => $requester->id]);

        $this->actingAs($requester)
            ->get(route('disbursements.show', $disbursement))
            ->assertSee('Released')
            ->assertSee('₱1,250.00')
            ->assertSee('Actual Fund Disbursement')
            ->assertSee('Amount Released');
    }

    public function test_payment_requires_exact_approved_amount_and_prevents_duplicates(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = $this->pendingDisbursement($requester);
        $disbursement->update(['status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);
        $this->cashbookFunding($requester, 1250, 'cash');
        $this->cashbookFunding($requester, 1250, 'bank_transfer');

        $this->actingAs($requester)
            ->post(route('disbursements.payment.store', $disbursement), [
                'payment_date' => '2026-10-30', 'amount' => 1000, 'payment_method' => 'cash',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cash_disbursement_payments', 0);

        $this->actingAs($requester)
            ->post(route('disbursements.payment.store', $disbursement), [
                'payment_date' => '2026-10-30', 'amount' => 1250, 'payment_method' => 'check', 'reference_number' => 'CHK-001',
            ])
            ->assertRedirect();

        $this->actingAs($requester)
            ->post(route('disbursements.payment.store', $disbursement), [
                'payment_date' => '2026-10-31', 'amount' => 1250, 'payment_method' => 'cash',
            ])
            ->assertRedirect();
        $this->assertDatabaseCount('cash_disbursement_payments', 1);
    }

    public function test_check_and_bank_transfer_payments_require_references(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $check = $this->pendingDisbursement($requester);
        $check->update(['status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);

        $this->actingAs($requester)
            ->post(route('disbursements.payment.store', $check), [
                'payment_date' => '2026-10-30', 'amount' => $check->amount, 'payment_method' => 'check',
            ])
            ->assertSessionHasErrors('reference_number');
    }

    public function test_recorded_cash_or_bank_transfer_payments_are_not_duplicate_bank_withdrawals(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $cash = $this->pendingDisbursement($requester);
        $cash->update(['purpose' => 'Already paid cash request', 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);
        $bank = $this->pendingDisbursement($requester);
        $bank->update(['purpose' => 'Already paid bank request', 'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);
        $this->cashbookFunding($requester, 1250, 'cash');
        $this->cashbookFunding($requester, 1250, 'bank_transfer');

        foreach ([[$cash, 'cash', null], [$bank, 'bank_transfer', 'BANK-001']] as [$record, $method, $reference]) {
            $this->actingAs($requester)->post(route('disbursements.payment.store', $record), [
                'payment_date' => '2026-10-30', 'amount' => $record->amount, 'payment_method' => $method, 'reference_number' => $reference,
            ])->assertRedirect();
        }

        $this->actingAs($requester)
            ->get(route('bank-reconciliation.withdrawals'))
            ->assertOk()
            ->assertDontSee('Already paid cash request')
            ->assertSee('Already paid bank request');
    }

    public function test_only_admin_can_void_pending_unreconciled_contributions_and_action_is_audited(): void
    {
        $admin = $this->userWithRole('admin');
        $creator = $this->userWithRole('staff');
        $staff = $this->userWithRole('staff');
        $donor = Donor::query()->create([
            'donor_type' => 'individual', 'full_name' => 'Test Donor', 'address' => 'Test Address',
            'contact_number' => '09170000000', 'email' => 'void-test@example.com', 'status' => 'active',
        ]);
        $contribution = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $creator->id, 'type' => 'cash', 'status' => 'pending',
            'amount' => 500, 'payment_method' => 'cash', 'received_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('contributions.void', $contribution), ['void_reason' => 'Duplicate entry'])
            ->assertRedirect();

        $this->actingAs($staff)
            ->patch(route('contributions.void', $contribution), ['void_reason' => 'Duplicate entry'])
            ->assertForbidden();

        $this->assertDatabaseHas('contributions', ['id' => $contribution->id, 'status' => 'cancelled', 'voided_by' => $admin->id, 'void_reason' => 'Duplicate entry']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'contribution_voided', 'actor_id' => $admin->id]);
    }

    public function test_approved_disbursement_can_be_voided_and_audited(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 1250, 'purpose' => 'Emergency supplies', 'requested_by' => $requester->id,
            'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);

        $this->actingAs($admin)->patch(route('disbursements.void', $disbursement), ['void_reason' => 'Funds no longer needed'])->assertRedirect();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'voided_by' => $admin->id, 'void_reason' => 'Funds no longer needed']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'disbursement_voided', 'actor_id' => $admin->id]);
    }

    public function test_requester_cannot_reject_own_disbursement(): void
    {
        $requester = $this->userWithRole('staff');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 900,
            'purpose' => 'Relief goods',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'treasurer_certified_by' => $requester->id,
            'treasurer_certified_at' => now(),
        ]);

        $this->actingAs($requester)
            ->patch(route('disbursements.reject', $disbursement), ['rejection_reason' => 'Not needed anymore'])
            ->assertForbidden();

        $this->assertDatabaseHas('cash_disbursements', ['id' => $disbursement->id, 'status' => 'pending']);
    }

    public function test_admin_rejection_requires_reason_and_is_audited(): void
    {
        Storage::fake('local');
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $disbursement = CashDisbursement::query()->create([
            'amount' => 900,
            'purpose' => 'Relief goods',
            'requested_by' => $requester->id,
            'status' => 'pending',
            'treasurer_certified_by' => $requester->id,
            'treasurer_certified_at' => now(),
            'dv_number' => '2026-09-0001',
        ]);
        $this->signedVoucher($requester, $disbursement);
        $this->actingAs($admin)->patch(route('disbursements.review', $disbursement))->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('disbursements.reject', $disbursement), [])
            ->assertSessionHasErrors('rejection_reason');

        $response = $this->actingAs($admin)->patch(route('disbursements.reject', $disbursement), [
            'rejection_reason' => 'Insufficient supporting documents',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('cash_disbursements', [
            'id' => $disbursement->id,
            'status' => 'rejected',
            'rejection_reason' => 'Insufficient supporting documents',
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'disbursement_rejected',
            'actor_id' => $admin->id,
        ]);
        $this->actingAs($requester)->get(route('disbursements.show', $disbursement))
            ->assertSee('data-progress-step="review" data-progress-state="completed"', false)
            ->assertSee('data-progress-step="decision" data-progress-state="rejected"', false)
            ->assertSee('data-progress-step="payment" data-progress-state="upcoming"', false)
            ->assertSee('Insufficient supporting documents');
    }

    public function test_dashboard_and_ledger_totals_only_count_approved_active_disbursements(): void
    {
        $requester = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');

        $approved = CashDisbursement::query()->create([
            'amount' => 1000, 'purpose' => 'Approved spend', 'requested_by' => $requester->id,
            'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
        ]);
        CashDisbursementPayment::query()->create([
            'cash_disbursement_id' => $approved->id,
            'payment_date' => now()->toDateString(),
            'amount' => 1000,
            'payment_method' => 'cash',
            'released_by' => $admin->id,
            'released_at' => now(),
        ]);
        CashDisbursement::query()->create([
            'amount' => 500, 'purpose' => 'Still pending', 'requested_by' => $requester->id,
            'status' => 'pending',
        ]);
        CashDisbursement::query()->create([
            'amount' => 300, 'purpose' => 'Rejected spend', 'requested_by' => $requester->id,
            'status' => 'rejected', 'rejected_at' => now(), 'rejection_reason' => 'Denied',
        ]);
        CashDisbursement::query()->create([
            'amount' => 700, 'purpose' => 'Voided approved spend', 'requested_by' => $requester->id,
            'status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now(),
            'voided_at' => now(), 'voided_by' => $admin->id, 'void_reason' => 'Funds unused',
        ]);

        $metrics = (new DashboardMetrics())->build();

        $this->assertEquals(1000.0, (float) $metrics['disbursements']['total_disbursed']);
        $this->assertDatabaseHas('cash_disbursements', ['id' => $approved->id, 'status' => 'approved']);
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::query()->firstOrCreate(['name' => $role], ['display_name' => ucfirst($role), 'description' => ucfirst($role).' role']);
        return User::factory()->create(['role_id' => $roleModel->id]);
    }

    private function pendingDisbursement(User $requester): CashDisbursement
    {
        return CashDisbursement::query()->create([
            'amount' => 1250,
            'purpose' => 'Emergency supplies',
            'recipient' => 'Community Pharmacy',
            'requested_date' => '2026-09-12',
            'requested_by' => $requester->id,
            'status' => 'pending',
        ]);
    }

    private function cashbookFunding(User $staff, float $amount, string $paymentMethod): Contribution
    {
        $donor = Donor::query()->create([
            'donor_type' => 'individual', 'full_name' => 'Payment test donor', 'address' => 'Barangay',
            'contact_number' => '09170000000', 'status' => 'active',
        ]);

        return Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => $amount, 'payment_method' => $paymentMethod, 'received_at' => '2026-10-01',
            'reconciliation_bank_account' => $paymentMethod === 'bank_transfer' ? config('bank_reconciliation.bank_accounts.0') : null,
        ]);
    }

    private function signedVoucher(User $requester, CashDisbursement $disbursement): DisbursementVoucher
    {
        Storage::disk('local')->put("disbursements/{$disbursement->id}/signed-vouchers/signed.pdf", '%PDF-1.4 test');

        return $disbursement->vouchers()->create([
            'document_type' => 'signed_voucher',
            'review_status' => 'pending_review',
            'disk' => 'local',
            'path' => "disbursements/{$disbursement->id}/signed-vouchers/signed.pdf",
            'original_name' => 'signed.pdf',
            'mime_type' => 'application/pdf',
            'size' => 12,
            'uploaded_by' => $requester->id,
        ]);
    }

    private function signatureData(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    }
}
