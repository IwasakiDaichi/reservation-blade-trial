@php
    $user = auth()->user();
    $role = $user->role;
    $unread = $user->unreadNotifications()->count();

    // [label, description, route, active pattern, icon path, badge, badge color]
    if ($role === 'cpdo_admin') {
        $pending = \App\Models\Reservation::where('status', 'pending')->count();
        $items = [
            ['Manage Reservation', 'Review and decide requests', 'admin.reservations.index', 'admin.reservations.*', 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v14l-3-2-2 2-2-2-2 2-2-2-3 2V6a2 2 0 012-2z', $pending, 'bg-amber-500'],
            ['Calendar of Activities', 'All reservations and events', 'admin.calendar', 'admin.calendar*', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', 0, ''],
            ['Venues', 'Manage venues and maintenance', 'admin.venues.index', 'admin.venues.*', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6', 0, ''],
            ['Deans', 'Department dean accounts', 'admin.deans.index', 'admin.deans.*', 'M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-4.13a4 4 0 11-8 0 4 4 0 018 0zm6 0a3 3 0 11-6 0', 0, ''],
        ];
    } elseif ($role === 'dean') {
        $waiting = \App\Models\Reservation::where('status', 'awaiting_dean')->where('department_id', $user->department_id)->count();
        $items = [
            ['Reservation Requests', 'Approve or reject your department\'s requests', 'dean.reservations.index', 'dean.reservations.*', 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v14l-3-2-2 2-2-2-2 2-2-2-3 2V6a2 2 0 012-2z', $waiting, 'bg-amber-500'],
            ['Calendar of Activities', 'View only', 'dean.calendar', 'dean.calendar*', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', 0, ''],
            ['Venues', 'Browse available venues', 'venues.index', 'venues.*', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6', 0, ''],
            ['My Reservations', 'Track your own requests', 'reservations.index', 'reservations.index', 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v14l-3-2-2 2-2-2-2 2-2-2-3 2V6a2 2 0 012-2z', 0, ''],
            ['Make a Reservation', 'Goes straight to CPDO', 'reservations.create', 'reservations.create', 'M12 5v14M5 12h14', 0, ''],
        ];
    } else {
        $items = [
            ['Venues', 'Browse available venues', 'venues.index', 'venues.*', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6', 0, ''],
            ['My Reservations', 'Track your requests', 'reservations.index', 'reservations.index', 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v14l-3-2-2 2-2-2-2 2-2-2-3 2V6a2 2 0 012-2z', 0, ''],
            ['Make a Reservation', 'Book a venue', 'reservations.create', 'reservations.create', 'M12 5v14M5 12h14', 0, ''],
        ];
    }

    $roleLabel = ['cpdo_admin' => 'CPDO staff', 'walk_in' => 'CPDO walk-in desk', 'dean' => 'Dean'.($user->department ? ' - '.$user->department->name : '')][$role] ?? 'Student';
@endphp

<nav x-data="{ menu: false }" @keydown.escape.window="menu = false" class="print:hidden sticky top-0 z-50 border-b border-[#F1C9CC] bg-white">

    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-3">

            {{-- Brand --}}
            <a href="{{ route('dashboard') }}" class="flex items-center gap-3 rounded-md focus:outline-none focus:ring-2 focus:ring-[#B21F24] focus:ring-offset-2">
                <x-application-logo class="block h-10 w-auto" />

                <div class="hidden border-l border-[#F1C9CC] pl-3 sm:block">
                    <p class="text-sm font-bold tracking-tight text-[#1A202C]">CPDO</p>
                    <p class="text-xs text-[#B21F24]">Venue Reservation System</p>
                </div>
            </a>

            <div class="flex items-center gap-2">

                {{-- Menu button (like the Facebook menu) --}}
                <div class="relative" @click.outside="menu = false">
                    <button type="button" @click="menu = !menu"
                        class="flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-[#B21F24] focus:ring-offset-2"
                        :class="menu ? 'border-[#B21F24] bg-[#B21F24] text-white' : 'border-[#F1C9CC] bg-white text-[#B21F24] hover:border-[#B21F24] hover:bg-[#FFF9F9]'"
                        :aria-expanded="menu.toString()" aria-label="Open menu">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/>
                            <circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/>
                            <circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/><circle cx="19" cy="19" r="2"/>
                        </svg>
                        <span class="hidden sm:inline">Menu</span>
                        @if (($pending ?? 0) + ($waiting ?? 0) > 0)
                            <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
                        @endif
                    </button>

                    <div x-show="menu" x-cloak
                        class="fixed inset-x-3 top-[4.25rem] z-50 max-h-[80vh] overflow-y-auto rounded-lg border border-[#E2E8F0] bg-white p-3 shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-11 sm:w-96">

                        <p class="px-2 pb-2 text-xl font-bold text-[#1A202C]">Menu</p>

                        <div class="space-y-1">
                            @foreach ($items as [$label, $desc, $route, $pattern, $icon, $badge, $badgeColor])
                                <a href="{{ route($route) }}"
                                   @click.prevent="menu = false; window.location.assign('{{ route($route) }}')"
                                   class="flex items-center gap-3 rounded-md border border-transparent p-2.5 transition-colors hover:bg-[#FFF9F9] {{ request()->routeIs($pattern) ? 'border-[#F1C9CC] bg-[#FFF1F2]' : '' }}">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-[#FFF1F2] text-[#B21F24]">
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold text-[#1A202C]">{{ $label }}</span>
                                        <span class="block truncate text-xs text-slate-500">{{ $desc }}</span>
                                    </span>
                                    @if ($badge > 0)
                                        <span class="inline-flex min-w-5 items-center justify-center rounded-full {{ $badgeColor }} px-1.5 text-xs font-bold text-white"@if ($route === 'admin.reservations.index') title="Pending requests"@endif>{{ $badge }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>

                        <div class="mt-3 border-t border-slate-200 pt-3 sm:hidden">
                            <p class="px-2 text-sm font-semibold text-[#1A202C]">{{ $user->name }}</p>
                            <p class="break-all px-2 text-xs text-slate-500">{{ $user->email }} &middot; {{ $roleLabel }}</p>
                            <div class="mt-2 space-y-1">
                                @unless ($role === 'walk_in')
                                    <a href="{{ route('profile.edit') }}" class="block rounded-xl px-2.5 py-2 text-sm font-medium hover:bg-slate-100">Profile</a>
                                @endunless
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="block w-full rounded-xl px-2.5 py-2 text-left text-sm font-medium text-red-700 hover:bg-red-50">Log Out</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Notification bell --}}
                <a href="{{ route('notifications.index') }}" aria-label="Notifications"
                   class="relative flex h-9 w-9 items-center justify-center rounded-md border border-[#F1C9CC] bg-white text-[#B21F24] transition-colors hover:border-[#B21F24] hover:bg-[#FFF9F9] focus:outline-none focus:ring-2 focus:ring-[#B21F24] focus:ring-offset-2">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 11-6 0"/></svg>
                    @if ($unread > 0)
                        <span class="absolute -right-1 -top-1 inline-flex min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold text-white">{{ $unread }}</span>
                    @endif
                </a>

                {{-- Account dropdown (desktop) --}}
                <div class="hidden items-center sm:flex">
                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button class="inline-flex items-center gap-2 rounded-md border border-[#F1C9CC] bg-white py-1 pl-1 pr-3 text-sm font-medium text-[#1A202C] transition-colors hover:border-[#B21F24] hover:bg-[#FFF9F9] focus:outline-none focus:ring-2 focus:ring-[#B21F24] focus:ring-offset-2">
                                <span class="flex h-8 w-8 items-center justify-center rounded-md bg-[#FFF1F2] text-[#B21F24]" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 21a8 8 0 0 0-16 0" />
                                        <circle cx="12" cy="7" r="4" />
                                    </svg>
                                </span>
                                <span class="max-w-32 truncate">{{ $user->name }}</span>
                                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 0l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <div class="border-b border-slate-200 px-4 py-3">
                                <p class="truncate text-sm font-semibold text-slate-800">{{ $user->name }}</p>
                                <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
                                <p class="mt-1 text-xs font-semibold text-[#B21F24]">{{ $roleLabel }}</p>
                            </div>

                            @unless ($role === 'walk_in')
                                <x-dropdown-link :href="route('profile.edit')">Profile</x-dropdown-link>
                            @endunless

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-dropdown-link
                                    :href="route('logout')"
                                    class="text-red-700 hover:bg-red-50 hover:text-red-800 focus:bg-red-50"
                                    onclick="event.preventDefault(); this.closest('form').submit();">
                                    Log Out
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                </div>
            </div>

        </div>
    </div>
</nav>
