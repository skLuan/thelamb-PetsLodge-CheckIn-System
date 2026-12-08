<x-app-layout>
    {{-- No form-processor.js here: this page is rendered from the database and uses
         none of the wizard. Loading it threw in initializeFeedingMedicationPopup()
         (no popup on this page) and created an empty localStorage draft on every visit. --}}
    <x-slot name="header">
        <div class="flex flex-row gap-6 items-center">
            <a href="/" class="flex flex-row items-center gap-4">
                <figure>
                    <picture><img height="48" width="48" src="/images/logo-pets-lodge.png" alt="Pets lodge Logo">
                    </picture>
                </figure>
                <h2 class="font-semibold text-xl text-white leading-tight">
                    {{ __('Pets Lodge') }}
                </h2>
            </a>
        </div>
    </x-slot>

    <div class="container px-4 pb-8 max-w-screen-lg mx-auto">
        <div class="py-6">
            <div class="mx-auto mb-6">
                <h1 class="text-2xl font-bold text-center">Your Active Check-ins</h1>
                <p class="text-lg text-center pt-1 pb-6">Thanks for using our services.</p>
                <p class="text-lg text-center">Owr team have been notified, youre ready to Drop of in ours instalations
                </p>
            </div>

            <!-- Owner Information Section -->
            @if (isset($user))
                <div class="bg-white rounded-lg shadow-md border border-green border-opacity-40 overflow-hidden mb-6">
                    <div class="p-4 border-b border-green flex flex-row gap-4 items-center">
                        <h2 class="text-xl font-bold text-green-dark flex items-center">
                            <svg class="w-6 h-6 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z"
                                    clip-rule="evenodd"></path>
                            </svg>
                            {{ $user->name ?? 'Not provided' }}
                        </h2>
                        <h3 class="text-lg font-semibold text-green-dark flex items-center">
                            Personal Details
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Personal Information -->
                            <div>
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center py-2 border-b border-gray-200">
                                        <span class="text-gray-900">{{ $user->email ?? 'Not provided' }}</span>
                                    </div>
                                    <div class="flex justify-between items-center py-2 border-b border-gray-200">
                                        <span class="text-gray-900">{{ $user->phone ?? 'Not provided' }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Emergency Contact Information -->
                            <div>
                                <h3 class="text-lg font-semibold text-green-dark mb-4 flex items-center">
                                    Emergency Contact
                                </h3>
                                @if ($user->emergencyContacts->count() > 0)
                                    @foreach ($user->emergencyContacts as $emergencyContact)
                                        <div class="space-y-3">
                                            <div
                                                class="flex justify-start gap-4 items-center py-2 border-b border-gray-200">
                                                <span
                                                    class="text-gray-900">{{ $emergencyContact->name ?? 'Not provided' }}</span>
                                                <span
                                                    class="text-gray-900">{{ $emergencyContact->phone ?? 'Not provided' }}</span>
                                            </div>
                                        </div>
                                    @endforeach
                                @else
                                    <div class="text-center py-4 text-gray-500">
                                        <svg class="w-8 h-8 mx-auto mb-2 text-gray-400" fill="currentColor"
                                            viewBox="0 0 20 20">
                                            <path fill-rule="evenodd"
                                                d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z"
                                                clip-rule="evenodd"></path>
                                        </svg>
                                        <p>No emergency contact information available</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @if ($checkIns->count() > 0)
                @php
                    $booking = $checkIns->first();
                    $petLabels = $checkIns->map(fn ($c) => ($c->pet->name ?? 'Unnamed Pet') . ' (' . ($c->pet->kindOfPet->name ?? 'Unknown type') . ')');
                @endphp
                {{-- One card per visit: the wizard stores a row per pet, the client brought them together. --}}
                <div class="bg-white rounded-lg shadow-md border border-green border-opacity-40 overflow-hidden">
                    <!-- Check-in Header -->
                    <div class="p-4 border-b border-green">
                        <div class="flex justify-between items-center">
                            <div>
                                <h4 class="text-lg font-semibold">
                                    Check-in <span class="font-mono">{{ $booking->booking_code }}</span> for:
                                </h4>
                                <h2 class="text-xl font-bold text-green-dark">
                                    {{ $petLabels->implode(', ') }}
                                </h2>
                                <p class="text-sm text-gray-600">
                                    created at:
                                    {{ $booking->check_in ? $booking->check_in->format('M j, Y g:i A') : 'N/A' }}
                                </p>
                            </div>
                            <div class="flex flex-col gap-2">
                                @if ($checkIns->contains(fn ($c) => ! $c->canBeDeletedBy(auth()->user())))
                                {{-- Signed check-ins are legal evidence; the server enforces this too. --}}
                                <span class="text-sm text-gray-500 max-w-[10rem] text-center">🔒 Signed — only pet staff can delete</span>
                                @else
                                <button type="button" onclick="editCheckIn({{ $booking->id }})"
                                    class="edit-button bg-yellow-second hover:bg-yellow text-white px-4 py-2 rounded-lg font-medium transition-colors duration-200">
                                    Edit
                                </button>
                                <button type="button" onclick="deleteCheckIn('{{ route('delete-booking', $booking->id) }}', 'Delete this check-in for {{ addslashes($checkIns->map(fn ($c) => $c->pet->name ?? 'this pet')->implode(', ')) }}? This action cannot be undone.')"
                                    class="bg-red-500 hover:bg-red-700 text-white px-4 py-2 rounded-lg font-medium transition-colors duration-200 text-sm">
                                    Delete
                                </button>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Inventory Items (booking-level), above the pets -->
                    @if ($bookingItems->count() > 0)
                        <div class="p-4">
                            <h4 class="font-semibold text-green-dark mb-2">🎒 Items to Store</h4>
                            <div class="bg-yellow-50 rounded-lg p-3">
                                <ul class="text-sm list-disc list-inside">
                                    @foreach ($bookingItems as $item)
                                        <li>{{ $item->name }}{{ $item->description ? ' - ' . $item->description : '' }}
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif

                    @foreach ($checkIns as $checkIn)
                        <x-view-check-in.pet-section :checkIn="$checkIn" :removable="$checkIns->count() > 1" />
                    @endforeach
                </div>
            @else
                <div class="text-center py-12">
                    <div class="text-gray-500 text-lg mb-4">No active check-ins found</div>
                    <a href="{{ route('new-form') }}"
                        class="bg-green hover:bg-green-dark text-white px-6 py-3 rounded-lg font-medium transition-colors duration-200">
                        Create New Check-in
                    </a>
                </div>
            @endif
        </div>
        @if (auth()->check())
        <a class="p-4 text-center flex w-fit mx-auto rounded-md bg-yellow" href="{{route("drop-in.confirmation", ['phone' => $user->phone])}}">Continue to Drop-in</a>
        @else
        <p class="text-lg font-bold! text-center py-4">See you later alligator 😄 🐊</p>
        @endif

    </div>

    <script>
        function editCheckIn(checkInId) {
            // Redirect to edit endpoint
            window.location.href = `/edit-check-in/${checkInId}`;
        }

        // url: delete-check-in (one pet) or delete-booking (the whole check-in)
        function deleteCheckIn(url, message) {
            if (!confirm(message)) {
                return;
            }

            fetch(url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
            }).then(async response => {
                if (response.ok || response.redirected) {
                    window.location.reload();
                } else {
                    // 403 carries the reason, e.g. a signed check-in a client may not delete.
                    const body = await response.json().catch(() => ({}));
                    alert(body.message || 'Failed to delete check-in. Please try again.');
                }
            }).catch(() => {
                alert('An error occurred. Please try again.');
            });
        }
    </script>
</x-app-layout>
