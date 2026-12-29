<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Services\Tax\TaxService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TaxController extends Controller
{
    public function index(TaxService $tax): View
    {
        $region = config('hms.tax_region');
        $today = Carbon::now('Asia/Jakarta');

        $categories = TaxCategory::orderBy('code')->get()->map(fn (TaxCategory $c) => [
            'category' => $c,
            'active' => $tax->activeRate($c->code, $region, $today),
        ]);

        return view('hms.tax.index', [
            'region' => $region,
            'categories' => $categories,
            'history' => TaxRate::with(['category', 'creator'])->latest('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request, TaxService $tax): RedirectResponse
    {
        $validated = $request->validate([
            'tax_category_id' => ['required', 'integer', 'exists:tax_categories,id'],
            'rate_percent' => ['required', 'numeric', 'between:0,100'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'legal_reference' => ['required', 'string', 'max:255'],
        ]);

        try {
            $tax->createRate(
                TaxCategory::findOrFail($validated['tax_category_id']),
                config('hms.tax_region'),
                (string) $validated['rate_percent'],
                $validated['effective_from'],
                $validated['effective_to'] ?? null,
                $validated['legal_reference'],
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Tarif PBJT untuk '.config('hms.tax_region').' disimpan.');
    }
}
