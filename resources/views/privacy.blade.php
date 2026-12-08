<x-app-layout>
    <div class="container px-4 py-8 max-w-screen-md mx-auto">
        @if ($policy)
            <h1 class="text-green-dark text-3xl font-bold mb-2">{{ $policy->title }}</h1>
            <p class="text-sm text-gray-500 mb-6">Version {{ $policy->version }} &middot;
                updated {{ $policy->updated_at->format('M d, Y') }}</p>
            {{-- Sanitized by PrivacyPolicyController on save (staff-authored HTML). --}}
            <div class="bg-white rounded-lg border border-gray-200 p-6 space-y-3">{!! $policy->content !!}</div>
        @else
            <h1 class="text-green-dark text-3xl font-bold mb-2">Data Processing Policy</h1>
            <p class="text-gray-600">The policy is not available right now. Please ask at the front desk.</p>
        @endif
    </div>
</x-app-layout>
