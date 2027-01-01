{{-- Состав платной загрузки без ссылок: видно, за что платишь --}}
@foreach ($down->getPaidFiles() as $file)
    <div class="media-file mb-2">
        {{ icons($file->extension) }}
        <b>{{ $file->name }}</b>
        <span class="text-muted small">{{ formatSize($file->size) }}</span>
    </div>
@endforeach

@if ($down->links)
    <div class="media-file mb-2">
        <i class="fa fa-link"></i> {{ __('load::loads.paid_links') }}: <b>{{ count($down->links) }}</b>
    </div>
@endif
