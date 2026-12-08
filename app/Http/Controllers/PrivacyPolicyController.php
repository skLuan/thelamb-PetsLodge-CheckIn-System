<?php

namespace App\Http\Controllers;

use App\Models\PrivacyPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Data-processing (privacy) policy — Plan 11. Editor for pet staff, a public
 * page and a public JSON read. Same rules as the T&C editor (whose HTML
 * sanitizer it inherits): saving publishes a new version, never overwrites.
 */
class PrivacyPolicyController extends TermsAndConditionsController
{
    /** Editor form, pre-filled with the active version. */
    public function edit(): View
    {
        return view('petstaff.terms-edit', [
            'terms' => PrivacyPolicy::active()->with('updatedBy')->first(),
            'heading' => 'Edit Data Processing Policy',
            'defaultTitle' => 'Data Processing Policy',
            'updateRoute' => route('petstaff.privacy.update'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:204800'],
        ]);

        $policy = PrivacyPolicy::publishNewVersion(
            $this->sanitize($validated['content']),
            $request->user(),
            $validated['title'] ?? null,
        );

        return redirect()
            ->route('petstaff.privacy.edit')
            ->with('success', "Data Processing Policy saved as version {$policy->version}.");
    }

    /** Public page (linked from the wizard's consent checkbox). */
    public function page(): View
    {
        return view('privacy', ['policy' => PrivacyPolicy::active()->first()]);
    }

    /** Public JSON read of the active version. */
    public function show(): JsonResponse
    {
        $policy = PrivacyPolicy::active()->first();

        if (! $policy) {
            return response()->json(['message' => 'No active Data Processing Policy version.'], 404);
        }

        return response()->json([
            'title' => $policy->title,
            'content' => $policy->content,
            'version' => $policy->version,
        ]);
    }
}
