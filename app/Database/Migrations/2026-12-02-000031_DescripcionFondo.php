<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class DescripcionFondo extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('descripcion', 'solicitudes')) {
            $this->forge->addColumn('solicitudes', [
                'descripcion' => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => '', 'after' => 'motivo'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        if ($this->db->fieldExists('descripcion', 'solicitudes')) {
            $this->forge->dropColumn('solicitudes', 'descripcion');
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
