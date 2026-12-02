<?php

namespace Database\Seeders;

use App\Models\CashDisbursement;
use App\Models\DisbursementVoucher;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Disbursements\ApproveDisbursement;
use App\Services\Disbursements\GenerateDvNumber;
use App\Services\Disbursements\RecordDisbursementPayment;
use App\Services\Disbursements\RequestDisbursement;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Creates November 2026 Fund Request workflow fixtures only.
 * The companion CSV is intentionally not imported by this seeder.
 */
class November2026FundRequestDemoSeeder extends Seeder
{
    private const MARKER = 'DEMO-NOV26-FUND-REQUEST';
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';
    private const CSV = 'demo-data/november-2026-landbank-statement.csv';

    public function run(): void
    {
        $workspace = Workspace::query()->where('slug', 'legacy')->firstOrFail();
        $staff = $this->member($workspace, 'staff');
        $admin = $this->member($workspace, 'admin', $staff->id);

        app(WorkspaceContext::class)->set($workspace);
        try {
            $rows = DB::transaction(function () use ($workspace, $staff, $admin): array {
                return collect($this->definitions())->map(
                    fn (array $definition) => $this->ensureRequest($workspace, $staff, $admin, $definition)
                )->all();
            });
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info('Workspace: '.$workspace->name.' (#'.$workspace->id.')');
        $this->command?->info('Prepared '.count($rows).' DEMO Fund Requests. CSV was not imported.');
        $this->command?->info('CSV: '.base_path(self::CSV));
        foreach ($rows as $row) {
            $this->command?->line(sprintf(
                '#%d | %s | PHP %s | %s | %s | %s',
                $row['id'], $row['status'], number_format($row['amount'], 2), $row['payment_method'] ?: 'unpaid',
                $row['reference'] ?: '—', $row['payment_status'],
            ));
        }
    }

    private function ensureRequest(Workspace $workspace, User $staff, User $admin, array $definition): array
    {
        $marker = self::MARKER.'-'.$definition['key'];
        $request = CashDisbursement::query()->where('workspace_id', $workspace->id)->where('notes', $marker)->first();

        if ($request !== null) {
            $this->assertExisting($request, $definition, $staff, $admin);
            return $this->summary($request->fresh());
        }

        $request = app(RequestDisbursement::class)->handle([
            'amount' => $definition['amount'],
            'purpose' => $definition['purpose'],
            'emergency_category' => $definition['category'],
            'recipient' => $definition['recipient'],
            'requested_date' => $definition['requested_date'],
            'payee_address' => 'DEMO — Barangay sample address, not a real payee',
            'payee_tin' => null,
            'fund_source' => config('disbursements.fund_sources.0', 'General Fund'),
            'obr_number' => 'DEMO-OBR-NOV26-'.$definition['key'],
            'notes' => $marker,
        ], $staff);

        $request->forceFill([
            'dv_number' => app(GenerateDvNumber::class)->handle($workspace->id, $request->requested_date),
        ])->save();
        $this->audit($request, $staff, 'disbursement_dv_generated', 'Generated DEMO Annex 12 DV.', ['dv_number' => $request->dv_number]);
        $this->createSignedVoucher($request, $staff);
        $this->reviewVoucher($request->fresh(), $admin);

        if ($definition['status'] === 'approved') {
            $request = app(ApproveDisbursement::class)->handle($request->fresh(), $admin);
        }

        if ($definition['payment'] !== null) {
            if ($definition['status'] !== 'approved') {
                throw new RuntimeException('A DEMO payment cannot be recorded before approval.');
            }
            app(RecordDisbursementPayment::class)->handle($request->fresh(), [
                'payment_date' => $definition['payment']['date'],
                'amount' => $definition['amount'],
                'payment_method' => $definition['payment']['method'],
                'bank_account' => self::ACCOUNT,
                'reference_number' => $definition['payment']['reference'],
            ], $staff);
        }

        return $this->summary($request->fresh());
    }

    private function createSignedVoucher(CashDisbursement $request, User $staff): void
    {
        $path = 'disbursements/'.$request->id.'/signed-vouchers/demo-november-2026-signed-dv.pdf';
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        Storage::disk('local')->put($path, $pdf);

        $voucher = $request->vouchers()->first();
        if ($voucher !== null) {
            if ($voucher->path !== $path || ! Storage::disk($voucher->disk)->exists($voucher->path)) {
                throw new RuntimeException('Existing DEMO signed voucher differs; refusing to overwrite it.');
            }
            return;
        }

        $request->vouchers()->create([
            'document_type' => 'signed_voucher', 'review_status' => 'pending_review', 'disk' => 'local',
            'path' => $path, 'original_name' => 'demo-november-2026-signed-dv.pdf', 'mime_type' => 'application/pdf',
            'size' => strlen($pdf), 'uploaded_by' => $staff->id,
        ]);
        $request->forceFill([
            'signed_voucher_status' => 'pending_review', 'treasurer_certified_by' => $staff->id,
            'treasurer_certified_at' => now(), 'treasurer_certification_notes' => 'DEMO physical certification fixture.',
        ])->save();
        $this->audit($request, $staff, 'disbursement_signed_voucher_uploaded', 'Uploaded DEMO signed voucher fixture.');
    }

    private function reviewVoucher(CashDisbursement $request, User $admin): void
    {
        $voucher = $request->latestVoucher;
        if ($voucher === null || ! Storage::disk($voucher->disk)->exists($voucher->path)) {
            throw new RuntimeException('Cannot review a DEMO request without a signed document.');
        }
        Gate::forUser($admin)->authorize('review', $request);
        $voucher->forceFill(['review_status' => 'reviewed', 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
        $request->forceFill(['signed_voucher_status' => 'reviewed'])->save();
        $this->audit($request, $admin, 'disbursement_reviewed', 'Independent Admin reviewed DEMO signed voucher.');
    }

    private function assertExisting(CashDisbursement $request, array $definition, User $staff, User $admin): void
    {
        $payment = $request->payment;
        $valid = (float) $request->amount === (float) $definition['amount']
            && $request->requested_date?->toDateString() === $definition['requested_date']
            && (int) $request->requested_by === $staff->id
            && ($definition['status'] === 'pending' ? $request->status === 'pending' : $request->status === 'approved')
            && (($definition['payment'] === null && $payment === null) || ($payment !== null
                && $payment->payment_method === $definition['payment']['method']
                && $payment->payment_date?->toDateString() === $definition['payment']['date']
                && $payment->reference_number === $definition['payment']['reference']));
        if (! $valid || ! str_starts_with((string) $request->notes, self::MARKER)) {
            throw new RuntimeException('Refusing to modify conflicting existing DEMO marker '.$request->notes.'.');
        }
        if ($definition['status'] === 'approved' && (int) $request->approved_by !== $admin->id) {
            throw new RuntimeException('Existing DEMO request has the wrong independent Admin approver.');
        }
    }

    private function summary(CashDisbursement $request): array
    {
        return [
            'id' => $request->id, 'status' => $request->status, 'amount' => (float) $request->amount,
            'payment_method' => $request->payment?->payment_method, 'reference' => $request->payment?->reference_number,
            'payment_status' => $request->payment_status, 'dv' => $request->dv_number,
        ];
    }

    private function audit(CashDisbursement $request, User $actor, string $action, string $summary, array $metadata = []): void
    {
        SecurityActivityEvent::query()->create([
            'user_id' => $request->requested_by, 'actor_id' => $actor->id, 'action' => $action,
            'summary' => $summary.' Fund Request #'.$request->id.'.',
            'metadata' => ['disbursement_id' => $request->id, 'demo_marker' => $request->notes, ...$metadata],
            'occurred_at' => now(),
        ]);
    }

    private function member(Workspace $workspace, string $role, ?int $exclude = null): User
    {
        return User::query()->where('status', 'active')->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))
            ->whereHas('role', fn ($q) => $q->where('name', $role))
            ->whereHas('workspaceMemberships', fn ($q) => $q->where('workspace_id', $workspace->id)->where('status', 'active'))
            ->firstOrFail();
    }

    private function definitions(): array
    {
        return [
            ['key' => '001', 'amount' => 6500.00, 'requested_date' => '2026-11-02', 'category' => 'Typhoon', 'purpose' => 'DEMO relief goods procurement', 'recipient' => 'DEMO Relief Goods Supplier', 'status' => 'approved', 'payment' => ['date' => '2026-11-05', 'method' => 'bank_transfer', 'reference' => 'DEMO-NOV26-BT-001']],
            ['key' => '002', 'amount' => 9800.00, 'requested_date' => '2026-11-04', 'category' => 'Health Outbreak', 'purpose' => 'DEMO community health supplies', 'recipient' => 'DEMO Community Health Supplier', 'status' => 'approved', 'payment' => ['date' => '2026-11-12', 'method' => 'check', 'reference' => 'DEMO-NOV26-CHK-002']],
            ['key' => '003', 'amount' => 12750.00, 'requested_date' => '2026-11-08', 'category' => 'Flood', 'purpose' => 'DEMO emergency response materials', 'recipient' => 'DEMO Emergency Materials Supplier', 'status' => 'approved', 'payment' => ['date' => '2026-11-19', 'method' => 'bank_transfer', 'reference' => 'DEMO-NOV26-BT-003']],
            ['key' => '004', 'amount' => 15000.00, 'requested_date' => '2026-11-11', 'category' => 'Typhoon', 'purpose' => 'DEMO shelter repair materials', 'recipient' => 'DEMO Shelter Repair Supplier', 'status' => 'approved', 'payment' => ['date' => '2026-11-22', 'method' => 'check', 'reference' => 'DEMO-NOV26-CHK-004']],
            ['key' => '005', 'amount' => 11200.00, 'requested_date' => '2026-11-14', 'category' => 'Health Outbreak', 'purpose' => 'DEMO medicines and first-aid supplies', 'recipient' => 'DEMO Health Supplies Supplier', 'status' => 'approved', 'payment' => null],
            ['key' => '006', 'amount' => 7800.00, 'requested_date' => '2026-11-17', 'category' => 'Flood', 'purpose' => 'DEMO drainage clearing equipment', 'recipient' => 'DEMO Equipment Rental', 'status' => 'approved', 'payment' => null],
            ['key' => '007', 'amount' => 9200.00, 'requested_date' => '2026-11-20', 'category' => 'Other Emergency', 'purpose' => 'DEMO family food packs', 'recipient' => 'DEMO Food Pack Supplier', 'status' => 'pending', 'payment' => null],
            ['key' => '008', 'amount' => 5400.00, 'requested_date' => '2026-11-23', 'category' => 'Typhoon', 'purpose' => 'DEMO tarpaulins and ropes', 'recipient' => 'DEMO Resilience Supplies', 'status' => 'pending', 'payment' => null],
            ['key' => '009', 'amount' => 6800.00, 'requested_date' => '2026-11-27', 'category' => 'Health Outbreak', 'purpose' => 'DEMO sanitation kits', 'recipient' => 'DEMO Sanitation Supplier', 'status' => 'pending', 'payment' => null],
        ];
    }
}
