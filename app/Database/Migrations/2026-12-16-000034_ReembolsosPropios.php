<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ReembolsosPropios extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'usuario_id' => ['type' => 'INT', 'unsigned' => true],
            'nombre'     => ['type' => 'VARCHAR', 'constraint' => 140],
            'nota'       => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''],
            'creada'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('usuario_id');
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('instituciones');

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'usuario_id'      => ['type' => 'INT', 'unsigned' => true],
            'institucion_id'  => ['type' => 'INT', 'unsigned' => true],
            'titulo'          => ['type' => 'VARCHAR', 'constraint' => 140],
            'nota'            => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''],
            'estado'          => ['type' => 'VARCHAR', 'constraint' => 20],
            'creada'          => ['type' => 'DATETIME'],
            'lista_en'        => ['type' => 'DATETIME', 'null' => true],
            'reembolsada_en'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['usuario_id', 'estado']);
        $this->forge->addKey('institucion_id');
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('institucion_id', 'instituciones', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('reembolsos');

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'reembolso_id' => ['type' => 'INT', 'unsigned' => true],
            'usuario_id'   => ['type' => 'INT', 'unsigned' => true],
            'concepto'     => ['type' => 'VARCHAR', 'constraint' => 140],
            'proveedor'    => ['type' => 'VARCHAR', 'constraint' => 140],
            'fecha'        => ['type' => 'DATE'],
            'monto'        => ['type' => 'DECIMAL', 'constraint' => '14,2'],
            'moneda'       => ['type' => 'VARCHAR', 'constraint' => 8],
            'nota'         => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''],
            'comprobante'  => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => ''],
            'creado'       => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('reembolso_id');
        $this->forge->addKey('usuario_id');
        $this->forge->addForeignKey('reembolso_id', 'reembolsos', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('usuario_id', 'usuarios', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('gastos_reembolso');
    }

    public function down(): void
    {
        $this->forge->dropTable('gastos_reembolso');
        $this->forge->dropTable('reembolsos');
        $this->forge->dropTable('instituciones');
    }
}
