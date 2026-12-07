@php
    $record = $getRecord();
    $url = \App\Filament\Resources\GuideResource::getUrl('view', ['record' => $record]);
    $files = app(\App\Support\FormTemplates\FormTemplateFiles::class)->filesFor(auth()->user(), $record);
    $categories = \App\Filament\Resources\GuideResource::categories();
@endphp

@include('filament.resources.guide-resource.components.template-form-styles')

<article class="ft-card">
    <div class="ft-card-top">
        <span class="ft-card-icon"><x-filament::icon icon="heroicon-o-document-arrow-down" /></span>
        @if ($record->category)<span class="ft-category">{{ $categories[$record->category] ?? $record->category }}</span>@endif
        @if (! $record->is_active)<span class="ft-draft">Nonaktif</span>@endif
    </div>
    <h3 class="ft-card-title"><a href="{{ $url }}">{{ $record->title }}</a></h3>
    <p class="ft-card-description">{{ \Illuminate\Support\Str::limit(html_entity_decode($record->excerpt, ENT_QUOTES, 'UTF-8'), 145) ?: 'Unduh file dan lengkapi sesuai kebutuhan Anda.' }}</p>
    <div class="ft-file-links">
        @forelse ($files as $file)
            <a href="{{ $file['url'] }}" class="ft-file-link" download aria-label="Unduh {{ $file['filename'] }}">
                <span class="ft-format ft-format-{{ $file['extension'] }}">{{ strtoupper($file['extension']) }}</span>
                <span class="ft-file-copy"><span class="ft-file-name" title="{{ $file['filename'] }}">{{ $file['filename'] }}</span><span class="ft-file-size">{{ $file['size_label'] }}</span></span>
                <x-filament::icon icon="heroicon-o-arrow-down-tray" />
            </a>
        @empty
            <p class="ft-empty"><x-filament::icon icon="heroicon-o-information-circle" /> File belum tersedia.</p>
        @endforelse
    </div>
    <div class="ft-card-meta"><span>{{ count($files) }} file unduhan</span>@if ($record->updated_at)<span>Diperbarui {{ $record->updated_at->copy()->locale('id')->translatedFormat('d M Y') }}</span>@endif</div>
</article>

