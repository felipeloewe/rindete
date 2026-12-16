<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class InstitucionModel extends Model
{
    protected $table            = 'instituciones';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'usuario_id', 'nombre', 'nota', 'creada',
    ];
}
