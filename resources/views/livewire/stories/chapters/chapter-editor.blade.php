<div id="chapter-editor-root" x-data="{
    startX: 0,
    startY: 0,
    prevHtmlOverscroll: '',
    prevBodyOverscroll: '',
    initPtrGuard() {
        const root = this.$el;

        this.prevHtmlOverscroll = document.documentElement.style.overscrollBehaviorY;
        this.prevBodyOverscroll = document.body.style.overscrollBehaviorY;
        document.documentElement.style.overscrollBehaviorY = 'none';
        document.body.style.overscrollBehaviorY = 'none';

        root.addEventListener('touchstart', (e) => {
            if (!e.touches || e.touches.length === 0) return;
            this.startX = e.touches[0].clientX;
            this.startY = e.touches[0].clientY;
        }, { passive: true });

        root.addEventListener('touchmove', (e) => {
            if (!e.touches || e.touches.length !== 1) return;

            // Hitung pergeseran sejak event terakhir (bukan sejak touchstart),
            // supaya arah gestur akurat walau jari berbalik arah di tengah jalan
            const dx = e.touches[0].clientX - this.startX;
            const dy = e.touches[0].clientY - this.startY;
            this.startX = e.touches[0].clientX;
            this.startY = e.touches[0].clientY;

            if (dy === 0 || Math.abs(dx) > Math.abs(dy)) return;

            // Cari apakah ada elemen scrollable (dari target naik ke atas)
            // yang MASIH bisa menyerap gestur ini. Jika ada, biarkan scroll normal.
            let el = e.target;
            let canScroll = false;

            while (el && el.nodeType === 1 && el !== document.body) {
                const oy = window.getComputedStyle(el).overflowY;

                if ((oy === 'auto' || oy === 'scroll') && el.scrollHeight > el.clientHeight + 1) {
                    // Jari turun (dy > 0) = konten bergerak ke atas, butuh ruang scroll di atas
                    if (dy > 0 && el.scrollTop > 0) { canScroll = true; break; }
                    // Jari naik (dy < 0) = butuh ruang scroll di bawah
                    if (dy < 0 && el.scrollTop + el.clientHeight < el.scrollHeight - 1) { canScroll = true; break; }
                }
                el = el.parentElement;
            }

            // Tidak ada yang bisa scroll lagi (mentok, atau sentuhan di header/input bar/modal)
            // -> blokir supaya WebView tidak menganggapnya pull-to-refresh
            if (!canScroll && e.cancelable) e.preventDefault();
        }, { passive: false });

        ['touchend', 'touchcancel'].forEach(t =>
            root.addEventListener(t, (e) => e.stopPropagation(), { passive: true })
        );
    },

    scrollToTop() {
        const canvas = document.getElementById('editor-canvas');
        if (canvas) {
            canvas.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }
    },
    // ================= AUTOSAVE =================
    // Simpan otomatis tiap ~15 detik HANYA jika ada perubahan.
    // Memanggil $wire.autoSave() (method #[Renderless]) sehingga halaman
    // tidak di-render ulang / reload, dan kursor user tidak terganggu.
    autosaveMs: 15000,
    autosaveTimer: null,
    autosaveLocked: {{ $story->isChapterLocked() ? 'true' : 'false' }},
    autosavePublished: {{ $chapter->status === 'published' ? 'true' : 'false' }},
    isDirty: false,
    isAutoSaving: false,
    autosaveState: 'idle', // idle | dirty | saving | saved | error | skipped | offline
    lastSavedAt: '',
    autosaveCleanups: [],

    initAutosave() {
        if (this.autosaveLocked) return;
        // Autosave hanya untuk bab draft
        if (this.autosavePublished) { this.autosaveState = 'disabled'; return; }
        const root = this.$el;

        const markDirty = (e) => {
            // Abaikan input yang bukan isi bab (status, input bubble yang belum dikirim, modal tokoh)
            if (e && e.target && e.target.closest && e.target.closest('[data-no-autosave]')) return;
            this.isDirty = true;
            if (!this.isAutoSaving) this.autosaveState = 'dirty';
        };

        const listen = (target, evt, fn) => {
            target.addEventListener(evt, fn);
            this.autosaveCleanups.push(() => target.removeEventListener(evt, fn));
        };

        // Judul bab, cover, dll.
        listen(root, 'input', markDirty);
        listen(root, 'change', markDirty);
        // Isi Quill (dikirim dari handler text-change)
        listen(window, 'chapter-content-changed', () => markDirty());

        // Simpan manual (tombol Simpan) berhasil -> dikirim server lewat $this->dispatch('chapter-saved')
        listen(window, 'chapter-saved', () => {
            this.isDirty = false;
            this.autosaveState = 'saved';
            this.lastSavedAt = this.nowLabel();
            // Jika bab baru saja dipublish, autosave berhenti
            if (this.$wire.status === 'published') {
                this.autosavePublished = true;
                clearInterval(this.autosaveTimer);
                this.autosaveState = 'disabled';
            }
        });

        // Aksi Livewire yang mengubah isi bab (simpan/hapus bubble, hapus cover, dll.)
        if (window.Livewire && typeof Livewire.hook === 'function') {
            const ignored = ['autoSave', 'saveChapter', '$set', '$refresh', 'editBubble', 'startInsertAfter',
                'cancelInsert', 'resetBubbleForm', 'removeImagePreview', 'saveQuickCharacter'
            ];
            const off = Livewire.hook('commit', ({ component, commit, succeed }) => {
                if (!component || component.id !== this.$wire.$id) return;
                const calls = (commit.calls || []).map(c => c.method);
                if (calls.length === 0 || calls.includes('autoSave')) return;

                const changesContent = calls.some(m =>
                    !ignored.includes(m) && !m.startsWith('_') && !m.startsWith('open') && !m.startsWith('close'));
                if (changesContent) succeed(() => markDirty());
            });
            if (typeof off === 'function') this.autosaveCleanups.push(off);
        }

        this.autosaveTimer = setInterval(() => this.runAutosave(), this.autosaveMs);

        // Simpan juga saat user pindah tab / menutup aplikasi (best effort)
        listen(document, 'visibilitychange', () => {
            if (document.visibilityState === 'hidden') this.runAutosave();
        });
        listen(window, 'online', () => this.runAutosave());
    },

    async runAutosave() {
        if (this.autosaveLocked || this.autosavePublished || !this.isDirty || this.isAutoSaving) return;
        if (!navigator.onLine) { this.autosaveState = 'offline'; return; }

        this.isAutoSaving = true;
        this.autosaveState = 'saving';
        // Reset lebih dulu: perubahan yang terjadi SELAMA request akan menandai dirty lagi
        this.isDirty = false;

        try {
            // Pastikan isi Quill terbaru ikut terkirim
            if (document.getElementById('editor') && window.quillEditor) {
                this.$wire.set('regularContent', window.quillEditor.root.innerHTML, false);
            }

            const res = await this.$wire.autoSave();

            if (res && res.ok) {
                this.lastSavedAt = this.nowLabel();
                this.autosaveState = this.isDirty ? 'dirty' : 'saved';
            } else {
                const reason = res ? res.reason : 'error';
                if (reason === 'locked' || reason === 'published') {
                    // Berhenti permanen untuk halaman ini
                    if (reason === 'locked') this.autosaveLocked = true;
                    if (reason === 'published') this.autosavePublished = true;
                    clearInterval(this.autosaveTimer);
                    this.autosaveState = 'disabled';
                } else {
                    this.isDirty = true;
                    this.autosaveState = reason === 'empty_title' ? 'skipped' : 'error';
                }
            }
        } catch (e) {
            this.isDirty = true;
            this.autosaveState = 'error';
        } finally {
            this.isAutoSaving = false;
        }
    },

    nowLabel() {
        return new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    },

    autosaveLabel() {
        switch (this.autosaveState) {
            case 'saving':
                return 'Menyimpan otomatis…';
            case 'saved':
                return 'Tersimpan otomatis ' + this.lastSavedAt;
            case 'dirty':
                return 'Ada perubahan belum tersimpan';
            case 'skipped':
                return 'Isi judul bab agar bisa autosave';
            case 'offline':
                return 'Offline, autosave menunggu koneksi';
            case 'error':
                return 'Autosave gagal, dicoba lagi';
            case 'disabled':
                return this.autosavePublished ?
                    'Bab sudah terbit, simpan manual' :
                    'Autosave nonaktif';
            default:
                return '';
        }
    },

    destroy() {
        clearInterval(this.autosaveTimer);
        this.autosaveCleanups.forEach(fn => { try { fn(); } catch (e) {} });
        this.autosaveCleanups = [];
        document.documentElement.style.overscrollBehaviorY = this.prevHtmlOverscroll;
        document.body.style.overscrollBehaviorY = this.prevBodyOverscroll;
    }
}" x-init="initPtrGuard();
initAutosave()"
    class="fixed inset-0 z-40 flex w-full flex-col overscroll-none bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 font-sans antialiased overflow-hidden transition-colors duration-200">
    <header
        class="h-14 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 px-4 flex items-center justify-between shrink-0 z-20">
        <div class="flex items-center gap-3">
            <a href="{{ route('stories.chapters', $story->id) }}"
                class="p-1.5 text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div class="max-w-[150px] sm:max-w-xs">
                <h1 class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate">Bab
                    {{ $chapter->order_number }}</h1>
                <p class="text-[10px] text-brand-600 dark:text-brand-400 font-semibold truncate">
                    ⚡ {{ number_format($this->calculateWordCount()) }} Kata • {{ ucfirst($type) }}
                </p>
                {{-- Indikator Autosave --}}
                <div wire:ignore>
                    <p x-show="autosaveState !== 'idle'" x-cloak
                        :class="{
                            'text-slate-400 dark:text-slate-500': autosaveState === 'saving' ||
                                autosaveState === 'dirty',
                            'text-emerald-600 dark:text-emerald-400': autosaveState === 'saved',
                            'text-amber-600 dark:text-amber-400': autosaveState === 'skipped' ||
                                autosaveState === 'offline',
                            'text-slate-400 dark:text-slate-500 italic': autosaveState === 'disabled',
                            'text-rose-500 dark:text-rose-400': autosaveState === 'error'
                        }"
                        class="text-[9px] font-semibold truncate flex items-center gap-1 mt-0.5">
                        <i x-show="autosaveState === 'saving'" class="fa-solid fa-rotate animate-spin"></i>
                        <i x-show="autosaveState === 'saved'" class="fa-solid fa-cloud-arrow-up"></i>
                        <span x-text="autosaveLabel()"></span>
                    </p>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-1.5">
            {{-- Tombol Toggle Mode Terang/Gelap --}}
            <button onclick="toggleTheme()" type="button" aria-label="Toggle Dark Mode" title="Ganti Mode Terang/Gelap"
                class="p-2 text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-100 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition shrink-0">
                <i class="fa-solid fa-moon hidden dark:block text-amber-300 text-sm"></i>
                <i class="fa-solid fa-sun block dark:hidden text-amber-500 text-sm"></i>
            </button>

            <select wire:model="status" data-no-autosave
                class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs rounded-xl px-2.5 py-1.5 font-semibold focus:outline-none focus:border-brand-500"
                {{ $chapter->status === 'published' ? 'disabled' : '' }}>
                <option value="draft" {{ $chapter->status === 'published' ? 'disabled' : '' }}>Draft</option>
                <option value="published">Published</option>
            </select>

            <button type="button" wire:click="saveChapter" @disabled($story->isChapterLocked()) wire:loading.attr="disabled"
                wire:target="saveChapter"
                class="px-3.5 py-1.5 bg-brand-500 hover:bg-brand-600 active:scale-95 text-white dark:text-slate-950 font-bold text-xs rounded-xl shadow-lg shadow-brand-500/20 transition flex items-center gap-1.5 disabled:opacity-50 shrink-0">
                <span wire:loading.remove wire:target="saveChapter"><i class="fas fa-save"></i></span>
                <span wire:loading wire:target="saveChapter">Menyimpan...</span>
            </button>
        </div>
    </header>

    <div class="relative flex-1 min-h-0 flex flex-col">
        <div style="overscroll-behavior: contain; overscroll-behavior-y: contain; -webkit-overflow-scrolling: touch; touch-action: pan-y;"
            x-ref="canvas" id="editor-canvas" x-init="$nextTick(() => {
                setTimeout(() => {
                    const el = $el;
                    if (el) {
                        el.scrollTop = el.scrollHeight;
                    }
                }, 150);
            })"
            class="no-scrollbar flex-1 min-h-0 overflow-y-auto overscroll-contain touch-pan-y p-4 space-y-4">

            <div class="max-w-xl mx-auto space-y-2">
                @if (session()->has('message'))
                    <div
                        class="p-3 bg-emerald-50 dark:bg-emerald-950/80 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs rounded-xl flex items-center justify-between">
                        <span>✓ {{ session('message') }}</span>
                    </div>
                @endif

                @if (session()->has('warning'))
                    <div
                        class="p-3 bg-amber-50 dark:bg-amber-950/80 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs rounded-xl flex items-center justify-between">
                        <span>⚠️ {{ session('warning') }}</span>
                    </div>
                @endif
            </div>

            @if ($story->isChapterLocked())
                <div
                    class="px-4 py-2 text-xs bg-amber-50 dark:bg-amber-950/40 border-b border-amber-200 dark:border-amber-900 text-amber-700 dark:text-amber-300">
                    <i class="fa-solid fa-lock"></i>
                    {{ $story->completion_status === 'tamat'
                        ? 'Cerita sudah tamat. Bab ini tidak bisa diedit atau dihapus lagi.'
                        : 'Pengajuan tamat sedang direview admin. Bab dikunci sementara.' }}
                </div>
            @endif

            <!-- Input Judul & Cover Bab -->
            <div class="max-w-xl mx-auto space-y-3">
                <div
                    class="flex items-center gap-3 p-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xs">
                    <div
                        class="relative w-14 h-16 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 overflow-hidden shrink-0 flex items-center justify-center">
                        @if ($chapter_cover_upload)
                            <img src="{{ $chapter_cover_upload->temporaryUrl() }}" class="w-full h-full object-cover">
                        @elseif ($chapter_existing_cover)
                            <img src="{{ Storage::url($chapter_existing_cover) }}" class="w-full h-full object-cover">
                        @else
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="1.5" stroke="currentColor"
                                class="w-6 h-6 text-slate-400 dark:text-slate-600">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                            </svg>
                        @endif
                    </div>

                    <div class="flex-1 min-w-0">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Cover Bab
                            (Opsional)</span>
                        <div class="flex items-center gap-2 flex-wrap">
                            <label
                                class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-semibold text-[11px] rounded-lg cursor-pointer transition border border-slate-200 dark:border-slate-700/60 shrink-0">
                                <span>
                                    <i class="fa-solid fa-camera"></i>
                                    {{ $chapter_cover_upload || $chapter_existing_cover ? 'Ganti Cover' : 'Upload Cover' }}</span>
                                <input type="file" wire:model="chapter_cover_upload" accept="image/*" class="hidden">
                            </label>
                            @if ($chapter_cover_upload || $chapter_existing_cover)
                                <button type="button" wire:click="removeChapterCover"
                                    wire:confirm="Hapus cover bab ini?"
                                    class="px-2 py-1 bg-rose-500/10 hover:bg-rose-500/20 text-rose-500 dark:text-rose-400 font-semibold text-[11px] rounded-lg transition border border-rose-500/20 shrink-0">
                                    <i class="fa-solid fa-trash"></i> Hapus
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
                @error('chapter_cover_upload')
                    <span
                        class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block mt-1">{{ $message }}</span>
                @enderror

                <input type="text" wire:model.live="title" placeholder="Judul Bab Cerita..."
                    class="w-full bg-transparent text-lg font-extrabold text-slate-800 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-600 focus:outline-none border-b border-slate-200 dark:border-slate-800 pb-2 focus:border-brand-500 transition">
                @error('title')
                    <span
                        class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block mt-1">{{ $message }}</span>
                @enderror
            </div>

            <!-- TAMPILAN CANVAS CHAT FIC -->
            @if ($type === 'chat')
                <div class="max-w-xl mx-auto space-y-4 pb-36">

                    @forelse($bubbles as $index => $b)
                        <div wire:key="bubble-{{ $b['id'] ?? $index }}" id="bubble-{{ $b['id'] ?? $index }}"
                            class="space-y-4">
                            @php
                                $char = $characters->firstWhere('id', $b['character_id'] ?? null);
                                $isRight = ($char->default_position ?? 'left') === 'right';
                                $isLeft = ($char->default_position ?? 'right') === 'left';
                                $isCenter = $b['message_type'] === 'center_text';
                                $charName = $char ? $char->name : 'Unknown';
                                $avatar =
                                    $char && $char->avatar_path
                                        ? asset('storage/' . $char->avatar_path)
                                        : 'https://ui-avatars.com/api/?name=' .
                                            urlencode($charName) .
                                            '&background=random';
                            @endphp

                            @if (($b['message_type'] ?? 'text') === 'text')
                                <div class="space-y-1 {{ $isRight ? 'text-right' : 'text-left' }}">
                                    <div
                                        class="flex items-end gap-2.5 my-1 {{ $isRight ? 'flex-row-reverse' : 'flex-row' }}">
                                        <img src="{{ $avatar }}"
                                            class="w-6 h-6 rounded-full object-cover border border-slate-200 dark:border-slate-800 shrink-0">

                                        <div
                                            class="max-w-[80%] flex flex-col {{ $isRight ? 'items-end' : 'items-start' }}">
                                            <span
                                                class="text-[10px] font-black text-slate-500 dark:text-slate-400 px-0.5 mb-0.5">{{ $char->name }}</span>
                                            @if (!$isRight && !empty($row['character_name']))
                                                <span
                                                    class="text-[10px] font-extrabold text-slate-500 dark:text-slate-400 mb-1 ml-1">
                                                    {{ $row['character_name'] }}
                                                </span>
                                            @endif

                                            <div
                                                class="p-3.5 px-4 rounded-2xl text-xs font-medium leading-relaxed shadow-2xs break-words {{ $isRight ? 'bg-brand-500 text-slate-950 rounded-br-xs' : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 rounded-bl-xs border border-slate-200/80 dark:border-slate-800' }}">
                                                <p class="whitespace-pre-line">{{ $b['message'] ?? '' }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @elseif(($b['message_type'] ?? '') === 'image')
                                <div class=" space-y-1 {{ $isRight ? 'text-right' : 'text-left' }}">
                                    <div
                                        class="flex items-end gap-2.5 my-1 {{ $isRight ? 'flex-row-reverse' : 'flex-row' }}">
                                        <img src="{{ $avatar }}"
                                            class="w-6 h-6 rounded-full object-cover border border-slate-200 dark:border-slate-800 shrink-0">

                                        <div
                                            class="max-w-[80%] flex flex-col {{ $isRight ? 'items-end' : 'items-start' }}">
                                            <span
                                                class="text-[10px] font-black text-slate-500 dark:text-slate-400 px-0.5 mb-0.5">{{ $char->name }}</span>
                                            @if (!$isRight && !empty($row['character_name']))
                                                <span
                                                    class="text-[10px] font-extrabold text-slate-500 dark:text-slate-400 mb-1 ml-1">
                                                    {{ $row['character_name'] }}
                                                </span>
                                            @endif

                                            <div
                                                class="p-2.5 rounded-2xl text-xs font-medium leading-relaxed shadow-2xs break-words {{ $isRight ? 'bg-brand-500/10 dark:bg-brand-950/40 border border-brand-500 text-slate-800 dark:text-slate-100 rounded-br-xs' : 'bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 rounded-bl-xs border border-slate-200/80 dark:border-slate-800' }}">
                                                @if (isset($b['image_upload']) && $b['image_upload'])
                                                    <img src="{{ $b['image_upload']->temporaryUrl() }}"
                                                        class="max-w-[200px] sm:max-w-xs rounded-xl object-cover">
                                                @elseif(!empty($b['image_url'] ?? ($b['existing_image_url'] ?? null)))
                                                    <img src="{{ Storage::url($b['image_url'] ?? $b['existing_image_url']) }}"
                                                        class="max-w-[200px] sm:max-w-xs rounded-xl object-cover">
                                                @endif
                                                @if (!empty($b['caption'] ?? $b['message']))
                                                    <p
                                                        class="pt-2 px-1 text-xs text-slate-700 dark:text-slate-200 leading-normal whitespace-pre-line">
                                                        {{ $b['caption'] ?? $b['message'] }}
                                                    </p>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            @elseif(($b['message_type'] ?? '') === 'call')
                                <div class=" space-y-1 {{ $isRight ? 'text-right' : 'text-left' }}">
                                    <div
                                        class="flex items-end gap-2.5 my-1 {{ $isRight ? 'flex-row-reverse' : 'flex-row' }}">
                                        <img src="{{ $avatar }}"
                                            class="w-6 h-6 rounded-full object-cover border border-slate-200 dark:border-slate-800 shrink-0">
                                        <div
                                            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-2xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-xs shadow-sm text-slate-800 dark:text-slate-100">
                                            @if (($b['call_type'] ?? '') === 'missed')
                                                <span
                                                    class="text-rose-500 dark:text-rose-400 font-bold flex items-center gap-1">📵
                                                    Panggilan
                                                    Tak Terjawab</span>
                                            @elseif(($b['call_type'] ?? '') === 'incoming')
                                                <span
                                                    class="text-emerald-500 dark:text-emerald-400 font-bold flex items-center gap-1">📲
                                                    Panggilan Masuk</span>
                                            @else
                                                <span
                                                    class="text-brand-600 dark:text-brand-400 font-bold flex items-center gap-1">📞
                                                    Panggilan
                                                    Keluar</span>
                                            @endif

                                            <span
                                                class="text-[10px] text-slate-400 dark:text-slate-500 font-mono">({{ $b['call_duration'] ?? '00:00' }})</span>
                                        </div>
                                    </div>
                                </div>
                            @elseif (($b['message_type'] ?? '') === 'center_text')
                                <div class="flex flex-col items-center justify-center my-4 group">
                                    <div
                                        class="px-3 py-1 bg-slate-100/80 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-800 rounded-full text-[11px] text-slate-600 dark:text-slate-400 font-medium italic text-center max-w-[85%] shadow-sm">
                                        {{ $b['message'] ?? '' }}
                                    </div>
                                </div>
                            @endif

                            @php
                                if ($isRight) {
                                    $position = 'justify-end';
                                } elseif ($isLeft) {
                                    $position = 'justify-start';
                                } elseif ($isCenter) {
                                    $position = 'justify-center';
                                }
                            @endphp

                            <div
                                class="flex items-center gap-2 text-[10px] text-slate-400 dark:text-slate-500 pt-0.5 {{ $position }}">
                                <button type="button" wire:click="editBubble({{ $index }})"
                                    class="hover:text-brand-600 dark:hover:text-brand-400 font-semibold transition">Edit</button>
                                <span>•</span>
                                <button type="button" wire:click="startInsertAfter({{ $index }})"
                                    class="hover:text-brand-500 font-semibold transition">Sisipkan</button>
                                <span>•</span>
                                <button type="button" wire:click="deleteBubble({{ $index }})"
                                    class="hover:text-rose-500 dark:hover:text-rose-400 font-semibold transition">Hapus</button>
                            </div>

                            @if ($insertAfterIndex === $index)
                                <div class="flex items-center gap-2 py-1">
                                    <div class="flex-1 border-t-2 border-dashed border-brand-400"></div>
                                    <span class="text-[10px] font-bold text-brand-600 dark:text-brand-400">
                                        Bubble baru masuk di sini
                                    </span>
                                    <div class="flex-1 border-t-2 border-dashed border-brand-400"></div>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="py-20 text-center space-y-2">
                            <span class="text-3xl">💬</span>
                            <p class="text-xs text-slate-400 dark:text-slate-500">Belum ada gelembung pesan. Tulis
                                pesan di
                                panel bawah!</p>
                        </div>
                    @endforelse

                    <!-- Tombol Navigasi Naik/Turun & Ke Paling Atas (Chat Mode) -->
                    <div
                        class="absolute right-3 bottom-20 z-30 flex flex-col gap-1.5 opacity-80 hover:opacity-100 transition-opacity">
                        <button type="button" @click="scrollToTop()"
                            class="w-9 h-9 bg-brand-600 hover:bg-brand-700 text-white rounded-full shadow-lg flex items-center justify-center text-xs transition active:scale-95 border border-brand-500"
                            title="Ke Paling Atas">
                            <i class="fa-solid fa-arrow-up"></i>
                        </button>
                    </div>

                </div>
            @else
                <div class="relative max-w-xl mx-auto pt-2">
                    <div x-data="{
                        vvHandler: null,
                        vvTimer: null,
                        initQuill() {
                            this.$nextTick(() => {
                                if (!$refs.editor) return;
                    
                                if (typeof ImageResize !== 'undefined' && typeof Quill !== 'undefined') {
                                    Quill.register('modules/imageResize', ImageResize.default || ImageResize);
                                }
                    
                                window.quillEditor = new Quill($refs.editor, {
                                    theme: 'snow',
                                    placeholder: 'Tuliskan isi cerita, narasi, atau deskripsi bab di sini...',
                                    modules: {
                                        toolbar: [
                                            [{ 'header': [1, 2, 3, false] }],
                                            ['bold', 'italic', 'underline', 'strike'],
                                            [{ 'color': [] }, { 'background': [] }],
                                            [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                                            [{ 'align': [] }],
                                            ['blockquote', 'code-block'],
                                            ['image', 'link'],
                                            ['clean']
                                        ],
                                        imageResize: {
                                            displaySize: true
                                        },
                                        clipboard: {
                                            matchers: [
                                                [Node.ELEMENT_NODE, function(node, delta) {
                                                    if (delta.ops) {
                                                        delta.ops.forEach(op => {
                                                            if (op.attributes) {
                                                                delete op.attributes.color;
                                                                delete op.attributes.background;
                                                            }
                                                        });
                                                    }
                                                    return delta;
                                                }]
                                            ]
                                        }
                                    }
                                });
                    
                                let initialContent = $wire.get('regularContent');
                                if (initialContent) {
                                    window.quillEditor.clipboard.dangerouslyPasteHTML(initialContent);
                                }
                    
                                window.quillEditor.on('text-change', () => {
                                    let html = window.quillEditor.root.innerHTML;
                                    $wire.set('regularContent', html, false);
                                    window.dispatchEvent(new CustomEvent('chapter-content-changed'));
                                });
                    
                                const q = window.quillEditor;
                    
                                // Sesuaikan tinggi editor dengan ruang yang terlihat (di atas keyboard)
                                this.fit(false);
                    
                                // Kursor selalu dijaga terlihat: saat mengetik, pindah kursor, atau fokus
                                q.on('text-change', () => setTimeout(() => this.caretIntoView(), 0));
                                q.on('selection-change', (range) => {
                                    if (range) setTimeout(() => this.caretIntoView(), 0);
                                });
                                q.root.addEventListener('focus', () => {
                                    setTimeout(() => {
                                        this.fit(true);
                                        this.caretIntoView();
                                    }, 350);
                                });
                    
                                // Keyboard muncul/hilang -> ukur ulang, lalu turunkan kursor ke area terlihat
                                this.vvHandler = () => {
                                    clearTimeout(this.vvTimer);
                                    this.fit(true);
                                    this.vvTimer = setTimeout(() => {
                                        this.fit(true);
                                        this.caretIntoView();
                                    }, 250);
                                };
                                if (window.visualViewport) {
                                    window.visualViewport.addEventListener('resize', this.vvHandler);
                                    window.visualViewport.addEventListener('scroll', this.vvHandler);
                                }
                                window.addEventListener('resize', this.vvHandler);
                            });
                        },
                        fit(align) {
                            const root = document.getElementById('chapter-editor-root');
                            const canvas = document.getElementById('editor-canvas');
                            if (!root || !canvas) return;
                            const toolbar = root.querySelector('.ql-toolbar');
                            const vv = window.visualViewport;
                    
                            // Tinggi root mengikuti area yang benar-benar terlihat (di atas keyboard)
                            root.style.height = Math.round(vv ? vv.height : window.innerHeight) + 'px';
                            root.style.top = (vv ? Math.round(vv.offsetTop) : 0) + 'px';
                            root.style.bottom = 'auto';
                    
                            // Tinggi area tulis = sisa ruang canvas - toolbar - padding
                            const toolbarH = toolbar ? toolbar.offsetHeight : 42;
                            const avail = canvas.clientHeight - toolbarH - 48;
                            root.style.setProperty('--ql-h', Math.max(avail, 160) + 'px');
                    
                            // Saat mengetik, rapatkan editor ke atas canvas agar muat di atas keyboard
                            if (align && window.quillEditor && window.quillEditor.hasFocus() && toolbar) {
                                const wrap = toolbar.parentElement;
                                canvas.scrollTop += wrap.getBoundingClientRect().top - canvas.getBoundingClientRect().top - 8;
                            }
                        },
                        caretIntoView() {
                            const q = window.quillEditor;
                            if (!q || !q.hasFocus()) return;
                            const range = q.getSelection();
                            if (!range) return;
                            const root = q.root;
                            const b = q.getBounds(range.index, range.length || 0);
                            const pad = 28;
                            if (b.bottom > root.clientHeight - pad) {
                                root.scrollTop += b.bottom - root.clientHeight + pad;
                            } else if (b.top < pad) {
                                root.scrollTop -= pad - b.top;
                            }
                        },
                        destroy() {
                            clearTimeout(this.vvTimer);
                            if (this.vvHandler) {
                                if (window.visualViewport) {
                                    window.visualViewport.removeEventListener('resize', this.vvHandler);
                                    window.visualViewport.removeEventListener('scroll', this.vvHandler);
                                }
                                window.removeEventListener('resize', this.vvHandler);
                            }
                        }
                    }" x-init="initQuill()" wire:ignore
                        class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800">
                        <div x-ref="editor" id="editor" class="text-slate-800 dark:text-slate-200">
                        </div>
                    </div>

                    <div
                        class="absolute right-3 bottom-5 z-30 flex flex-col gap-1.5 opacity-80 hover:opacity-100 transition-opacity">
                        <button type="button" @click="scrollToTop()"
                            class="w-9 h-9 bg-brand-600 hover:bg-brand-700 text-white rounded-full shadow-lg flex items-center justify-center text-xs transition active:scale-95 border border-brand-500"
                            title="Ke Paling Atas">
                            <i class="fa-solid fa-arrow-up"></i>
                        </button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if ($type === 'chat')
        <div x-data="{ showTypePicker: false }" data-no-autosave
            class="shrink-0 p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800">

            @if ($message_type !== 'center_text')
                <div
                    class="flex items-center justify-between gap-2 pb-2.5 mb-2 border-b border-slate-200 dark:border-slate-800/80">
                    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 scrollbar-none">
                        <span
                            class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase shrink-0 mr-1">Tokoh:</span>

                        @foreach ($characters as $c)
                            <div
                                class="flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold shrink-0 transition {{ $character_id == $c->id ? 'bg-brand-500/20 border border-brand-500/40 text-brand-700 dark:text-brand-300' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700/60' }}">
                                <button type="button" wire:click="$set('character_id', {{ $c->id }})"
                                    class="flex items-center gap-1.5">
                                    <div
                                        class="w-4 h-4 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden shrink-0">
                                        @if ($c->avatar_path)
                                            <img src="{{ Storage::url($c->avatar_path) }}"
                                                class="w-full h-full object-cover">
                                        @else
                                            <span
                                                class="text-[8px] font-bold text-slate-700 dark:text-slate-200 flex items-center justify-center h-full">{{ strtoupper(substr($c->name, 0, 1)) }}</span>
                                        @endif
                                    </div>
                                    <span>{{ $c->name }}</span>
                                </button>

                                <button type="button" wire:click="openEditCharacterModal({{ $c->id }})"
                                    class="hover:text-amber-500 dark:hover:text-amber-400 text-[10px] ml-0.5"
                                    title="Edit Karakter Ini">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                        stroke-width="1.5" stroke="currentColor" class="size-4">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m16.862 4.487l1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L6.832 19.82a4.5 4.5 0 0 1-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 0 1 1.13-1.897L16.863 4.487Zm0 0L19.5 7.125" />
                                    </svg>
                                </button>
                            </div>
                        @endforeach
                    </div>

                    <button type="button" wire:click="openAddCharacterModal"
                        class="px-2.5 py-1 bg-brand-500/10 hover:bg-brand-500/20 border border-brand-500/30 text-brand-600 dark:text-brand-400 font-bold text-[11px] rounded-xl shrink-0 flex items-center gap-1 transition">
                        <span><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="1.5" stroke="currentColor" class="size-3">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 9v6m3-3H9m12 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        </span> Tokoh
                    </button>
                </div>
            @else
                <div
                    class="flex items-center justify-between pb-2 mb-2 border-b border-slate-200 dark:border-slate-800/80 text-[11px] text-brand-600 dark:text-brand-400 font-bold">
                    <span>📢 Mode Teks Tengah / Narasi Sistem</span>
                    <button type="button" wire:click="$set('message_type', 'text')"
                        class="text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 underline text-[10px]">Kembali
                        ke Chat</button>
                </div>
            @endif

            @if ($editingIndex !== null)
                <div
                    class="flex items-center justify-between pb-2 mb-2 border-b border-slate-200 dark:border-slate-800/60">
                    <span
                        class="text-[10px] font-bold text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-500/10 px-2 py-0.5 rounded-lg border border-amber-200 dark:border-amber-500/20">
                        <i class="fas fa-pencil"></i> Sedang Edit Bubble #{{ $editingIndex + 1 }}
                    </span>
                    <button type="button" wire:click="resetBubbleForm"
                        class="text-[10px] text-rose-500 dark:text-rose-400 hover:text-rose-700 dark:hover:text-rose-200">
                        <i class="fas fa-times"></i> Batal
                    </button>
                </div>
            @endif

            @if ($insertAfterIndex !== null)
                <div
                    class="flex items-center justify-between pb-2 mb-2 border-b border-slate-200 dark:border-slate-800/60">
                    <span
                        class="text-[10px] font-bold text-brand-600 dark:text-brand-400 bg-brand-50 dark:bg-brand-500/10 px-2 py-0.5 rounded-lg border border-brand-200 dark:border-brand-500/20">
                        <i class="fas fa-arrow-turn-down"></i> Menyisipkan setelah Bubble #{{ $insertAfterIndex + 1 }}
                    </span>
                    <button type="button" wire:click="cancelInsert"
                        class="text-[10px] text-rose-500 dark:text-rose-400 hover:text-rose-700 dark:hover:text-rose-200">
                        <i class="fas fa-times"></i> Selesai
                    </button>
                </div>
            @endif

            @if ($message_type === 'image' && ($image_upload || $existing_image_url))
                <div
                    class="relative inline-block mb-2 p-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl group">
                    <div
                        class="relative w-24 h-24 rounded-xl overflow-hidden bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-slate-800">
                        @if ($image_upload)
                            <img src="{{ $image_upload->temporaryUrl() }}" class="w-full h-full object-cover">
                        @elseif($existing_image_url)
                            <img src="{{ Storage::url($existing_image_url) }}" class="w-full h-full object-cover">
                        @endif
                    </div>

                    <button type="button" wire:click="removeImagePreview"
                        class="absolute -top-1.5 -right-1.5 w-5 h-5 bg-rose-500 text-white rounded-full flex items-center justify-center text-xs font-bold shadow-md hover:bg-rose-600 transition">
                        ✕
                    </button>
                    <span class="text-[9px] font-semibold text-slate-400 block text-center mt-1">Pratinjau
                        Gambar</span>
                </div>
            @endif

            <!-- 3. INPUT FORM CHAT (DINAMIS / AUTO-RESIZE) -->
            <div class="space-y-1" x-data="{
                resize(el) {
                    el.style.height = 'auto';
                    el.style.height = (el.scrollHeight) + 'px';
                }
            }">
                <form wire:submit.prevent="saveBubble" class="flex items-end gap-2">

                    <button type="button" @click="showTypePicker = true"
                        class="p-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 text-slate-600 dark:text-slate-300 hover:text-brand-600 dark:hover:text-brand-400 rounded-xl shrink-0 transition flex items-center justify-center active:scale-95 mb-0.5"
                        title="Pilih Tipe Pesan">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4">
                            </path>
                        </svg>
                    </button>

                    @if ($message_type === 'text')
                        <textarea wire:model="message" x-init="resize($el)" @input="resize($el)" rows="1"
                            placeholder="Ketik pesan chat..."
                            class="flex-1 px-3.5 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-brand-500 placeholder-slate-400 dark:placeholder-slate-600 resize-none max-h-32 overflow-y-auto leading-relaxed"></textarea>
                    @elseif($message_type === 'image')
                        <div class="flex-1 flex items-center gap-1.5 min-w-0 mb-0.5">
                            <label
                                class="px-2.5 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-slate-600 dark:text-slate-300 cursor-pointer hover:border-brand-500 transition shrink-0 flex items-center gap-1">
                                <span>📷</span>
                                <span class="text-[11px] truncate max-w-[80px] sm:max-w-none">
                                    {{ $image_upload ? 'Terpilih' : 'Pilih' }}
                                </span>
                                <input type="file" wire:model="image_upload" accept="image/*" class="hidden">
                            </label>
                            <input type="text" wire:model="message" placeholder="Caption (opsional)..."
                                class="flex-1 min-w-0 px-3 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-brand-500 placeholder-slate-400 dark:placeholder-slate-600">
                        </div>
                    @elseif($message_type === 'call')
                        <div class="flex-1 grid grid-cols-2 gap-1.5 min-w-0 mb-0.5">
                            <select wire:model="call_type"
                                class="px-2 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-brand-500 truncate">
                                <option value="incoming">📲 Masuk</option>
                                <option value="outgoing">📞 Keluar</option>
                                <option value="missed">📵 Tak Terjawab</option>
                            </select>
                            <input type="text" wire:model="call_duration" placeholder="Durasi (02:45)"
                                class="px-2.5 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-brand-500 placeholder-slate-400 dark:placeholder-slate-600">
                        </div>
                    @elseif($message_type === 'center_text')
                        <textarea wire:model="message" x-init="resize($el)" @input="resize($el)" rows="1"
                            placeholder="Tulis narasi / keterangan waktu (cth: 'Keesokan Harinya')..."
                            class="flex-1 px-3.5 py-2.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl text-xs text-brand-600 dark:text-brand-300 italic focus:outline-none focus:border-brand-500 placeholder-slate-400 dark:placeholder-slate-600 resize-none max-h-32 overflow-y-auto leading-relaxed"></textarea>
                    @endif

                    <button type="submit"
                        class="px-4 py-2.5 bg-brand-500 hover:bg-brand-600 active:scale-95 text-white dark:text-slate-950 font-bold text-xs rounded-xl shrink-0 transition flex items-center gap-1 shadow-md shadow-brand-500/10 mb-0.5">
                        <span><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                stroke-width="1.5" stroke="currentColor" class="size-4">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                            </svg>
                        </span>
                    </button>

                </form>
                @error('message')
                    <span class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block pt-0.5">⚠️
                        {{ $message }}</span>
                @enderror
                @error('image_upload')
                    <span class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block pt-0.5">⚠️
                        {{ $message }}</span>
                @enderror
                @error('call_type')
                    <span class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block pt-0.5">⚠️
                        {{ $message }}</span>
                @enderror
                @error('call_duration')
                    <span class="text-[10px] text-rose-500 dark:text-rose-400 font-bold block pt-0.5">⚠️
                        {{ $message }}</span>
                @enderror
            </div>

            <!-- 4. POPUP ACTION SHEET PILIHAN TIPE PESAN -->
            <div x-show="showTypePicker" x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-900/50 dark:bg-slate-950/80 backdrop-blur-sm p-4"
                style="display: none;">

                <div class="fixed inset-0" @click="showTypePicker = false"></div>

                <div x-show="showTypePicker" x-transition:enter="transition ease-out duration-300 transform"
                    x-transition:enter-start="translate-y-full sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="translate-y-0 sm:scale-100"
                    x-transition:leave="transition ease-in duration-200 transform"
                    x-transition:leave-start="translate-y-0 sm:scale-100"
                    x-transition:leave-end="translate-y-full sm:translate-y-0 sm:scale-95"
                    class="relative w-full max-w-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-2xl z-10 space-y-4">

                    <div
                        class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-slate-800">
                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-300">Pilih Tipe Pesan
                        </h3>
                        <button type="button" @click="showTypePicker = false"
                            class="text-slate-400 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 text-base font-bold">
                            &times;
                        </button>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" wire:click="$set('message_type', 'text')"
                            @click="showTypePicker = false"
                            class="flex flex-col items-center gap-2 p-3 rounded-xl border transition text-center {{ $message_type === 'text' ? 'bg-slate-100 dark:bg-slate-800 border-brand-500 text-brand-600 dark:text-brand-400' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 hover:border-slate-300 dark:hover:border-slate-700' }}">
                            <span class="text-xl"><svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 20.25c4.97 0 9-3.694 9-8.25s-4.03-8.25-9-8.25S3 7.444 3 12c0 2.104.859 4.023 2.273 5.48.432.447.74 1.04.586 1.641a4.483 4.483 0 0 1-.923 1.785A5.969 5.969 0 0 0 6 21c1.282 0 2.47-.402 3.445-1.087.81.22 1.668.337 2.555.337Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-bold">Teks</span>
                        </button>

                        <button type="button" wire:click="$set('message_type', 'image')"
                            @click="showTypePicker = false"
                            class="flex flex-col items-center gap-2 p-3 rounded-xl border transition text-center {{ $message_type === 'image' ? 'bg-slate-100 dark:bg-slate-800 border-brand-500 text-brand-600 dark:text-brand-400' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 hover:border-slate-300 dark:hover:border-slate-700' }}">
                            <span class="text-xl"><svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-bold">Gambar</span>
                        </button>

                        <button type="button" wire:click="$set('message_type', 'call')"
                            @click="showTypePicker = false"
                            class="flex flex-col items-center gap-2 p-3 rounded-xl border transition text-center {{ $message_type === 'call' ? 'bg-slate-100 dark:bg-slate-800 border-brand-500 text-brand-600 dark:text-brand-400' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 hover:border-slate-300 dark:hover:border-slate-700' }}">
                            <span class="text-xl"><svg xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" />
                                </svg>
                            </span>
                            <span class="text-[11px] font-bold">Panggilan</span>
                        </button>

                        <button type="button" wire:click="$set('message_type', 'center_text')"
                            @click="showTypePicker = false"
                            class="flex flex-col items-center gap-2 p-3 rounded-xl border transition text-center {{ $message_type === 'center_text' ? 'bg-slate-100 dark:bg-slate-800 border-brand-500 text-brand-600 dark:text-brand-400' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 hover:border-slate-300 dark:hover:border-slate-700' }}">
                            <span class="text-xl">📢</span>
                            <span class="text-[11px] font-bold">Teks Tengah</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- MODAL LIVE MANAGEMENT KARAKTER -->
    @if ($isCharacterModalOpen)
        <div data-no-autosave
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 dark:bg-slate-950/80 backdrop-blur-sm p-4">
            <div
                class="w-full max-w-xs bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-2xl space-y-4">

                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-2.5">
                    <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                        <span><i class="fas fa-user"></i></span>
                        {{ $editingCharacterId ? 'Edit Tokoh Karakter' : 'Tambah Tokoh Baru' }}
                    </h3>
                    <button type="button" wire:click="closeCharacterModal"
                        class="text-slate-400 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 text-xs">✕</button>
                </div>

                <form wire:submit.prevent="saveQuickCharacter" class="space-y-3.5">
                    <div class="flex items-center gap-3">
                        <label
                            class="w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center cursor-pointer overflow-hidden shrink-0 hover:border-brand-500 transition relative group">
                            @if ($char_avatar_upload)
                                <img src="{{ $char_avatar_upload->temporaryUrl() }}"
                                    class="w-full h-full object-cover">
                            @elseif ($char_existing_avatar)
                                <img src="{{ Storage::url($char_existing_avatar) }}"
                                    class="w-full h-full object-cover">
                            @else
                                <span class="text-lg text-slate-400 dark:text-slate-500"><i
                                        class="fas fa-camera"></i></span>
                            @endif
                            <input type="file" wire:model="char_avatar_upload" accept="image/*" class="hidden">

                        </label>

                        <div class="flex-1 min-w-0">
                            <label
                                class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-0.5">Nama
                                Tokoh</label>
                            <input type="text" wire:model="char_name" placeholder="Contoh: Alex"
                                class="w-full px-3 py-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-brand-500">
                            @error('char_name')
                                <span
                                    class="text-[9px] text-rose-500 dark:text-rose-400 block font-bold mt-0.5">{{ $message }}</span>
                            @enderror
                        </div>

                    </div>
                    @error('char_avatar_upload')
                        <span
                            class="text-[9px] text-rose-500 dark:text-rose-400 block font-bold mt-0.5">{{ $message }}</span>
                    @enderror

                    <div>
                        <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Posisi
                            Chat Default</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                class="flex items-center gap-1.5 p-2 border rounded-xl cursor-pointer transition {{ $char_position === 'left' ? 'border-brand-500 bg-brand-50 dark:bg-brand-500/10' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600' }}">
                                <input type="radio" wire:model="char_position" value="left"
                                    class="text-brand-500 focus:ring-0">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-200"><i
                                        class="fa-solid fa-caret-left"></i> Kiri</span>
                            </label>
                            <label
                                class="flex items-center gap-1.5 p-2 border rounded-xl cursor-pointer transition {{ $char_position === 'right' ? 'border-brand-500 bg-brand-50 dark:bg-brand-500/10' : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600' }}">
                                <input type="radio" wire:model="char_position" value="right"
                                    class="text-brand-500 focus:ring-0">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-200">Kanan <i
                                        class="fa-solid fa-caret-right"></i></span>
                            </label>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-800">
                        <button type="button" wire:click="closeCharacterModal"
                            class="px-3.5 py-1.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold text-xs rounded-xl">
                            Batal
                        </button>
                        <button type="submit" wire:loading.attr="disabled"
                            class="px-3.5 py-1.5 bg-brand-500 hover:bg-brand-600 text-white dark:text-slate-950 font-bold text-xs rounded-xl shadow-md shadow-brand-500/10 transition">
                            <span wire:loading.remove wire:target="saveQuickCharacter">Simpan Tokoh</span>
                            <span wire:loading wire:target="saveQuickCharacter">...</span>
                        </button>
                    </div>
                </form>

            </div>
        </div>
    @endif

</div>

<style>
    /* Hilangkan Scrollbar secara Total pada Container Editor/Chat & Quill */
    .no-scrollbar,
    #chapter-editor-root .ql-editor {
        -ms-overflow-style: none;
        /* IE and Edge */
        scrollbar-width: none;
        /* Firefox */
    }

    .no-scrollbar::-webkit-scrollbar,
    #chapter-editor-root .ql-editor::-webkit-scrollbar {
        display: none;
        /* Chrome, Safari, Opera */
    }

    html,
    body {
        overscroll-behavior-y: none !important;
        overscroll-behavior-x: none !important;
        position: fixed;
        overflow: hidden;
        width: 100%;
        height: 100%;
    }

    #chapter-editor-root {
        overscroll-behavior: none !important;
        touch-action: pan-x pan-y;
    }

    /* FIX QUILL: Kunci tinggi Quill Editor agar TIDAK DINAMIS, berikan scrollbar internal */
    #chapter-editor-root .ql-container.ql-snow {
        height: var(--ql-h, 60vh) !important;
        max-height: var(--ql-h, 60vh) !important;
        overflow: hidden;
    }

    #chapter-editor-root .ql-editor {
        height: 100% !important;
        min-height: 100% !important;
        overflow-y: auto !important;
        overscroll-behavior-y: contain !important;
    }

    .ql-image-resize-module {
        border: 1px dashed #38bdf8 !important;
    }

    .ql-image-resize-module div {
        background-color: #38bdf8 !important;
        border: 1px solid #0f172a !important;
        border-radius: 4px;
        width: 10px !important;
        height: 10px !important;
    }

    .ql-image-resize-module .ql-image-size-display {
        background-color: #020617 !important;
        color: #f1f5f9 !important;
        border: 1px solid #1e293b !important;
        border-radius: 6px;
        font-size: 11px;
        padding: 2px 6px;
    }

    .ql-toolbar.ql-snow {
        background-color: #f8fafc;
        border-color: #cbd5e1 !important;
        border-top-left-radius: 0.75rem;
        border-top-right-radius: 0.75rem;
        transition: background-color 0.2s, border-color 0.2s;
    }

    .dark .ql-toolbar.ql-snow {
        background-color: #020617;
        border-color: #1e293b !important;
    }

    .ql-container.ql-snow {
        background-color: #ffffff;
        border-color: #cbd5e1 !important;
        border-bottom-left-radius: 0.75rem;
        border-bottom-right-radius: 0.75rem;
        font-family: inherit;
        font-size: 0.875rem;
        transition: background-color 0.2s, border-color 0.2s;
    }

    .dark .ql-container.ql-snow {
        background-color: #0f172a;
        border-color: #1e293b !important;
    }

    .ql-editor {
        color: #1e293b;
    }

    .dark .ql-editor {
        color: #f1f5f9;
    }

    .ql-editor.ql-blank::before {
        color: #94a3b8 !important;
        font-style: normal;
    }

    .dark .ql-editor.ql-blank::before {
        color: #475569 !important;
    }

    .ql-snow .ql-stroke {
        stroke: #475569 !important;
    }

    .dark .ql-snow .ql-stroke {
        stroke: #94a3b8 !important;
    }

    .ql-snow .ql-fill {
        fill: #475569 !important;
    }

    .dark .ql-snow .ql-fill {
        fill: #94a3b8 !important;
    }

    .ql-snow .ql-picker {
        color: #475569 !important;
    }

    .dark .ql-snow .ql-picker {
        color: #94a3b8 !important;
    }

    .ql-snow.ql-toolbar button:hover .ql-stroke,
    .ql-snow.ql-toolbar button.ql-active .ql-stroke,
    .ql-snow.ql-toolbar .ql-picker-label:hover .ql-stroke,
    .ql-snow.ql-toolbar .ql-picker-label.ql-active .ql-stroke,
    .ql-snow.ql-toolbar .ql-picker-item:hover .ql-stroke,
    .ql-snow.ql-toolbar .ql-picker-item.ql-selected .ql-stroke {
        stroke: #2ba8a6 !important;
    }

    .dark .ql-snow.ql-toolbar button:hover .ql-stroke,
    .dark .ql-snow.ql-toolbar button.ql-active .ql-stroke,
    .dark .ql-snow.ql-toolbar .ql-picker-label:hover .ql-stroke,
    .dark .ql-snow.ql-toolbar .ql-picker-label.ql-active .ql-stroke,
    .dark .ql-snow.ql-toolbar .ql-picker-item:hover .ql-stroke,
    .dark .ql-snow.ql-toolbar .ql-picker-item.ql-selected .ql-stroke {
        stroke: #38CAC8 !important;
    }

    .ql-snow.ql-toolbar button:hover .ql-fill,
    .ql-snow.ql-toolbar button.ql-active .ql-fill {
        fill: #2ba8a6 !important;
    }

    .dark .ql-snow.ql-toolbar button:hover .ql-fill,
    .dark .ql-snow.ql-toolbar button.ql-active .ql-fill {
        fill: #38CAC8 !important;
    }

    .ql-snow.ql-toolbar .ql-picker-label:hover,
    .ql-snow.ql-toolbar .ql-picker-label.ql-active,
    .ql-snow.ql-toolbar .ql-picker-item:hover,
    .ql-snow.ql-toolbar .ql-picker-item.ql-selected {
        color: #2ba8a6 !important;
    }

    .dark .ql-snow.ql-toolbar .ql-picker-label:hover,
    .dark .ql-snow.ql-toolbar .ql-picker-label.ql-active,
    .dark .ql-snow.ql-toolbar .ql-picker-item:hover,
    .dark .ql-snow.ql-toolbar .ql-picker-item.ql-selected {
        color: #38CAC8 !important;
    }

    .ql-snow .ql-picker-options {
        background-color: #ffffff !important;
        border-color: #cbd5e1 !important;
        color: #1e293b !important;
        border-radius: 0.5rem;
    }

    .dark .ql-snow .ql-picker-options {
        background-color: #0f172a !important;
        border-color: #1e293b !important;
        color: #e2e8f0 !important;
    }

    .ql-snow .ql-tooltip {
        background-color: #ffffff !important;
        border-color: #cbd5e1 !important;
        color: #1e293b !important;
        border-radius: 0.75rem;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
    }

    .dark .ql-snow .ql-tooltip {
        background-color: #0f172a !important;
        border-color: #1e293b !important;
        color: #f1f5f9 !important;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.5) !important;
    }

    .ql-snow .ql-tooltip input[type=text] {
        background-color: #f8fafc !important;
        border-color: #cbd5e1 !important;
        color: #1e293b !important;
        border-radius: 0.5rem;
    }

    .dark .ql-snow .ql-tooltip input[type=text] {
        background-color: #020617 !important;
        border-color: #334155 !important;
        color: #f1f5f9 !important;
    }

    .ql-snow .ql-tooltip a {
        color: #2ba8a6 !important;
    }

    .dark .ql-snow .ql-tooltip a {
        color: #38CAC8 !important;
    }

    .ql-editor blockquote {
        border-left: 4px solid #cbd5e1 !important;
        color: #475569;
    }

    .dark .ql-editor blockquote {
        border-left: 4px solid #334155 !important;
        color: #94a3b8;
    }

    .ql-editor pre.ql-syntax {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        border-radius: 0.5rem;
    }

    .dark .ql-editor pre.ql-syntax {
        background-color: #020617 !important;
        color: #e2e8f0 !important;
    }
</style>

<script>
    document.addEventListener('livewire:initialized', () => {
        Livewire.on('show-toast', (data) => {
            const isDark = document.documentElement.classList.contains('dark');
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                background: isDark ? '#0f172a' : '#ffffff',
                color: isDark ? '#f8fafc' : '#0f172a',
                customClass: {
                    popup: isDark ?
                        'border border-slate-800 rounded-xl shadow-2xl' :
                        'border border-slate-200 rounded-xl shadow-xl'
                }
            });

            Toast.fire({
                icon: data.type || 'error',
                title: data.message
            });
        });
    });
</script>
