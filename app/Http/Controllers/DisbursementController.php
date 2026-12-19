<?php

namespace App\Http\Controllers;

use App\Http\Requests\Disbursements\RejectDisbursementRequest;
use App\Http\Requests\Disbursements\RecordDisbursementPaymentRequest;
use App\Http\Requests\Disbursements\RequestDisbursementDocumentsRequest;
use App\Http\Requests\Disbursements\StoreDisbursementRequest;
use App\Http\Requests\Disbursements\UpdateDisbursementRequest;
use App\Http\Requests\Disbursements\UploadSignedVoucherRequest;
use App\Http\Requests\Disbursements\VoidContributionRequest;
use App\Http\Requests\Disbursements\VoidDisbursementRequest;
use App\Models\CashDisbursement;
use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Services\Disbursements\ApproveDisbursement;
use App\Services\Disbursements\RejectDisbursement;
use App\Services\Disbursements\RequestDisbursement;
use App\Services\Disbursements\UpdateDisbursement;
use App\Services\Disbursements\RecordDisbursementPayment;
use App\Services\Disbursements\VoidContribution;
use App\Services\Disbursements\VoidDisbursement;
use App\Services\Disbursements\GenerateDvNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Schoolees\Psgc\Models\Province;
use Throwable;

class DisbursementController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CashDisbursement::class);

        $search = trim((string) request()->query('search', ''));
        $status = (string) request()->query('status', '');
        $requestType = (string) request()->query('request_type', '');

        $disbursements = CashDisbursement::query()
            ->with(['requester', 'approver', 'voider', 'treasurerCertifier', 'latestVoucher.uploader', 'latestVoucher.reviewer', 'payment.releaser'])
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($query) use ($like, $search): void {
                    $query->where('recipient', 'like', $like);
                });
            })
            ->when($status !== '', function ($query) use ($status): void {
                if (in_array($status, ['voided', 'cancelled'], true)) {
                    $query->whereNotNull('voided_at');
                    return;
                }

                $query->whereNull('voided_at');

                if ($status === 'released') {
                    $query->where('status', 'approved')->whereHas('payment');
                    return;
                }

                if ($status === 'approved') {
                    $query->where('status', 'approved')->whereDoesntHave('payment');
                    return;
                }

                $query->where('status', $status);
            })
            ->when(in_array($requestType, ['emergency', 'non_emergency'], true), fn ($query) => $query->where('request_type', $requestType))
            ->orderByDesc('requested_date')
            ->orderByDesc('created_at')
            ->paginate(5)
            ->withQueryString();

        $disbursements->getCollection()->each(fn (CashDisbursement $disbursement) => $this->attachAuditHistory($disbursement));

        return view('disbursements.list', [
            'disbursements' => $disbursements,
            'fundRequestSearch' => $search,
            'fundRequestStatus' => $status,
            'fundRequestType' => $requestType,
            'fundRequestProvinces' => Province::query()->orderBy('name')->get(['code', 'name']),
            'fundRequestLocationDefaults' => [
                'province' => old('province', config('disbursements.barangay.province') ?: 'Cebu'),
                'city_municipality' => old('city_municipality', config('disbursements.barangay.city_municipality')),
                'barangay' => old('barangay', config('disbursements.barangay.location_barangay')),
            ],
        ]);
    }

    public function store(StoreDisbursementRequest $request, RequestDisbursement $creator): RedirectResponse
    {
        $creator->handle($request->validated(), $request->user());
        return redirect()->route('disbursements.index')->with('success', 'Fund request submitted.');
    }

    public function create(): View
    {
        Gate::authorize('create', CashDisbursement::class);

        return view('disbursements.create', [
            'fundRequestProvinces' => Province::query()->orderBy('name')->get(['code', 'name']),
            'fundRequestLocationDefaults' => [
                'province' => old('province', config('disbursements.barangay.province') ?: 'Cebu'),
                'city_municipality' => old('city_municipality', config('disbursements.barangay.city_municipality')),
                'barangay' => old('barangay', config('disbursements.barangay.location_barangay')),
            ],
        ]);
    }

    public function update(UpdateDisbursementRequest $request, CashDisbursement $disbursement, UpdateDisbursement $updater): RedirectResponse
    {
        DB::transaction(function () use ($request, $disbursement, $updater): void {
            $disbursement = $updater->handle($disbursement, $request->validated());

            $this->audit(
                $request->user(),
                'disbursement_updated',
                $disbursement,
                "{$request->user()->name} updated fund request #{$disbursement->id}.",
                ['dv_number' => $disbursement->dv_number]
            );
        });

        return redirect()->route('disbursements.show', $disbursement)
            ->with('success', 'Fund request updated.');
    }

    public function show(CashDisbursement $disbursement): View
    {
        Gate::authorize('view', $disbursement);

        $disbursement->load(['requester', 'approver', 'voider', 'treasurerCertifier', 'latestVoucher.uploader', 'latestVoucher.reviewer', 'payment.releaser']);
        $workflowEvents = SecurityActivityEvent::query()
            ->whereIn('action', ['disbursement_dv_generated', 'disbursement_reviewed'])
            ->whereJsonContains('metadata->disbursement_id', $disbursement->id)
            ->latest('occurred_at')
            ->get();
        $review = $workflowEvents->firstWhere('action', 'disbursement_reviewed');

        return view('disbursements.show', [
            'disbursement' => $disbursement,
            'workflowProgress' => $this->workflowProgress(
                $disbursement,
                $workflowEvents->firstWhere('action', 'disbursement_dv_generated'),
                $review
            ),
            'review' => $review,
            'fundRequestProvinces' => Province::query()->orderBy('name')->get(['code', 'name']),
        ]);
    }

    private function workflowProgress(
        CashDisbursement $disbursement,
        ?SecurityActivityEvent $dvEvent,
        ?SecurityActivityEvent $review
    ): array
    {
        $decided = in_array($disbursement->status, ['approved', 'rejected'], true);
        $decisionAt = match ($disbursement->status) {
            'approved' => $disbursement->approved_at,
            'rejected' => $disbursement->rejected_at,
            default => null,
        };
        $steps = [
            ['key' => 'submitted', 'label' => 'Request Submitted', 'done' => $disbursement->created_at !== null, 'at' => $disbursement->created_at],
            ['key' => 'dv', 'label' => 'DV Generated', 'done' => filled($disbursement->dv_number), 'at' => $dvEvent?->occurred_at],
            ['key' => 'review', 'label' => 'For Admin Review', 'done' => $review !== null, 'at' => $review?->occurred_at],
            ['key' => 'decision', 'label' => 'Admin Approved or Rejected', 'done' => $decided, 'at' => $decisionAt],
            ['key' => 'payment', 'label' => 'Payment Recorded', 'done' => $disbursement->payment !== null, 'at' => $disbursement->payment?->released_at ?? $disbursement->payment?->created_at],
        ];
        $outcome = match (true) {
            $disbursement->isVoided() => 'cancelled',
            $disbursement->status === 'rejected' => 'rejected',
            default => null,
        };
        $currentIndex = collect($steps)->search(fn (array $step): bool => ! $step['done']
            && (! $decided || $step['key'] === 'payment'));
        $currentIndex = $currentIndex === false ? count($steps) : $currentIndex;
        return ['steps' => $steps, 'outcome' => $outcome, 'current_index' => $currentIndex];
    }

    private function attachAuditHistory(CashDisbursement $disbursement): void
    {
        $disbursement->setRelation('auditEvents', SecurityActivityEvent::query()
            ->whereJsonContains('metadata->disbursement_id', $disbursement->id)
            ->latest('occurred_at')
            ->limit(20)
            ->get());
    }

    public function voucher(CashDisbursement $disbursement, GenerateDvNumber $dvNumberGenerator): Response
    {
        Gate::authorize(filled($disbursement->dv_number) ? 'viewVoucher' : 'generateVoucher', $disbursement);

        $disbursement = DB::transaction(function () use ($disbursement, $dvNumberGenerator): CashDisbursement {
            $locked = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);
            Gate::authorize(filled($locked->dv_number) ? 'viewVoucher' : 'generateVoucher', $locked);

            if (! filled($locked->dv_number)) {
                $locked->forceFill([
                    'dv_number' => $dvNumberGenerator->handle(
                        (int) $locked->workspace_id,
                        $locked->requested_date,
                    ),
                ])->save();

                $this->audit(
                    request()->user(),
                    'disbursement_dv_generated',
                    $locked,
                    request()->user()->name . " generated Annex 12 DV for fund request #{$locked->id}.",
                    ['dv_number' => $locked->dv_number]
                );
            }

            return $locked;
        });

        $disbursement->load(['requester', 'approver', 'treasurerCertifier']);
        $dvPreparedAt = SecurityActivityEvent::query()
            ->where('action', 'disbursement_dv_generated')
            ->whereJsonContains('metadata->disbursement_id', $disbursement->id)
            ->oldest('occurred_at')
            ->value('occurred_at');
        $dvPreparedAt = $dvPreparedAt ? now()->parse($dvPreparedAt) : $disbursement->created_at;
        return Pdf::loadView('disbursements.pdf.voucher', [
            'disbursement' => $disbursement,
            'barangayProfile' => config('disbursements.barangay', []),
            'dvPreparedAt' => $dvPreparedAt,
        ])->setPaper('a4', 'portrait')->download(
            sprintf('disbursement-voucher-%d.pdf', $disbursement->id)
        );
    }

    public function uploadSignedVoucher(UploadSignedVoucherRequest $request, CashDisbursement $disbursement): RedirectResponse
    {
        $storedPath = null;

        try {
            DB::transaction(function () use ($request, $disbursement, &$storedPath): void {
                $disbursement = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);
                Gate::authorize('uploadSignedVoucher', $disbursement);
                $file = $request->file('signed_voucher');
                if (! $file || (int) $file->getSize() < 1) {
                    throw ValidationException::withMessages([
                        'signed_voucher' => 'The signed voucher file is empty. Please upload a valid PDF, JPG, or PNG.',
                    ]);
                }
                $path = Storage::disk('local')->putFile("disbursements/{$disbursement->id}/signed-vouchers", $file);

                if (! is_string($path) || $path === '') {
                    throw ValidationException::withMessages([
                        'signed_voucher' => 'The signed voucher could not be stored. Please try uploading it again.',
                    ]);
                }

                $storedPath = $path;
                $document = $disbursement->vouchers()->create([
                    'document_type' => 'signed_voucher',
                    'review_status' => 'pending_review',
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);

                $disbursement->forceFill([
                    'signed_voucher_status' => 'pending_review',
                    'signed_voucher_request_reason' => null,
                    'signed_voucher_requested_by' => null,
                    'signed_voucher_requested_at' => null,
                    'treasurer_certified_by' => $request->user()->id,
                    'treasurer_certified_at' => now(),
                    'treasurer_certification_notes' => $request->validated('certification_notes'),
                ])->save();

                $this->audit(
                    $request->user(),
                    'disbursement_signed_voucher_uploaded',
                    $disbursement,
                    "{$request->user()->name} uploaded signed voucher for fund request #{$disbursement->id}.",
                    [
                        'voucher_id' => $document->id,
                        'original_name' => $document->original_name,
                        'mime_type' => $document->mime_type,
                        'physical_certification_confirmed' => true,
                    ]
                );
                $this->audit(
                    $request->user(),
                    'disbursement_physical_certification_recorded',
                    $disbursement,
                    "{$request->user()->name} recorded the physical Box B certification for fund request #{$disbursement->id}.",
                    ['notes' => $disbursement->treasurer_certification_notes]
                );
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        return back()->with('success', 'Signed voucher uploaded and submitted for Admin review.');
    }

    public function previewSignedVoucher(CashDisbursement $disbursement): StreamedResponse
    {
        Gate::authorize('view', $disbursement);

        $document = $disbursement->latestVoucher;
        abort_unless($document && Storage::disk($document->disk)->exists($document->path), 404);
        abort_unless(in_array($document->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);

        $stream = Storage::disk($document->disk)->readStream($document->path);
        abort_unless(is_resource($stream), 404);

        $filename = str_replace(['\\', '"'], '', basename($document->original_name ?: 'signed-voucher'));

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => 'inline; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function recordPayment(RecordDisbursementPaymentRequest $request, CashDisbursement $disbursement, RecordDisbursementPayment $recorder): RedirectResponse
    {
        $recorder->handle($disbursement, $request->validated(), $request->user());

        return back()->with('success', 'Actual fund payment recorded.');
    }

    public function review(CashDisbursement $disbursement): RedirectResponse
    {
        DB::transaction(function () use ($disbursement): void {
            $disbursement = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);
            Gate::authorize('review', $disbursement);

            $reviewer = request()->user();
            $voucher = $disbursement->latestVoucher;
            $voucher->forceFill([
                'review_status' => 'reviewed',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_reason' => null,
            ])->save();
            $disbursement->forceFill(['signed_voucher_status' => 'reviewed'])->save();

            $this->audit(
                $reviewer,
                'disbursement_reviewed',
                $disbursement,
                "{$reviewer->name} reviewed fund request #{$disbursement->id}.",
                ['voucher_id' => $voucher->id]
            );
        });

        return redirect()->route('disbursements.show', $disbursement)->with('success', 'Fund request marked as reviewed.');
    }

    public function requestDocuments(RequestDisbursementDocumentsRequest $request, CashDisbursement $disbursement): RedirectResponse
    {
        DB::transaction(function () use ($request, $disbursement): void {
            $locked = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);
            Gate::authorize('requestDocuments', $locked);
            $voucher = $locked->latestVoucher;

            if ($voucher === null) {
                throw ValidationException::withMessages([
                    'documents' => 'A submitted signed voucher is required before requesting corrections.',
                ]);
            }

            $reason = trim((string) $request->validated('reason'));
            $voucher->forceFill([
                'review_status' => 'missing',
                'review_reason' => $reason,
            ])->save();

            $locked->forceFill([
                'signed_voucher_status' => 'missing',
                'signed_voucher_request_reason' => $reason,
                'signed_voucher_requested_by' => $request->user()->id,
                'signed_voucher_requested_at' => now(),
            ])->save();

            $this->audit(
                $request->user(),
                'disbursement_documents_requested',
                $locked,
                "{$request->user()->name} requested missing documents for fund request #{$locked->id}.",
                ['reason' => $reason, 'voucher_id' => $voucher->id]
            );
        });

        return redirect()->route('disbursements.show', $disbursement)
            ->with('success', 'Missing documents requested from the Staff requester.');
    }

    public function approve(CashDisbursement $disbursement, ApproveDisbursement $approver): RedirectResponse
    {
        $approver->handle($disbursement, request()->user());
        return redirect()->route('disbursements.show', $disbursement)->with('success', 'Fund request approved.');
    }

    public function reject(RejectDisbursementRequest $request, CashDisbursement $disbursement, RejectDisbursement $rejector): RedirectResponse
    {
        $rejector->handle($disbursement, $request->validated('rejection_reason'), $request->user());
        return redirect()->route('disbursements.show', $disbursement)->with('success', 'Fund request rejected.');
    }

    public function voidContribution(VoidContributionRequest $request, Contribution $contribution, VoidContribution $voider): RedirectResponse
    {
        $voider->handle($contribution, $request->validated('void_reason'), $request->user());
        return back()->with('success', 'Contribution voided.');
    }

    public function voidDisbursement(VoidDisbursementRequest $request, CashDisbursement $disbursement, VoidDisbursement $voider): RedirectResponse
    {
        $voider->handle($disbursement, $request->validated('void_reason'), $request->user());
        return back()->with('success', 'Fund request cancelled.');
    }

    private function audit($actor, string $action, CashDisbursement $disbursement, string $summary, array $metadata = []): void
    {
        SecurityActivityEvent::query()->create([
            'user_id' => $disbursement->requested_by,
            'actor_id' => $actor->id,
            'action' => $action,
            'summary' => $summary,
            'metadata' => ['disbursement_id' => $disbursement->id, ...$metadata],
            'ip_address' => request()->ip(),
            'occurred_at' => now(),
        ]);
    }
}
