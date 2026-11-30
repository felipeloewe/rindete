<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ClaseCuentaModel extends Model
{
    protected $table            = 'clases_cuenta';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['codigo', 'nombre', 'uso', 'activa', 'orden'];
}
