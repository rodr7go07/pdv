<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas hechas en la caja sin internet y enviadas después (decisión 95).
 *
 * - `uuid`: lo genera la caja al vender; es único, así un reintento del envío nunca duplica la venta.
 * - `origen`: `caja` (cobrada con internet) o `diferida` (cobrada sin internet y sincronizada después).
 * - `vendida_en`: la hora real de la venta (en las diferidas `created_at` se iguala a ella para que los reportes
 *   las cuenten en su día).
 * - `folio_provisional`: el que llevó el ticket entregado al cliente; el folio definitivo lo asigna el servidor.
 * - `diferencias`: avisos para el supervisor (existencia insuficiente, precio distinto al vigente…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('origen', 10)->default('caja')->after('estado');
            $table->timestamp('vendida_en')->nullable()->after('origen');
            $table->string('folio_provisional', 30)->nullable()->after('folio');
            $table->json('diferencias')->nullable()->after('motivo_cancelacion');

            $table->index('origen');
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropIndex(['origen']);
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'origen', 'vendida_en', 'folio_provisional', 'diferencias']);
        });
    }
};
