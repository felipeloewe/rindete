<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class GastoReembolsoModel extends Model
{
    protected $table            = 'gastos_reembolso';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = [
        'reembolso_id', 'usuario_id', 'concepto', 'proveedor', 'fecha', 'monto', 'moneda', 'nota', 'comprobante', 'creado',
    ];
}
