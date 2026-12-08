<form id="feedingAndMedication" action="" class="bg-green-lightest rounded-xl relative pt-12">
    <div id="sameFeedingContainer" class="mb-4 flex items-center hidden">
        <label class="inline-flex items-center text-gray font-semibold w-full cursor-pointer">
            <input type="checkbox" id="sameFeedingForAll" name="sameFeedingForAll"
                class="p-0 my-0 mr-2 w-5 h-5 !rounded-sm">
            <span>Same feeding for all</span>
        </label>
    </div>

    {{-- Three-column table: Morning | Afternoon | Night. Each column lists, per pet, its
         Food and Medication lines (UIManager.updateFeedingMedicationDisplays fills
         #{slot}-pets). Columns stack below md. --}}
    @php
        $slots = [
            'morning' => ['Morning', 'solar:sun-bold'],
            'afternoon' => ['Afternoon', 'solar:sun-fog-bold'],
            'night' => ['Night', 'line-md:moon-filled'],
        ];
    @endphp
    <div id="feedingTable" class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        @foreach ($slots as $slot => [$title, $icon])
            <div class="container-day bg-white rounded-lg border border-green-30 p-3" data-time-slot="{{ $slot }}">
                <div class="flex items-center mb-2 border-b border-green-30 pb-2">
                    <h3 class="text-xl font-bold text-gray mr-2">{{ $title }}</h3>
                    <iconify-icon icon="{{ $icon }}" class="text-2xl mr-2"></iconify-icon>
                    <button type="button"
                        class="btn-add-feeding-med text-orange-600 hover:text-orange-400 add-food-med-btn relative ml-auto pr-1"
                        data-period="{{ $slot }}" aria-label="Add food or medication ({{ $title }})">
                        <iconify-icon icon="ph:plus-circle" class="text-4xl font-bold"></iconify-icon>
                    </button>
                </div>
                <div id="{{ $slot }}-pets" class="feeding-slot-pets">
                    <p class="feeding-slot-empty text-sm text-gray-500">Nothing yet.</p>
                </div>
            </div>
        @endforeach
    </div>
</form>
