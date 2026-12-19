<?php

namespace App\Http\Controllers;

use App\Http\Requests\Donations\DonationPortalIndexRequest;
use App\Http\Requests\Donations\IssueCertificateRequest;
use App\Http\Requests\Donations\RequestContributionDocumentsRequest;
use App\Http\Requests\Donations\ResubmitContributionRequest;
use App\Http\Requests\Donations\StoreContributionRequest;
use App\Http\Requests\Donations\UpdateContributionRequest;
use App\Http\Requests\Donations\VerifyContributionRequest;
use App\Http\Requests\Donations\UploadContributionDeedRequest;
use App\Models\Contribution;
use App\Models\ContributionItem;
use App\Models\ContributionEvidence;
use App\Models\Donor;
use App\Models\InventoryCategory;
use App\Models\InventoryUnit;
use App\Models\SecurityActivityEvent;
use App\Services\Contributions\LogContribution;
use App\Services\Contributions\UploadContributionDeed;
use App\Services\Contributions\SubmitContributionCorrection;
use App\Services\Inventory\PostContributionToInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DonationPortalController extends Controller
{
    public function index(DonationPortalIndexRequest $request): View
    {
        $filters = $request->validated();

        $contributions = Contribution::query()
            ->select([
                'id',
                'workspace_id',
                'donor_id',
                'created_by',
                'verified_by',
                'type',
                'status',
                'amount',
                'purpose_type',
                'purpose_name',
                'payment_method',
                'payment_method_name',
                'receipt_number',
                'reference_number',
                'check_number',
                'bank_name',
                'check_date',
                'bank_deposit_date',
                'registered_bank_account',
                'official_receipt_number',
                'certificate_requested',
                'certificate_status',
                'deed_declined',
                'document_request_reason',
                'deed_decline_reason',
                'voided_at',
                'voided_by',
                'void_reason',
                'document_review_status',
                'donor_tin',
                'notes',
                'photo_path',
                'received_at',
                'verified_at',
                'created_at',
            ])
            ->with([
                'donor:id,full_name,contact_number,email,status',
                'creator:id,first_name,last_name,name',
                'items',
                'evidence',
            ])
            ->withCount('items')
            ->withExists('ledgerEntry')
            ->withSum('items', 'estimated_value')
            ->search($filters['search'] ?? null)
            ->type($filters['type'] ?? null)
            ->when($filters['status'] ?? null, fn ($query, string $status) => $this->applyStatusFilter($query, $status))
            ->receivedBetween($filters['date_from'] ?? null, $filters['date_to'] ?? null)
            ->donorId(isset($filters['donor_id']) ? (int) $filters['donor_id'] : null)
            ->itemName($filters['item'] ?? null)
            ->itemCategory($filters['category'] ?? null)
            ->latest('received_at')
            ->latest()
            ->paginate(config('donations.pagination.per_page'))
            ->withQueryString();

        $verifiedCashByMethod = Contribution::query()
            ->where('type', 'cash')
            ->where('status', 'verified')
            ->whereNull('voided_at')
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');
        $cashTotal = (float) $verifiedCashByMethod->get('cash', 0);
        $checkTotal = (float) $verifiedCashByMethod->get('check', 0);
        $bankTransferTotal = (float) $verifiedCashByMethod->get('bank_transfer', 0);
        $monetaryTotal = (float) $verifiedCashByMethod->sum();
        $inKindItemTotals = ContributionItem::query()
            ->whereHas('contribution', fn ($query) => $query
                ->where('type', 'in_kind')
                ->where('status', 'verified')
                ->whereNull('voided_at'))
            ->selectRaw('COUNT(*) as item_count, COALESCE(SUM(estimated_value), 0) as estimated_value')
            ->first();

        return view('donations.index', [
            'contributions' => $contributions,
            'filters' => $filters,
            'availableDonationTypes' => config('donations.types'),
            'filterDonors' => Donor::query()
                ->active()
                ->orderBy('full_name')
                ->get(['id', 'full_name']),
            'filterCategories' => config('donations.item_main_categories'),
            'donationSummary' => [
                'monetary_total' => $monetaryTotal,
                'cash_total' => $cashTotal,
                'check_total' => $checkTotal,
                'bank_transfer_total' => $bankTransferTotal,
                'other_monetary_total' => max(0, $monetaryTotal - $cashTotal - $checkTotal - $bankTransferTotal),
                'in_kind_donations' => Contribution::query()
                    ->where('type', 'in_kind')->where('status', 'verified')->whereNull('voided_at')->count(),
                'in_kind_items' => (int) ($inKindItemTotals->item_count ?? 0),
                'in_kind_estimated_value' => (float) ($inKindItemTotals->estimated_value ?? 0),
            ],
        ]);
    }

    private function applyStatusFilter($query, string $status)
    {
        if ($status === 'pending_verification') {
            return $query->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('type', 'cash')->where('status', 'pending');
                })->orWhere(function ($query): void {
                    $query->where('type', 'in_kind')->where('status', 'received');
                });
            })->whereNull('document_request_reason')
                ->where(function ($query): void {
                    $query->whereNull('document_review_status')
                        ->orWhere('document_review_status', '<>', 'missing_deed_admin_review');
                });
        }

        if ($status === 'needs_documents') {
            return $query
                ->whereIn('status', ['pending', 'received'])
                ->where(function ($query): void {
                    $query->whereNotNull('document_request_reason')
                        ->orWhere('document_review_status', 'missing_deed_admin_review');
                });
        }

        return $query->where('status', $status);
    }

    public function create(): View
    {
        Gate::authorize('create', Contribution::class);

        return view('donations.create', [
            ...$this->donationFormData(),
        ]);
    }

    public function selectType(): View
    {
        Gate::authorize('create', Contribution::class);

        return view('donations.select-type');
    }

    public function createTyped(string $type): View
    {
        Gate::authorize('create', Contribution::class);
        abort_unless(in_array($type, ['cash', 'in_kind'], true), 404);

        return view('donations.create', [
            'selectedType' => $type,
            'fixedType' => true,
            ...$this->donationFormData(),
        ]);
    }

    private function donationFormData(): array
    {
        return [
            'donors' => Donor::query()
                ->active()
                ->registered()
                ->orderBy('full_name')
                ->get(['id', 'full_name', 'contact_number']),
            'inventoryCategories' => InventoryCategory::query()
                ->active()
                ->with(['subcategories' => fn ($query) => $query->active()->orderBy('label')])
                ->orderBy('label')
                ->get(['id', 'key', 'label']),
            'inventoryUnits' => InventoryUnit::query()
                ->active()
                ->orderBy('label')
                ->get(['key', 'label']),
        ];
    }

    public function store(StoreContributionRequest $request, LogContribution $logger): RedirectResponse
    {
        try {
            $contribution = $logger->handle($request->validated(), $request->user());
        } catch (QueryException $exception) {
            $message = $exception->getMessage();

            if (
                $exception->getCode() !== '23000'
                || ! str_contains($message, '1452')
                || (! str_contains($message, 'donor_id') && ! str_contains($message, 'contributions_donor_id_foreign'))
            ) {
                throw $exception;
            }

            return back()
                ->withInput()
                ->withErrors(['donor_id' => 'The selected donor is no longer available in this workspace. Please select an active donor and try again.']);
        }

        return redirect()
            ->route('donations.index')
            ->with('success', 'Contribution logged successfully.')
            ->with('highlight_contribution', $contribution->id);
    }

    public function show(Contribution $contribution): View
    {
        Gate::authorize('view', $contribution);

        $contribution->load([
            'donor',
            'creator.role',
            'verifier.role',
            'certificateIssuer.role',
            'items',
            'items.inventoryItem',
            'evidence',
        ]);

        return view('donations.show', compact('contribution'));
    }

    public function photo(Contribution $contribution)
    {
        Gate::authorize('view', $contribution);

        abort_if(blank($contribution->photo_path), 404);

        $storage = Storage::disk('local');
        abort_unless($storage->exists($contribution->photo_path), 404);

        return $storage->response($contribution->photo_path);
    }

    public function downloadEvidence(Contribution $contribution, ContributionEvidence $evidence): StreamedResponse
    {
        Gate::authorize('view', $contribution);

        abort_unless($evidence->contribution_id === $contribution->id, 404);
        abort_unless(Storage::disk($evidence->disk)->exists($evidence->path), 404);

        abort_unless(in_array($evidence->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);

        $stream = Storage::disk($evidence->disk)->readStream($evidence->path);
        abort_unless(is_resource($stream), 404);

        $filename = str_replace(['\\', '"'], '', basename($evidence->original_name ?: 'document'));

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $evidence->mime_type,
            'Content-Disposition' => 'inline; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function update(UpdateContributionRequest $request, Contribution $contribution, PostContributionToInventory $inventoryPoster): RedirectResponse
    {
        DB::transaction(function () use ($request, $contribution, $inventoryPoster): void {
            $contribution = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);
            $data = $request->validated();
            $previousStatus = $contribution->status;

            if ($data['status'] === 'rejected') {
                Gate::authorize('reject', $contribution);
            } else {
                Gate::authorize('update', $contribution);
            }

            if ($data['status'] !== $previousStatus && $contribution->ledgerEntry()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'A bank-matched donation must retain its recorded status.',
                ]);
            }

            $contribution->update($data);

            // Inventory is posted only after explicit verification.
            if ($contribution->isInKind() && $contribution->status === 'verified') {
                $inventoryPoster->handle($contribution, $request->user());
            }

            if ($contribution->isCash() && $request->user()->hasRole('admin') && $previousStatus !== $contribution->status) {
                $this->audit($request->user(), 'cash_donation_admin_decision', $contribution, "{$request->user()->name} changed cash donation {$contribution->receipt_number} from {$previousStatus} to {$contribution->status}.");
            }
        });

        return redirect()
            ->route('donations.show', $contribution)
            ->with('success', 'Contribution updated successfully.');
    }

    public function verify(VerifyContributionRequest $request, Contribution $contribution, PostContributionToInventory $inventoryPoster): RedirectResponse
    {
        DB::transaction(function () use ($request, $contribution, $inventoryPoster): void {
            $contribution = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);
            Gate::authorize('verify', $contribution);

            if ($errors = $contribution->verificationErrors()) {
                throw ValidationException::withMessages($errors)
                    ->redirectTo(route('donations.show', $contribution));
            }

            $contribution->update([
                'status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);

            if ($contribution->isInKind()) {
                $inventoryPoster->handle($contribution, $request->user());
            }

            $this->audit(
                $request->user(),
                $contribution->isCash() ? 'cash_donation_verified' : 'in_kind_donation_verified',
                $contribution,
                "{$request->user()->name} verified donation {$contribution->receipt_number}."
            );
        });

        return redirect()
            ->back()
            ->with('success', 'Donation verified successfully.');
    }

    public function uploadDeed(UploadContributionDeedRequest $request, Contribution $contribution, UploadContributionDeed $uploader): RedirectResponse
    {
        $uploader->handle($contribution, $request->file('deed_of_donation'), $request->user());

        return redirect()->route('donations.show', $contribution)
            ->with('success', 'Deed of Donation uploaded. Review the documents before verifying the donation.');
    }

    public function resubmit(ResubmitContributionRequest $request, Contribution $contribution, SubmitContributionCorrection $submitter): RedirectResponse
    {
        $submitter->handle(
            $contribution,
            $request->file('correction_documents', []),
            $request->user(),
            $request->validated('official_receipt_number'),
        );

        return redirect()->route('donations.show', $contribution)
            ->with('success', 'Correction documents saved. The donation is pending Admin verification.');
    }

    public function requestDocuments(RequestContributionDocumentsRequest $request, Contribution $contribution): RedirectResponse
    {
        $contribution->update([
            'document_request_reason' => $request->validated('document_request_reason'),
            'documents_requested_by' => $request->user()->id,
            'documents_requested_at' => now(),
        ]);

        $this->audit(
            $request->user(),
            'cash_donation_documents_requested',
            $contribution,
            "{$request->user()->name} requested missing documents for cash donation {$contribution->receipt_number}: {$contribution->document_request_reason}"
        );

        return back()->with('success', 'Missing documents request recorded. The donation remains Pending.');
    }

    public function issueCertificate(IssueCertificateRequest $request, Contribution $contribution): RedirectResponse
    {
        $storedPath = null;

        try {
            DB::transaction(function () use ($request, $contribution, &$storedPath): void {
                $contribution = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);
                Gate::authorize('issueCertificate', $contribution);
                $file = $request->file('certificate_of_donation');
                $path = Storage::disk('local')->putFile("contributions/{$contribution->id}/documents", $file);

                if (! is_string($path) || $path === '') {
                    throw ValidationException::withMessages([
                        'certificate_of_donation' => 'The certificate could not be stored. Please try uploading it again.',
                    ]);
                }

                $storedPath = $path;
                $contribution->evidence()->create([
                    'document_type' => 'certificate_of_donation',
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);

                $contribution->update([
                    'certificate_status' => 'issued',
                    'certificate_issued_by' => $request->user()->id,
                    'certificate_issued_at' => now(),
                ]);

                $this->audit($request->user(), 'cash_donation_certificate_issued', $contribution, "{$request->user()->name} marked Certificate of Donation for {$contribution->receipt_number} as issued.");
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        return back()->with('success', 'Certificate of Donation marked as issued.');
    }

    private function audit($actor, string $action, Contribution $contribution, string $summary): void
    {
        SecurityActivityEvent::query()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'summary' => $summary,
            'metadata' => [
                'contribution_id' => $contribution->id,
                'status' => $contribution->status,
                'document_review_status' => $contribution->document_review_status,
            ],
            'ip_address' => request()->ip(),
            'occurred_at' => now(),
        ]);
    }
}
