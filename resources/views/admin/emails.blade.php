<x-app-layout>
    <x-slot name="title">Email texts</x-slot>
    <x-slot name="header">
        <div class="space-y-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Email texts</h2>
                <p class="mt-1 text-sm text-gray-500">Edit the subject and copy of every email, then preview it before saving.</p>
            </div>
            @include('admin._nav')
        </div>
    </x-slot>

    @php
        $template = $templates[$selected];
        $multiline = ['body', 'intro', 'footer', 'empty_body'];
    @endphp

    <div class="py-10">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="grid gap-6 lg:grid-cols-4">
                <aside class="lg:col-span-1">
                    <div class="rounded-lg border border-gray-200 bg-white p-2 shadow-xs lg:sticky lg:top-6">
                        @foreach ($groups as $group => $items)
                            <p class="px-3 pb-1 pt-3 text-xs font-medium uppercase tracking-wide text-gray-500">{{ $group }}</p>
                            <nav class="space-y-1" aria-label="{{ $group }}">
                                @foreach ($items as $key => $item)
                                    @php($active = $key === $selected)
                                    <a href="{{ route('admin.emails.index', ['template' => $key]) }}"
                                       @if ($active) aria-current="page" @endif
                                       class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 {{ $active ? 'bg-brand-50 font-medium text-brand-700' : 'text-gray-600 hover:bg-gray-100' }}">
                                        <span>{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </nav>
                        @endforeach
                    </div>
                </aside>

                <div class="space-y-6 lg:col-span-3"
                     x-data="{
                         previewUrl: @js(route('admin.emails.preview', $selected)),
                         testUrl: @js(route('admin.emails.test', $selected)),
                         sending: false,
                         testStatus: '',
                         draft() {
                             const data = new FormData(this.$refs.form);
                             data.delete('_method');
                             return data;
                         },
                         refreshPreview() {
                             fetch(this.previewUrl, {
                                 method: 'POST',
                                 headers: {
                                     'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                     'Accept': 'text/html',
                                 },
                                 body: this.draft(),
                             }).then((response) => (response.ok ? response.text() : null)).then((html) => {
                                 if (html) {
                                     this.$refs.preview.srcdoc = html;
                                 }
                             });
                         },
                         sendTest() {
                             this.sending = true;
                             this.testStatus = '';

                             fetch(this.testUrl, {
                                 method: 'POST',
                                 headers: {
                                     'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                     'Accept': 'application/json',
                                 },
                                 body: this.draft(),
                             }).then(async (response) => {
                                 const data = await response.json();
                                 this.testStatus = response.ok
                                     ? data.status
                                     : (data.message || 'Could not send the test email.');
                             }).catch(() => {
                                 this.testStatus = 'Could not send the test email.';
                             }).finally(() => {
                                 this.sending = false;
                             });
                         },
                     }">
                    <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4">
                            <div>
                                <h3 class="font-semibold text-gray-900">{{ $template['label'] }}</h3>
                                <p class="mt-1 text-sm text-gray-500">{{ $template['description'] }}</p>
                            </div>

                            <form method="POST" action="{{ route('admin.emails.reset', $selected) }}"
                                  onsubmit="return confirm('Restore the built-in default text for this email?')">
                                @csrf
                                <x-secondary-button type="submit">Reset to default</x-secondary-button>
                            </form>
                        </div>

                        <form x-ref="form" method="POST" action="{{ route('admin.emails.update', $selected) }}" class="space-y-5 px-5 py-5">
                            @csrf
                            @method('PATCH')

                            @foreach ($template['fields'] as $field => $definition)
                                <div>
                                    <x-input-label for="field-{{ $field }}" :value="$definition['label']" />

                                    @if (in_array($field, $multiline, true))
                                        <textarea id="field-{{ $field }}" name="fields[{{ $field }}]" rows="3"
                                                  x-on:input.debounce.400ms="refreshPreview()"
                                                  class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('fields.'.$field, $values[$field]) }}</textarea>
                                    @else
                                        <x-text-input id="field-{{ $field }}" name="fields[{{ $field }}]" type="text"
                                                      class="mt-1 block w-full"
                                                      x-on:input.debounce.400ms="refreshPreview()"
                                                      :value="old('fields.'.$field, $values[$field])" />
                                    @endif

                                    <x-input-error :messages="$errors->get('fields.'.$field)" class="mt-2" />
                                </div>
                            @endforeach

                            @if (! empty($template['placeholders']))
                                <p class="rounded-md bg-gray-50 px-4 py-3 text-xs text-gray-600">
                                    Placeholders you can use:
                                    @foreach ($template['placeholders'] as $token)
                                        <code class="rounded bg-white px-1 py-0.5">{{ $token }}</code>
                                    @endforeach
                                    <span class="mt-1 block text-gray-500">Leave a field empty to use its built-in default.</span>
                                </p>
                            @endif

                            <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4">
                                <x-primary-button>Save email text</x-primary-button>
                                <x-secondary-button type="button" x-on:click="sendTest()" x-bind:disabled="sending">
                                    <span x-text="sending ? 'Sending…' : 'Send test email'"></span>
                                </x-secondary-button>
                                <span class="text-sm text-gray-600" role="status" x-text="testStatus"></span>
                            </div>
                        </form>
                    </div>

                    <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                        <div class="border-b border-gray-100 px-5 py-4">
                            <h3 class="font-semibold text-gray-900">Preview</h3>
                            <p class="mt-1 text-sm text-gray-500">Rendered with sample data. Edits appear here before you save.</p>
                        </div>
                        <div class="px-5 py-5">
                            <iframe x-ref="preview" src="{{ route('admin.emails.preview', $selected) }}"
                                    title="Preview of {{ $template['label'] }}"
                                    class="h-[70vh] min-h-[40rem] w-full rounded-md border border-gray-200 bg-white"></iframe>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
