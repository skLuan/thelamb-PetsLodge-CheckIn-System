<x-app-layout>
    <div class="container mx-auto px-4 py-8">
        <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
            <div>
                <p class="text-sm text-gray-500">Check-in</p>
                <h1 class="text-3xl font-bold font-mono text-green-dark">{{ $code }}</h1>
            </div>
            <div class="flex gap-4">
                <a href="{{ route('petstaff.check-ins.index') }}" class="text-green-dark hover:underline">&larr; Search</a>
                <a href="{{ route('petstaff.dashboard') }}" class="text-green-dark hover:underline">Dashboard</a>
            </div>
        </div>

        @if (session('success'))
            <div class="mb-4 p-4 bg-green-lightest border border-green text-green rounded">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded">{{ session('error') }}</div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-4">
                {{-- Owner --}}
                <div class="bg-white rounded-lg shadow p-6">
                    <h2 class="text-xl font-bold mb-3 text-green">Owner</h2>
                    <p class="text-gray-800 font-semibold">{{ $owner?->name }}</p>
                    <p class="text-sm text-gray-600">{{ $owner?->phone }}</p>
                    <p class="text-sm text-gray-600">{{ $owner?->email }}</p>
                    @if ($owner?->address)
                        <p class="text-sm text-gray-600">{{ $owner->address }}</p>
                    @endif
                </div>

                {{-- One card per pet: status, timeline and the actions that fit it --}}
                @foreach ($rows as $checkIn)
                    @php($status = $checkIn->status?->name)
                    <div class="bg-white rounded-lg shadow p-6" data-booking-pet>
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <h3 class="text-lg font-semibold text-gray-800">{{ $checkIn->pet->name ?? 'Pet' }}</h3>
                                <p class="text-sm text-gray-600">{{ $checkIn->pet?->kindOfPet?->name ?? 'N/A' }}</p>
                            </div>
                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">{{ $status ?? 'UNKNOWN' }}</span>
                        </div>

                        <dl class="text-sm text-gray-600 grid grid-cols-2 gap-x-4 gap-y-1 mb-4">
                            <dt>Check-in</dt>
                            <dd>{{ $checkIn->check_in?->format('M d, Y H:i') }}</dd>
                            @if ($checkIn->check_out)
                                {{-- Drop-in also writes check_out (pre-existing), so label it by status. --}}
                                <dt>{{ $status === 'DROPPED_IN' ? 'Dropped in' : 'Check-out' }}</dt>
                                <dd>{{ $checkIn->check_out->format('M d, Y H:i') }}</dd>
                            @endif
                            <dt>Signed</dt>
                            <dd>{{ $checkIn->signatures->isNotEmpty() ? $checkIn->signatures->sortByDesc('id')->first()->created_at?->format('M d, Y H:i') : 'No' }}</dd>
                        </dl>

                        <div class="flex flex-wrap gap-2">
                            @if ($status === 'CHECKED_IN')
                                <form action="{{ route('petstaff.dropped-in', $checkIn->id) }}" method="POST" class="flex-1">
                                    @csrf
                                    <input type="hidden" name="return_to" value="{{ $code }}">
                                    <button type="submit" class="w-full px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                                        Mark as Dropped-In
                                    </button>
                                </form>
                                <form action="{{ route('petstaff.cancel', $checkIn->id) }}" method="POST" class="flex-1"
                                    onsubmit="return confirm('Cancel this check-in?');">
                                    @csrf
                                    <input type="hidden" name="return_to" value="{{ $code }}">
                                    <button type="submit" class="w-full px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600 transition">
                                        Cancel
                                    </button>
                                </form>
                            @elseif ($status === 'DROPPED_IN')
                                <form action="{{ route('petstaff.checkout', $checkIn->id) }}" method="POST" class="flex-1">
                                    @csrf
                                    <input type="hidden" name="return_to" value="{{ $code }}">
                                    <button type="submit" class="w-full px-4 py-2 bg-green text-white rounded hover:bg-green-dark transition">
                                        Checkout Pet
                                    </button>
                                </form>
                            @endif

                            @if ($checkIn->document_path)
                                <form action="{{ route('petstaff.reprint', $checkIn->id) }}" method="POST" class="flex-1">
                                    @csrf
                                    <input type="hidden" name="return_to" value="{{ $code }}">
                                    <button type="submit" class="w-full px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600 transition">
                                        Re-Print
                                    </button>
                                </form>
                                <a href="{{ route('petstaff.check-in.document', $checkIn) }}" target="_blank"
                                    class="flex-1 px-4 py-2 bg-gray-200 text-gray-800 rounded hover:bg-gray-300 transition text-center">
                                    View PDF
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- The same summary the drop-in page and the printed PDF are built from --}}
            <div class="bg-white rounded-lg shadow p-6 h-fit">
                <h2 class="text-xl font-bold mb-3 text-green">Summary</h2>
                <x-check-in-summary :checkinData="$summary" />
            </div>
        </div>
    </div>
</x-app-layout>
