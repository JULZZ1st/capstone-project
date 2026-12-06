<?php

namespace App\Http\Controllers;

use App\Http\Requests\Donors\StoreDonorRequest;
use App\Http\Requests\Donors\UpdateDonorRequest;
use App\Models\Donor;
use App\Services\Donors\RemoveDonor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DonorController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(config('donors.types')))],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $type = $filters['type'] ?? null;

        $donors = Donor::query()
            ->select([
                'id',
                'workspace_id',
                'donor_type',
                'first_name',
                'middle_name',
                'last_name',
                'suffix',
                'tin',
                'full_name',
                'contact_person',
                'email',
                'contact_number',
                'preferred_contact_method',
                'address',
                'barangay',
                'city_municipality',
                'province',
                'region',
                'barangay_area',
                'status',
                'notes',
                'created_at',
            ])
            ->registered()
            ->search($search)
            ->type($type)
            ->withDonationMetrics()
            ->withCount('contributions')
            ->latest()
            ->paginate(config('donors.pagination.per_page'))
            ->withQueryString();

        $viewData = [
            'donors' => $donors,
            'search' => $search,
            'selectedType' => $type,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'rows' => view('donors.partials.rows', ['donors' => $donors])->render(),
                'modals' => view('donors.partials.modals', ['donors' => $donors])->render(),
                'pagination' => $donors->links()->render(),
            ]);
        }

        return view('donors.index', $viewData);
    }

    public function store(StoreDonorRequest $request)
    {
        Gate::authorize('create', Donor::class);
        $fromDirectory = $request->input('_modal') === 'directory-add-donor-modal';
        $returnRoute = $fromDirectory ? 'donations.index' : 'donors.index';
        $data = $request->donorData();
        $data['status'] = config('donors.defaults.status');

        if (! $request->duplicateConfirmed() && $this->hasLikelyDuplicate($data)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'A donor with matching name and contact details may already exist. Review the information before creating another profile.',
                ], 409);
            }

            return redirect()
                ->route($returnRoute)
                ->withInput($request->except('_confirm_duplicate'))
                ->with('warning', 'A donor with matching name and contact details may already exist. Review the information, then save again only if this should be a separate donor profile.')
                ->with('duplicate_donor_detected', true);
        }

        $donor = Donor::query()->create($data);

        if ($request->expectsJson()) {
            return response()->json([
                'donor' => [
                    'id' => $donor->id,
                    'label' => $donor->full_name.' - '.$donor->contact_number,
                ],
            ], 201);
        }

        return redirect()
            ->route($returnRoute)
            ->with('donor_directory_open', $fromDirectory)
            ->with('success', 'Donor profile created successfully.');
    }

    public function show(Donor $donor): View
    {
        Gate::authorize('view', $donor);

        $donor->loadCount('contributions');

        return view('donors.show', compact('donor'));
    }

    public function update(UpdateDonorRequest $request, Donor $donor)
    {
        Gate::authorize('update', $donor);
        $donor->update($request->donorData());

        if ($request->expectsJson()) {
            return response()->json(['donor' => $this->donorPayload($donor->fresh())]);
        }

        return redirect()
            ->route('donors.index')
            ->with('success', 'Donor profile updated successfully.');
    }

    public function destroy(Request $request, Donor $donor, RemoveDonor $remover): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $donor);

        $result = $remover->handle($donor, $request->user());

        $message = $result === 'deactivated'
            ? 'Donor has existing donation history, so the profile was deactivated instead of deleted.'
            : 'Donor profile deleted successfully.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'id' => $donor->id]);
        }

        return redirect()
            ->route('donors.index')
            ->with('success', $message);
    }

    private function hasLikelyDuplicate(array $data): bool
    {
        $email = $this->normalizeEmail($data['email'] ?? null);
        $contactNumber = $this->normalizeContactNumber($data['contact_number'] ?? '');

        if (($email === null && $contactNumber === '') || $this->normalizedDonorIdentity($data) === '') {
            return false;
        }

        return Donor::query()
            ->select(['id', 'donor_type', 'first_name', 'last_name', 'full_name', 'email', 'contact_number'])
            ->where(function ($query) use ($email, $contactNumber): void {
                if ($email !== null) {
                    $query->where('email', $email);
                }

                if ($contactNumber !== '') {
                    $method = $email !== null ? 'orWhere' : 'where';
                    $query->{$method}('contact_number', $contactNumber);
                }
            })
            ->get()
            ->contains(function (Donor $donor) use ($data, $email, $contactNumber): bool {
                if ($this->normalizedDonorIdentity($donor->getAttributes()) !== $this->normalizedDonorIdentity($data)) {
                    return false;
                }

                return ($email !== null && $this->normalizeEmail($donor->email) === $email)
                    || ($contactNumber !== '' && $this->normalizeContactNumber($donor->contact_number) === $contactNumber);
            });
    }

    private function normalizedDonorIdentity(array $data): string
    {
        $type = $data['donor_type'] ?? config('donors.defaults.type');

        if ($type === 'individual') {
            $firstName = $this->normalizeName($data['first_name'] ?? '');
            $lastName = $this->normalizeName($data['last_name'] ?? '');

            if ($firstName !== '' || $lastName !== '') {
                return trim($firstName.' '.$lastName);
            }
        }

        return $this->normalizeName($data['full_name'] ?? '');
    }

    private function normalizeName(?string $name): string
    {
        return Str::lower(Str::squish((string) $name));
    }

    private function normalizeEmail(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    private function normalizeContactNumber(?string $contactNumber): string
    {
        return preg_replace('/\D+/', '', (string) $contactNumber) ?? '';
    }

    private function donorPayload(Donor $donor): array
    {
        return $donor->only([
            'id', 'donor_type', 'first_name', 'middle_name', 'last_name', 'suffix',
            'full_name', 'contact_person', 'email', 'contact_number',
            'preferred_contact_method', 'tin', 'address', 'barangay', 'city_municipality',
            'province', 'region', 'notes', 'status',
        ]);
    }
}
