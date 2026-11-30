<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ConceptoRemuneracionModel extends Model
{
    protected $table            = 'conceptos_remuneracion';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['codigo', 'nombre', 'activa', 'orden'];
}
