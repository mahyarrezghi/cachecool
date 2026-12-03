<div class="space-y-6">
    <div class="rounded-lg border border-gray-200 bg-white shadow-xs">
        <div class="border-b border-gray-100 px-5 py-4">
            <h3 class="font-semibold text-gray-900">Maintenance cron</h3>
            <p class="mt-1 text-sm text-gray-500">
                On the Docker VPS the scheduler container runs these tasks automatically. Each task also has its own secret URL for manual runs.
                The token is the only authentication, so treat it like a password.
            </p>
        </div>
        <div class="space-y-3 px-5 py-5 text-sm text-gray-600">
            <p>To run a task manually, use the URL below (or <code class="rounded bg-gray-100 px-1 py-0.5 font-mono text-xs">php artisan schedule:list</code> in the scheduler container).</p>
            <code class="block overflow-x-auto rounded border border-gray-200 bg-gray-100 px-3 py-2 font-mono text-xs text-gray-800">curl -fsS "TASK_URL"</code>
            <p>For automation, send the token in a header instead so it stays out of URLs and logs.</p>
            <code class="block overflow-x-auto rounded border border-gray-200 bg-gray-100 px-3 py-2 font-mono text-xs text-gray-800">curl -fsS -X POST -H "X-Cron-Token: TASK_TOKEN" "{{ url('/cron') }}"</code>
            <p>Regenerating a token invalidates the old URL immediately, so update any external caller right after.</p>
        </div>
    </div>

    @forelse ($cronTasks as $task)
        <div class="rounded-lg border border-gray-200 bg-white shadow-xs"
             x-data="{
                 copied: false,
                 copy(text) {
                     const done = () => {
                         this.copied = true;
                         setTimeout(() => { this.copied = false; }, 1500);
                     };

                     if (window.isSecureContext && navigator.clipboard) {
                         navigator.clipboard.writeText(text).then(done).catch(() => this.copyFallback(text, done));

                         return;
                     }

                     this.copyFallback(text, done);
                 },
                 copyFallback(text, done) {
                     const input = document.createElement('textarea');
                     input.value = text;
                     input.setAttribute('readonly', '');
                     input.style.position = 'fixed';
                     input.style.opacity = '0';
                     document.body.appendChild(input);
                     input.select();
                     input.setSelectionRange(0, input.value.length);

                     if (document.execCommand('copy')) {
                         done();
                     }

                     document.body.removeChild(input);
                 },
             }">
            <div class="border-b border-gray-100 px-5 py-4">
                <h3 class="font-semibold text-gray-900">{{ $task['label'] }}</h3>
                @if ($task['description'] !== '')
                    <p class="mt-1 text-sm text-gray-500">{{ $task['description'] }}</p>
                @endif
            </div>
            <div class="space-y-4 px-5 py-5">
                <div>
                    <x-input-label for="cron-url-{{ $task['key'] }}" value="Task URL" />
                    <div class="mt-1 flex gap-2">
                        <x-text-input id="cron-url-{{ $task['key'] }}" x-ref="url" type="text" readonly
                                      class="block w-full font-mono text-xs" value="{{ $task['url'] }}" />
                        <x-secondary-button type="button" @click="copy($refs.url.value)">
                            <span x-text="copied ? 'Copied' : 'Copy'"></span>
                        </x-secondary-button>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Manual command</p>
                    <code class="mt-1 block overflow-x-auto rounded border border-gray-200 bg-gray-100 px-3 py-2 font-mono text-xs text-gray-800">curl -fsS "{{ $task['url'] }}"</code>
                </div>

                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Header command</p>
                    <code class="mt-1 block overflow-x-auto rounded border border-gray-200 bg-gray-100 px-3 py-2 font-mono text-xs text-gray-800">curl -fsS -X POST -H "X-Cron-Token: {{ $task['token'] }}" "{{ $task['header_url'] }}"</code>
                </div>

                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Last run</p>
                    @if ($task['last_run'])
                        <p class="mt-1 text-sm">
                            <span class="font-medium {{ $task['last_run']->status === 'success' ? 'text-green-700' : ($task['last_run']->status === 'failed' ? 'text-red-700' : 'text-amber-700') }}">
                                {{ ucfirst($task['last_run']->status) }}
                            </span>
                            &middot; {{ $task['last_run']->started_at->diffForHumans() }}
                            @if ($task['last_run']->duration_ms !== null)
                                &middot; {{ number_format($task['last_run']->duration_ms) }} ms
                            @endif
                        </p>
                        @if ($task['last_run']->error)
                            <p class="mt-1 text-xs text-red-700">{{ \Illuminate\Support\Str::limit($task['last_run']->error, 300) }}</p>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-amber-700">Never run.</p>
                    @endif
                </div>

                <form method="POST" action="{{ route('admin.settings.cron.regenerate', $task['key']) }}"
                      onsubmit="return confirm('Regenerate this token? The old URL will stop working.')">
                    @csrf
                    <x-secondary-button type="submit">Regenerate token</x-secondary-button>
                </form>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500">No maintenance tasks are registered.</p>
    @endforelse
</div>
