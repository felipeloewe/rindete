<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class EnvioReembolso extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('canal', 'reembolsos')) {
            $this->forge->addColumn('reembolsos', [
                'canal'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'enviada_en' => ['type' => 'DATETIME', 'null' => true],
                'destino'    => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = ON');
        }
        foreach (['destino', 'enviada_en', 'canal'] as $columna) {
            if ($this->db->fieldExists($columna, 'reembolsos')) {
                $this->forge->dropColumn('reembolsos', $columna);
            }
        }
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query('PRAGMA legacy_alter_table = OFF');
        }
    }
}
