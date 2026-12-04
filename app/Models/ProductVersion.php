<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One overlay document of one shipped product version, as the repo ships it
 * now. Written only by RecipeCatalog::sync(). See docs/private/product-versioning.md.
 *
 * @property int $id
 * @property int $recipe_id
 * @property string $slug
 * @property int $version
 * @property string $overlay_ref
 * @property string $file
 * @property string $document
 * @property string $source_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Recipe $recipe
 */
class ProductVersion extends Model
{
    protected $fillable = [
        'recipe_id',
        'slug',
        'version',
        'overlay_ref',
        'file',
        'document',
        'source_hash',
    ];

    protected $casts = [
        'version' => 'integer',
    ];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }
}
