{{-- Data-processing policy modal (Plan 11). Opened the first time the client ticks
     "I authorize the processing of my personal data"; the accept checkbox unlocks only
     after scrolling to the end. $activePrivacyPolicy comes from AppServiceProvider. --}}
<div id="privacyPolicyPopup" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden" role="dialog" aria-modal="true"
    aria-labelledby="privacyPolicyTitle">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90dvh] overflow-hidden">
            <div class="flex justify-between items-center p-6 border-b">
                <h3 id="privacyPolicyTitle" class="text-xl font-bold text-gray-800">
                    {{ $activePrivacyPolicy->title ?? 'Data Processing Policy' }}</h3>
                <button type="button" id="closePrivacyPopup" class="text-gray-400 hover:text-gray-600" aria-label="Close">
                    <iconify-icon icon="material-symbols:close" class="text-2xl"></iconify-icon>
                </button>
            </div>

            <div class="relative p-6">
                <div id="privacyContent" class="pr-4 overflow-y-auto max-h-[70dvh] pb-16 text-left space-y-3">
                    {!! $activePrivacyPolicy->content ?? '' !!}
                </div>

                <div class="absolute w-full left-0 flex flex-row flex-wrap items-center justify-center gap-4 bottom-0 bg-white border-t py-4">
                    <label class="flex items-center">
                        <input type="checkbox" id="privacyPopupAccepted" class="mr-3 w-5 h-5" disabled style="opacity: .4">
                        <span class="text-sm font-medium">I have read the Data Processing Policy</span>
                    </label>
                    <button type="button" id="privacyContinueButton"
                        class="hidden bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded-lg transition-colors duration-200">
                        Continue
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
