<?php

namespace App\Services\Revisions;

use App\Models\OverlayControl;
use App\Models\OverlayRevision;
use App\Models\OverlayTemplate;
use Throwable;

/**
 * Records the history of every overlay (overlay_revisions).
 *
 * Nothing calls this per write. The models report what they touched
 * (OverlayTemplate and OverlayControl `booted()`), and the touched overlays
 * get ONE revision each at the end of the unit of work: the end of a labelled
 * block (`as()`), or, for everything nobody labelled, the end of the request,
 * command or queue job (`flush()`, wired in AppServiceProvider). A code save
 * that changes the template and three controls is one revision, not four.
 *
 * Who wrote it is the label: `as('install', ...)` around a product install,
 * `as('upgrade', ...)`, `as('restore', ...)`. Unlabelled writes are the
 * streamer's. `edited` follows from the author, never from comparing text:
 * see docs/private/product-versioning.md, sections 4.2, 4.3 and 8a.
 *
 * Registered scoped, so a queue worker gets a fresh instance per job.
 */
class OverlayRevisions
{
    /** What an overlay's own state is, besides its control list. */
    public const SOURCE_FIELDS = ['head', 'html', 'css', 'tts_message', 'chat_message'];

    /** Control columns whose change is a change to the overlay, not to a value. */
    public const DEFINITION_FIELDS = ['key', 'label', 'description', 'type', 'overlay_template_id'];

    /** Written into a timer's config on every start, stop and reset: runtime, not definition. */
    public const TIMER_RUNTIME_KEYS = ['running', 'started_at', 'offset_seconds'];

    /** Control types whose value is live state, never the streamer's setting. */
    public const LIVE_STATE_TYPES = ['counter', 'timer'];

    /** Authors whose write always records, even when the state did not change. */
    private const ALWAYS_RECORD = ['install', 'upgrade', 'restore', 'backfill'];

    /**
     * @var list<array{author: string, note: string|null, edited: bool|null, pending: array<int, true>, bases: array<int, int|null>}>
     */
    private array $scopes = [];

    /** @var array{pending: array<int, true>, bases: array<int, int|null>} */
    private array $unlabelled = ['pending' => [], 'bases' => []];

    /**
     * Run $work with every overlay it touches recorded under $author, one
     * revision per overlay when it returns. Nothing is recorded if it throws.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function as(string $author, callable $work, ?string $note = null, ?bool $edited = null): mixed
    {
        $this->scopes[] = ['author' => $author, 'note' => $note, 'edited' => $edited, 'pending' => [], 'bases' => []];

        try {
            $result = $work();
        } catch (Throwable $e) {
            array_pop($this->scopes);

            throw $e;
        }

        $scope = array_pop($this->scopes);
        foreach (array_keys($scope['pending']) as $templateId) {
            $this->recordId($templateId, $scope['author'], $scope['note'], $scope['edited'], $scope['bases'][$templateId] ?? null);
        }

        return $result;
    }

    /** An overlay's state changed in the current unit of work. */
    public function touched(int $templateId): void
    {
        if ($this->scopes === []) {
            $this->unlabelled['pending'][$templateId] = true;

            return;
        }

        $this->scopes[array_key_last($this->scopes)]['pending'][$templateId] = true;
    }

    /** The shipped product version the overlay's next revision is based on. */
    public function basedOn(int $templateId, ?int $productVersionId): void
    {
        $this->touched($templateId);

        if ($this->scopes === []) {
            $this->unlabelled['bases'][$templateId] = $productVersionId;

            return;
        }

        $this->scopes[array_key_last($this->scopes)]['bases'][$templateId] = $productVersionId;
    }

    /** Record everything nobody labelled, as the streamer's. End of a request, command or job. */
    public function flush(): void
    {
        $pending = $this->unlabelled;
        $this->unlabelled = ['pending' => [], 'bases' => []];

        foreach (array_keys($pending['pending']) as $templateId) {
            try {
                $this->recordId($templateId, 'streamer', null, null, $pending['bases'][$templateId] ?? null);
            } catch (Throwable $e) {
                // After the response: a failed history write must never become
                // a failed save. It is reported and the next save records anew.
                report($e);
            }
        }
    }

    /**
     * Record one overlay's current state now. Returns null when nothing changed
     * since its latest revision (and the author is one that only records
     * changes, and `$always` is not set).
     */
    public function record(
        OverlayTemplate $template,
        string $author,
        ?string $note = null,
        ?bool $edited = null,
        ?int $productVersionId = null,
        bool $always = false,
    ): ?OverlayRevision {
        $state = $this->stateOf($template);
        $hash = hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));

        $latest = $template->revisions()->latest('id')->first();
        $basedOn = $productVersionId ?? $latest?->product_version_id;

        if ($latest !== null
            && ! $always
            && ! in_array($author, self::ALWAYS_RECORD, true)
            && $latest->state_hash === $hash
            && $latest->product_version_id === $basedOn) {
            return null;
        }

        return OverlayRevision::create([
            'overlay_template_id' => $template->id,
            'author' => $author,
            'edited' => $edited ?? match ($author) {
                'install', 'upgrade' => false,
                'streamer' => true,
                default => $latest?->edited ?? false,
            },
            'product_version_id' => $basedOn,
            'note' => $note,
            ...$state['source'],
            'metadata' => $state['metadata'],
            'controls' => $state['controls'],
            'state_hash' => $hash,
        ]);
    }

    /**
     * The overlay as a revision stores it: its source, its metadata (a Builder
     * overlay's layout, which its next save composes the html from), and its
     * own control list with the values the streamer sets. Live-state controls
     * keep their definition only.
     *
     * @return array{source: array<string, string|null>, metadata: array<string, mixed>|null, controls: list<array<string, mixed>>}
     */
    public function stateOf(OverlayTemplate $template): array
    {
        $source = [];
        foreach (self::SOURCE_FIELDS as $field) {
            $source[$field] = $template->getAttribute($field);
        }

        $controls = OverlayControl::where('overlay_template_id', $template->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (OverlayControl $control): array {
                $row = [
                    'key' => $control->key,
                    'label' => $control->label,
                    'description' => $control->description,
                    'type' => $control->type,
                    'config' => self::definitionConfig($control),
                    'sort_order' => $control->sort_order,
                    'source' => $control->source,
                    'source_managed' => (bool) $control->source_managed,
                ];

                if (! self::isLiveState($control)) {
                    $row['value'] = $control->value;
                }

                return $row;
            })
            ->values()
            ->all();

        $metadata = is_array($template->metadata) && $template->metadata !== [] ? $template->metadata : null;

        return ['source' => $source, 'metadata' => $metadata, 'controls' => $controls];
    }

    /** Is this control's value live state (fed by events or a service) rather than a setting? */
    public static function isLiveState(OverlayControl $control): bool
    {
        return in_array($control->type, self::LIVE_STATE_TYPES, true)
            || (bool) $control->source_managed
            || $control->source !== null;
    }

    /** Did this saved control change its definition, as opposed to only its value or runtime? */
    public static function definitionChanged(OverlayControl $control): bool
    {
        if ($control->wasChanged(self::DEFINITION_FIELDS)) {
            return true;
        }

        if (! $control->wasChanged('config')) {
            return false;
        }

        $before = json_decode((string) ($control->getRawOriginal('config') ?? 'null'), true);
        $before = is_array($before) ? $before : null;

        return self::withoutRuntimeKeys($before) !== self::definitionConfig($control);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function definitionConfig(OverlayControl $control): ?array
    {
        return self::withoutRuntimeKeys(is_array($control->config) ? $control->config : null);
    }

    /**
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>|null
     */
    private static function withoutRuntimeKeys(?array $config): ?array
    {
        if ($config === null) {
            return null;
        }

        return array_diff_key($config, array_flip(self::TIMER_RUNTIME_KEYS));
    }

    private function recordId(int $templateId, string $author, ?string $note, ?bool $edited, ?int $productVersionId): void
    {
        $template = OverlayTemplate::find($templateId);

        // Deleted in the same unit of work: its history went with it.
        if ($template === null) {
            return;
        }

        $this->record($template, $author, $note, $edited, $productVersionId);
    }
}
