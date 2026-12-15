<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">
            Reservation Requests{{ auth()->user()->department ? ' - '.auth()->user()->department->name : '' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">

            @if (session('error'))
                <div class="mb-4 rounded bg-red-100 p-4 text-red-800">{{ session('error') }}</div>
            @endif

            @if (session('success'))
                <div class="mb-4 rounded bg-green-100 p-4 text-green-800">{{ session('success') }}</div>
            @endif

            <p class="mb-4 max-w-3xl text-sm leading-6 text-gray-600">
                Students of your department need your approval first. Requests you approve go to CPDO for the final decision.
            </p>

            <div class="mb-4 flex gap-2 text-sm font-semibold">
                <a href="{{ route('dean.reservations.index') }}"
                    class="rounded-md px-4 py-2 {{ $tab === 'waiting' ? 'bg-[#B21F24] text-white' : 'border border-gray-300 text-gray-700 hover:bg-gray-50' }}">
                    Waiting for you
                    @if ($waitingCount > 0)
                        <span class="ms-1 rounded-full bg-white px-2 text-xs font-bold text-[#B21F24]">{{ $waitingCount }}</span>
                    @endif
                </a>
                <a href="{{ route('dean.reservations.index', ['tab' => 'all']) }}"
                    class="rounded-md px-4 py-2 {{ $tab === 'all' ? 'bg-[#B21F24] text-white' : 'border border-gray-300 text-gray-700 hover:bg-gray-50' }}">
                    All requests
                </a>
            </div>

            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="w-full text-left">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="p-3">Applicant</th>
                            <th class="p-3">Venue</th>
                            <th class="p-3">Date and time</th>
                            <th class="p-3">Purpose</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reservations as $reservation)
                            <tr class="border-t align-top">
                                <td class="p-3">
                                    {{ $reservation->applicantName() }}
                                    <div class="text-sm text-gray-500">{{ $reservation->applicantEmail() }}</div>
                                    <div class="text-xs text-gray-400">Reservation #{{ $reservation->id }}</div>
                                </td>

                                <td class="p-3">
                                    {{ $reservation->venueName() }}
                                    @php $names = $reservation->equipment->pluck('name'); @endphp
                                    @if ($names->isNotEmpty())
                                        <div class="mt-1 max-w-[14rem] text-xs text-gray-500">Equipment: {{ $names->implode(', ') }}</div>
                                    @endif
                                </td>

                                <td class="p-3">
                                    @if ($reservation->start_date && $reservation->end_date)
                                        {{ $reservation->start_date->format('M d, Y') }}
                                        @if (! $reservation->start_date->isSameDay($reservation->end_date))
                                            - {{ $reservation->end_date->format('M d, Y') }}
                                        @endif
                                    @else
                                        {{ $reservation->reserved_date->format('M d, Y') }}
                                    @endif
                                    <div class="text-sm text-gray-500">{{ $reservation->time }}</div>
                                </td>

                                <td class="p-3">{{ $reservation->purpose }}</td>

                                <td class="p-3">
                                    {{ $reservation->statusLabel() }}
                                    @if ($reservation->dean && $reservation->status !== 'awaiting_dean')
                                        <div class="text-xs text-gray-500">Dean: {{ $reservation->dean->name }}</div>
                                    @endif
                                    @if ($reservation->status === 'rejected' && $reservation->rejection_reason)
                                        <div class="mt-1 max-w-[14rem] text-xs text-gray-500">{{ $reservation->rejection_reason }}</div>
                                    @endif
                                </td>

                                <td class="p-3">
                                    @if ($reservation->status === 'awaiting_dean')
                                        <div class="flex flex-col gap-2">
                                            <form method="POST" action="{{ route('dean.reservations.approve', $reservation) }}"
                                                onsubmit="return confirm('Approve this request and send it to CPDO?');">
                                                @csrf
                                                @method('PATCH')
                                                <button class="w-full rounded bg-green-600 px-3 py-1 text-white hover:bg-green-700">Approve</button>
                                            </form>

                                            <button type="button"
                                                onclick="document.getElementById('dean-reject-{{ $reservation->id }}').classList.remove('hidden')"
                                                class="rounded bg-red-600 px-3 py-1 text-white hover:bg-red-700">
                                                Reject
                                            </button>

                                            <div id="dean-reject-{{ $reservation->id }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                                                <div class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                                                    <h2 class="text-lg font-semibold text-gray-900">Reject Reservation</h2>
                                                    <p class="mt-2 text-sm text-gray-600">The student will read this reason.</p>

                                                    <form method="POST" action="{{ route('dean.reservations.reject', $reservation) }}" class="mt-4">
                                                        @csrf
                                                        @method('PATCH')

                                                        <label for="dean_reason_{{ $reservation->id }}" class="block text-sm font-medium text-gray-700">Reason for rejection</label>
                                                        <textarea id="dean_reason_{{ $reservation->id }}" name="rejection_reason" required maxlength="2000" rows="4"
                                                            placeholder="Enter the reason..." class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>

                                                        <div class="mt-4 flex justify-end gap-2">
                                                            <button type="button"
                                                                onclick="document.getElementById('dean-reject-{{ $reservation->id }}').classList.add('hidden')"
                                                                class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Cancel</button>
                                                            <button type="submit" class="rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Reject</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    <a href="{{ route('reservations.print', $reservation) }}" target="_blank" rel="noopener"
                                        class="{{ $reservation->status === 'awaiting_dean' ? 'mt-3' : '' }} inline-block text-sm font-semibold text-[#B21F24] underline">
                                        View form (PDF)
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 text-center text-gray-500">
                                    {{ $tab === 'waiting' ? 'No requests are waiting for you.' : 'No reservation requests from your department yet.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
