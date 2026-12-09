@props(['checkinData' => []])

<div id="step6" class="step w-full inactive-right">
    <div class="text-center">
        <p class="text-lg text-gray-700 mb-6">Please review your information and submit your check-in when
            ready.
        </p>
        <div class="bg-white p-4 rounded-lg mb-6 border border-green border-opacity-40">
            <h3 class="font-bold text-lg">Check-in Receipt</h3>
            <x-check-in-summary :checkinData="$checkinData" />
        </div>

        <div class="bg-white p-4 rounded-lg border border-gray-300 mb-6">
            <div class="flex flex-col items-center justify-between mb-3">
                <label for="finalTermsAccepted" class="flex items-center cursor-pointer pl-0">
                    <input type="checkbox" id="finalTermsAccepted"
                        class="mr-3 mb-0 h-4 w-4 focus:ring-green border-gray-300 rounded">
                    <span class="text-sm text-gray-700">I accept the <strong>Terms and
                            Conditions</strong></span>
                </label>
                <button type="button" id="readTermsAgainBtn"
                    class="text-sm text-left text-blue-600 hover:text-blue-800 underline cursor-pointer">
                    Read Terms Again
                </button>
            </div>
            <div class="flex flex-col items-center justify-between mb-3">
                {{-- Data-processing consent. Required: step 5 rejects the booking without it
                     and records the policy version on every row (check_ins.privacy_policy_id). --}}
                <label for="finalPrivacyAccepted" class="flex items-center cursor-pointer pl-0">
                    <input type="checkbox" id="finalPrivacyAccepted"
                        class="mr-3 mb-0 h-4 w-4 focus:ring-green border-gray-300 rounded">
                    <span class="text-sm text-gray-700">I authorize the processing of my personal data</span>
                </label>
                <button type="button" id="readPrivacyAgainBtn" data-privacy-url="{{ route('privacy.show') }}"
                    class="text-sm text-blue-600 hover:text-blue-800 underline cursor-pointer">Read the Data Processing Policy</button>
            </div>
            <p class="text-xs text-gray-500">By submitting this check-in, you agree to our terms and
                conditions regarding pet care services.</p>
        </div>
        {{-- The Submit button (#finalSubmit) sits on the tabbar row next to Previous. --}}
    </div>
</div>
