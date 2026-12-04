<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /notices/<id>: a removal or ban notice, readable by its owner only (a bare
 * 404 for everyone else, the random uuid is the only id), and the place a
 * removal notice is acknowledged. Acknowledging lifts the app block; it never
 * waives an objection, which is why the box says "I have read and understood
 * this notice" and never "I agree".
 */
class NoticeController extends Controller
{
    /** The address in the Terms, section 13. */
    public const string CONTACT_EMAIL = 'jasper@emailjasper.com';

    public const string ISSUES_URL = 'https://github.com/jasperfrontend/overlabels/issues';

    public function show(Request $request, string $id): Response
    {
        $row = self::find($request, $id);
        $payload = NotificationPayload::fromStored((string) $row->kind, (array) $row->data);

        return Inertia::render('notices/show', [
            'notice' => [
                'id' => $row->id,
                'kind' => $row->kind,
                'title' => $payload->title,
                'details' => $payload->details,
                'created_at' => $row->created_at?->toIso8601String(),
                'acknowledged_at' => $row->acknowledged_at?->toIso8601String(),
            ],
            'contact' => [
                'discord' => config('services.discord.invite'),
                'email' => self::CONTACT_EMAIL,
                'issues' => self::ISSUES_URL,
            ],
        ]);
    }

    public function acknowledge(Request $request, string $id): RedirectResponse
    {
        // Only the user can acknowledge their own notice: an admin looking in
        // through impersonation can read it and must not tick it for them.
        abort_if($request->session()->has('impersonating_user_id'), 403, 'Only the account owner can acknowledge a notice.');

        $request->validate(['understood' => ['accepted']]);

        $row = self::find($request, $id);
        abort_unless($row->kind === NotificationKinds::REMOVAL_NOTICE, 404);

        if ($row->acknowledged_at === null) {
            $row->forceFill(['acknowledged_at' => now(), 'read_at' => $row->read_at ?? now()])->save();
        }

        $next = self::pendingFor($request->user());

        if ($next) {
            return redirect()->route('notices.show', ['id' => $next]);
        }

        // A viewer account only has the duck designer to go back to.
        return $request->user()->isDuckDesigner()
            ? redirect()->route('ducks.designer')
            : redirect()->route('dashboard.index');
    }

    /**
     * The oldest removal notice the user has not acknowledged yet, if any.
     */
    public static function pendingFor(object $user): ?string
    {
        return $user->notifications()
            ->reorder('created_at')
            ->where('kind', NotificationKinds::REMOVAL_NOTICE)
            ->whereNull('acknowledged_at')
            ->value('id');
    }

    private static function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()
            ->whereIn('kind', NotificationKinds::KEPT)
            ->findOrFail($id);
    }
}
