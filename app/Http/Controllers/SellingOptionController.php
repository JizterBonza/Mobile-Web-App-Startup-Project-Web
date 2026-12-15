<?php

namespace App\Http\Controllers;

use App\Models\SellingOption;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SellingOptionController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Dashboard/SuperAdmin/SellingOptions', [
            'options' => SellingOption::withCount('catalogOptions')->orderBy('label')->get(),
            'base' => $request->url(),
        ]);
    }

    public function store(Request $request)
    {
        SellingOption::create($this->validated($request));

        return back()->with('success', 'Selling option created.');
    }

    public function update(Request $request, SellingOption $sellingOption)
    {
        $sellingOption->update($this->validated($request, $sellingOption));

        return back()->with('success', 'Selling option updated.');
    }

    public function destroy(SellingOption $sellingOption)
    {
        try {
            $sellingOption->delete();
        } catch (QueryException $exception) {
            if (! $sellingOption->catalogOptions()->exists()) {
                throw $exception;
            }

            $sellingOption->update(['is_active' => false]);

            return back()->with('success', 'Selling option deactivated.');
        }

        return back()->with('success', 'Selling option deleted.');
    }

    private function validated(Request $request, ?SellingOption $option = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:150', Rule::unique('selling_options', 'label')->ignore($option?->id)],
            'amount_per_purchase' => 'nullable|required_with:amount_unit|numeric|min:0.0001|max:99999999.9999',
            'amount_unit' => 'nullable|required_with:amount_per_purchase|string|max:50',
            'delivery_weight_kg' => 'nullable|numeric|min:0.000001|max:999999.999999',
            'is_active' => 'required|boolean',
        ]);
    }
}
