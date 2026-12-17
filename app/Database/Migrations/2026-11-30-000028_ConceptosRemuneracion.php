<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ConceptosRemuneracion extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'     => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'codigo' => ['type' => 'VARCHAR', 'constraint' => 32],
            'nombre' => ['type' => 'VARCHAR', 'constraint' => 80],
            'activa' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'orden'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('codigo');
        $this->forge->createTable('conceptos_remuneracion');
        $this->db->table('conceptos_remuneracion')->insertBatch([
            ['codigo' => 'viatico', 'nombre' => 'Viático', 'activa' => 1, 'orden' => 1],
            ['codigo' => 'asignacion', 'nombre' => 'Asignación', 'activa' => 1, 'orden' => 2],
            ['codigo' => 'bien', 'nombre' => 'Bien', 'activa' => 1, 'orden' => 3],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('conceptos_remuneracion');
    }
}
