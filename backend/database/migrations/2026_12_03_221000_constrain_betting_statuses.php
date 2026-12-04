<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        SchemaChecks::add(
            'tickets',
            'tickets_status_known',
            "status in ('pendente', 'ganho', 'perdido', 'anulado', 'cancelado')",
        );
        SchemaChecks::add(
            'ticket_selections',
            'ticket_selections_status_known',
            "status in ('pendente', 'ganho', 'perdido', 'anulado', 'cancelado')",
        );
        SchemaChecks::add(
            'wallet_entries',
            'wallet_entries_type_known',
            "type in ('credito_inicial', 'debito_aposta', 'devolucao_cancelamento', 'devolucao_anulacao', 'credito_aposta_ganha')",
        );

        Schema::table('tickets', function (Blueprint $table) {
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['status', 'id']);
        });

        SchemaChecks::drop('tickets', 'tickets_status_known');
        SchemaChecks::drop('ticket_selections', 'ticket_selections_status_known');
        SchemaChecks::drop('wallet_entries', 'wallet_entries_type_known');
    }
};
