<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class NominaGlobal extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('medio', 'nominas')) {
            $this->forge->addColumn('nominas', [
                'medio' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'banco', 'after' => 'mes'],
            ]);
        }
        if (! $this->db->fieldExists('billetera', 'nomina_lineas')) {
            $this->forge->addColumn('nomina_lineas', [
                'billetera' => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => '', 'after' => 'banco_destino'],
                'track_id'  => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => '', 'after' => 'billetera'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        if ($this->db->fieldExists('track_id', 'nomina_lineas')) {
            $this->forge->dropColumn('nomina_lineas', ['track_id', 'billetera']);
        }
        if ($this->db->fieldExists('medio', 'nominas')) {
            $this->forge->dropColumn('nominas', 'medio');
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
