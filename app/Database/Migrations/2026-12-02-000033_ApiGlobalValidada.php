<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ApiGlobalValidada extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('medios_conexion') && ! $this->db->fieldExists('api_validada', 'medios_conexion')) {
            $this->forge->addColumn('medios_conexion', [
                'api_validada' => ['type' => 'DATETIME', 'null' => true],
            ]);
        }
        if ($this->db->tableExists('tarjetas') && ! $this->db->fieldExists('validada', 'tarjetas')) {
            $this->forge->addColumn('tarjetas', [
                'validada' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        if ($this->db->tableExists('tarjetas') && $this->db->fieldExists('validada', 'tarjetas')) {
            $this->forge->dropColumn('tarjetas', 'validada');
        }
        if ($this->db->tableExists('medios_conexion') && $this->db->fieldExists('api_validada', 'medios_conexion')) {
            $this->forge->dropColumn('medios_conexion', 'api_validada');
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
