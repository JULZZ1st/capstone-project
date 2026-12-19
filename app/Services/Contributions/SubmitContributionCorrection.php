<?php

namespace App\Services\Contributions;

use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitContributionCorrection
{
    /** @param array<string, UploadedFile|null> $files */
    public function handle(Contribution $contribution, array $files, User $actor, ?string $officialReceiptNumber = null): void
    {
        $storedPaths = [];

        try {
            DB::transaction(function () use ($contribution, $files, $actor, $officialReceiptNumber, &$storedPaths): void {
                $locked = Contribution::query()->lockForUpdate()->findOrFail($contribution->id);
                Gate::forUser($actor)->authorize('resubmit', $locked);

                foreach ($files as $documentType => $file) {
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }

                    $path = Storage::disk('local')->putFile("contributions/{$locked->id}/documents", $file);

                    if (! is_string($path) || $path === '') {
                        throw ValidationException::withMessages([
                            'correction_documents' => 'A document could not be stored. Please try uploading it again.',
                        ])->errorBag('correctionDocuments')->redirectTo(route('donations.show', $locked));
                    }

                    $storedPaths[] = $path;
                    $locked->evidence()->create([
                        'document_type' => $documentType,
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => $file->getSize(),
                        'uploaded_by' => $actor->id,
                    ]);
                }

                if (filled($officialReceiptNumber)) {
                    $locked->update(['official_receipt_number' => $officialReceiptNumber]);
                }

                if ($errors = $locked->verificationErrors()) {
                    throw ValidationException::withMessages($errors)
                        ->errorBag('correctionDocuments')
                        ->redirectTo(route('donations.show', $locked));
                }

                $locked->update([
                    'document_review_status' => 'complete',
                    'document_request_reason' => null,
                ]);

                SecurityActivityEvent::query()->create([
                    'actor_id' => $actor->id,
                    'action' => 'cash_donation_correction_resubmitted',
                    'summary' => "{$actor->name} resubmitted donation {$locked->receipt_number} for Admin verification after providing corrected documents.",
                    'metadata' => [
                        'contribution_id' => $locked->id,
                        'status' => $locked->status,
                        'document_review_status' => $locked->document_review_status,
                        'document_types' => array_keys(array_filter($files)),
                    ],
                    'ip_address' => request()->ip(),
                    'occurred_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }
}
