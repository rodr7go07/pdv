<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bandeja de avisos de las ventas cobradas sin internet (decisión 95): un supervisor las marca como revisadas
 * y queda quién y cuándo. Mientras no se revisen, aparecen como pendientes en la pantalla de Ventas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->timestamp('diferencias_revisadas_en')->nullable()->after('diferencias');
            $table->foreignId('diferencias_revisadas_por')->nullable()->after('diferencias_revisadas_en')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('diferencias_revisadas_por');
            $table->dropColumn('diferencias_revisadas_en');
        });
    }
};
