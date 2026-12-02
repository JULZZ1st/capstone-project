<?php

namespace Database\Seeders;

use App\Http\Requests\Disbursements\StoreDisbursementRequest;
use App\Models\CashDisbursement;
use App\Models\DisbursementVoucher;
use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Services\Disbursements\ApproveDisbursement;
use App\Services\Disbursements\GenerateDvNumber;
use App\Services\Disbursements\RecordDisbursementPayment;
use App\Services\Disbursements\RequestDisbursement;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class November2026FundRequestBankDemoSeeder extends Seeder
{
    private const MARKER = 'DEMO-NOV26-FUND-REQUEST';
    private const REVIEWER_EMAIL = 'demo-admin-reviewer@barangay.test';
    private const REVIEWER_PASSWORD = 'DemoAdmin@2026_Test';
    private const BANK_ACCOUNT = 'LANDBANK Barangay Operating Account';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The November 2026 demo seeder refuses to run in production.');
        }

        $staff = User::query()->where('email', env('BANK_RECONCILIATION_DEMO_USER_EMAIL', 'staff@barangay.test'))->where('status', 'active')->firstOrFail();
        if (! $staff->hasRole('staff')) {
            throw new RuntimeException('The demo target must be an active Staff account.');
        }

        $workspace = $this->resolveWorkspace($staff);
        $approver = $this->workspaceAdmin($workspace, $staff);
        if ($approver === null) {
            throw new RuntimeException('An active Admin is required for the demo workflow.');
        }
        app(WorkspaceContext::class)->set($workspace);

        try {
            [$reviewer, $requests, $period] = DB::transaction(function () use ($workspace, $staff, $approver): array {
                $reviewer = $this->ensureIndependentReviewer($workspace, $approver);
                $requests = [];
                foreach ($this->definitions() as $definition) {
                    $requests[$definition['key']] = $this->ensureRequest($definition, $staff, $reviewer, $approver);
                }

                return [$reviewer, $requests, $this->ensurePeriod($workspace, $staff)];
            });
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info("Workspace: {$workspace->name} (#{$workspace->id})");
        $this->command?->info("Independent demo reviewer: {$reviewer->email} (#{$reviewer->id})");
        $this->command?->info("November period: #{$period->id} (draft; no CSV import or reconciliation performed)");

        foreach ($requests as $request) {
            $payment = $request->payment;
            $this->command?->line(sprintf(
                '%s | FR #%d | DV %s | %s | PHP %s | %s%s',
                $request->supporting_reference,
                $request->id,
                $request->dv_number ?: 'not generated',
                strtoupper($request->status).($request->payment_status === 'disbursed' ? ' / PAID' : ''),
                number_format((float) $request->amount, 2),
                $payment?->payment_method ?: 'no payment',
                $payment?->reference_number ? ' / '.$payment->reference_number : '',
            ));
        }
    }

    private function ensureRequest(array $definition, User $staff, User $reviewer, User $approver): CashDisbursement
    {
        $reference = self::MARKER.'-'.$definition['key'];
        $existing = CashDisbursement::query()->where('supporting_reference', $reference)->first();

        if ($existing !== null) {
            $existing->forceFill([
                'purpose' => $definition['purpose'],
                'recipient' => $definition['recipient'],
            ])->save();
            $this->assertExistingRequest($existing, $definition, $staff, $reviewer, $approver);
            return $existing->fresh(['payment', 'latestVoucher']);
        }

        $payload = [
            'amount' => $definition['amount'],
            'purpose' => $definition['purpose'],
            'emergency_category' => $definition['category'],
            'recipient' => $definition['recipient'],
            'payee_address' => 'DEMO Barangay Office, Cebu City',
            'requested_date' => $definition['requested_date'],
            'payee_tin' => null,
            'obr_number' => 'DEMO-OBR-NOV26-'.$definition['key'],
            'notes' => self::MARKER.' | Manual testing fixture only.',
        ];

        $validated = Validator::make($payload, [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'purpose' => ['required', 'string', 'max:2000'],
            'emergency_category' => ['required', \Illuminate\Validation\Rule::in(StoreDisbursementRequest::EMERGENCY_CATEGORIES)],
            'recipient' => ['required', 'string', 'max:255'],
            'payee_address' => ['required', 'string', 'max:255'],
            'payee_tin' => ['nullable', 'string', 'max:30'],
            'obr_number' => ['nullable', 'string', 'max:255'],
            'requested_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $request = app(RequestDisbursement::class)->handle($validated, $staff);
        $request->forceFill(['supporting_reference' => $reference])->save();

        if ($definition['dv'] === true) {
            $request = $this->generateDv($request, $staff);
        }

        if ($definition['signed'] === true) {
            $this->uploadSignedVoucherFixture($request, $staff);
            if ($definition['state'] === 'approved') {
                $this->reviewVoucher($request, $reviewer);
                $request = app(ApproveDisbursement::class)->handle($request, $approver);
            }
        }

        if ($definition['state'] === 'approved' && $definition['signed'] !== true) {
            throw new RuntimeException('Approved demo requests must use the signed-voucher workflow.');
        }

        if ($definition['payment'] !== null) {
            app(RecordDisbursementPayment::class)->handle($request, [
                'payment_date' => $definition['payment']['date'],
                'amount' => $definition['amount'],
                'payment_method' => $definition['payment']['method'],
                'bank_account' => self::BANK_ACCOUNT,
                'reference_number' => $definition['payment']['reference'],
            ], $staff);
        }

        return $request->fresh(['payment', 'latestVoucher']);
    }

    private function generateDv(CashDisbursement $request, User $staff): CashDisbursement
    {
        Gate::forUser($staff)->authorize('generateVoucher', $request);
        $request->forceFill([
            'dv_number' => app(GenerateDvNumber::class)->handle((int) $request->workspace_id, $request->requested_date),
        ])->save();
        SecurityActivityEvent::query()->create([
            'user_id' => $request->requested_by,
            'actor_id' => $staff->id,
            'action' => 'disbursement_dv_generated',
            'summary' => "{$staff->name} generated demo DV for fund request #{$request->id}.",
            'metadata' => ['disbursement_id' => $request->id, 'dv_number' => $request->dv_number],
            'occurred_at' => now(),
        ]);

        return $request->fresh();
    }

    private function uploadSignedVoucherFixture(CashDisbursement $request, User $staff): DisbursementVoucher
    {
        Gate::forUser($staff)->authorize('uploadSignedVoucher', $request);
        $path = 'disbursements/'.$request->id.'/signed-vouchers/'.self::MARKER.'-'.$request->id.'.pdf';
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $pdf);
        }
        if (! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('Unable to store the signed voucher demo fixture.');
        }

        $voucher = $request->vouchers()->firstOrCreate([
            'document_type' => 'signed_voucher',
            'original_name' => basename($path),
        ], [
            'review_status' => 'pending_review',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => strlen($pdf),
            'uploaded_by' => $staff->id,
        ]);

        if ($voucher->path !== $path || $voucher->mime_type !== 'application/pdf') {
            throw new RuntimeException('Existing signed voucher fixture differs; refusing to overwrite it.');
        }

        $request->forceFill([
            'signed_voucher_status' => 'pending_review',
            'treasurer_certified_by' => $staff->id,
            'treasurer_certified_at' => now(),
            'treasurer_certification_notes' => 'DEMO fixture: physical certification recorded for manual testing.',
        ])->save();

        return $voucher->fresh();
    }

    private function reviewVoucher(CashDisbursement $request, User $reviewer): void
    {
        $request->refresh()->load('latestVoucher');
        Gate::forUser($reviewer)->authorize('review', $request);
        $voucher = $request->latestVoucher;
        $voucher->forceFill([
            'review_status' => 'reviewed',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_reason' => null,
        ])->save();
        $request->forceFill(['signed_voucher_status' => 'reviewed'])->save();
        SecurityActivityEvent::query()->create([
            'user_id' => $request->requested_by,
            'actor_id' => $reviewer->id,
            'action' => 'disbursement_reviewed',
            'summary' => "{$reviewer->name} independently reviewed demo fund request #{$request->id}.",
            'metadata' => ['disbursement_id' => $request->id, 'voucher_id' => $voucher->id],
            'occurred_at' => now(),
        ]);
    }

    private function assertExistingRequest(CashDisbursement $request, array $definition, User $staff, User $reviewer, User $approver): void
    {
        $payment = $request->payment;
        $voucher = $request->latestVoucher;
        $valid = (int) $request->workspace_id === (int) app(WorkspaceContext::class)->requireId()
            && (int) $request->requested_by === (int) $staff->id
            && bccomp((string) $request->amount, (string) $definition['amount'], 2) === 0
            && $request->requested_date?->toDateString() === $definition['requested_date']
            && $request->notes !== null && str_contains($request->notes, self::MARKER);

        if ($definition['state'] === 'approved') {
            $valid = $valid && $request->status === 'approved' && (int) $request->approved_by === (int) $approver->id;
        } else {
            $valid = $valid && $request->status === 'pending' && $request->approved_by === null;
        }

        if ($definition['payment'] !== null) {
            $valid = $valid && $payment !== null
                && $payment->payment_method === $definition['payment']['method']
                && $payment->reference_number === $definition['payment']['reference']
                && $payment->payment_date?->toDateString() === $definition['payment']['date']
                && bccomp((string) $payment->amount, (string) $definition['amount'], 2) === 0;
        } else {
            $valid = $valid && $payment === null;
        }

        if ($definition['signed'] === true) {
            $valid = $valid && $voucher !== null && Storage::disk($voucher->disk)->exists($voucher->path);
        }

        if (! $valid) {
            throw new RuntimeException("Existing demo fund request {$request->supporting_reference} differs; refusing to overwrite it.");
        }
    }

    private function ensurePeriod(Workspace $workspace, User $staff): \App\Models\BankReconciliation
    {
        $period = \App\Models\BankReconciliation::query()->where('workspace_id', $workspace->id)
            ->whereDate('period_start', '2026-11-01')->whereDate('period_end', '2026-11-30')->first();
        if ($period !== null) {
            $notes = strtolower((string) $period->notes);
            if (! $period->isDraft() || (! str_contains($notes, 'demo') && ! str_contains($notes, 'test') && ! str_contains($notes, 'sample'))) {
                throw new RuntimeException('A non-demo or non-draft November 2026 period exists; refusing to modify it.');
            }
            return $period;
        }

        return app(ReconciliationPeriodService::class)->create([
            'workspace_id' => $workspace->id,
            'bank_account' => self::BANK_ACCOUNT,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'opening_balance' => 100000.00,
            'bank_ending_balance' => 172991.67,
            'prepared_by' => $staff->id,
            'notes' => self::MARKER.' | Draft only. Import CSV manually for testing.',
        ]);
    }

    private function ensureIndependentReviewer(Workspace $workspace, User $approver): User
    {
        $role = Role::query()->where('name', Role::ADMIN)->firstOrFail();
        $reviewer = User::query()->where('email', self::REVIEWER_EMAIL)->first();
        if ($reviewer !== null) {
            if (! $reviewer->hasRole('admin') || $reviewer->status !== 'active' || $reviewer->name !== 'DEMO Admin Reviewer') {
                throw new RuntimeException('The existing demo reviewer account is not safe to reuse.');
            }
        } else {
            $reviewer = User::query()->create([
                'role_id' => $role->id,
                'first_name' => 'DEMO',
                'last_name' => 'Admin Reviewer',
                'name' => 'DEMO Admin Reviewer',
                'email' => self::REVIEWER_EMAIL,
                'password' => Hash::make(self::REVIEWER_PASSWORD),
                'must_change_password' => false,
                'status' => 'active',
            ]);
        }

        $workspace->memberships()->firstOrCreate(
            ['user_id' => $reviewer->id],
            ['role_id' => $role->id, 'status' => 'active'],
        );

        if ((int) $reviewer->id === (int) $approver->id) {
            throw new RuntimeException('The independent demo reviewer must differ from the approver.');
        }

        return $reviewer->fresh();
    }

    private function resolveWorkspace(User $staff): Workspace
    {
        $memberships = $staff->workspaceMemberships()->where('status', 'active')->with('workspace')->get();
        if ($memberships->count() !== 1) {
            throw new RuntimeException('The demo Staff account must have exactly one active workspace membership.');
        }
        return $memberships->firstOrFail()->workspace;
    }

    private function workspaceAdmin(Workspace $workspace, User $excluded): ?User
    {
        return User::query()->where('status', 'active')->whereKeyNot($excluded->id)
            ->whereHas('role', fn ($query) => $query->where('name', 'admin'))
            ->whereHas('workspaceMemberships', fn ($query) => $query->where('workspace_id', $workspace->id)->where('status', 'active'))
            ->orderBy('id')->first();
    }

    private function definitions(): array
    {
        return [
            ['key' => '001', 'amount' => '6500.00', 'requested_date' => '2026-11-02', 'category' => 'Typhoon', 'purpose' => 'Procurement of 150 family food packs for typhoon preparedness and immediate relief distribution', 'recipient' => 'San Isidro General Merchandise', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => ['date' => '2026-11-05', 'method' => 'check', 'reference' => 'CHK-NOV26-001']],
            ['key' => '002', 'amount' => '9800.00', 'requested_date' => '2026-11-06', 'category' => 'Health Outbreak', 'purpose' => 'Purchase of basic medicines, first-aid kits, and protective supplies for the barangay health station', 'recipient' => 'Cebu Community Health Supplies', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => ['date' => '2026-11-12', 'method' => 'bank_transfer', 'reference' => 'BT-NOV26-002']],
            ['key' => '003', 'amount' => '12750.00', 'requested_date' => '2026-11-10', 'category' => 'Flood', 'purpose' => 'Purchase of water pumps, sandbags, and hand tools for flood response and drainage protection', 'recipient' => 'Cebu North Builders Supply', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => ['date' => '2026-11-19', 'method' => 'check', 'reference' => 'CHK-NOV26-003']],
            ['key' => '004', 'amount' => '18000.00', 'requested_date' => '2026-11-18', 'category' => 'Other Emergency', 'purpose' => 'Purchase of rice, canned goods, and hygiene items for the November family relief program', 'recipient' => 'Kamputhaw Women\'s Cooperative', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => ['date' => '2026-11-26', 'method' => 'check', 'reference' => 'CHK-NOV26-004']],
            ['key' => '005', 'amount' => '22500.00', 'requested_date' => '2026-11-20', 'category' => 'Other Emergency', 'purpose' => 'Purchase of filing cabinets, printer supplies, and document storage materials for barangay records', 'recipient' => 'Cebu Office Systems and Supplies', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => null],
            ['key' => '006', 'amount' => '11200.00', 'requested_date' => '2026-11-21', 'category' => 'Health Outbreak', 'purpose' => 'Replenishment of essential medicines and wound-care supplies for the barangay health station', 'recipient' => 'Cebu Medical and Laboratory Supplies', 'state' => 'approved', 'dv' => true, 'signed' => true, 'payment' => null],
            ['key' => '007', 'amount' => '7600.00', 'requested_date' => '2026-11-24', 'category' => 'Flood', 'purpose' => 'Purchase of shovels, gloves, sacks, and hauling materials for drainage clearing operations', 'recipient' => 'Kamputhaw Hardware and Construction Supply', 'state' => 'pending', 'dv' => true, 'signed' => true, 'payment' => null],
            ['key' => '008', 'amount' => '8900.00', 'requested_date' => '2026-11-25', 'category' => 'Other Emergency', 'purpose' => 'Procurement of 120 food packs for registered senior citizens during the November assistance activity', 'recipient' => 'Kamputhaw Senior Citizens Association', 'state' => 'pending', 'dv' => false, 'signed' => false, 'payment' => null],
            ['key' => '009', 'amount' => '5400.00', 'requested_date' => '2026-11-28', 'category' => 'Typhoon', 'purpose' => 'Purchase of garbage bags, brooms, rakes, and disinfectant for the community clean-up drive', 'recipient' => 'Kamputhaw Clean and Green Committee', 'state' => 'pending', 'dv' => false, 'signed' => false, 'payment' => null],
        ];
    }
}
