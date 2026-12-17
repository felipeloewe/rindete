<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ReembolsoModel extends Model
{
    protected $table            = 'reembolsos';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'usuario_id', 'institucion_id', 'titulo', 'nota', 'estado', 'creada', 'lista_en', 'reembolsada_en',
        'canal', 'enviada_en', 'destino',
    ];
}
