<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Location;
use App\Models\MasterDataProposal;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorRate;
use App\Models\WasteType;
use App\Services\AuditTrail;
use App\Services\MasterDataProposalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterDataProposalController extends Controller
{
    public function index(Request $request): View
    {
        return view('operasional.master-data-proposals.index', [
            'proposals' => MasterDataProposal::query()
                ->where('submitted_by', $request->user()->getKey())
                ->latest('submitted_at')
                ->paginate(15),
        ]);
    }

    public function create(MasterDataProposalService $proposalService): View
    {
        return view('operasional.master-data-proposals.create', [
            'definitions' => collect(['vendors', 'vehicles', 'locations', 'waste-types', 'vendor-rates'])
                ->mapWithKeys(fn (string $category): array => [
                    $category => $proposalService->definition($category),
                ]),
            'targets' => [
                'companies' => Company::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'vendors' => Vendor::query()->orderBy('name')->get(['id', 'name']),
                'vehicles' => Vehicle::query()->orderBy('plate_number')->get(['id', 'plate_number']),
                'locations' => Location::query()
                    ->with(['company:id,name', 'warehouse:id,name'])
                    ->orderBy('company_id')
                    ->get(['id', 'company_id', 'warehouse_id', 'location_type', 'address']),
                'waste-types' => WasteType::query()->orderBy('name')->get(['id', 'name']),
                'vendor-rates' => VendorRate::query()->with(['vendor', 'wasteType'])->latest('id')->get(),
            ],
        ]);
    }

    public function store(Request $request, MasterDataProposalService $proposalService, AuditTrail $auditTrail): RedirectResponse
    {
        $categoryData = $request->validate([
            'category' => ['required', 'string', Rule::in(['vendors', 'vehicles', 'locations', 'waste-types', 'vendor-rates'])],
            'type' => ['required', 'string', Rule::in(['add', 'update'])],
            'target_id' => [
                Rule::requiredIf($request->input('type') === 'update'),
                Rule::prohibitedIf($request->input('type') === 'add'),
                'nullable',
                'integer',
            ],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'proposed_data' => ['required', 'array'],
        ]);

        $definition = $proposalService->definition($categoryData['category']);
        $targetId = isset($categoryData['target_id']) ? (int) $categoryData['target_id'] : null;

        if ($categoryData['type'] === 'update') {
            $model = $definition['model'];
            $request->validate([
                'target_id' => ['required', 'integer', Rule::exists((new $model)->getTable(), 'id')],
            ]);

            if ($request->user()->role->value !== 'operasional') {
                abort(403);
            }
        }

        $allowedFields = array_keys($definition['fields']);
        $proposedData = $request->input('proposed_data', []);

        if ($categoryData['type'] === 'update') {
            $proposedData = array_filter(
                $proposedData,
                static fn (mixed $value): bool => $value !== null && $value !== '',
            );
        }

        $validated = Validator::make(
            ['proposed_data' => $proposedData],
            [
                'proposed_data' => ['required', 'array:'.implode(',', $allowedFields)],
                ...array_combine(
                    array_map(static fn (string $field): string => 'proposed_data.'.$field, $allowedFields),
                    array_map(
                        static fn (string $field): array => $proposalService->validationRules(
                            $categoryData['category'],
                            $categoryData['type'],
                            $targetId,
                            $proposedData,
                        )[$field],
                        $allowedFields,
                    ),
                ),
            ],
            $categoryData['category'] === 'locations'
                ? ['proposed_data.address.required' => 'Alamat lengkap lokasi wajib diisi.']
                : [],
        )->validate();

        if ($categoryData['category'] === 'vendor-rates') {
            $proposalService->validateVendorRateProposal(
                $categoryData['type'],
                $targetId,
                $validated['proposed_data'],
            );
        }

        if ($categoryData['category'] === 'locations' && $categoryData['type'] === 'add') {
            Validator::make($validated, [
                'proposed_data.company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
            ])->validate();
        }

        if ($categoryData['type'] === 'update' && $validated['proposed_data'] === []) {
            return back()
                ->withInput()
                ->withErrors(['proposed_data' => 'Isi setidaknya satu perubahan yang diusulkan.']);
        }

        $proposalService->submit(
            $request->user(),
            $categoryData['category'],
            $categoryData['type'],
            $targetId,
            $validated['proposed_data'],
            $categoryData['reason'],
            $auditTrail,
        );

        return redirect()
            ->route('operasional.master-data-proposals.index')
            ->with('status', 'Pengajuan berhasil dikirim dan menunggu persetujuan Administrator.');
    }

    public function show(Request $request, int $proposal): View
    {
        $record = MasterDataProposal::query()
            ->where('submitted_by', $request->user()->getKey())
            ->findOrFail($proposal);

        return view('operasional.master-data-proposals.show', [
            'proposal' => $record->load('reviewer'),
        ]);
    }
}
