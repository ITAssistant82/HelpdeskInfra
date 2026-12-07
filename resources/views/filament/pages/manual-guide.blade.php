<x-filament-panels::page>
    @include('filament.pages.manual-guide-styles')

    <div class="manual-guide" x-data="{
        activeSection: @js($activeGuide['sections'][0]['id'] ?? ''),
        imageSrc: '', imageAlt: '', observer: null,
        init() {
            this.$nextTick(() => {
                this.$root.querySelectorAll('.mg-prose img').forEach(image => {
                    image.tabIndex = 0;
                    image.setAttribute('role', 'button');
                    image.setAttribute('aria-label', 'Perbesar gambar: ' + image.alt);
                    image.setAttribute('aria-haspopup', 'dialog');
                });
                this.observer = new IntersectionObserver(entries => {
                    const section = entries.find(entry => entry.isIntersecting);
                    if (section) this.activeSection = section.target.id;
                }, { rootMargin: '-15% 0px -65% 0px' });
                this.$root.querySelectorAll('.mg-section').forEach(section => this.observer.observe(section));
            });
        },
        destroy() { this.observer?.disconnect(); },
        openImage(image) {
            if (!image) return;
            this.imageSrc = image.currentSrc || image.src;
            this.imageAlt = image.alt;
            this.$refs.imageDialog.showModal();
        }
    }">
        <header class="mg-hero">
            <div class="mg-hero-icon" aria-hidden="true"><x-filament::icon :icon="$activeGuide['icon']" /></div>
            <div class="mg-hero-copy">
                <p class="mg-eyebrow">INFRADESK <span>/</span> {{ $activeGuide['eyebrow'] }}</p>
                <h1>{{ $activeGuide['title'] }}</h1>
                <p class="mg-description">{{ $activeGuide['description'] }}</p>
            </div>
            <span class="mg-hero-label"><x-filament::icon icon="heroicon-o-academic-cap" /> PUSAT PANDUAN</span>
        </header>

        <div class="mg-navigation">
            <nav class="mg-tabs" aria-label="Pilih panduan">
                @foreach ($guides as $tab)
                    <a href="{{ \App\Filament\Pages\ManualGuide::getUrl(['guide' => $tab['slug']]) }}"
                        class="mg-tab {{ $tab['slug'] === $activeGuide['slug'] ? 'mg-tab-active' : '' }}"
                        @if ($tab['slug'] === $activeGuide['slug']) aria-current="page" @endif>
                        <x-filament::icon :icon="$tab['icon']" />{{ $tab['title'] }}
                    </a>
                @endforeach
            </nav>
            @if ($articlesUrl)
                <a href="{{ $articlesUrl }}" class="mg-articles-link"><x-filament::icon icon="heroicon-o-document-arrow-down" /><span>Template Form</span><x-filament::icon icon="heroicon-o-arrow-up-right" /></a>
            @endif
        </div>

        <div class="mg-layout">
            <aside class="mg-sidebar">
                <nav class="mg-toc" aria-label="Daftar isi">
                    <div class="mg-toc-heading"><x-filament::icon icon="heroicon-o-list-bullet" /> DAFTAR ISI</div>
                    <ol>
                        @foreach ($activeGuide['sections'] as $section)
                            <li><a href="#{{ $section['id'] }}"
                                :class="{ 'mg-toc-active': activeSection === @js($section['id']) }"
                                :aria-current="activeSection === @js($section['id']) ? 'location' : null"
                                @click="activeSection = @js($section['id'])">
                                <span class="mg-toc-number">{{ $loop->iteration }}</span><span>{{ $section['title'] }}</span><x-filament::icon icon="heroicon-o-chevron-right" />
                            </a></li>
                        @endforeach
                    </ol>
                    <div class="mg-toc-note"><x-filament::icon icon="heroicon-o-cursor-arrow-rays" />Pilih bagian untuk langsung menuju langkah yang Anda butuhkan.</div>
                </nav>
                <div class="mg-help-card"><x-filament::icon icon="heroicon-o-light-bulb" /><div><strong>Belajar sambil mencoba</strong><p>Buka panduan di tab terpisah agar langkahnya mudah diikuti saat menggunakan aplikasi.</p></div></div>
            </aside>

            <div class="mg-content" role="region" aria-label="Isi panduan"
                @click="openImage($event.target.closest('.mg-prose img'))"
                @keydown.enter="if ($event.target.matches('.mg-prose img')) { $event.preventDefault(); openImage($event.target); }"
                @keydown.space="if ($event.target.matches('.mg-prose img')) { $event.preventDefault(); openImage($event.target); }">
                @if (! empty($activeGuide['intro_html']))
                    <div class="mg-intro mg-prose">{!! $activeGuide['intro_html'] !!}</div>
                @endif
                @foreach ($activeGuide['sections'] as $section)
                    <section id="{{ $section['id'] }}" class="mg-section" aria-labelledby="{{ $section['id'] }}-title">
                        <header class="mg-section-header">
                            <span class="mg-section-number" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div><p>LANGKAH {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</p><h2 id="{{ $section['id'] }}-title">{{ $section['title'] }}</h2></div>
                        </header>
                        <div class="mg-section-body mg-prose">{!! $section['html'] !!}</div>
                    </section>
                @endforeach
                <div class="mg-end-note"><x-filament::icon icon="heroicon-o-check-badge" /><span>Anda sudah mencapai akhir panduan ini. Gunakan daftar isi untuk kembali ke bagian yang dibutuhkan.</span><a href="#" @click.prevent="window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })">Ke atas <x-filament::icon icon="heroicon-o-arrow-up" /></a></div>
            </div>
        </div>

        <dialog x-ref="imageDialog" class="mg-lightbox" aria-label="Pratinjau gambar panduan" @click="if ($event.target === $event.currentTarget) $refs.imageDialog.close()">
            <div class="mg-lightbox-panel">
                <div class="mg-lightbox-toolbar"><p x-text="imageAlt"></p><button type="button" autofocus @click="$refs.imageDialog.close()" aria-label="Tutup pratinjau"><x-filament::icon icon="heroicon-o-x-mark" /></button></div>
                <img :src="imageSrc || undefined" :alt="imageAlt">
                <p class="mg-lightbox-hint">Tekan Esc atau klik di luar gambar untuk menutup.</p>
            </div>
        </dialog>
    </div>
</x-filament-panels::page>
