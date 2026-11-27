<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DiscountCodeController extends Controller
{
    public function index(): View
    {
        return view('admin.discounts.index', [
            'discounts' => DiscountCode::query()
                ->withCount(['redemptions', 'invoices'])
                ->withSum('redemptions', 'amount_cents')
                ->latest('id')
                ->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.discounts.form', [
            'discount' => new DiscountCode([
                'type' => DiscountCode::TYPE_PERCENT,
                'once_per_user' => true,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DiscountCode::create($this->validated($request));

        return redirect()
            ->route('admin.discounts.index')
            ->with('status', 'Discount code created.');
    }

    public function edit(DiscountCode $discount): View
    {
        return view('admin.discounts.form', ['discount' => $discount]);
    }

    public function update(Request $request, DiscountCode $discount): RedirectResponse
    {
        $discount->update($this->validated($request, $discount));

        return redirect()
            ->route('admin.discounts.index')
            ->with('status', 'Discount code updated.');
    }

    public function destroy(DiscountCode $discount): RedirectResponse
    {
        if ($discount->redemptions()->exists() || $discount->invoices()->exists()) {
            return back()->withErrors(['discount' => 'This code has been used on an invoice. Deactivate it instead.']);
        }

        $discount->delete();

        return redirect()
            ->route('admin.discounts.index')
            ->with('status', 'Discount code deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?DiscountCode $discount = null): array
    {
        $request->merge([
            'code' => DiscountCode::normalize((string) $request->input('code')),
        ]);

        $data = $request->validate([
            'code' => [
                'required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('discount_codes', 'code')->ignore($discount?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in([DiscountCode::TYPE_PERCENT, DiscountCode::TYPE_FIXED])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'once_per_user' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.regex' => 'Use letters, numbers, dashes and underscores only.',
            'expires_at.after_or_equal' => 'The expiry date must be on or after the start date.',
        ]);

        if ($data['type'] === DiscountCode::TYPE_PERCENT && ($data['value'] < 1 || $data['value'] > 100)) {
            throw ValidationException::withMessages(['value' => 'A percentage discount must be between 1 and 100.']);
        }

        return [
            'code' => $data['code'],
            'description' => ($data['description'] ?? null) ?: null,
            'type' => $data['type'],
            'value' => $data['type'] === DiscountCode::TYPE_PERCENT
                ? (int) round((float) $data['value'])
                : (int) round(((float) $data['value']) * 100),
            'currency' => $discount?->currency ?: Format::currency(),
            'max_redemptions' => $data['max_redemptions'] ?? null,
            'once_per_user' => $request->boolean('once_per_user'),
            'starts_at' => isset($data['starts_at']) ? Carbon::parse($data['starts_at'])->startOfDay() : null,
            'expires_at' => isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
