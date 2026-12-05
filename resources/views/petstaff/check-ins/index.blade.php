<x-app-layout>
    <div class="container mx-auto px-4 py-8">
        <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
            <h1 class="text-3xl font-bold">Search check-ins</h1>
            <a href="{{ route('petstaff.dashboard') }}" class="text-green-dark hover:underline">&larr; Dashboard</a>
        </div>

        <form action="{{ route('petstaff.check-ins.index') }}" method="GET" role="search"
            class="mb-6 flex flex-col sm:flex-row gap-2">
            <label for="check-in-search" class="sr-only">Search check-ins</label>
            <input id="check-in-search" type="search" name="q" value="{{ $q }}" autocomplete="off" autofocus
                placeholder="Search by check-in code (PL-2026-00123), phone or name"
                class="flex-1 rounded border-gray-300 focus:border-green focus:ring-green">
            <button type="submit" class="px-6 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                Search
            </button>
        </form>

        <p class="text-sm text-gray-500 mb-4">
            {{ $q === '' ? 'All check-ins' : 'Results for “'.$q.'”' }} — last {{ $months }} months, newest first.
        </p>

        @if ($bookings->isEmpty())
            <div class="bg-white rounded-lg shadow p-6 text-gray-600">No check-ins found.</div>
        @else
            <div class="space-y-3">
                @foreach ($bookings as $code => $rows)
                    @php($first = $rows->first())
                    <a href="{{ route('petstaff.check-ins.show', $code) }}" data-booking-result
                        class="block bg-white rounded-lg shadow p-4 hover:shadow-md hover:bg-white-yellow transition">
                        <div class="flex flex-wrap justify-between items-start gap-2">
                            <div>
                                <p class="font-mono font-semibold text-green-dark">{{ $code }}</p>
                                <p class="text-gray-800">{{ $first?->user?->name }} · {{ $first?->user?->phone }}</p>
                                <p class="text-sm text-gray-600">
                                    {{ $rows->map(fn ($r) => ($r->pet->name ?? 'Pet').' ('.($r->pet?->kindOfPet?->name ?? 'N/A').')')->implode(', ') }}
                                </p>
                            </div>
                            <div class="text-right text-sm text-gray-600">
                                <p>Check-in: {{ $first?->check_in?->format('M d, Y H:i') }}</p>
                                <p class="flex flex-wrap gap-1 justify-end mt-1">
                                    @foreach ($rows->map(fn ($r) => $r->status?->name ?? 'UNKNOWN')->unique() as $status)
                                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">{{ $status }}</span>
                                    @endforeach
                                </p>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif

        @if ($hasOlder)
            <div class="mt-6 text-center">
                <a href="{{ route('petstaff.check-ins.index', ['q' => $q, 'months' => $months + $step]) }}"
                    class="inline-block px-6 py-2 bg-white border border-green text-green-dark rounded hover:bg-green-lightest transition">
                    Show more (older than {{ $months }} months)
                </a>
            </div>
        @endif
    </div>
</x-app-layout>
