<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Slug nas categorias.
 *
 * A barra lateral de /vagas liga cada categoria a /vagas?category={slug}, e o
 * filtro procura por categories.slug — mas a coluna nunca existiu, por isso
 * todos os links saíam como /vagas?category= (vazios) e não filtravam nada.
 *
 * Esta migração cria a coluna e preenche-a nas categorias que já existem, a
 * partir do nome. Basta o `git pull && artisan migrate`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('categories', 'slug')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->string('slug')->nullable()->after('name');
            });
        }

        $usados = [];

        foreach (DB::table('categories')->orderBy('id')->get(['id', 'name', 'slug']) as $categoria) {
            $slug = $categoria->slug ?: Str::slug($categoria->name);

            // Um nome sem letras latinas dá um slug vazio; e dois nomes podem
            // dar o mesmo slug. Nos dois casos o id desempata.
            if ($slug === '' || isset($usados[$slug])) {
                $slug = ($slug === '' ? 'categoria' : $slug) . '-' . $categoria->id;
            }

            $usados[$slug] = true;

            DB::table('categories')->where('id', $categoria->id)->update(['slug' => $slug]);
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->unique('slug');
        });

        // As listas de categorias ficam 24h em cache, sem slug. Sem isto, os
        // links só passavam a funcionar no dia seguinte.
        Cache::forget('categories_all');
        Cache::forget('categories_with_jobs');
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });

        Cache::forget('categories_all');
        Cache::forget('categories_with_jobs');
    }
};
