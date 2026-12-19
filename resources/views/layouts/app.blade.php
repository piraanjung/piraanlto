<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'สรุปยอดรวม') — ระบบอ่านโพยหวย AI</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Noto Sans Thai"', 'system-ui', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace'],
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Noto Sans Thai', system-ui, sans-serif; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        [x-cloak] { display: none !important; }
    </style>
    @stack('styles')
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen antialiased flex flex-col">
    <!-- Top Navigation -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 gap-4">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 shrink-0 group">
                    <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center shadow-sm group-hover:bg-emerald-700 transition">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <div class="leading-tight">
                        <div class="font-bold text-slate-900 text-sm sm:text-base">ระบบอ่านโพยหวย AI</div>
                        <div class="text-[11px] text-slate-500 hidden sm:block">Gemini OCR • แตกกลับ / 6 ประตู / 3 ประตู</div>
                    </div>
                </a>

                <nav class="flex items-center gap-1 sm:gap-2">
                    <a href="{{ route('dashboard') }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        สรุปยอดรวม
                    </a>
                    <a href="{{ route('risk.index') }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('risk.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        กักยอด / ตัดส่ง
                    </a>
                    <a href="{{ route('queue.index') }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium transition flex items-center gap-1.5 {{ request()->routeIs('queue.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <span>คิวรูป Before</span>
                        @php
                            $navPending = isset($pendingCount)
                                ? $pendingCount
                                : count(app(\App\Services\LotterySlipProcessor::class)->listPendingFiles());
                        @endphp
                        @if($navPending > 0)
                            <span class="inline-flex items-center justify-center px-1.5 py-0.5 text-[11px] font-bold rounded-full bg-amber-500 text-white tabular-nums">{{ $navPending }}</span>
                        @endif
                    </a>
                    <a href="{{ route('documents.index') }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('documents.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        รายการโพย
                    </a>
                    <a href="{{ route('senders.index') }}"
                       class="px-3 py-2 rounded-lg text-sm font-medium transition {{ request()->routeIs('senders.*') ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        ลูกค้า / ลายมือ
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Flash Messages -->
    <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 mt-4 space-y-2 empty:hidden">
        @if(session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900">&times;</button>
            </div>
        @endif
        @if(session('warning'))
            <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800 flex items-center justify-between gap-3">
                <span>{{ session('warning') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="text-amber-600 hover:text-amber-900">&times;</button>
            </div>
        @endif
        @if(session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800 flex items-center justify-between gap-3">
                <span>{{ session('error') }}</span>
                <button type="button" onclick="this.parentElement.remove()" class="text-rose-600 hover:text-rose-900">&times;</button>
            </div>
        @endif
        @if($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <!-- Main Content -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="border-t border-slate-200 bg-white mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
            <div>Pipeline: <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">Before</code> → <code class="font-mono bg-amber-50 text-amber-800 px-1.5 py-0.5 rounded">Middle</code> → <code class="font-mono bg-emerald-50 text-emerald-800 px-1.5 py-0.5 rounded">Complete</code> / <code class="font-mono bg-rose-50 text-rose-800 px-1.5 py-0.5 rounded">Failed</code></div>
            <div>LINE Webhook: <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">POST /webhooks/line</code></div>
        </div>
    </footer>

    <!-- Toast Container -->
    <div id="toast-container" class="fixed bottom-5 right-5 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <script>
        window.LOTTO = {
            csrfToken: document.querySelector('meta[name="csrf-token"]').content,
            toast(message, type = 'success') {
                const container = document.getElementById('toast-container');
                const colors = {
                    success: 'bg-emerald-600 text-white',
                    error: 'bg-rose-600 text-white',
                    info: 'bg-slate-800 text-white',
                    warning: 'bg-amber-600 text-white',
                };
                const el = document.createElement('div');
                el.className = `pointer-events-auto px-4 py-2.5 rounded-xl shadow-lg text-sm font-medium transition-all duration-200 opacity-0 translate-y-2 ${colors[type] || colors.info}`;
                el.textContent = message;
                container.appendChild(el);
                requestAnimationFrame(() => {
                    el.classList.remove('opacity-0', 'translate-y-2');
                });
                setTimeout(() => {
                    el.classList.add('opacity-0', 'translate-y-2');
                    setTimeout(() => el.remove(), 200);
                }, 3200);
            },
            formatNumber(n) {
                return Number(n || 0).toLocaleString('th-TH');
            },
            escapeHtml(str) {
                const div = document.createElement('div');
                div.textContent = String(str ?? '');
                return div.innerHTML;
            }
        };
    </script>
    @stack('scripts')
</body>
</html>
