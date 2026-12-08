<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Prodi extends Model
{
    use HasFactory;

    protected $table = 'prodis';

    protected $primaryKey = 'id_prodi';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id_prodi',
        'name',
        'short_name',
        'faculty',
        'faculty_short',
    ];

    public const CACHE_KEY = 'pemira.prodi_names';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * Programme code => name, cached, so a list of a thousand voters can show
     * each one's programme without a query per row.
     *
     * @return array<string, string>
     */
    public static function names(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('name', 'id_prodi')->all());
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::names()[$code] ?? null);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'id_prodi', 'id_prodi');
    }
}
