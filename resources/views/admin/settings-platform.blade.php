<div class="rounded-lg border border-gray-200 bg-white shadow-xs">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-900">Platform</h3>
        <p class="mt-1 text-sm text-gray-500">Plan fallbacks, upload limits and image processing. These apply when a plan does not define its own quota.</p>
    </div>

    <form method="POST" action="{{ route('admin.settings.platform.update') }}" class="space-y-6 px-5 py-5">
        @csrf
        @method('PATCH')

        <fieldset class="space-y-4">
            <legend class="text-sm font-medium text-gray-900">Default plan quotas</legend>
            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <x-input-label for="default_storage_mb" value="Website storage (MB)" />
                    <x-text-input id="default_storage_mb" name="default_storage_mb" type="number" min="1" max="1000000"
                                  class="mt-1 block w-full" :value="old('default_storage_mb', $defaultStorageMb)" required />
                    <x-input-error :messages="$errors->get('default_storage_mb')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="default_ticket_storage_mb" value="Ticket attachments (MB)" />
                    <x-text-input id="default_ticket_storage_mb" name="default_ticket_storage_mb" type="number" min="1" max="1000000"
                                  class="mt-1 block w-full" :value="old('default_ticket_storage_mb', $defaultTicketStorageMb)" required />
                    <x-input-error :messages="$errors->get('default_ticket_storage_mb')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="default_max_open_tickets" value="Max open tickets" />
                    <x-text-input id="default_max_open_tickets" name="default_max_open_tickets" type="number" min="1" max="1000"
                                  class="mt-1 block w-full" :value="old('default_max_open_tickets', $defaultMaxOpenTickets)" required />
                    <x-input-error :messages="$errors->get('default_max_open_tickets')" class="mt-2" />
                </div>
            </div>
        </fieldset>

        <fieldset class="space-y-4 border-t border-gray-100 pt-5">
            <legend class="text-sm font-medium text-gray-900">Uploads and images</legend>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-input-label for="max_upload_kb" value="Max upload size (KB)" />
                    <x-text-input id="max_upload_kb" name="max_upload_kb" type="number" min="1" max="1048576"
                                  class="mt-1 block w-full" :value="old('max_upload_kb', $maxUploadKb)" required />
                    <p class="mt-1 text-xs text-gray-500">Applies to images uploaded in the site editor.</p>
                    <x-input-error :messages="$errors->get('max_upload_kb')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="upload_prune_grace_hours" value="Unused upload grace period (hours)" />
                    <x-text-input id="upload_prune_grace_hours" name="upload_prune_grace_hours" type="number" min="0" max="8760"
                                  class="mt-1 block w-full" :value="old('upload_prune_grace_hours', $uploadPruneGraceHours)" required />
                    <p class="mt-1 text-xs text-gray-500">The prune task deletes unreferenced uploads after this period.</p>
                    <x-input-error :messages="$errors->get('upload_prune_grace_hours')" class="mt-2" />
                </div>
            </div>

            <label class="flex items-start gap-3 rounded-md border border-gray-200 px-4 py-3 hover:border-brand-300 hover:bg-brand-50/30">
                <input type="checkbox" name="image_optimize" value="1"
                       @checked(old('image_optimize', $imageOptimize))
                       class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span>
                    <span class="block text-sm font-medium text-gray-900">Optimize uploaded images</span>
                    <span class="mt-0.5 block text-xs text-gray-500">Resize, convert to WebP and re-encode images to keep sites fast. GIFs keep their original format. Disabling stores the original file.</span>
                </span>
            </label>

            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <x-input-label for="image_max_dimension" value="Max dimension (px)" />
                    <x-text-input id="image_max_dimension" name="image_max_dimension" type="number" min="64" max="20000"
                                  class="mt-1 block w-full" :value="old('image_max_dimension', $imageMaxDimension)" required />
                    <x-input-error :messages="$errors->get('image_max_dimension')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="image_quality" value="Quality (1–100)" />
                    <x-text-input id="image_quality" name="image_quality" type="number" min="1" max="100"
                                  class="mt-1 block w-full" :value="old('image_quality', $imageQuality)" required />
                    <x-input-error :messages="$errors->get('image_quality')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="image_optimize_min_kb" value="Skip files below (KB)" />
                    <x-text-input id="image_optimize_min_kb" name="image_optimize_min_kb" type="number" min="0" max="1048576"
                                  class="mt-1 block w-full" :value="old('image_optimize_min_kb', $imageOptimizeMinKb)" required />
                    <p class="mt-1 text-xs text-gray-500">Smaller images are stored untouched unless they need resizing.</p>
                    <x-input-error :messages="$errors->get('image_optimize_min_kb')" class="mt-2" />
                </div>
            </div>
        </fieldset>

        <div class="pt-1">
            <x-primary-button>Save platform settings</x-primary-button>
        </div>
    </form>
</div>
