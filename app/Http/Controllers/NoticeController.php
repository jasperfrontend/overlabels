<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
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
        return Inertia::render('notices/show', [
            'notice' => self::present(self::find($request, $id)),
            'contact' => self::contact(),
        ]);
    }

    /**
     * /banned: the ban, its reason, the account's removal notices read-only,
     * and the redress routes. No acknowledge box: there is no app left for it
     * to unblock. Anyone not banned, a guest included, gets the bare 404: the
     * route has no login middleware so it never even redirects to the login.
     */
    public function banned(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->isBanned(), 404);

        $notices = $user->notifications()
            ->whereIn('kind', NotificationKinds::KEPT)
            ->reorder('created_at', 'desc')
            ->get()
            ->map(fn (DatabaseNotification $row) => self::present($row));

        // Permanent if any active ban is; otherwise the last one to run out.
        $active = $user->bans()->notExpired()->get();
        $until = $active->contains(fn ($ban) => $ban->expired_at === null) ? null : $active->max('expired_at');

        return Inertia::render('notices/banned', [
            'bans' => $notices->where('kind', NotificationKinds::BAN_NOTICE)->values(),
            'removals' => $notices->where('kind', NotificationKinds::REMOVAL_NOTICE)->values(),
            'until' => $until?->toIso8601String(),
            'contact' => self::contact(),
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

    /**
     * @return array{id: string, kind: string, title: string, details: array<string, mixed>, created_at: ?string, acknowledged_at: ?string}
     */
    private static function present(DatabaseNotification $row): array
    {
        $payload = NotificationPayload::fromStored((string) $row->kind, (array) $row->data);

        return [
            'id' => (string) $row->id,
            'kind' => (string) $row->kind,
            'title' => $payload->title,
            'details' => $payload->details,
            'created_at' => $row->created_at?->toIso8601String(),
            // Laravel's notification model has no cast for this column of ours.
            'acknowledged_at' => $row->acknowledged_at ? Carbon::parse($row->acknowledged_at)->toIso8601String() : null,
        ];
    }

    /** @return array{discord: mixed, email: string, issues: string} */
    private static function contact(): array
    {
        return [
            'discord' => config('services.discord.invite'),
            'email' => self::CONTACT_EMAIL,
            'issues' => self::ISSUES_URL,
        ];
    }

    private static function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()
            ->whereIn('kind', NotificationKinds::KEPT)
            ->findOrFail($id);
    }
}
