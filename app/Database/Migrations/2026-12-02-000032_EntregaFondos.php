<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class EntregaFondos extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('entrega_exclusiva', 'usuarios')) {
            $this->forge->addColumn('usuarios', [
                'entrega_exclusiva' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'monto_maximo_rendicion'],
                'entrega_modo'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '', 'after' => 'entrega_exclusiva'],
            ]);
        }
        if (! $this->db->fieldExists('medio', 'solicitudes')) {
            $this->forge->addColumn('solicitudes', [
                'medio' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '', 'after' => 'estado'],
            ]);
        }
        if (! $this->db->fieldExists('medio', 'fondos')) {
            $this->forge->addColumn('fondos', [
                'medio' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '', 'after' => 'estado'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        if ($this->db->fieldExists('medio', 'fondos')) {
            $this->forge->dropColumn('fondos', 'medio');
        }
        if ($this->db->fieldExists('medio', 'solicitudes')) {
            $this->forge->dropColumn('solicitudes', 'medio');
        }
        if ($this->db->fieldExists('entrega_modo', 'usuarios')) {
            $this->forge->dropColumn('usuarios', ['entrega_modo', 'entrega_exclusiva']);
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
