<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\BankWithdrawalDisbursementMatch;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\ReconciliationDiscrepancy;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CapstoneDefenseDemoSeeder extends Seeder
{
    private const MARKER = 'CAPSTONE-DEFENSE-2026';
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';

    public function run(): void
    {
        if (app()->environment() !== 'local' || ! in_array((string) DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException('Refusing demo seeding: the active database is not confirmed local.');
        }

        $workspace = Workspace::query()->where('slug', 'barangay')->where('status', 'active')->first();
        if (! $workspace) throw new RuntimeException('Active Barangay workspace was not found.');
        $staff = User::query()->where('email', trim((string) env('BANK_RECONCILIATION_DEMO_USER_EMAIL', 'staff@barangay.test')))->firstOrFail();
        $admin = User::query()->where('status', 'active')->where('id', '!=', $staff->id)->whereHas('role', fn ($q) => $q->where('name', 'admin'))->whereHas('workspaceMemberships', fn ($q) => $q->where('workspace_id', $workspace->id)->where('status', 'active'))->firstOrFail();
        $donor = Donor::query()->where('workspace_id', $workspace->id)->where('status', 'active')->orderBy('id')->firstOrFail();
        app(WorkspaceContext::class)->set($workspace);
        try {
            $result = DB::transaction(function () use ($workspace, $staff, $admin, $donor): array {
                $this->cleanOldDemoData((int) $workspace->id);
                $periods = [];
                foreach (array_reverse($this->history()) as $d) $periods[$d['key']] = app(ReconciliationPeriodService::class)->create(['workspace_id' => $workspace->id, 'bank_account' => self::ACCOUNT, 'period_start' => $d['start'], 'period_end' => $d['end'], 'opening_balance' => $d['opening'], 'bank_ending_balance' => $d['ending'], 'prepared_by' => $staff->id, 'notes' => self::MARKER.'-PERIOD-'.strtoupper($d['key'])]);
                foreach ($this->history() as $d) $this->historyTransactions($workspace, $staff, $admin, $donor, $d);
                $approval = app(ReconciliationApprovalService::class);
                foreach ($this->history() as $d) { $p = $periods[$d['key']]->fresh(); app(ReconciliationPeriodService::class)->recalculate($p); $approval->submit($p->fresh(), $staff); $approval->approve($p->fresh(), $admin); }
                $this->november($workspace, $staff, $admin, $donor);
                if (BankReconciliation::query()->whereBetween('period_start', ['2026-11-01', '2026-11-30'])->exists()) throw new RuntimeException('November reconciliation period unexpectedly exists.');
                return $periods;
            });
        } finally { app(WorkspaceContext::class)->clear(); }
        $this->command?->info('Seeded '.count($result).' locked historical periods and November business records in '.$workspace->name.' (#'.$workspace->id.').');
        foreach (BankReconciliation::query()->orderBy('period_start')->get() as $p) $this->command?->line(sprintf('PERIOD %s | %s | opening %.2f | deposits %.2f | withdrawals %.2f | ending %.2f | difference %.2f', $p->period_start->format('Y-m'), $p->status, $p->opening_balance, $p->cash_in, $p->cash_out, $p->bank_ending_balance, $p->reconciliation_difference));
        $this->command?->info('November reconciliation period: none. November bank ledger entries: '.BankLedgerEntry::query()->whereBetween('transaction_date', ['2026-11-01', '2026-11-30'])->count().'.');
    }

    private function history(): array
    {
        return [
            ['key'=>'jun','start'=>'2026-06-01','end'=>'2026-06-30','opening'=>250000,'ending'=>307000,'in'=>[45000,32500,60000],'out'=>[18000,27500,35000]],
            ['key'=>'jul','start'=>'2026-07-01','end'=>'2026-07-31','opening'=>307000,'ending'=>372000,'in'=>[52000,41500,68500],'out'=>[22000,31000,44000]],
            ['key'=>'aug','start'=>'2026-08-01','end'=>'2026-08-31','opening'=>372000,'ending'=>425000,'in'=>[37500,55000,72500],'out'=>[24500,38000,49500]],
            ['key'=>'sep','start'=>'2026-09-01','end'=>'2026-09-30','opening'=>425000,'ending'=>488000,'in'=>[48000,61500,73500],'out'=>[27000,41000,52000]],
            ['key'=>'oct','start'=>'2026-10-01','end'=>'2026-10-31','opening'=>488000,'ending'=>548000,'in'=>[55000,68000,79000],'out'=>[36000,47000,59000]],
        ];
    }

    private function historyTransactions($workspace, User $staff, User $admin, Donor $donor, array $d): void
    {
        $dates = [$d['start'], date('Y-m-d', strtotime($d['start'].' +10 days')), date('Y-m-d', strtotime($d['start'].' +20 days'))];
        foreach ($d['in'] as $i => $amount) {
            $ref = self::MARKER.'-'.strtoupper($d['key']).'-IN-'.($i+1); $date = $dates[$i];
            $c = Contribution::query()->create(['workspace_id'=>$workspace->id,'donor_id'=>$donor->id,'created_by'=>$staff->id,'verified_by'=>$admin->id,'type'=>'cash','status'=>'verified','amount'=>$amount,'payment_method'=>'bank_transfer','reference_number'=>$ref,'bank_name'=>'LANDBANK','registered_bank_account'=>self::ACCOUNT,'reconciliation_bank_account'=>self::ACCOUNT,'received_at'=>$date.' 10:00:00','bank_deposit_date'=>$date,'verified_at'=>$date.' 11:00:00','notes'=>self::MARKER.' historical donation']);
            $this->audit($workspace->id, $admin->id, 'contribution_verified', 'Verified demo historical donation '.$ref, ['reference'=>$ref,'contribution_id'=>$c->id]);
            $this->ledger($workspace, $admin, $ref, $amount, $date, 'deposit', $c, null);
        }
        foreach ($d['out'] as $i => $amount) {
            $ref = self::MARKER.'-'.strtoupper($d['key']).'-OUT-'.($i+1); $date = $dates[$i];
            $x = CashDisbursement::query()->create(['workspace_id'=>$workspace->id,'amount'=>$amount,'purpose'=>'Historical barangay operating support and relief procurement','recipient'=>'Historical Demo Supplier '.($i+1),'payee_address'=>'Barangay Kamputhaw','requested_date'=>$date,'supporting_reference'=>$ref,'requested_by'=>$staff->id,'approved_by'=>$admin->id,'status'=>'approved','payment_status'=>'disbursed','approved_at'=>$date.' 14:00:00','disbursed_at'=>$date.' 15:00:00','notes'=>self::MARKER.' historical disbursement']);
            CashDisbursementPayment::query()->create(['workspace_id'=>$workspace->id,'bank_account'=>self::ACCOUNT,'cash_disbursement_id'=>$x->id,'payment_date'=>$date,'amount'=>$amount,'payment_method'=>'bank_transfer','reference_number'=>$ref,'released_by'=>$staff->id,'released_at'=>$date.' 15:00:00']);
            $this->audit($workspace->id, $admin->id, 'disbursement_approved', 'Approved demo historical disbursement '.$ref, ['reference'=>$ref,'cash_disbursement_id'=>$x->id]);
            $this->ledger($workspace, $admin, $ref, $amount, $date, 'withdrawal', null, $x);
        }
    }

    private function ledger($workspace, User $admin, string $ref, $amount, string $date, string $type, ?Contribution $c, ?CashDisbursement $x): void
    {
        $e = BankLedgerEntry::query()->create(['workspace_id'=>$workspace->id,'bank_account'=>self::ACCOUNT,'statement_id'=>$ref,'description'=>self::MARKER.' historical '.$type,'reference_number'=>$ref,'amount'=>$amount,'transaction_date'=>$date,'transaction_type'=>$type,'payment_method'=>'bank_transfer','status'=>'reconciled','matched_contribution_id'=>$c?->id,'matched_by'=>$admin->id,'matched_at'=>$date.' 16:00:00','reconciled_by'=>$admin->id,'reconciled_at'=>$date.' 16:00:00','notes'=>self::MARKER.' historical bank movement']);
        if ($x) BankWithdrawalDisbursementMatch::query()->create(['bank_ledger_entry_id'=>$e->id,'cash_disbursement_id'=>$x->id]);
    }

    private function november($workspace, User $staff, User $admin, Donor $donor): void
    {
        $paid = [['Relief Goods Supplier','2026-11-05',6500,'bank_transfer','DEMO-NOV26-BT-001'],['Community Health Supplier','2026-11-12',9800,'check','DEMO-NOV26-CHK-002'],['Emergency Materials Supplier','2026-11-19',12750,'bank_transfer','DEMO-NOV26-BT-003']];
        foreach ($paid as $i => [$supplier,$date,$amount,$method,$ref]) $this->novRequest($workspace,$staff,$admin,$supplier,$date,$amount,$method,$ref,'paid');
        $this->novRequest($workspace,$staff,$admin,'Approved Unpaid Supplier','2026-11-08',7200,'bank_transfer','CAPSTONE-DEFENSE-NOV26-UNPAID-001','approved');
        $this->novRequest($workspace,$staff,$admin,'Pending Supplier','2026-11-15',4100,'bank_transfer','CAPSTONE-DEFENSE-NOV26-PENDING-001','pending');
        $this->novRequest($workspace,$staff,$admin,'Rejected Supplier','2026-11-22',5300,'bank_transfer','CAPSTONE-DEFENSE-NOV26-REJECTED-001','rejected');
        foreach ([['2026-11-03',25000,'DEMO-NOV26-DEPOSIT-001'],['2026-11-16',18500,'DEMO-NOV26-DEPOSIT-002'],['2026-11-28',12000,'DEMO-NOV26-DEPOSIT-003']] as [$date,$amount,$ref]) Contribution::query()->create(['workspace_id'=>$workspace->id,'donor_id'=>$donor->id,'created_by'=>$staff->id,'verified_by'=>$admin->id,'type'=>'cash','status'=>'verified','amount'=>$amount,'payment_method'=>'bank_transfer','reference_number'=>$ref,'bank_name'=>'LANDBANK','registered_bank_account'=>self::ACCOUNT,'reconciliation_bank_account'=>self::ACCOUNT,'received_at'=>$date.' 10:00:00','bank_deposit_date'=>$date,'verified_at'=>$date.' 11:00:00','notes'=>'CAPSTONE-DEFENSE-NOV26 donation; bank row will be created by manual CSV import.']);
    }

    private function novRequest($workspace, User $staff, User $admin, string $supplier, string $date, $amount, string $method, string $ref, string $state): void
    {
        $data=['workspace_id'=>$workspace->id,'amount'=>$amount,'purpose'=>'November 2026 capstone demonstration procurement','recipient'=>$supplier,'payee_address'=>'Barangay Kamputhaw','requested_date'=>$date,'supporting_reference'=>'CAPSTONE-DEFENSE-NOV26-'.$ref,'requested_by'=>$staff->id,'notes'=>'CAPSTONE-DEFENSE-NOV26 workflow fixture'];
        if ($state==='pending') $data['status']='pending'; elseif ($state==='rejected') $data += ['status'=>'rejected','approved_by'=>$admin->id,'rejected_at'=>$date.' 14:00:00','rejection_reason'=>'Demo workflow rejection']; else $data += ['status'=>'approved','approved_by'=>$admin->id,'approved_at'=>$date.' 14:00:00','payment_status'=>$state==='paid'?'disbursed':'unpaid','disbursed_at'=>$state==='paid'?$date.' 15:00:00':null];
        $x=CashDisbursement::query()->create($data);
        if($state==='paid') CashDisbursementPayment::query()->create(['workspace_id'=>$workspace->id,'bank_account'=>self::ACCOUNT,'cash_disbursement_id'=>$x->id,'payment_date'=>$date,'amount'=>$amount,'payment_method'=>$method,'reference_number'=>$ref,'released_by'=>$staff->id,'released_at'=>$date.' 15:00:00']);
    }

    private function cleanOldDemoData(int $workspaceId): void
    {
        $markers=['DEFENSE-BR-2026','TEST-NOV26','DEMO-NOV26-FUND-REQUEST','SAMPLE-RECON','DEMO-RECON','CAPSTONE-DEFENSE-2026','CAPSTONE-DEFENSE-NOV26'];
        $ids=CashDisbursement::query()->withoutGlobalScopes()->where('workspace_id',$workspaceId)->where(function($q)use($markers){foreach($markers as $m)$q->orWhere('supporting_reference','like','%'.$m.'%')->orWhere('notes','like','%'.$m.'%');})->pluck('id');
        if($ids->isNotEmpty()){ BankWithdrawalDisbursementMatch::query()->whereIn('cash_disbursement_id',$ids)->delete(); CashDisbursementPayment::query()->whereIn('cash_disbursement_id',$ids)->delete(); DB::table('disbursement_vouchers')->whereIn('cash_disbursement_id',$ids)->delete(); CashDisbursement::query()->withoutGlobalScopes()->whereIn('id',$ids)->delete(); }
        $cids=Contribution::query()->withoutGlobalScopes()->where('workspace_id',$workspaceId)->where(function($q)use($markers){foreach($markers as $m)$q->orWhere('reference_number','like','%'.$m.'%')->orWhere('notes','like','%'.$m.'%');})->pluck('id');
        if($cids->isNotEmpty()){ BankLedgerEntry::query()->withoutGlobalScopes()->whereIn('matched_contribution_id',$cids)->update(['matched_contribution_id'=>null]); DB::table('contribution_items')->whereIn('contribution_id',$cids)->delete(); DB::table('contribution_evidence')->whereIn('contribution_id',$cids)->delete(); Contribution::query()->withoutGlobalScopes()->whereIn('id',$cids)->delete(); }
        $eids=BankLedgerEntry::query()->withoutGlobalScopes()->where('workspace_id',$workspaceId)->where(function($q)use($markers){foreach($markers as $m)$q->orWhere('statement_id','like','%'.$m.'%')->orWhere('notes','like','%'.$m.'%');})->pluck('id');
        if($eids->isNotEmpty()){ BankWithdrawalDisbursementMatch::query()->whereIn('bank_ledger_entry_id',$eids)->delete(); ReconciliationDiscrepancy::query()->whereIn('bank_ledger_entry_id',$eids)->delete(); DB::table('bank_match_suggestions')->whereIn('bank_ledger_entry_id',$eids)->delete(); BankLedgerEntry::query()->withoutGlobalScopes()->whereIn('id',$eids)->delete(); }
        $pids=BankReconciliation::query()->withoutGlobalScopes()->where('workspace_id',$workspaceId)->where(function($q)use($markers){foreach($markers as $m)$q->orWhere('notes','like','%'.$m.'%');})->pluck('id');
        if($pids->isNotEmpty()){ ReconciliationDiscrepancy::query()->whereIn('bank_reconciliation_id',$pids)->delete(); BankReconciliation::query()->withoutGlobalScopes()->whereIn('id',$pids)->delete(); }
    }

    private function audit(int $workspaceId,int $actor,string $action,string $summary,array $metadata):void { SecurityActivityEvent::query()->create(['workspace_id'=>$workspaceId,'actor_id'=>$actor,'action'=>$action,'summary'=>$summary,'metadata'=>$metadata,'occurred_at'=>now()]); }
}
