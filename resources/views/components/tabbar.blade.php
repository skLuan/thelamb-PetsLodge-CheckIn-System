<div id="stepNavigation" class="flex justify-between items-center gap-3 mt-4">
    <button class="px-3 flex flex-row items-center shadow-md py-2 rounded-full bg-gray-lightest" id="prevStep">
        <iconify-icon class="text-3xl" icon="fluent:previous-frame-20-filled"></iconify-icon> Previous</button>

    {{-- Step 2 only (NavigationManager.syncTabbarExtras). Lives outside #petInfoForm,
         so form="petInfoForm" keeps it submitting that form, native validation included. --}}
    <button type="submit" form="petInfoForm" id="addPetBtn"
        class="hidden px-4 py-2 shadow-md rounded-full bg-green-dark text-white font-semibold text-sm uppercase tracking-widest">
        Add Pet</button>

    {{-- Step 6 only: the final submit takes the rest of the row. Disabled until grooming is
         acknowledged and both the T&C and the data policy are accepted. --}}
    <button type="button" id="finalSubmit" disabled
        class="hidden flex-1 px-3 flex text-center justify-center flex-row items-center shadow-md py-2 font-bold rounded-full bg-yellow-second text-gray transition-colors duration-200 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer">
        Submit Check-in
        <iconify-icon class="ml-2 text-xl" icon="fluent:checkmark-20-filled"></iconify-icon>
    </button>

    <button
        class="px-3 flex flex-row items-center shadow-md py-2 font-bold rounded-full bg-yellow-second text-gray"
        id="nextStep">
        Next <iconify-icon class="text-3xl" icon="fluent:next-frame-20-filled"></iconify-icon></button>
</div>
