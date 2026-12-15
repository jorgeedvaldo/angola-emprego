<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug',
    ];

    public function jobs()
    {
        return $this->belongsToMany('App\Models\Job', 'category_jobs');
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'category_user');
    }

    protected static function boot()
    {
        parent::boot();

        // O slug é o que vai no endereço (/vagas?category={slug}). Sai do nome, e
        // só se gera quando ainda não há um — renomear uma categoria não pode
        // mudar um endereço que já foi partilhado.
        static::creating(function ($category) {
            if (empty($category->slug)) {
                $category->slug = static::slugUnico($category->name);
            }
        });

        static::saved(function ($category) {
            Cache::forget('categories_all');
            Cache::forget('categories_with_jobs');
        });

        static::deleted(function ($category) {
            Cache::forget('categories_all');
            Cache::forget('categories_with_jobs');
        });
    }

    private static function slugUnico(string $nome): string
    {
        $base = Str::slug($nome) ?: 'categoria';
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    public static function getCachedAll()
    {
        return Cache::remember('categories_all', 1440, function () {
            return self::orderBy('name')->get();
        });
    }

    public static function getCachedWithJobs()
    {
        return Cache::remember('categories_with_jobs', 1440, function () {
            return self::withCount('jobs')->orderBy('name')->get();
        });
    }
}
