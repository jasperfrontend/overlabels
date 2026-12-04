<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationKinds;
use App\Notifications\NotificationPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The bell's panel and /notifications. A user only ever reaches their own rows
 * (everything goes through $user->notifications(), so another id is a 404).
 *
 * Removal and ban notices are the proof of delivery: they cannot be deleted,
 * and they stop being unread only when their owner acknowledges them on the
 * notice page, never through "Mark all as read".
 */
class NotificationController extends Controller
{
    public const int PANEL_SIZE = 8;

    public function index(Request $request): Response
    {
        $page = $request->user()->notifications()->paginate(25);

        return Inertia::render('notifications/index', [
            'notifications' => $page->through(fn (DatabaseNotification $row) => self::present($row)),
        ]);
    }

    public function latest(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => self::unreadCount($user),
            'items' => $user->notifications()->limit(self::PANEL_SIZE)->get()
                ->map(fn (DatabaseNotification $row) => self::present($row))
                ->all(),
        ]);
    }

    /**
     * Clicking a notification: it is read now, and the reader lands where it
     * leads (or on the full list when it leads nowhere). A plain GET, so a row
     * is a real link: middle-click and "open in new tab" work.
     */
    public function open(Request $request, string $id): RedirectResponse
    {
        $row = $request->user()->notifications()->findOrFail($id);

        if (! NotificationKinds::isKept($row->kind)) {
            $row->markAsRead();
        }

        return redirect(self::present($row)['link'] ?? route('notifications.index'));
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()
            ->whereNotIn('kind', NotificationKinds::KEPT)
            ->update(['read_at' => now()]);

        return response()->json(['unread' => self::unreadCount($request->user())]);
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $row = $request->user()->notifications()->findOrFail($id);

        abort_if(NotificationKinds::isKept($row->kind), 403, 'A removal or ban notice cannot be deleted.');

        $row->delete();

        return back();
    }

    public static function unreadCount(object $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /**
     * @return array{id: string, kind: string, title: string, body: ?string, link: ?string, tone: string, read: bool, kept: bool, created_at: ?string}
     */
    public static function present(DatabaseNotification $row): array
    {
        $payload = NotificationPayload::fromStored((string) $row->kind, (array) $row->data);

        return [
            'id' => $row->id,
            'kind' => $row->kind,
            'title' => $payload->title,
            'body' => $payload->body,
            // A removal or ban notice always leads to its own page.
            'link' => NotificationKinds::isKept((string) $row->kind)
                ? route('notices.show', ['id' => $row->id], false)
                : $payload->link,
            'tone' => $payload->tone,
            'read' => $row->read_at !== null,
            'kept' => NotificationKinds::isKept((string) $row->kind),
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }
}
