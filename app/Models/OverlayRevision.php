<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One saved state of an overlay. Append-only: written by OverlayRevisions,
 * never updated. See docs/private/product-versioning.md, section 4.2.
 *
 * @property int $id
 * @property int $overlay_template_id
 * @property string $author
 * @property bool $edited
 * @property int|null $product_version_id
 * @property string|null $note
 * @property string|null $head
 * @property string|null $html
 * @property string|null $css
 * @property string|null $tts_message
 * @property string|null $chat_message
 * @property array<string, mixed>|null $metadata
 * @property list<array<string, mixed>> $controls
 * @property string $state_hash
 * @property Carbon|null $created_at
 * @property-read OverlayTemplate $template
 * @property-read ProductVersion|null $productVersion
 */
class OverlayRevision extends Model
{
    public const UPDATED_AT = null;

    /** Who wrote a state. `streamer` is the default for any write nobody labelled. */
    public const AUTHORS = ['install', 'streamer', 'migration', 'upgrade', 'restore', 'snapshot', 'backfill'];

    protected $fillable = [
        'overlay_template_id',
        'author',
        'edited',
        'product_version_id',
        'note',
        'head',
        'html',
        'css',
        'tts_message',
        'chat_message',
        'metadata',
        'controls',
        'state_hash',
    ];

    protected $casts = [
        'edited' => 'boolean',
        'metadata' => 'array',
        'controls' => 'array',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(OverlayTemplate::class, 'overlay_template_id');
    }

    public function productVersion(): BelongsTo
    {
        return $this->belongsTo(ProductVersion::class);
    }
}
