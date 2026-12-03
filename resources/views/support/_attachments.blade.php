@if ($attachments->isNotEmpty())
    <ul class="mt-3 flex flex-wrap gap-2">
        @foreach ($attachments as $attachment)
            <li>
                <a href="{{ route('tickets.attachments.show', $attachment) }}"
                   class="inline-flex items-center gap-2 rounded-md border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-500">
                    <span class="max-w-[16rem] truncate">{{ $attachment->original_name }}</span>
                    <span class="text-gray-400">{{ $attachment->sizeLabel() }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
