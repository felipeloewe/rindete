<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ClasesCuenta extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'     => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'codigo' => ['type' => 'VARCHAR', 'constraint' => 32],
            'nombre' => ['type' => 'VARCHAR', 'constraint' => 80],
            'uso'    => ['type' => 'VARCHAR', 'constraint' => 20],
            'activa' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'orden'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('codigo');
        $this->forge->createTable('clases_cuenta');
        $this->db->table('clases_cuenta')->insertBatch([
            ['codigo' => 'generica', 'nombre' => 'Genérica', 'uso' => 'gasto', 'activa' => 1, 'orden' => 1],
            ['codigo' => 'remuneracion', 'nombre' => 'Remuneración', 'uso' => 'remuneracion', 'activa' => 1, 'orden' => 2],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('clases_cuenta');
    }
}
