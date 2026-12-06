<x-modal name="confirm-action" maxWidth="md" focusable centered title="Confirm action">
    <div
        class="p-6"
        x-data="{
            message: '',
            onConfirm: null,
            open(event) {
                event.detail.handled = true;
                this.message = event.detail.message;
                this.onConfirm = event.detail.confirm;
                this.$dispatch('open-modal', 'confirm-action');
            },
        }"
        x-on:confirm-dialog:open.window="open($event)"
    >
        <h2 class="text-lg font-medium text-gray-900">Are you sure?</h2>
        <p class="mt-2 text-sm text-gray-600" x-text="message"></p>

        <div class="mt-6 flex justify-end gap-3">
            <x-secondary-button x-on:click="$dispatch('close-modal', 'confirm-action')">
                Cancel
            </x-secondary-button>
            <x-danger-button type="button" x-on:click="onConfirm?.(); $dispatch('close-modal', 'confirm-action')">
                Confirm
            </x-danger-button>
        </div>
    </div>
</x-modal>
