<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class FondoGlobal extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('track_id', 'fondos')) {
            $this->forge->addColumn('fondos', [
                'track_id' => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => '', 'after' => 'en_cuenta'],
            ]);
        }
        if ($this->db->tableExists('movimientos_medio') && ! $this->db->fieldExists('fondo_id', 'movimientos_medio')) {
            $this->forge->addColumn('movimientos_medio', [
                'fondo_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'cargo_id'],
                'gasto_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'fondo_id'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        if ($this->db->tableExists('movimientos_medio') && $this->db->fieldExists('gasto_id', 'movimientos_medio')) {
            $this->forge->dropColumn('movimientos_medio', ['gasto_id', 'fondo_id']);
        }
        if ($this->db->fieldExists('track_id', 'fondos')) {
            $this->forge->dropColumn('fondos', 'track_id');
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
