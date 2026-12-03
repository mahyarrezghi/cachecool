<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Branding</h3>
        <p class="mt-1 text-sm text-gray-500">The app name is used across headers, page titles and invoices. A logo replaces the name in the app header, auth pages and legal pages.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.branding.update') }}" enctype="multipart/form-data"
          class="space-y-5 px-5 py-5">
        @csrf
        @method('PATCH')

        <div>
            <x-input-label for="app_name" value="App name" />
            <x-text-input id="app_name" name="app_name" type="text" class="mt-1 block w-full"
                          :value="old('app_name', $appName)" required />
            <x-input-error :messages="$errors->get('app_name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="logo" value="Logo" />
            @if ($logoUrl)
                <div class="mt-2 flex flex-wrap items-center gap-4 rounded-md border border-gray-200 bg-gray-50 px-4 py-3">
                    <img src="{{ $logoUrl }}" alt="{{ $appName }}" class="h-10 w-auto max-w-[14rem] object-contain">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="remove_logo" value="1"
                               class="rounded border-gray-300 text-brand-600 shadow-xs focus:ring-brand-500">
                        Remove logo
                    </label>
                </div>
            @endif
            <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp"
                   class="mt-2 block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-900 file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:file:bg-gray-700">
            <p class="mt-1 text-xs text-gray-500">PNG, JPG or WebP up to 2 MB. Leave empty to keep the current logo.</p>
            <x-input-error :messages="$errors->get('logo')" class="mt-2" />
            <x-input-error :messages="$errors->get('remove_logo')" class="mt-2" />
        </div>

        <div class="pt-1">
            <x-primary-button>Save branding</x-primary-button>
        </div>
    </form>
</div>
