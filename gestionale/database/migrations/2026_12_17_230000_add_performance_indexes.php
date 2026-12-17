<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indici aggiuntivi per le query più frequenti.
 * Ogni indice viene creato solo se la tabella/colonne esistono e se non c'è già un indice equivalente.
 */
return new class extends Migration
{
    private array $indexes = [
        // Staff->expirations (usata in tutte le pagine presenze): where id_references / table_references
        ['expiration', ['id_references', 'table_references'], 'idx_expiration_references'],
        // Filtro per tipo documento (TD04 = note di credito) nella ricerca NC
        ['invoices_received', ['type_invoice'], 'idx_invoices_received_type_invoice'],
        // Filtri per data nelle attività
        ['activities', ['data_activities'], 'idx_activities_data_activities'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$table, $columns, $name]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    continue 2;
                }
            }
            foreach (Schema::getIndexes($table) as $index) {
                if ($index['name'] === $name || array_slice($index['columns'], 0, count($columns)) === $columns) {
                    continue 2; // già presente un indice che copre queste colonne
                }
            }
            Schema::table($table, function (Blueprint $t) use ($columns, $name) {
                $t->index($columns, $name);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$table, $columns, $name]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach (Schema::getIndexes($table) as $index) {
                if ($index['name'] === $name) {
                    Schema::table($table, function (Blueprint $t) use ($name) {
                        $t->dropIndex($name);
                    });
                    break;
                }
            }
        }
    }
};
