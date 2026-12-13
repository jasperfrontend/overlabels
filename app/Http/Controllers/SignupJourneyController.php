<?php

namespace App\Http\Controllers;

use App\Support\SignupJourneys;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * The one door the void-user tracker reports through (utils/signupJourney.ts).
 *
 * Arrives as a form-encoded sendBeacon body: `events` is a JSON string, so the
 * beacon stays a CORS-safelisted content type. Always 204: an account that is
 * no longer followed (installed, past its window) is simply ignored, because
 * a beacon has nobody listening for an error.
 */
class SignupJourneyController extends Controller
{
    public function store(Request $request): Response
    {
        $journey = SignupJourneys::trackingFor($request);

        if ($journey === null) {
            return response()->noContent();
        }

        $decoded = json_decode((string) $request->input('events', '[]'), true);

        $data = validator(
            ['events' => is_array($decoded) ? $decoded : null, 'active_ms' => $request->input('active_ms', 0)],
            [
                'events' => ['present', 'array', 'max:'.SignupJourneys::MAX_BATCH],
                'events.*.kind' => ['required', 'string', Rule::in(SignupJourneys::KINDS)],
                'events.*.ago_ms' => ['nullable', 'integer', 'min:0'],
                'events.*.route' => ['nullable', 'string', 'max:500'],
                'events.*.target' => ['nullable', 'string', 'max:500'],
                'events.*.href' => ['nullable', 'string', 'max:500'],
                'events.*.value' => ['nullable', 'integer', 'min:0', 'max:1000000'],
                'active_ms' => ['nullable', 'integer', 'min:0'],
            ],
        )->validate();

        SignupJourneys::record($journey, $data['events'], (int) ($data['active_ms'] ?? 0));

        return response()->noContent();
    }
}
