<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single image object stored on the `images` disk (Cloudflare R2).
 *
 * One row per uploaded object. `path` is the R2 object key and `url` is the
 * public delivery URL built from it - both are stored rather than derived so
 * that a change to the disk's configured base URL doesn't silently repoint
 * every historical row at a URL that was never written.
 *
 * @method static Builder<static>|ImageUpload orphaned()
 */
class ImageUpload extends Model
{
    public const string KIND_TEMPLATE_SCREENSHOT = 'template_screenshot';

    public const string KIND_KIT_THUMBNAIL = 'kit_thumbnail';

    /** The image a post on /updates opens with. Admins only: see ImageUploadController. */
    public const string KIND_UPDATE_FEATURED = 'update_featured';

    /** How long an upload may wait for the save that claims it. */
    public const int ORPHAN_MINUTES = 30;

    /**
     * The same for a post's featured image. A post is written over hours with
     * the image already in the form, so half an hour would delete it before
     * Publish. Only admins can upload one, so the abuse reason for the short
     * window does not apply.
     */
    public const int ORPHAN_DAYS_UPDATE_FEATURED = 7;

    protected $fillable = [
        'user_id',
        'path',
        'url',
        'kind',
        'bytes',
        'width',
        'height',
        'format',
        'claimed_at',
    ];

    protected $casts = [
        'bytes' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'claimed_at' => 'datetime',
    ];

    /**
     * Uploads no save ever claimed, old enough that none is coming.
     *
     * @param  Builder<ImageUpload>  $query
     * @return Builder<ImageUpload>
     */
    public function scopeOrphaned(Builder $query): Builder
    {
        return $query->whereNull('claimed_at')
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q
                    ->where('kind', '!=', self::KIND_UPDATE_FEATURED)
                    ->where('created_at', '<=', now()->subMinutes(self::ORPHAN_MINUTES)))
                ->orWhere('created_at', '<=', now()->subDays(self::ORPHAN_DAYS_UPDATE_FEATURED)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
