<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Sites\StaticPageCache;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::query()
                ->withCount(['subscriptions', 'invoices'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new Plan(['is_active' => true])]);
    }

    public function store(Request $request, StaticPageCache $cache): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                Plan::query()->where('is_default', true)->update(['is_default' => false]);
            }

            Plan::create($data);
        });

        $cache->forgetAll();

        return redirect()->route('admin.plans.index')->with('status', 'Plan created.');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, Plan $plan, StaticPageCache $cache): RedirectResponse
    {
        $data = $this->validated($request, $plan);

        if ($plan->is_default) {
            $data['is_default'] = true;
            $data['is_active'] = true;
        }

        DB::transaction(function () use ($data, $plan) {
            if ($data['is_default']) {
                Plan::query()->where('is_default', true)->whereKeyNot($plan->id)->update(['is_default' => false]);
            }

            $plan->update($data);
        });

        $cache->forgetAll();

        return redirect()->route('admin.plans.index')->with('status', 'Plan updated.');
    }

    public function destroy(Plan $plan, StaticPageCache $cache): RedirectResponse
    {
        if ($plan->is_default) {
            return back()->withErrors(['plan' => 'The default plan cannot be deleted.']);
        }

        if ($plan->subscriptions()->exists() || $plan->invoices()->exists()) {
            return back()->withErrors(['plan' => 'This plan is used by subscriptions or invoices. Deactivate it instead.']);
        }

        $plan->delete();
        $cache->forgetAll();

        return redirect()->route('admin.plans.index')->with('status', 'Plan deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $yearlyOnly = $request->boolean('yearly_only')
            && ! $request->boolean('is_default')
            && (float) $request->input('price', 0) > 0;

        $request->merge([
            'slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name'))),
            'yearly_only' => $yearlyOnly ? 1 : 0,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'required', 'string', 'max:80', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/',
                Rule::unique('plans', 'slug')->ignore($plan?->id),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'yearly_price' => ['nullable', 'required_if:yearly_only,1', 'numeric', 'min:0', 'max:1000000'],
            'yearly_only' => ['nullable', 'boolean'],
            'max_sites' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'storage_mb' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'ticket_storage_mb' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_open_tickets' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'custom_domain' => ['nullable', 'boolean'],
            'features' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [
            'slug.regex' => 'Use lowercase letters, numbers and dashes only.',
            'yearly_price.required_if' => 'A yearly price is required when monthly billing is disabled.',
        ]);

        $features = collect(preg_split('/\R/', (string) ($data['features'] ?? '')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        $isDefault = $request->boolean('is_default');

        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => ($data['description'] ?? null) ?: null,
            'price_cents' => (int) round(((float) $data['price']) * 100),
            'yearly_price_cents' => ($data['yearly_price'] ?? null) === null
                ? null
                : (int) round(((float) $data['yearly_price']) * 100),
            'yearly_only' => (bool) $data['yearly_only'],
            'currency' => Format::currency(),
            'max_sites' => $data['max_sites'] ?? null,
            'storage_mb' => $data['storage_mb'] ?? null,
            'ticket_storage_mb' => $data['ticket_storage_mb'] ?? null,
            'max_open_tickets' => $data['max_open_tickets'] ?? null,
            'custom_domain' => $request->boolean('custom_domain'),
            'features' => $features,
            'is_active' => $isDefault || $request->boolean('is_active'),
            'is_default' => $isDefault,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
