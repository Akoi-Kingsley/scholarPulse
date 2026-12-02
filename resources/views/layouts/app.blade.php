<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0D9488">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="ScholarPulse">
        <link rel="manifest" href="/manifest.json">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="alternate icon" type="image/svg+xml" href="/images/icons/favicon.svg">
        <link rel="apple-touch-icon" href="/images/icons/icon-192.png">

        <title>{{ isset($title) ? "{$title} — ScholarPulse" : 'ScholarPulse' }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900 overflow-x-hidden">
        @php
            $user = auth()->user();
            $activeStreakDays = $user ? $user->active_streak_days : 0;
            $recentNotifications = $user
                ? $user->userNotifications()->take(8)->get()->map(fn ($n) => [
                    'id' => $n->id,
                    'type' => $n->type,
                    'title' => $n->title,
                    'message' => $n->message,
                    'action_url' => $n->action_url,
                    'read_url' => route('notifications.read', $n),
                    'is_unread' => $n->isUnread(),
                    'time_ago' => $n->created_at?->diffForHumans() ?? 'Now',
                ])->values()->all()
                : [];
            $unreadNotificationsCount = $user ? $user->userNotifications()->unread()->count() : 0;
            $isDemoUser = $user && $user->email === \App\Http\Controllers\Auth\DemoAuthController::DEMO_EMAIL;

            $navItems = [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => request()->routeIs('dashboard'), 'icon' => 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25'],
                ['label' => 'Grades', 'route' => 'academics.index', 'active' => request()->routeIs('academics.*'), 'icon' => 'M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5'],
                ['label' => 'Study Plan', 'route' => 'study-plans.index', 'active' => request()->routeIs('study-plans.*'), 'icon' => 'M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0 1 18 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3 1.5 1.5 3-3.75'],
                ['label' => 'Timetable', 'route' => 'timetable.index', 'active' => request()->routeIs('timetable.*'), 'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5'],
                ['label' => 'Resources', 'route' => 'resources.index', 'active' => request()->routeIs('resources.*'), 'icon' => 'M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25'],
                ['label' => 'Hub', 'route' => 'hub.index', 'active' => request()->routeIs('hub.*'), 'icon' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z'],
                ['label' => 'AI Tutor', 'route' => 'ai-tutor.index', 'active' => request()->routeIs('ai-tutor.*'), 'icon' => 'M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z'],
                ['label' => 'Settings', 'route' => 'profile.edit', 'active' => request()->routeIs('profile.*'), 'icon' => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z'],
            ];

            $mobileNavItems = array_slice($navItems, 0, 5);
            $mobileNavItems[0]['label'] = 'Home';
            $mobileNavItems[3] = $navItems[4]; // Resources
            $mobileNavItems[4] = $navItems[5]; // Hub
        @endphp

        <div
            x-data="{
                sidebarOpen: false,
                isOffline: !navigator.onLine,
                installPromptEvent: null,
                canInstallApp: false,
                async triggerInstallApp() {
                    if (!this.installPromptEvent) return;
                    this.installPromptEvent.prompt();
                    await this.installPromptEvent.userChoice;
                    this.installPromptEvent = null;
                    this.canInstallApp = false;
                }
            }"
            @online.window="isOffline = false"
            @offline.window="isOffline = true"
            @beforeinstallprompt.window.prevent="installPromptEvent = $event; canInstallApp = true"
            @appinstalled.window="canInstallApp = false; installPromptEvent = null"
            class="min-h-screen flex bg-slate-50 overflow-x-hidden"
        >
            <!-- Mobile Sidebar Backdrop -->
            <div
                x-show="sidebarOpen"
                x-cloak
                x-transition.opacity
                @click="sidebarOpen = false"
                class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"
            ></div>

            <!-- Minimal Sidebar -->
            <aside
                :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
                class="fixed inset-y-0 left-0 z-50 flex w-64 max-w-[82vw] flex-col bg-[#1B365D] text-white transition-transform duration-200 ease-out lg:static lg:w-60 lg:max-w-none lg:translate-x-0"
            >
                <div class="flex h-14 items-center justify-between px-5 border-b border-white/10">
                    <a href="{{ route('dashboard') }}" class="flex items-center">
                        <x-app-logo :dark="true" />
                    </a>
                    <button @click="sidebarOpen = false" class="rounded-lg p-1 text-white/70 hover:text-white lg:hidden" aria-label="Close">
                        &times;
                    </button>
                </div>

                <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                    @foreach($navItems as $item)
                        <a
                            href="{{ route($item['route']) }}"
                            class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition {{ $item['active'] ? 'bg-[#0D9488] text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}"
                        >
                            <svg class="h-5 w-5 shrink-0 {{ $item['active'] ? 'text-white' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span class="truncate">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>

                @if($isDemoUser)
                    <div class="mx-3 mb-3 rounded-xl bg-white/10 p-3 text-xs">
                        <p class="font-semibold text-teal-200">Demo Mode</p>
                        <a href="{{ route('register') }}" class="mt-2 block w-full rounded-lg bg-white py-1.5 text-center font-bold text-[#1B365D] hover:bg-teal-50 transition">
                            Create Account
                        </a>
                    </div>
                @endif

                <div class="border-t border-white/10 p-3 space-y-2">
                    @if($user)
                        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 hover:bg-white/10 transition">
                            <x-user-avatar :user="$user" size="sm" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-bold text-white">{{ $user->name }}</p>
                                <p class="truncate text-[10px] text-slate-300">Level {{ $user->current_level ?? 100 }}</p>
                            </div>
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-slate-300 hover:bg-white/10 hover:text-white transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                            </svg>
                            Log Out
                        </button>
                    </form>
                </div>
            </aside>

            <!-- Main Column -->
            <div class="flex min-w-0 flex-1 flex-col overflow-x-hidden">
                <!-- Minimal Top Bar: Title + Global Search + User Avatar Dropdown -->
                <header
                    x-data="{
                        query: '',
                        searchOpen: false,
                        mobileSearchOpen: false,
                        loading: false,
                        results: { total_count: 0, courses: [], study_plans: [], resources: [], hub: [] },
                        async runSearch() {
                            const q = this.query.trim();
                            if (!q) {
                                this.searchOpen = false;
                                this.results = { total_count: 0, courses: [], study_plans: [], resources: [], hub: [] };
                                return;
                            }
                            this.searchOpen = true;
                            this.loading = true;
                            try {
                                const res = await fetch(@js(route('search.course')) + '?q=' + encodeURIComponent(q), {
                                    headers: { 'Accept': 'application/json' }
                                });
                                if (res.ok) this.results = await res.json();
                            } finally {
                                this.loading = false;
                            }
                        }
                    }"
                    @keydown.escape.window="searchOpen = false; mobileSearchOpen = false"
                    class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/95 backdrop-blur"
                >
                    <div class="flex min-h-14 items-center justify-between gap-2 px-4 py-2 sm:h-14 sm:gap-3 sm:px-6 sm:py-0 lg:px-8">
                        <!-- Page Title + Mobile Compact Brand Logo -->
                        <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-2.5">
                            <button @click="sidebarOpen = true" class="shrink-0 rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Menu">
                                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                                </svg>
                            </button>
                            <a href="{{ route('dashboard') }}" class="shrink-0 lg:hidden" aria-label="ScholarPulse">
                                <x-app-logo :compact="true" />
                            </a>
                            <div class="min-w-0 flex-1 truncate">
                                @isset($header)
                                    {{ $header }}
                                @else
                                    <h1 class="truncate text-base font-bold text-[#1B365D]">ScholarPulse</h1>
                                @endisset
                            </div>
                        </div>

                        @if($user)
                            <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                                <!-- Mobile Search Toggle Button (prevents 360px header crowding) -->
                                @if($user->onboarding_completed)
                                    <button
                                        type="button"
                                        @click="mobileSearchOpen = !mobileSearchOpen"
                                        aria-label="Toggle course search"
                                        class="rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 sm:hidden"
                                    >
                                        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                        </svg>
                                    </button>

                                    <!-- Desktop / Tablet Global Course Search -->
                                    <div class="relative hidden sm:block sm:w-56 md:w-64" @click.away="searchOpen = false">
                                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 shrink-0 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                        </svg>
                                        <input
                                            type="search"
                                            x-model="query"
                                            @input.debounce.250ms="runSearch()"
                                            @focus="if (query.trim()) searchOpen = true"
                                            placeholder="Search course..."
                                            aria-label="Global course search"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50 py-1.5 pl-8 pr-3 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0D9488] focus:bg-white focus:ring-[#0D9488]"
                                        >

                                        <div
                                            x-show="searchOpen"
                                            x-cloak
                                            x-transition
                                            class="absolute right-0 z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] max-h-96 overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-lg"
                                        >
                                            <template x-if="loading">
                                                <div class="px-4 py-5 text-center text-xs text-slate-400">Searching...</div>
                                            </template>
                                            <template x-if="!loading && results.total_count === 0">
                                                <div class="px-4 py-5 text-center text-xs text-slate-500">No matches</div>
                                            </template>
                                            <template x-if="!loading && results.total_count > 0">
                                                <div class="divide-y divide-slate-100 p-2">
                                                    <template x-for="item in [...results.courses, ...results.study_plans, ...results.resources, ...results.hub]" :key="item.url + '-' + item.id">
                                                        <a :href="item.url" class="flex items-center justify-between gap-2 rounded-xl px-3 py-2 hover:bg-slate-50 transition">
                                                            <div class="min-w-0">
                                                                <p class="truncate text-xs font-semibold text-[#1B365D]" x-text="item.code + ' · ' + item.title"></p>
                                                            </div>
                                                            <span class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600" x-text="item.badge"></span>
                                                        </a>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                @endif

                                <!-- User Avatar Dropdown (holds Streak, Notifications, Install App, Settings) -->
                                <div
                                    x-data="{
                                        menuOpen: false,
                                        streak: {{ $activeStreakDays }},
                                        unreadCount: {{ $unreadNotificationsCount }},
                                        notifications: @js($recentNotifications),
                                        csrf: @js(csrf_token()),
                                        async markAllRead() {
                                            if (this.unreadCount === 0) return;
                                            const res = await fetch(@js(route('notifications.mark-all-read')), {
                                                method: 'POST',
                                                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf }
                                            });
                                            if (res.ok) {
                                                this.unreadCount = 0;
                                                this.notifications = this.notifications.map(n => ({ ...n, is_unread: false }));
                                            }
                                        },
                                        async openNotification(item) {
                                            if (item.is_unread) {
                                                await fetch(item.read_url, {
                                                    method: 'POST',
                                                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf }
                                                }).catch(() => {});
                                                item.is_unread = false;
                                                this.unreadCount = Math.max(0, this.unreadCount - 1);
                                            }
                                            this.menuOpen = false;
                                            if (item.action_url) window.location.href = item.action_url;
                                        }
                                    }"
                                    @study-session-logged.window="if (streak === 0) streak = 1;"
                                    @milestone-completed.window="if (streak === 0) streak = 1;"
                                    @click.away="menuOpen = false"
                                    class="relative"
                                >
                                    <button
                                        type="button"
                                        @click="menuOpen = !menuOpen"
                                        aria-label="Account menu"
                                        class="relative flex items-center rounded-full p-0.5 hover:ring-2 hover:ring-[#0D9488]/30 transition"
                                    >
                                        <x-user-avatar :user="$user" size="sm" />
                                        <span
                                            x-show="unreadCount > 0"
                                            x-cloak
                                            class="absolute -right-0.5 -top-0.5 h-2.5 w-2.5 rounded-full bg-rose-500 ring-2 ring-white"
                                        ></span>
                                    </button>

                                    <div
                                        x-show="menuOpen"
                                        x-cloak
                                        x-transition
                                        class="absolute right-0 z-50 mt-2 w-[min(20rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                    >
                                        <!-- Identity + Streak -->
                                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                                            <div class="min-w-0">
                                                <p class="truncate text-xs font-bold text-[#1B365D]">{{ $user->name }}</p>
                                                <p class="truncate text-[11px] text-slate-400">Level {{ $user->current_level ?? 100 }}</p>
                                            </div>
                                            <span class="shrink-0 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-800" x-text="'🔥 ' + streak + '-Day Streak'">🔥 {{ $activeStreakDays }}-Day Streak</span>
                                        </div>

                                        <!-- Offline / Install App -->
                                        <div x-show="isOffline || canInstallApp" x-cloak class="border-b border-slate-100 px-4 py-2 space-y-1.5">
                                            <p x-show="isOffline" class="text-[11px] font-semibold text-amber-700">Offline Mode</p>
                                            <button
                                                type="button"
                                                x-show="canInstallApp"
                                                @click="triggerInstallApp(); menuOpen = false"
                                                class="w-full rounded-lg bg-teal-50 px-3 py-1.5 text-xs font-bold text-[#0D9488] hover:bg-teal-100 transition"
                                            >
                                                Install App
                                            </button>
                                        </div>

                                        <!-- Notifications inside Avatar Dropdown -->
                                        <div class="border-b border-slate-100">
                                            <div class="flex items-center justify-between px-4 py-2 bg-slate-50/70">
                                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Notifications</span>
                                                <button
                                                    type="button"
                                                    x-show="unreadCount > 0"
                                                    @click="markAllRead()"
                                                    class="text-[11px] font-semibold text-[#0D9488] hover:underline"
                                                >
                                                    Clear
                                                </button>
                                            </div>
                                            <div class="max-h-48 overflow-y-auto divide-y divide-slate-100">
                                                <template x-if="notifications.length === 0">
                                                    <p class="px-4 py-3 text-xs text-slate-400">No notifications</p>
                                                </template>
                                                <template x-for="item in notifications" :key="item.id">
                                                    <button
                                                        type="button"
                                                        @click="openNotification(item)"
                                                        :class="item.is_unread ? 'bg-teal-50/40' : 'bg-white'"
                                                        class="block w-full px-4 py-2.5 text-left hover:bg-slate-50 transition"
                                                    >
                                                        <p class="truncate text-xs font-semibold text-[#1B365D]" x-text="item.title"></p>
                                                        <p class="mt-0.5 text-[10px] text-slate-400" x-text="item.time_ago"></p>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Quick Links -->
                                        <div class="p-2 flex items-center justify-between gap-2 text-xs">
                                            <a href="{{ route('profile.edit') }}" class="flex-1 rounded-lg px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100">Settings</a>
                                            <a href="{{ route('students.show', $user) }}" class="flex-1 rounded-lg px-3 py-1.5 text-right font-semibold text-[#0D9488] hover:bg-teal-50">Profile</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    @if($user && $user->onboarding_completed)
                        <!-- Mobile Expandable Full-Width Search Row -->
                        <div x-show="mobileSearchOpen" x-cloak x-transition class="border-t border-slate-100 px-4 py-2.5 sm:hidden" @click.away="searchOpen = false">
                            <div class="relative">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 shrink-0 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                </svg>
                                <input
                                    type="search"
                                    x-model="query"
                                    @input.debounce.250ms="runSearch()"
                                    @focus="if (query.trim()) searchOpen = true"
                                    placeholder="Search course, plan, or resource..."
                                    aria-label="Mobile course search"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0D9488] focus:bg-white focus:ring-[#0D9488]"
                                >
                                <div
                                    x-show="searchOpen"
                                    x-cloak
                                    class="mt-2 max-h-72 overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-lg"
                                >
                                    <template x-if="loading">
                                        <div class="px-4 py-4 text-center text-xs text-slate-400">Searching...</div>
                                    </template>
                                    <template x-if="!loading && results.total_count === 0">
                                        <div class="px-4 py-4 text-center text-xs text-slate-500">No matches</div>
                                    </template>
                                    <template x-if="!loading && results.total_count > 0">
                                        <div class="divide-y divide-slate-100 p-2">
                                            <template x-for="item in [...results.courses, ...results.study_plans, ...results.resources, ...results.hub]" :key="'m-' + item.url + '-' + item.id">
                                                <a :href="item.url" class="flex items-center justify-between gap-2 rounded-xl px-3 py-2 hover:bg-slate-50 transition">
                                                    <div class="min-w-0">
                                                        <p class="truncate text-xs font-semibold text-[#1B365D]" x-text="item.code + ' · ' + item.title"></p>
                                                    </div>
                                                    <span class="shrink-0 rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600" x-text="item.badge"></span>
                                                </a>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    @endif
                </header>

                <!-- Status & Validation Flash Messages -->
                @if(session('status') && ! in_array(session('status'), ['profile-updated', 'avatar-removed', 'password-updated', 'verification-link-sent'], true))
                    <div x-data="{ show: true }" x-show="show" class="px-4 pt-4 sm:px-6 lg:px-8">
                        <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50/90 px-4 py-2.5 text-xs font-semibold text-teal-900">
                            <span>{{ session('status') }}</span>
                            <button type="button" @click="show = false" class="text-teal-700 hover:text-teal-950" aria-label="Dismiss">&times;</button>
                        </div>
                    </div>
                @endif

                @if($errors->any())
                    <div class="px-4 pt-4 sm:px-6 lg:px-8">
                        <div class="mx-auto max-w-7xl rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
                            <ul class="list-disc pl-4 space-y-0.5">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <!-- Main Page Content -->
                <main class="flex-1 px-4 py-6 pb-20 sm:px-6 md:pb-8 lg:px-8">
                    {{ $slot }}
                </main>
            </div>

            <!-- Mobile Bottom Navigation Bar -->
            @if($user && $user->onboarding_completed)
                <nav
                    aria-label="Mobile Navigation"
                    class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white md:hidden"
                >
                    <div class="grid grid-cols-5 px-1">
                        @foreach($mobileNavItems as $tab)
                            <a
                                href="{{ route($tab['route']) }}"
                                class="flex min-w-0 flex-col items-center justify-center gap-0.5 px-1 py-2.5 text-[10px] font-semibold transition {{ $tab['active'] ? 'text-[#0D9488]' : 'text-slate-500' }}"
                            >
                                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $tab['active'] ? '2' : '1.75' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $tab['icon'] }}" />
                                </svg>
                                <span class="max-w-full truncate">{{ $tab['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </nav>
            @endif
        </div>

        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js').catch(() => {});
                });
            }
        </script>
    </body>
</html>
