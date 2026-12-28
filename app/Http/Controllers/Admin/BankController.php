<?php

namespace App\Http\Controllers\Admin;

use App\Models\Bank;
use App\Models\BankInstitution;
use App\Services\BankAccountMergeService;
use App\Support\BankSchema;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Validation\Rule;

class BankController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:banks.index|bank.index')->only('index');
        $this->middleware('permission:banks.create|bank.create')->only(['create', 'store', 'storeInstitution']);
        $this->middleware('permission:banks.update|bank.update|banks.udpate|bank.udpate')->only(['edit', 'update', 'updateInstitution', 'merge']);
        $this->middleware('permission:banks.delete|bank.delete')->only('destroy');
    }

    public function index(Request $request)
    {
        if (! BankSchema::ready()) {
            $banks = Bank::get();

            return view('admin.banks.index', [
                'banks' => $banks,
                'institutions' => collect(),
                'schemaReady' => false,
            ]);
        }

        $institutions = BankInstitution::query()
            ->with(['accounts' => fn ($query) => $query->orderBy('currency')->orderBy('account_holder')])
            ->orderBy('name')
            ->get();

        $banks = Bank::query()
            ->whereNull('institution_id')
            ->orderBy('name')
            ->get();

        $mergeTargets = $institutions
            ->flatMap(fn (BankInstitution $institution) => $institution->accounts->each->setRelation('institution', $institution))
            ->sortBy(fn (Bank $account) => $account->displayName())
            ->values();

        return view('admin.banks.index', [
            'banks' => $banks,
            'institutions' => $institutions,
            'mergeTargets' => $mergeTargets,
            'schemaReady' => true,
        ]);
    }

    public function create()
    {
        return view('admin.banks.create', [
            'method' => 'POST',
            'action' => route('banks.store'),
            'institutions' => BankSchema::ready() ? BankInstitution::query()->orderBy('name')->get() : collect(),
            'schemaReady' => BankSchema::ready(),
            'selectedInstitutionId' => request('institution_id'),
        ]);
    }

    public function store(Request $request)
    {
        if (! BankSchema::ready()) {
            $request->validate([
                'name' => 'required|string|max:255',
                'amount' => 'required|numeric',
            ]);
            Bank::create($request->only(['name', 'amount']));

            return redirect()->route('banks.index')
                ->with('success', __('alerts.added_successfully'));
        }

        $data = $this->validatedAccount($request);
        $bank = new Bank(collect($data)->except('amount')->all());
        $bank->institution()->associate($data['institution_id']);
        $this->storeLedgerBalance($bank, $data);
        $bank->load('institution');
        $bank->refreshStoredName();
        $bank->save();

        return redirect()->route('banks.index')
            ->with('success', __('alerts.added_successfully'));
    }

    public function edit(Bank $bank)
    {
        if (BankSchema::ready()) {
            $bank->load('institution');
        }

        return view('admin.banks.edit', [
            'method' => 'PUT',
            'action' => route('banks.update', $bank->id),
            'bank' => $bank,
            'institutions' => BankSchema::ready() ? BankInstitution::query()->orderBy('name')->get() : collect(),
            'schemaReady' => BankSchema::ready(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $bank = Bank::findOrFail($id);

        if (! BankSchema::ready()) {
            $request->validate([
                'name' => 'required|string|max:255',
                'amount' => 'required|numeric',
            ]);
            $bank->update($request->only(['name', 'amount']));

            return redirect()->route('banks.index')->with('success', __('alerts.updated_successfully'));
        }

        $data = $this->validatedAccount($request, $bank->id);
        $bank->fill(collect($data)->except('amount')->all());
        $bank->institution()->associate($data['institution_id']);
        $this->storeLedgerBalance($bank, $data);
        $bank->load('institution');
        $bank->refreshStoredName();
        $bank->save();

        return redirect()->route('banks.index')->with('success', __('alerts.updated_successfully'));
    }

    public function destroy(Bank $bank)
    {
        $bank->delete();

        return response()->json(['staus' => true, 'msg' => __('alerts.deleted_successfully')], 200);
    }

    public function merge(Request $request, Bank $bank, BankAccountMergeService $service)
    {
        $data = $request->validate([
            'account_id' => 'required|integer|exists:banks,id',
        ]);

        $merged = $service->merge($bank->id, (int) $data['account_id']);

        return redirect()->route('banks.index')
            ->with('success', 'تم دمج الحساب في ' . $merged->displayName());
    }

    public function storeInstitution(Request $request)
    {
        abort_unless(BankSchema::ready(), 422, 'طبّق ملف حسابات البنوك أولاً');

        $data = $request->validate([
            'name' => 'required|string|max:191|unique:bank_institutions,name',
            'swift_code' => 'nullable|string|max:32',
        ]);

        BankInstitution::create($data);

        return redirect()->route('banks.index')->with('success', __('alerts.added_successfully'));
    }

    public function updateInstitution(Request $request, BankInstitution $institution)
    {
        abort_unless(BankSchema::ready(), 422, 'طبّق ملف حسابات البنوك أولاً');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', Rule::unique('bank_institutions', 'name')->ignore($institution->id)],
            'swift_code' => 'nullable|string|max:32',
        ]);

        $institution->update($data);
        $institution->accounts()->with('institution')->get()->each(function (Bank $account) {
            $account->refreshStoredName();
            $account->save();
        });

        return redirect()->route('banks.index')->with('success', __('alerts.updated_successfully'));
    }

    private function validatedAccount(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'institution_id' => 'required|exists:bank_institutions,id',
            'account_holder' => 'required|string|max:191',
            'account_number' => [
                'required',
                'string',
                'max:64',
                Rule::unique('banks', 'account_number')->ignore($ignoreId),
            ],
            'iban' => 'nullable|string|max:64',
            'currency' => 'required|in:EGP,USD',
            'amount' => 'required|numeric',
        ], [
            'account_number.unique' => 'رقم الحساب ده متسجل على حساب تاني. لو ده نفس الحساب، استخدم «دمج» من صفحة البنوك علشان الحساب القديم يفضل بحركاته.',
        ]);

        $iban = trim((string) ($data['iban'] ?? ''));
        $data['iban'] = $iban !== '' ? strtoupper(preg_replace('/\s+/', '', $iban)) : null;
        $data['account_number'] = trim($data['account_number']);
        $data['account_holder'] = trim($data['account_holder']);

        return $data;
    }

    private function storeLedgerBalance(Bank $bank, array $data): void
    {
        if ($data['currency'] === 'USD' && \Illuminate\Support\Facades\Schema::hasColumn('banks', 'amount_usd')) {
            $bank->amount_usd = $data['amount'];
            if (! $bank->exists) {
                $bank->amount = 0;
            }

            return;
        }

        $bank->amount = $data['amount'];
    }
}
