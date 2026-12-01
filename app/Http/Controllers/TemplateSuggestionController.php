<?php

namespace App\Http\Controllers;

use App\Services\Ai\AiException;
use App\Services\Ai\TemplateSuggester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TemplateSuggestionController extends Controller
{
    public function store(Request $request, TemplateSuggester $suggester): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        if (! $suggester->enabled()) {
            return redirect()
                ->route('sites.create')
                ->withErrors(['description' => 'Template suggestions are not available right now. Pick a template from the list.']);
        }

        try {
            $category = $suggester->suggest(trim($data['description']));
        } catch (AiException $e) {
            return redirect()
                ->route('sites.create')
                ->withInput()
                ->withErrors(['description' => 'Could not suggest a template: '.$e->getMessage()]);
        }

        if ($category === null) {
            return redirect()
                ->route('sites.create')
                ->withInput()
                ->withErrors(['description' => 'Could not match that description to a template. Pick one from the list.']);
        }

        return redirect()
            ->route('sites.create', ['category' => $category])
            ->withInput();
    }
}
