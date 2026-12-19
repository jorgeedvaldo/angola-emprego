<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Definições do site que o administrador muda no painel, sem tocar em código.
 *
 * Uma linha por definição: a chave e um valor em JSON. A primeira é "anuncios"
 * (ver App\Support\Anuncios). Nunca se lê por pedido — vive na cache.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
