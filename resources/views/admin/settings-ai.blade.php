@php
    $aiValues = $ai->formValues();
@endphp

<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">AI copy assistant</h3>
        <p class="mt-1 text-sm text-gray-500">
            Customers answer a short questionnaire and the assistant writes the copy for their website.
            Works with any OpenAI-compatible chat completions endpoint. The API key is encrypted at rest and never
            shown again after saving.
        </p>
    </div>

    <form method="POST" action="{{ route('admin.settings.ai.update') }}" class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
            <input type="checkbox" name="ai_enabled" value="1"
                   @checked(old('ai_enabled', $aiValues['enabled']))
                   class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
            <span>
                <span class="block text-sm font-medium text-gray-900">Enable the copy assistant</span>
                <span class="mt-0.5 block text-xs text-gray-500">
                    When off, customers can still fill in their questionnaire but no AI requests are made.
                </span>
            </span>
        </label>

        <div>
            <x-input-label for="ai_base_url" value="Base URL" />
            <x-text-input id="ai_base_url" name="ai_base_url" type="url" class="mt-1 block w-full"
                          :value="old('ai_base_url', $aiValues['base_url'])"
                          placeholder="https://api.openai.com/v1" />
            <p class="mt-1 text-xs text-gray-500">
                The assistant posts to <code class="rounded bg-gray-100 px-1">/chat/completions</code> under this URL.
            </p>
            <x-input-error :messages="$errors->get('ai_base_url')" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="ai_model" value="Model" />
                <x-text-input id="ai_model" name="ai_model" type="text" class="mt-1 block w-full"
                              :value="old('ai_model', $aiValues['model'])" placeholder="gpt-4o-mini" />
                <x-input-error :messages="$errors->get('ai_model')" class="mt-2" />
            </div>
            <div>
                <x-input-label for="ai_timeout" value="Timeout (seconds)" />
                <x-text-input id="ai_timeout" name="ai_timeout" type="number" min="5" max="300"
                              class="mt-1 block w-full" :value="old('ai_timeout', $aiValues['timeout'])" />
                <x-input-error :messages="$errors->get('ai_timeout')" class="mt-2" />
            </div>
        </div>

        <div>
            <x-input-label for="ai_api_key" value="API key" />
            <x-text-input id="ai_api_key" name="ai_api_key" type="password" class="mt-1 block w-full"
                          autocomplete="new-password"
                          placeholder="{{ $aiValues['has_key'] ? 'A key is saved. Leave blank to keep it.' : 'Paste the provider key' }}" />
            <p class="mt-1 text-xs text-gray-500">
                {{ $aiValues['has_key'] ? 'A key is saved.' : 'No key saved.' }} Leave blank to keep the current key.
            </p>
            @if ($aiValues['has_key'])
                <label class="mt-2 flex cursor-pointer items-center gap-2 text-xs text-gray-600">
                    <input type="checkbox" name="ai_remove_key" value="1" @checked(old('ai_remove_key'))
                           class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    Remove the saved key
                </label>
            @endif
            <x-input-error :messages="$errors->get('ai_api_key')" class="mt-2" />
        </div>

        <p class="text-xs text-gray-500">
            Requests are queued, so a slow provider never blocks the editor. Generation uses one request per page.
        </p>

        <div class="space-y-4 border-t border-gray-100 pt-5">
            <div>
                <h4 class="font-semibold text-gray-900">Form spam detection</h4>
                <p class="mt-1 text-sm text-gray-500">
                    Contact form submissions are classified by a TypeSafe Jev model at
                    <code class="rounded bg-gray-100 px-1">/systemone</code> using the base URL, key and timeout above.
                    Probable spam is moved to a Spam folder and not emailed to the site owner. The same request tags
                    each message with a type and an urgency so the inbox can be prioritised. The same Jev model also
                    suggests a template category when someone creates a website.
                </p>
            </div>

            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                <input type="checkbox" name="ai_spam_enabled" value="1"
                       @checked(old('ai_spam_enabled', $aiValues['spam_enabled']))
                       class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span>
                    <span class="block text-sm font-medium text-gray-900">Flag probable spam in form submissions</span>
                    <span class="mt-0.5 block text-xs text-gray-500">
                        Submissions are scored in the background. A provider error leaves the message in the inbox.
                    </span>
                </span>
            </label>

            <div>
                <x-input-label for="ai_spam_model" value="Jev model" />
                <x-text-input id="ai_spam_model" name="ai_spam_model" type="text" class="mt-1 block w-full"
                              :value="old('ai_spam_model', $aiValues['spam_model'])" placeholder="jev-1.14.0" />
                <x-input-error :messages="$errors->get('ai_spam_model')" class="mt-2" />
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 pt-1">
            <x-primary-button>Save AI settings</x-primary-button>
            <button type="submit" name="ai_test" value="1"
                    class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-xs hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                Save and test connection
            </button>
        </div>
    </form>
</div>
