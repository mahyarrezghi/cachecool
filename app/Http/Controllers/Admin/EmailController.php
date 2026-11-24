<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PreviewEmail;
use App\Support\EmailPreview;
use App\Support\EmailTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class EmailController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $templates = EmailTemplates::all();
        $selected = $this->resolveTemplate($templates, $request->query('template'));

        if ($selected === null) {
            return redirect()
                ->route('admin.emails.index')
                ->with('status', 'That email template was not found. Showing the first one.');
        }

        return view('admin.emails', [
            'templates' => $templates,
            'groups' => collect($templates)->groupBy('group', preserveKeys: true),
            'selected' => $selected,
            'values' => EmailTemplates::values($selected),
        ]);
    }

    public function update(Request $request, string $template): RedirectResponse
    {
        $this->ensureTemplateExists($template);

        EmailTemplates::update($template, $this->validatedFields($request, $template, requireSubject: true));

        return redirect()
            ->route('admin.emails.index', ['template' => $template])
            ->with('status', 'Email text saved.');
    }

    public function reset(string $template): RedirectResponse
    {
        $this->ensureTemplateExists($template);

        EmailTemplates::reset($template);

        return redirect()
            ->route('admin.emails.index', ['template' => $template])
            ->with('status', 'Email text restored to the built-in default.');
    }

    public function preview(Request $request, string $template): Response
    {
        $this->ensureTemplateExists($template);

        $values = $request->isMethod('get')
            ? EmailTemplates::values($template)
            : $this->validatedFields($request, $template, requireSubject: false);

        $html = EmailTemplates::withOverrides(
            $template,
            $values,
            fn (): string => EmailPreview::render($template),
        );

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function test(Request $request, string $template): JsonResponse
    {
        $this->ensureTemplateExists($template);

        $values = $this->validatedFields($request, $template, requireSubject: false);

        [$subject, $html] = EmailTemplates::withOverrides($template, $values, fn (): array => [
            EmailPreview::subject($template),
            EmailPreview::render($template),
        ]);

        Mail::to($request->user()->email)->send(new PreviewEmail($subject, $html));

        return response()->json([
            'status' => 'Test email sent to '.$request->user()->email.'.',
        ]);
    }

    /**
     * Accept a template key, its label, or a 1-based position in the list.
     *
     * @param  array<string, array{label: string}>  $templates
     */
    private function resolveTemplate(array $templates, mixed $requested): ?string
    {
        $keys = array_keys($templates);
        $requested = is_string($requested) ? trim($requested) : '';

        if ($requested === '') {
            return $keys[0] ?? null;
        }

        if (isset($templates[$requested])) {
            return $requested;
        }

        foreach ($templates as $key => $template) {
            if (strcasecmp($key, $requested) === 0 || strcasecmp($template['label'], $requested) === 0) {
                return $key;
            }
        }

        if (ctype_digit($requested)) {
            return $keys[(int) $requested] ?? null;
        }

        return null;
    }

    private function ensureTemplateExists(string $template): void
    {
        abort_unless(EmailTemplates::find($template) !== null, 404);
    }

    /**
     * @return array<string, string>
     */
    private function validatedFields(Request $request, string $template, bool $requireSubject): array
    {
        $rules = ['fields' => ['nullable', 'array']];

        foreach (array_keys(EmailTemplates::fields($template)) as $field) {
            $rules['fields.'.$field] = $field === 'subject'
                ? array_filter([
                    $requireSubject ? 'required' : 'nullable',
                    'string',
                    'max:255',
                    'not_regex:/[\r\n]/',
                ])
                : ['nullable', 'string', 'max:5000'];
        }

        $data = $request->validate($rules, [
            'fields.subject.not_regex' => 'The subject cannot contain line breaks.',
        ]);

        return array_filter(
            (array) ($data['fields'] ?? []),
            fn ($value): bool => $value !== null,
        );
    }
}
