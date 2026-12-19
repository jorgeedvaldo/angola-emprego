<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma definição do site: chave única e um valor em JSON.
 *
 * Não se usa directamente nas páginas — cada definição tem a sua classe que a
 * lê da cache (App\Support\Anuncios, por exemplo). Ler daqui por pedido seria
 * uma consulta por visita, num alojamento com 30 ligações à base de dados.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'array'];
}
