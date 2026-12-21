<?php

namespace Modules\Nursery\Models;

use App\Models\User;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model implements TranslatableContract
{
    use SoftDeletes, Translatable;

    protected $table = 'packages';

    public string $translationModel = PackageTranslation::class;

    public string $translationForeignKey = 'package_id';

    public array $translatedAttributes = [
        'title',
        'body',
    ];

    protected $fillable = [
        'user_id',
        'nursery_id',
        'price',
        'discount',
        'total_price',
        'features',
        'videos',
        'image',
        'images',
        'sort',
        'status',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'price'       => 'float',
        'discount'    => 'float',
        'total_price' => 'float',
        'features'    => 'array',
        'videos'      => 'array',
        'images'      => 'array',
        'sort'        => 'integer',
        'status'      => 'boolean',
    ];

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/' . $this->image) : null;
    }

    /** @return array<int, array{path: string, url: string}> */
    public function getImagesUrlsAttribute(): array
    {
        return collect($this->images ?? [])->map(fn ($p) => ['path' => $p, 'url' => asset('storage/' . $p)])->values()->all();
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'nursery_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
