<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preview Bab: {{ $chapter->title }}</title>
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
        integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />

    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia(
                '(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
</head>

<body
    class="bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 min-h-screen py-10 px-4 antialiased font-sans transition-colors duration-200">

    <div class="max-w-3xl mx-auto space-y-6">
        <!-- Header Info -->
        <div
            class="p-6 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs transition-colors">
            <div>
                <span class="text-xs font-bold text-brand-600 dark:text-brand-400 uppercase tracking-wider block mb-1">
                    {{ $chapter->story->title ?? 'Cerita' }}
                </span>
                <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">
                    Bab {{ $chapter->order_number }}: {{ $chapter->title }}
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Total Kata: <strong
                        class="text-slate-800 dark:text-slate-200">{{ number_format($chapter->word_count) }}
                        {{ $chapter->type === 'chat' ? 'bubble' : 'kata' }}</strong>
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <button onclick="toggleTheme()" type="button" aria-label="Toggle Dark Mode"
                    title="Ganti Mode Terang/Gelap"
                    class="p-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/70 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                    <i class="fa-solid fa-moon hidden dark:block text-brand-300 text-sm"></i>
                    <i class="fa-solid fa-sun block dark:hidden text-brand-500 text-sm"></i>
                </button>

                <button type="button" onclick="window.close()"
                    class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 font-bold text-xs rounded-xl transition">
                    ✕ Tutup Tab
                </button>
            </div>
        </div>

        <!-- Isi Konten Bab -->
        <div
            class="p-6 sm:p-8 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl text-slate-800 dark:text-slate-200 text-sm leading-relaxed whitespace-pre-line shadow-xs dark:shadow-xl transition-colors">
            @if (in_array($chapter->type, ['regular', 'puisi']))
                @php
                    $regularContent = $chapter->parseJsonData();
                @endphp
                <div class="prose prose-slate dark:prose-invert max-w-none">
                    {!! $regularContent['content'] !!}
                </div>
            @else
                <div class="flex-1 p-2 sm:p-5 overflow-y-auto flex flex-col gap-3.5 custom-scrollbar">
                    @php
                        $content = $chapter->parseJsonData();
                        $chatRows = $content['bubbles'];
                        $story = $chapter->story;
                    @endphp

                    @forelse ($chatRows as $index => $row)
                        @php
                            $char = !empty($row['character_id'])
                                ? $story->characters->firstWhere('id', $row['character_id'])
                                : null;
                            $charName = $char ? $char->name : 'Unknown';
                            $avatar =
                                $char && $char->avatar_path
                                    ? asset('storage/' . $char->avatar_path)
                                    : 'https://ui-avatars.com/api/?name=' . urlencode($charName) . '&background=random';
                            $isRight = ($char['default_position'] ?? 'right') === 'right';
                            $type = $row['message_type'] ?? 'text';
                        @endphp

                        <div
                            class="group relative w-full flex items-center {{ $isRight ? 'justify-end' : 'justify-start' }}">

                            @if ($type === 'center_text')
                                <div
                                    class="my-3 px-4 py-2 bg-slate-100 dark:bg-slate-800/90 backdrop-blur-xs rounded-2xl text-center max-w-[90%] mx-auto shadow-2xs border border-slate-200/80 dark:border-slate-700/60">
                                    <p
                                        class="text-xs font-semibold italic text-slate-600 dark:text-slate-300 leading-relaxed">
                                        {{ $row['message'] ?? ($row['center_text'] ?? '') }}
                                    </p>
                                </div>
                            @elseif($type === 'call')
                                @php
                                    $isMissed = $row['call_type'] === 'missed';
                                    $isOutgoing = $row['call_type'] === 'outgoing';
                                    $isIncoming = $row['call_type'] === 'incoming';
                                @endphp

                                <div class="flex items-center justify-center my-2 w-full">
                                    <div
                                        class="flex items-center gap-2.5 px-4 py-2.5 rounded-2xl border text-xs font-bold shadow-2xs {{ $isMissed ? 'bg-brand-50 dark:bg-brand-950/50 border-brand-200 dark:border-brand-800/60 text-brand-700 dark:text-brand-300' : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-800 dark:text-white' }}">

                                        {{-- Icon Panggilan --}}
                                        @if ($isMissed)
                                            <svg class="w-4 h-4 text-brand-500 shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M16 8l-8 8m0-8l8 8M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                            </svg>
                                        @elseif($isOutgoing)
                                            <svg class="w-4 h-4 text-brand-500 dark:text-brand-400 shrink-0"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                            </svg>
                                        @else
                                            <svg class="w-4 h-4 text-emerald-500 dark:text-emerald-400 shrink-0"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                            </svg>
                                        @endif

                                        {{-- Teks & Durasi Telepon --}}
                                        <div class="flex items-center gap-1.5">
                                            <span>
                                                @if ($isMissed)
                                                    Panggilan Tak Terjawab
                                                @elseif($isOutgoing)
                                                    Panggilan Keluar
                                                @else
                                                    Panggilan Masuk
                                                @endif
                                            </span>

                                            @if (!empty($row['duration']))
                                                <span
                                                    class="opacity-60 text-[11px] font-medium">({{ $row['duration'] }})</span>
                                            @endif
                                        </div>

                                    </div>
                                </div>
                            @elseif($type === 'image')
                                <div
                                    class="flex items-end gap-2.5 my-1 {{ $isRight ? 'flex-row-reverse' : 'flex-row' }}">
                                    {{-- Avatar --}}
                                    <img src="{{ $avatar }}"
                                        class="w-6 h-6 rounded-full object-cover border border-slate-200 dark:border-slate-700 shrink-0">

                                    {{-- Gelembung Pesan --}}
                                    <div
                                        class="max-w-[80%] flex flex-col {{ $isRight ? 'items-end' : 'items-start' }}">
                                        <span
                                            class="text-[10px] font-black text-slate-500 dark:text-slate-400 px-0.5 mb-0.5">{{ $charName }}</span>
                                        @if (!$isRight && !empty($row['character_name']))
                                            <span class="text-[10px] font-extrabold text-slate-400 mb-1 ml-1">
                                                {{ $row['character_name'] }}
                                            </span>
                                        @endif

                                        <div
                                            class="p-1.5 rounded-2xl text-xs font-medium leading-relaxed shadow-2xs break-words {{ $isRight ? 'bg-brand-500 text-slate-950 rounded-br-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-bl-xs border border-slate-200/80 dark:border-slate-700' }}">
                                            @php
                                                $rawImg = $row['image_url'] ?? ($row['existing_image_url'] ?? '');
                                                if (!empty($rawImg)) {
                                                    $imgSrc = \Illuminate\Support\Str::startsWith($rawImg, [
                                                        'http://',
                                                        'https://',
                                                    ])
                                                        ? $rawImg
                                                        : (\Illuminate\Support\Str::startsWith($rawImg, 'storage/')
                                                            ? asset($rawImg)
                                                            : asset('storage/' . $rawImg));
                                                } else {
                                                    $imgSrc = null;
                                                }
                                            @endphp
                                            @if ($imgSrc)
                                                <img src="{{ $imgSrc }}" alt="Chat Image"
                                                    class="rounded-xl w-full max-w-[240px] sm:max-w-xs max-h-[320px] object-cover cursor-pointer hover:opacity-95 transition"
                                                    onclick="window.open(this.src, '_blank')">
                                            @endif
                                            @if (!empty($row['message']) || !empty($row['caption']))
                                                <p
                                                    class="text-xs font-semibold px-2 py-1 mt-1 {{ $isRight ? 'text-slate-950' : 'text-slate-800 dark:text-slate-100' }}">
                                                    {{ $row['message'] ?? $row['caption'] }}</p>
                                            @endif
                                        </div>
                                    </div>

                                </div>
                            @else
                                <div
                                    class="flex items-end gap-2.5 my-1 {{ $isRight ? 'flex-row-reverse' : 'flex-row' }}">
                                    {{-- Avatar --}}
                                    <img src="{{ $avatar }}"
                                        class="w-6 h-6 rounded-full object-cover border border-slate-200 dark:border-slate-700 shrink-0">

                                    {{-- Gelembung Pesan --}}
                                    <div
                                        class="max-w-[80%] flex flex-col {{ $isRight ? 'items-end' : 'items-start' }}">
                                        <span
                                            class="text-[10px] font-black text-slate-500 dark:text-slate-400 px-0.5 mb-0.5">{{ $charName }}</span>
                                        @if (!$isRight && !empty($row['character_name']))
                                            <span class="text-[10px] font-extrabold text-slate-400 mb-1 ml-1">
                                                {{ $row['character_name'] }}
                                            </span>
                                        @endif

                                        <div
                                            class="p-3.5 px-4 rounded-2xl text-xs font-medium leading-relaxed shadow-2xs break-words {{ $isRight ? 'bg-brand-500 text-slate-950 rounded-br-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-100 rounded-bl-xs border border-slate-200/80 dark:border-slate-700' }}">
                                            <p class="whitespace-pre-line">{{ $row['message'] ?? '' }}</p>
                                        </div>
                                    </div>

                                </div>
                            @endif

                        </div>
                    @empty
                        <div
                            class="text-center text-slate-400 dark:text-slate-600 font-bold py-32 flex flex-col items-center justify-center gap-2">
                            <div class="text-xl">💬</div>
                            <p>Skrip kosong. Tidak ada pesan pada bab ini.</p>
                        </div>
                    @endforelse
                </div>
            @endif
        </div>
    </div>

    <script>
        function getTheme() {
            return localStorage.theme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        }

        function syncThemeState() {
            const currentTheme = getTheme();
            if (currentTheme === 'dark') {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        }

        function setTheme(mode) {
            if (mode === 'dark') {
                document.documentElement.classList.add('dark');
                localStorage.theme = 'dark';
            } else if (mode === 'light') {
                document.documentElement.classList.remove('dark');
                localStorage.theme = 'light';
            } else {
                localStorage.removeItem('theme');
                syncThemeState();
                return;
            }
            window.dispatchEvent(new CustomEvent('theme-changed', {
                detail: {
                    theme: mode
                }
            }));
        }

        function toggleTheme() {
            const isDark = document.documentElement.classList.contains('dark');
            const next = isDark ? 'light' : 'dark';
            setTheme(next);
            return next;
        }
    </script>

</body>

</html>
