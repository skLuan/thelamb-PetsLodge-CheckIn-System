<x-app-layout>
    <div class="container mx-auto px-4 py-8">
        <div class="flex flex-wrap justify-between items-center gap-4 mb-8">
            <h1 class="text-3xl font-bold">Pet Staff Dashboard</h1>

            <div class="flex flex-wrap gap-2">
                <a href="{{ route('petstaff.terms.edit') }}"
                    class="px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                    Edit Terms &amp; Conditions
                </a>
                <a href="{{ route('petstaff.privacy.edit') }}"
                    class="px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                    Edit Data Policy
                </a>
            </div>
        </div>

        {{-- Plan 09: find any booking by code, phone or name. --}}
        <form action="{{ route('petstaff.check-ins.index') }}" method="GET" role="search"
            class="mb-8 flex flex-col sm:flex-row gap-2">
            <label for="check-in-search" class="sr-only">Search check-ins</label>
            <input id="check-in-search" type="search" name="q" autocomplete="off"
                placeholder="Search by check-in code (PL-ACG5GK), phone or name"
                class="flex-1 rounded border-gray-300 focus:border-green focus:ring-green">
            <button type="submit" class="px-6 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                Search
            </button>
        </form>

        @if (session('success'))
            <div class="mb-4 p-4 bg-green-lightest border border-green text-green rounded">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded">
                {{ session('error') }}
            </div>
        @endif

        {{-- Plan 11: one card per BOOKING. A booking with pets in both states gets a card
             in each column, listing only that column's pets; actions stay per pet. --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Checked-In Bookings -->
            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-bold mb-4 text-green">Checked-In Pets</h2>

                @if ($checkedInBookings->isEmpty())
                    <p class="text-gray-500">No checked-in pets at the moment.</p>
                @else
                    <div class="space-y-4">
                        @foreach ($checkedInBookings as $code => $rows)
                            @php $owner = $rows->first()->user; @endphp
                            <div class="border border-green-lightest rounded-lg p-4 bg-white-yellow" data-booking-card="checked-in">
                                <div class="flex justify-between items-start mb-3">
                                    <div>
                                        @if ($rows->first()->booking_code)
                                            <p class="text-lg font-mono font-bold text-green-dark">{{ $rows->first()->booking_code }}</p>
                                        @endif
                                        <p class="text-sm text-gray-600">Owner: {{ $owner->name }}</p>
                                        <p class="text-sm text-gray-600">Contact: {{ $owner->phone }}</p>
                                    </div>
                                    <span class="px-3 py-1 bg-green-lightest text-green rounded-full text-xs font-semibold">
                                        CHECKED-IN
                                    </span>
                                </div>

                                @if ($rows->count() > 1 && $rows->first()->booking_code)
                                    <form action="{{ route('petstaff.booking.dropped-in', $rows->first()->booking_code) }}" method="POST" class="mb-2">
                                        @csrf
                                        <button type="submit"
                                            class="w-full px-4 py-2 bg-green-dark text-white font-semibold rounded hover:bg-green transition">
                                            Drop all pets ({{ $rows->count() }})
                                        </button>
                                    </form>
                                @endif

                                <div class="divide-y divide-green-lightest">
                                    @foreach ($rows as $checkIn)
                                        <div class="py-3">
                                            <h3 class="text-base font-semibold text-gray-800">{{ $checkIn->pet->name }}
                                                <span class="text-sm font-normal text-gray-600">· {{ $checkIn->pet->kindOfPet->name ?? 'N/A' }}</span>
                                            </h3>
                                            <p class="text-xs text-gray-500 mb-2">
                                                Check-in: {{ $checkIn->check_in->format('M d, Y H:i') }}
                                            </p>
                                            <div class="flex gap-2">
                                                <form action="{{ route('petstaff.dropped-in', $checkIn->id) }}" method="POST" class="flex-1">
                                                    @csrf
                                                    <button type="submit"
                                                        class="w-full px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                                                        Mark as Dropped-In
                                                    </button>
                                                </form>
                                                <form action="{{ route('petstaff.cancel', $checkIn->id) }}" method="POST" class="flex-1">
                                                    @csrf
                                                    <button type="submit"
                                                        class="w-full px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600 transition"
                                                        onclick="return confirm('Are you sure you want to cancel this check-in?')">
                                                        Cancel
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Dropped-In Bookings -->
            <div class="bg-white rounded-lg shadow-lg p-6">
                <h2 class="text-2xl font-bold mb-4 text-orange-600">Dropped-In Pets</h2>

                @if ($droppedInBookings->isEmpty())
                    <p class="text-gray-500">No dropped-in pets at the moment.</p>
                @else
                    <div class="space-y-4">
                        @foreach ($droppedInBookings as $code => $rows)
                            @php
                                $owner = $rows->first()->user;
                                $pendingRows = $pendingPets[$code] ?? collect();
                                $pending = $pendingRows->count();
                            @endphp
                            <div class="border border-orange-200 rounded-lg p-4 bg-orange-50" data-booking-card="dropped-in">
                                <div class="flex justify-between items-start mb-3">
                                    <div>
                                        @if ($rows->first()->booking_code)
                                            <p class="text-lg font-mono font-bold text-green-dark">{{ $rows->first()->booking_code }}</p>
                                        @endif
                                        <p class="text-sm text-gray-600">Owner: {{ $owner->name }}</p>
                                        <p class="text-sm text-gray-600">Contact: {{ $owner->phone }}</p>
                                    </div>
                                    <span class="px-3 py-1 bg-orange-200 text-orange-800 rounded-full text-xs font-semibold">
                                        DROPPED-IN
                                    </span>
                                </div>

                                {{-- The booking's pets still CHECKED_IN live here, not as a second card in
                                     the Checked-In column. "Drop in" works over fetch (no reload). --}}
                                @if ($pending > 0)
                                    <div class="mb-3 p-3 rounded bg-yellow-100 border border-yellow-300 text-sm text-yellow-900"
                                        data-pending-box>
                                        <p class="font-semibold mb-2" role="status" data-pending-message>
                                            ⚠️ {{ $pending }} {{ $pending === 1 ? 'pet' : 'pets' }} of this check-in {{ $pending === 1 ? 'has' : 'have' }} not been dropped in yet
                                        </p>
                                        <ul class="space-y-2">
                                            @foreach ($pendingRows as $pendingRow)
                                                <li class="flex items-center justify-between gap-2" data-pending-pet>
                                                    <span>{{ $pendingRow->pet->name }}
                                                        <span class="text-yellow-800">· {{ $pendingRow->pet->kindOfPet->name ?? 'N/A' }}</span></span>
                                                    <button type="button"
                                                        class="px-3 py-1 bg-green text-white rounded hover:bg-green-dark transition disabled:opacity-50"
                                                        data-drop-in-url="{{ route('petstaff.dropped-in', $pendingRow->id) }}"
                                                        data-pet-name="{{ $pendingRow->pet->name }}">
                                                        Drop in
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($pending > 1)
                                            <form action="{{ route('petstaff.booking.dropped-in', $code) }}" method="POST" class="mt-2">
                                                @csrf
                                                <button type="submit" class="w-full px-3 py-1 bg-green-dark text-white rounded hover:bg-green transition">
                                                    Drop all ({{ $pending }})
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif

                                <div class="divide-y divide-orange-200">
                                    @foreach ($rows as $checkIn)
                                        <div class="py-3">
                                            <h3 class="text-base font-semibold text-gray-800">{{ $checkIn->pet->name }}
                                                <span class="text-sm font-normal text-gray-600">· {{ $checkIn->pet->kindOfPet->name ?? 'N/A' }}</span>
                                            </h3>
                                            <p class="text-xs text-gray-500 mb-2">
                                                Check-in: {{ $checkIn->check_in->format('M d, Y H:i') }}
                                            </p>
                                            <div class="flex gap-2">
                                                <form action="{{ route('petstaff.checkout', $checkIn->id) }}" method="POST" class="flex-1">
                                                    @csrf
                                                    <button type="submit"
                                                        class="w-full px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                                                        Checkout Pet
                                                    </button>
                                                </form>

                                                @if ($checkIn->document_path)
                                                    <form action="{{ route('petstaff.reprint', $checkIn->id) }}" method="POST" class="flex-1">
                                                        @csrf
                                                        <button type="submit"
                                                            class="w-full px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600 transition"
                                                            title="Re-print the check-in document">
                                                            Re-Print
                                                        </button>
                                                    </form>

                                                    {{-- Summaries live on the private disk (Plan 07); this
                                                         authenticated route is the only way to open one. --}}
                                                    <a href="{{ route('petstaff.check-in.document', $checkIn) }}" target="_blank"
                                                        class="flex-1 px-4 py-2 bg-gray-200 text-gray-800 rounded hover:bg-gray-300 transition text-center"
                                                        title="Open the check-in document">
                                                        View PDF
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <script>
        // Pending pets in a Dropped-In card: drop one in without leaving the page.
        // A successful drop-in reloads so the pet joins the card's list with its
        // Checkout / Re-Print buttons (rendered server-side).
        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-drop-in-url]');
            if (!button) return;

            button.disabled = true;
            button.textContent = 'Dropping in…';
            try {
                const response = await fetch(button.dataset.dropInUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '{{ csrf_token() }}',
                    },
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                window.location.reload();
            } catch (error) {
                console.warn('Drop-in failed', error);
                button.disabled = false;
                button.textContent = 'Retry';
                alert('Could not drop in ' + button.dataset.petName + '. Please try again.');
            }
        });
    </script>
</x-app-layout>
