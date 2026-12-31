<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\CityLedgerInvoice;
use App\Models\Company;
use App\Models\Reservation;
use App\Services\Audit\AuditLogger;
use App\Services\CityLedger\CityLedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class CityLedgerController extends Controller
{
    public function index(CityLedgerService $ledger): View
    {
        $aging = $ledger->agingByCompany();

        return view('hms.city-ledger.index', [
            'companies' => Company::orderBy('name')->get(),
            'aging' => $aging,
            'agingLabels' => CityLedgerService::AGING_LABELS,
            'totals' => collect([...array_keys(CityLedgerService::AGING_LABELS), 'total'])
                ->mapWithKeys(fn (string $bucket): array => [$bucket => array_sum(array_column($aging, $bucket))])
                ->all(),
            'typeLabels' => Company::TYPE_LABELS,
        ]);
    }

    public function show(Company $company, CityLedgerService $ledger): View
    {
        return view('hms.city-ledger.show', [
            'company' => $company,
            'aging' => $ledger->agingByCompany($company)[$company->id] ?? null,
            'agingLabels' => CityLedgerService::AGING_LABELS,
            'typeLabels' => Company::TYPE_LABELS,
            'invoices' => $company->invoices()
                ->with(['reservation.guest', 'payments'])
                ->withSum('payments', 'amount')
                ->orderByDesc('invoice_date')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $company = Company::create([...$this->validated($request), 'is_active' => true]);
        $audit->log('company.created', $company, ['credit_limit' => $company->credit_limit]);

        return redirect()->route('city-ledger.show', $company)->with('success', $company->name.' berhasil ditambahkan.');
    }

    public function update(Request $request, Company $company, AuditLogger $audit): RedirectResponse
    {
        $company->fill([...$this->validated($request, $company), 'is_active' => $request->boolean('is_active')]);
        $before = Arr::only($company->getOriginal(), array_keys($company->getDirty()));
        $changed = $company->getDirty();
        $company->save();
        $audit->log('company.updated', $company, ['from' => $before, 'to' => $changed]);

        return back()->with('success', 'Data '.$company->name.' diperbarui.');
    }

    public function transfer(Request $request, Reservation $reservation, CityLedgerService $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ]);

        try {
            $invoice = $ledger->transferFromFolio(
                $reservation,
                Company::findOrFail($validated['company_id']),
                (string) $validated['amount'],
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Tagihan dialihkan ke city ledger dengan nomor '.$invoice->number.'.');
    }

    public function pay(Request $request, CityLedgerInvoice $invoice, CityLedgerService $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'payment_method' => ['required', 'in:cash,card,transfer,qris'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $ledger->receivePayment($invoice, (string) $validated['amount'], $validated['payment_method'], $validated['reference'] ?? null, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran '.$invoice->number.' dicatat dan dijurnal.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Company $company = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('companies', 'code')->ignore($company)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Company::TYPE_LABELS))],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
        ], [
            'code.unique' => 'Kode perusahaan sudah dipakai.',
            'code.regex' => 'Kode hanya boleh huruf kapital, angka, dan tanda hubung.',
        ]);
    }
}
