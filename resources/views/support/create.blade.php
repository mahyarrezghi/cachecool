<x-app-layout>
    <x-slot name="title">Open a new ticket</x-slot>
    <x-slot name="header">
        <div>
            <a href="{{ route('support.index') }}" class="rounded-md text-sm font-medium text-gray-600 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">&larr; Support</a>
            <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-800">Open a new ticket</h2>
            <p class="mt-1 text-sm text-gray-500">Describe the issue and our team will reply here.</p>
        </div>
    </x-slot>

    <div class="py-10">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <x-auth-session-status :status="session('status')" />

            <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
                <form method="POST" action="{{ route('support.store') }}" enctype="multipart/form-data" class="space-y-5 px-5 py-5">
                    @csrf

                    <div>
                        <x-input-label for="site_id" value="Related website" />
                        <select id="site_id" name="site_id"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">
                            <option value="">Account or billing question</option>
                            @foreach ($sites as $site)
                                <option value="{{ $site->id }}" @selected((string) old('site_id', $siteId) === (string) $site->id)>
                                    {{ $site->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Optional. Leave empty for account and billing questions.</p>
                        <x-input-error :messages="$errors->get('site_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="subject" value="Subject" />
                        <x-text-input id="subject" name="subject" type="text" class="mt-1 block w-full" maxlength="255"
                                      :value="old('subject')" required autofocus />
                        <x-input-error :messages="$errors->get('subject')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="message" value="Issue" />
                        <textarea id="message" name="message" rows="8" required maxlength="20000"
                                  class="mt-1 block w-full rounded-md border-gray-300 shadow-xs focus:border-brand-500 focus:ring-brand-500">{{ old('message') }}</textarea>
                        <x-input-error :messages="$errors->get('message')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="attachments" value="Attachments" />
                        <input id="attachments" name="attachments[]" type="file" multiple
                               accept=".jpg,.jpeg,.png,.gif,.webp,.zip,.rar"
                               class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
                        <p class="mt-1 text-xs text-gray-500">Up to 5 files, 8 MB each. Images or zip/rar archives.</p>
                        <x-input-error :messages="$errors->get('attachments')" class="mt-2" />
                        <x-input-error :messages="$errors->get('attachments.*')" class="mt-2" />
                    </div>

                    <div class="flex items-center gap-3 pt-1">
                        <x-primary-button>Open ticket</x-primary-button>
                        <a href="{{ route('support.index') }}" class="rounded text-sm text-gray-600 underline decoration-gray-300 underline-offset-2 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
