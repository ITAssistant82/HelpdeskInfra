@php
    $record = $this->record;
    $files = app(\App\Support\FormTemplates\FormTemplateFiles::class)->filesFor(auth()->user(), $record);
    $categories = \App\Filament\Resources\GuideResource::categories();
@endphp

<x-filament-panels::page>
    @include('filament.resources.guide-resource.components.template-form-styles')
    <div class="ft-detail">
        <section class="ft-overview">
            <div class="ft-overview-top"><span class="ft-category">{{ ($categories[$record->category] ?? $record->category) ?: 'Template Form' }}</span>@if (! $record->is_active)<span class="ft-draft">Nonaktif</span>@endif</div>
            <h2>Keterangan & Petunjuk Pengisian</h2>
            @if ($record->content)
                <div class="ft-instructions">{!! \Illuminate\Support\Str::sanitizeHtml($record->content) !!}</div>
            @else
                <p class="ft-instructions">Unduh file yang dibutuhkan, lalu lengkapi sesuai keperluan Anda.</p>
            @endif
            @if ($record->updated_at)<p class="ft-updated">Diperbarui {{ $record->updated_at->copy()->locale('id')->translatedFormat('d F Y') }}</p>@endif
        </section>

        <section id="file-unduhan" class="ft-download-panel">
            <header><span class="ft-card-icon"><x-filament::icon icon="heroicon-o-document-arrow-down" /></span><div><h2>File yang Dapat Diunduh</h2><p>Pilih format yang Anda butuhkan. Word dan Excel dapat diisi setelah diunduh.</p></div></header>
            <div class="ft-download-list">
                @forelse ($files as $file)
                    <div class="ft-download-row">
                        <span class="ft-format ft-format-{{ $file['extension'] }}">{{ strtoupper($file['extension']) }}</span>
                        <div class="ft-download-copy"><h3>{{ $file['filename'] }}</h3><p>{{ $file['size_label'] }} · {{ match ($file['extension']) { 'docx' => 'Dokumen Word', 'xlsx' => 'Dokumen Excel', 'pdf' => 'Dokumen PDF', default => 'Lampiran form' } }}</p></div>
                        <a href="{{ $file['url'] }}" class="ft-download-button" download aria-label="Unduh {{ $file['filename'] }}"><x-filament::icon icon="heroicon-o-arrow-down-tray" /> Unduh</a>
                    </div>
                @empty
                    <p class="ft-empty"><x-filament::icon icon="heroicon-o-information-circle" /> File form belum tersedia. Hubungi pengelola untuk mendapatkan file yang Anda butuhkan.</p>
                @endforelse
            </div>
        </section>

        <a href="{{ \App\Filament\Resources\GuideResource::getUrl('index') }}" class="ft-back"><x-filament::icon icon="heroicon-o-arrow-left" /> Kembali ke Template Form</a>
    </div>
</x-filament-panels::page>

