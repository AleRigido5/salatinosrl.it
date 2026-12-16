<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_payroll_months', function (Blueprint $table) {
            $table->id();
            $table->integer('id_staff');                 // staff.id_personale
            $table->integer('id_ownership');             // ownership.id_proprieta (SS = 2, Agr = 5)
            $table->unsignedSmallInteger('anno');
            $table->unsignedTinyInteger('mese');         // 1..12

            // Giornate riportate in busta paga (inserite a mano)
            $table->unsignedSmallInteger('giornate_busta_paga')->nullable();

            // Da compilare a mano in un secondo momento (non ancora mostrati nella vista)
            $table->decimal('valore_busta_paga', 10, 2)->nullable();
            $table->decimal('trattenute', 10, 2)->nullable();
            $table->decimal('contributo', 10, 2)->nullable();

            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['id_staff', 'id_ownership', 'anno', 'mese'], 'unique_payroll_staff_ownership_month');
            $table->index(['anno', 'mese']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payroll_months');
    }
};
